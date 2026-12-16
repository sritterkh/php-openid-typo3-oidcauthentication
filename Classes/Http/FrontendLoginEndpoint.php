<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\OAuth\Exception\ErrorCode;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\OidcAuthentication\Configuration\RelyingPartyFactory;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Controller\ErrorController;
use TYPO3\CMS\Frontend\Page\PageAccessFailureReasons;

/**
 * The frontend endpoints that work without a session, below a site: "{segment}/{provider}/login", ".../initiate"
 * and ".../callback" ({@see FrontendPaths}; the segment is "_oidcauthentication" by default).
 *
 * Login and initiate redirect to the provider. The callback validates the response completely. A login continues
 * as login request of TYPO3 ({@see LoginRequest}): the authentication service logs the user in, and
 * {@see FrontendLoginCompletion} redirects to the return URL. Step-ups and account actions continue to
 * {@see FrontendAccountEndpoint}, which applies them to the existing session.
 */
final class FrontendLoginEndpoint implements MiddlewareInterface
{
    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly RelyingPartyFactory $relyingParties,
        private readonly FrontendPaths $paths,
        private readonly FlowStarter $flows,
        private readonly LogoutChannels $logoutChannels,
        private readonly RequestObjects $requestObjects,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $match = $site instanceof Site ? $this->paths->match($request->getUri()->getPath(), $site) : null;
        if ($match === null || !\in_array($match['action'], ['login', 'callback', 'initiate', 'logged-out', 'backchannel-logout', 'frontchannel-logout', RequestObjects::ACTION], true)) {
            return $handler->handle($request);
        }
        \assert($site instanceof Site);

        $provider = $this->providers->find($match['provider']);
        if ($provider === null || !self::isAvailable($provider, $site)) {
            return self::notFound($request);
        }

        if ($match['action'] === RequestObjects::ACTION) {
            return $this->requestObjects->serve($request);
        }

        $redirectUri = $this->paths->redirectUri($request, $site, $provider);
        $fallback = (string) $site->getBase();

        if ($match['action'] === 'backchannel-logout') {
            return $this->logoutChannels->backChannel($request, $provider, $redirectUri);
        }
        if ($match['action'] === 'frontchannel-logout') {
            return $this->logoutChannels->frontChannel($request, $provider, $redirectUri);
        }
        if ($match['action'] === 'logged-out') {
            return $this->loggedOut($request, $site, $provider, $redirectUri, $fallback);
        }

        if ($match['action'] === 'callback') {
            $store = $this->flows->store($request);

            return $store->applyTo($this->callback($request, $handler, $provider, $store, $redirectUri, $fallback), FlowStarter::isSecure($request));
        }

        if ($match['action'] === 'initiate') {
            try {
                $login = $this->relyingParties->create($provider, $redirectUri)->initiateLogin($request, [rtrim($fallback, '/') . '/']);
            } catch (OAuthException $exception) {
                return new RedirectResponse(ReturnUrl::withError($fallback, $exception->errorCode()->value), 303);
            }

            return $this->flows->start($request, $provider, $redirectUri, $login->authenticationRequest(), new PendingTransaction(Purpose::Login, ReturnUrl::sanitize($login->targetLinkUri, $request->getUri(), $fallback)), $fallback);
        }

        $query = $request->getQueryParams();
        $authenticationRequest = new AuthenticationRequest();
        if (($query['register'] ?? null) === '1') {
            $authenticationRequest = $authenticationRequest->forRegistration();
        }
        $returnUrl = ReturnUrl::sanitize(\is_string($query['return_url'] ?? null) ? $query['return_url'] : null, $request->getUri(), $fallback);

