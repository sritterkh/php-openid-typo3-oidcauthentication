<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\OidcAuthentication\Configuration\RelyingPartyFactory;
use Sritterkh\OidcAuthentication\Session\SessionRegistry;
use Sritterkh\OidcAuthentication\Session\SessionStore;
use Sritterkh\OidcAuthentication\StepUp\StepUpRequirement;
use Sritterkh\OpenIdConnect\Logout\LogoutRequest;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The frontend endpoints that need the current session, after TYPO3's authentication:
 * "{segment}/{provider}/stepup?acr=phr&max_age=300&return_url=…" and
 * "{segment}/{provider}/action?name=UPDATE_PASSWORD&return_url=…"; also applies their validated responses.
 */
final class FrontendAccountEndpoint implements MiddlewareInterface
{
    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly FrontendPaths $paths,
        private readonly FlowStarter $flows,
        private readonly SessionStore $sessions,
        private readonly ContinuationHandler $continuations,
        private readonly SessionRegistry $registry,
        private readonly RelyingPartyFactory $relyingParties,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Ends the TYPO3 session and — if the provider supports it — the session at the provider (RP-initiated logout).
     */
    private function logout(ServerRequestInterface $request, Site $site, ProviderDefinition $provider, string $returnUrl): ResponseInterface
    {
        $state = $this->sessions->read($request, LoginContext::Frontend);
        $identifier = $this->sessions->sessionIdentifier($request, LoginContext::Frontend);
        if ($identifier !== null) {
            $this->registry->forget(LoginContext::Frontend, $identifier);
        }
        $this->sessions->logoff($request, LoginContext::Frontend);
        if ($state === null || $state->issuer !== $provider->issuer()) {
            return new RedirectResponse($returnUrl, 303);
        }

        $postLogoutUri = $this->paths->url($request, $site, $provider, 'logged-out');
        try {
            $logout = $this->relyingParties->create($provider, $this->paths->redirectUri($request, $site, $provider), $postLogoutUri)->logout();
            if (!$logout->isSupported()) {
                return new RedirectResponse($returnUrl, 303);
            }
            $redirect = $logout->start(new LogoutRequest($state->idToken, $postLogoutUri));
        } catch (OAuthException $exception) {
            $this->logger->warning('Logout at provider "{provider}" failed: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage()]);

            return new RedirectResponse($returnUrl, 303);
        }

        $response = new RedirectResponse($redirect->url, 303)->withHeader('Cache-Control', 'no-store');

        return $redirect->state === null ? $response : LogoutCookie::set($response, $redirect->state, $returnUrl, $this->clock->now()->getTimestamp(), FlowStarter::isSecure($request));
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $continuation = $request->getAttribute(ContinuationRequest::ATTRIBUTE);
        if ($continuation instanceof ContinuationRequest) {
            return $this->continuations->handle($request, $continuation);
        }

        $site = $request->getAttribute('site');
        $match = $site instanceof Site ? $this->paths->match($request->getUri()->getPath(), $site) : null;
        if ($match === null || !\in_array($match['action'], ['stepup', 'action', 'logout'], true)) {
            return $handler->handle($request);
        }
        \assert($site instanceof Site);

        $provider = $this->providers->find($match['provider']);
        if ($provider === null || !FrontendLoginEndpoint::isAvailable($provider, $site)) {
            return FrontendLoginEndpoint::notFound($request);
        }

        $query = $request->getQueryParams();
        $fallback = (string) $site->getBase();
        $returnUrl = ReturnUrl::sanitize(\is_string($query['return_url'] ?? null) ? $query['return_url'] : null, $request->getUri(), $fallback);

        if ($match['action'] === 'logout') {
            return $this->logout($request, $site, $provider, $returnUrl);
        }

        // Only for sessions created through this provider's issuer: a step-up proves something about the session's
        // user, and an account action changes that user's account.
        $state = $this->sessions->read($request, LoginContext::Frontend);
        if ($state === null || $state->issuer !== $provider->issuer()) {
            return new RedirectResponse(ReturnUrl::withError($returnUrl, 'not_logged_in'), 303);
        }

        if ($match['action'] === 'stepup') {
            $requirement = StepUpRequirement::fromQuery($query);
            if ($requirement === null) {
                return new RedirectResponse(ReturnUrl::withError($returnUrl, 'invalid_request'), 303);
            }

            return $this->flows->start($request, $provider, $this->paths->redirectUri($request, $site, $provider), $requirement->authenticationRequest(), new PendingTransaction(Purpose::StepUp, $returnUrl), $returnUrl);
        }

        $action = \is_string($query['name'] ?? null) ? $query['name'] : '';
        if (!$provider->accountActions || !AccountAction::isValid($action)) {
            return new RedirectResponse(ReturnUrl::withError($returnUrl, 'action_not_supported'), 303);
        }

        return $this->flows->start(
            $request,
            $provider,
            $this->paths->redirectUri($request, $site, $provider),
            new AuthenticationRequest()->withParameter('kc_action', $action),
            new PendingTransaction(Purpose::Action, $returnUrl, $action),
            $returnUrl,
        );
    }
}
