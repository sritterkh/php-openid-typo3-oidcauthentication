<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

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
use Sritterkh\OidcAuthentication\LoginProvider\OpenIdConnectLoginProvider;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;
use Sritterkh\OpenIdConnect\Request\EapAcr;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Routing\BackendEntryPointResolver;

/**
 * The backend endpoints "{entry point}/oidcauthentication/{provider}/login" and ".../callback".
 *
 * They are handled before backend routing, which knows no path parameters. A validated login callback continues as
 * login request on TYPO3's public "login" route, so TYPO3's own backend login (rate limiting, MFA, session handling)
 * applies; {@see BackendLoginCompletion} then redirects into the backend. Step-up and account action callbacks
 * continue on the route "oidcauthentication_continue", which requires the existing session.
 */
final class BackendLoginEndpoint implements MiddlewareInterface
{
    public const PATH_PATTERN = '#^/oidcauthentication/(?<provider>[a-z0-9][a-z0-9_-]{0,63})/(?<action>login|callback|backchannel-logout|frontchannel-logout|request-object)$#';

    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly RelyingPartyFactory $relyingParties,
        private readonly BackendEntryPointResolver $entryPoint,
        private readonly UriBuilder $uriBuilder,
        private readonly FlowStarter $flows,
        private readonly LogoutChannels $logoutChannels,
        private readonly RequestObjects $requestObjects,
        private readonly LoggerInterface $logger,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $this->entryPoint->getBackendRoutePath($request);
        if ($path === null || preg_match(self::PATH_PATTERN, $path, $match) !== 1) {
            return $handler->handle($request);
        }

        $provider = $this->providers->find($match['provider']);
        if ($provider === null || !$provider->enabled || !$provider->supports(LoginContext::Backend)) {
            return new HtmlResponse('The login provider is not available.', 404);
        }

        if ($match['action'] === RequestObjects::ACTION) {
            return $this->requestObjects->serve($request);
        }

        $redirectUri = $this->redirectUri($request, $provider);
        if ($match['action'] === 'backchannel-logout') {
            return $this->logoutChannels->backChannel($request, $provider, $redirectUri);
        }
        if ($match['action'] === 'frontchannel-logout') {
            return $this->logoutChannels->frontChannel($request, $provider, $redirectUri);
        }
        if ($match['action'] === 'callback') {
            $store = $this->flows->store($request);

            return $store->applyTo($this->callback($request, $handler, $provider, $store, $redirectUri), FlowStarter::isSecure($request));
        }

        $authenticationRequest = new AuthenticationRequest();
        if ($provider->backendRequiredAcr !== []) {
            $authenticationRequest = $authenticationRequest->withRequiredAcr(...$provider->backendRequiredAcr);
        }

        // Backend URLs carry tokens bound to the session; the target is determined after the login.
        return $this->flows->start($request, $provider, $redirectUri, $authenticationRequest, new PendingTransaction(Purpose::Login, ''), $this->loginUrl(null));
    }

    public function redirectUri(ServerRequestInterface $request, ProviderDefinition $provider): string
    {
        return (string) $this->entryPoint->getUriFromRequest($request, '/oidcauthentication/' . $provider->identifier . '/callback');
    }

    private function callback(ServerRequestInterface $request, RequestHandlerInterface $handler, ProviderDefinition $provider, CookieTransactionStore $store, string $redirectUri): ResponseInterface
    {
        $query = $request->getQueryParams();
        $state = \is_string($query['state'] ?? null) ? $query['state'] : null;
        $actionStatus = \is_string($query['kc_action_status'] ?? null) && \in_array($query['kc_action_status'], AccountAction::STATUSES, true) ? $query['kc_action_status'] : null;

        try {
            $result = $this->relyingParties->create($provider, $redirectUri)->handleCallback($request, $store);
        } catch (OAuthException $exception) {
            $pending = $state !== null ? $store->pendingOf($state) : null;
            if ($pending !== null && $pending->purpose !== Purpose::Login && $pending->returnUrl !== '') {
                $target = $pending->purpose === Purpose::Action && $actionStatus !== null
                    ? $pending->returnUrl . (str_contains($pending->returnUrl, '?') ? '&' : '?') . http_build_query(['oidcauthentication_action' => $pending->action, 'oidcauthentication_action_status' => $actionStatus], '', '&', \PHP_QUERY_RFC3986)
                    : ReturnUrl::withError($pending->returnUrl, $exception->errorCode()->value);

                return new RedirectResponse($target, 303);
            }
            $this->logger->warning('Backend login with provider "{provider}" failed: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage(), 'code' => $exception->errorCode()->value]);

            return new RedirectResponse($this->loginUrl($exception->errorCode()->value), 303);
        }

        // A transaction started for another endpoint (e.g. a frontend login without the backend's authentication
        // requirements) must not complete a backend login.
        if ($result->transaction?->redirectUri !== $redirectUri) {
            $this->logger->warning('Backend login with provider "{provider}" used a transaction of another endpoint.', ['provider' => $provider->identifier]);

            return new RedirectResponse($this->loginUrl(ErrorCode::InvalidResponse->value), 303);
        }
        if ($provider->backendRequiredAcr !== [] && !EapAcr::satisfies($result->idToken->acr(), $provider->backendRequiredAcr)) {
            return new RedirectResponse($this->loginUrl(ErrorCode::AuthenticationRequirementNotMet->value), 303);
        }

        $pending = ($state !== null ? $store->pendingOf($state) : null) ?? new PendingTransaction(Purpose::Login, '');
        if ($pending->purpose !== Purpose::Login) {
            $continueRoute = $this->entryPoint->getUriFromRequest($request, '/oidcauthentication/continue');

            return $handler->handle($request
                ->withUri($request->getUri()->withPath($continueRoute->getPath())->withQuery(''))
                ->withQueryParams([])
                ->withAttribute(ContinuationRequest::ATTRIBUTE, new ContinuationRequest($provider, LoginContext::Backend, $pending, $result, $actionStatus)));
        }

        // Continue on TYPO3's login route as login request, with a fresh session and the validated result.
        $cookies = $request->getCookieParams();
        unset($cookies[self::sessionCookieName()]);
        $loginRoute = $this->entryPoint->getUriFromRequest($request, '/login');

        return $handler->handle($request
            ->withUri($request->getUri()->withPath($loginRoute->getPath())->withQuery(''))
            ->withCookieParams($cookies)
            ->withQueryParams(['login_status' => 'login', 'loginProvider' => OpenIdConnectLoginProvider::IDENTIFIER])
            ->withParsedBody(null)
            ->withAttribute(LoginRequest::ATTRIBUTE, new LoginRequest($provider, LoginContext::Backend, $result, '')));
    }

    /**
     * The login screen showing the OIDC Authentication login provider, with an error code.
     */
    private function loginUrl(?string $error): string
    {
        return (string) $this->uriBuilder->buildUriFromRoute('login', array_filter(['loginProvider' => OpenIdConnectLoginProvider::IDENTIFIER, 'oidcauthentication_error' => $error], static fn(?string $value): bool => $value !== null));
    }

    private static function sessionCookieName(): string
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $backend = \is_array($configuration) ? $configuration['BE'] ?? null : null;
        $configured = \is_array($backend) ? $backend['cookieName'] ?? null : null;

        return \is_string($configured) && trim($configured) !== '' ? trim($configured) : 'be_typo_user';
    }
}