        return $this->flows->start($request, $provider, $redirectUri, $authenticationRequest, new PendingTransaction(Purpose::Login, $returnUrl), $fallback);
    }

    /**
     * Frontend login is opt-in per site (site set "oidcauthentication/frontend") and can be limited to some providers.
     */
    public static function isAvailable(ProviderDefinition $provider, Site $site): bool
    {
        $settings = $site->getSettings();
        if ($settings->get('oidcauthentication.frontend.enabled', false) !== true || !$provider->enabled || !$provider->supports(LoginContext::Frontend)) {
            return false;
        }
        $allowed = $settings->get('oidcauthentication.frontend.providers', []);

        return !\is_array($allowed) || $allowed === [] || \in_array($provider->identifier, $allowed, true);
    }

    public static function notFound(ServerRequestInterface $request): ResponseInterface
    {
        return GeneralUtility::makeInstance(ErrorController::class)->pageNotFoundAction($request, 'The login provider is not available.', ['code' => PageAccessFailureReasons::PAGE_NOT_FOUND]);
    }

    /**
     * The user returns from RP-initiated logout at the provider: check the state, go to the return URL.
     */
    private function loggedOut(ServerRequestInterface $request, Site $site, ProviderDefinition $provider, string $redirectUri, string $fallback): ResponseInterface
    {
        $pending = LogoutCookie::read($request, $this->clock->now()->getTimestamp());
        $target = $fallback;
        if ($pending !== null) {
            try {
                $this->relyingParties->create($provider, $redirectUri, $this->paths->url($request, $site, $provider, 'logged-out'))->logout()->verifyReturn($request, $pending['state']);
                $target = $pending['return_url'];
            } catch (OAuthException) {
                $this->logger->notice('Return from logout at provider "{provider}" with an unknown state.', ['provider' => $provider->identifier]);
            }
        }

        return LogoutCookie::clear(new RedirectResponse($target, 303), FlowStarter::isSecure($request));
    }

    private function callback(ServerRequestInterface $request, RequestHandlerInterface $handler, ProviderDefinition $provider, CookieTransactionStore $store, string $redirectUri, string $fallback): ResponseInterface
    {
        $query = $request->getQueryParams();
        $state = \is_string($query['state'] ?? null) ? $query['state'] : null;
        $actionStatus = \is_string($query['kc_action_status'] ?? null) && \in_array($query['kc_action_status'], AccountAction::STATUSES, true) ? $query['kc_action_status'] : null;

        try {
            $result = $this->relyingParties->create($provider, $redirectUri)->handleCallback($request, $store);
        } catch (OAuthException $exception) {
            $pending = $state !== null ? $store->pendingOf($state) : null;
            $returnUrl = $pending->returnUrl ?? $fallback;
            if ($pending?->purpose === Purpose::Action && $actionStatus !== null) {
                // The provider reports cancelled or failed account actions without an authentication result.
                return new RedirectResponse($returnUrl . (str_contains($returnUrl, '?') ? '&' : '?') . http_build_query(['oidcauthentication_action' => $pending->action, 'oidcauthentication_action_status' => $actionStatus], '', '&', \PHP_QUERY_RFC3986), 303);
            }
            $this->logger->warning('Frontend {purpose} with provider "{provider}" failed: {message}', ['purpose' => $pending->purpose->value ?? 'callback', 'provider' => $provider->identifier, 'message' => $exception->getMessage(), 'code' => $exception->errorCode()->value]);

            return new RedirectResponse(ReturnUrl::withError($returnUrl, $exception->errorCode()->value), 303);
        }

        $pending = ($state !== null ? $store->pendingOf($state) : null) ?? new PendingTransaction(Purpose::Login, $fallback);
        if ($result->transaction?->redirectUri !== $redirectUri) {
            return new RedirectResponse(ReturnUrl::withError($fallback, ErrorCode::InvalidResponse->value), 303);
        }

        if ($pending->purpose !== Purpose::Login) {
            // Applied to the existing session after TYPO3's authentication.
            return $handler->handle($request->withAttribute(ContinuationRequest::ATTRIBUTE, new ContinuationRequest($provider, LoginContext::Frontend, $pending, $result, $actionStatus)));
        }

        // Continue as a login request of TYPO3: a fresh session (no fixation, no mix-up with a session of another
        // user), the login status, and the validated result for the authentication service.
        $cookies = $request->getCookieParams();
        unset($cookies[self::sessionCookieName()]);
        $request = $request
            ->withCookieParams($cookies)
            ->withQueryParams(['logintype' => 'login'])
            ->withParsedBody(null)
            ->withAttribute(LoginRequest::ATTRIBUTE, new LoginRequest($provider, LoginContext::Frontend, $result, $pending->returnUrl));

        return $handler->handle($request);
    }

    private static function sessionCookieName(): string
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $frontend = \is_array($configuration) ? $configuration['FE'] ?? null : null;
        $configured = \is_array($frontend) ? $frontend['cookieName'] ?? null : null;

        return \is_string($configured) && trim($configured) !== '' ? trim($configured) : 'fe_typo_user';
    }
}
