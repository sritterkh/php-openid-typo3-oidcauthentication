<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\LoginProvider\OpenIdConnectLoginProvider;
use Sritterkh\OidcAuthentication\Session\AuthenticationState;
use Sritterkh\OidcAuthentication\Session\SessionRegistry;
use Sritterkh\OidcAuthentication\Session\SessionStore;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\RedirectResponse;

/**
 * Runs after TYPO3's backend authentication. For login callbacks, it redirects into the backend if a session for
 * exactly the resolved user was created (TYPO3 continues with multi-factor authentication if the user has it
 * configured), or back to the login screen with an error code. Step-up and account action responses are applied
 * to the session.
 */
final class BackendLoginCompletion implements MiddlewareInterface
{
    public function __construct(
        private readonly UriBuilder $uriBuilder,
        private readonly SessionStore $sessions,
        private readonly SessionRegistry $registry,
        private readonly ContinuationHandler $continuations,
        private readonly LoggerInterface $logger,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $continuation = $request->getAttribute(ContinuationRequest::ATTRIBUTE);
        if ($continuation instanceof ContinuationRequest) {
            $response = $this->continuations->handle($request, $continuation);

            return $continuation->pending->returnUrl !== '' ? $response : new RedirectResponse((string) $this->uriBuilder->buildUriFromRoute('main'), 303);
        }

        $login = $request->getAttribute(LoginRequest::ATTRIBUTE);
        if (!$login instanceof LoginRequest) {
            return $handler->handle($request);
        }

        $uid = $this->sessions->userUid($request, LoginContext::Backend);
        if ($uid === 0 || $uid !== $login->userUid()) {
            $reason = $login->failure() ?? 'login_failed';
            $this->logger->notice('Backend login with provider "{provider}" failed: {reason}', ['provider' => $login->provider->identifier, 'reason' => $reason]);

            return new RedirectResponse((string) $this->uriBuilder->buildUriFromRoute('login', ['loginProvider' => OpenIdConnectLoginProvider::IDENTIFIER, 'oidcauthentication_error' => $reason]), 303);
        }

        // Kept with the session for step-ups, account actions and logout support.
        $state = AuthenticationState::fromResult($login->provider, $login->result);
        $this->sessions->write($request, LoginContext::Backend, $state);
        $identifier = $this->sessions->sessionIdentifier($request, LoginContext::Backend);
        if ($identifier !== null) {
            $this->registry->register(LoginContext::Backend, $identifier, $state, $uid);
        }

        return new RedirectResponse((string) $this->uriBuilder->buildUriFromRoute('main'), 303)->withHeader('Cache-Control', 'no-store');
    }
}
