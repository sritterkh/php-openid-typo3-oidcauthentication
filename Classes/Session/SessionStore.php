<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Session;

use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Reads and writes the {@see AuthenticationState} of the current frontend or backend session.
 */
final class SessionStore
{
    public const KEY = 'oidcauthentication';

    public function read(ServerRequestInterface $request, LoginContext $context): ?AuthenticationState
    {
        if ($this->userUid($request, $context) === 0) {
            return null;
        }
        if ($context === LoginContext::Frontend) {
            return AuthenticationState::fromArray(self::frontendUser($request)?->getKey('ses', self::KEY));
        }

        return AuthenticationState::fromArray(self::backendUser()?->getSessionData(self::KEY));
    }

    public function write(ServerRequestInterface $request, LoginContext $context, AuthenticationState $state): void
    {
        if ($context === LoginContext::Frontend) {
            // Stored with the session by TYPO3's frontend authentication middleware at the end of the request.
            self::frontendUser($request)?->setKey('ses', self::KEY, $state->toArray());

            return;
        }
        self::backendUser()?->setAndSaveSessionData(self::KEY, $state->toArray());
    }

    /**
     * The identifier of the current TYPO3 session, or null without a user session.
     */
    public function sessionIdentifier(ServerRequestInterface $request, LoginContext $context): ?string
    {
        if ($this->userUid($request, $context) === 0) {
            return null;
        }
        $user = $context === LoginContext::Frontend ? self::frontendUser($request) : self::backendUser();

        return $user?->getSession()->getIdentifier();
    }

    /**
     * Ends the current session (local logout).
     */
    public function logoff(ServerRequestInterface $request, LoginContext $context): void
    {
        $user = $context === LoginContext::Frontend ? self::frontendUser($request) : self::backendUser();
        $user?->logoff();
    }

    /**
     * The uid of the user the session belongs to, or 0. In the backend, this includes sessions still waiting for
     * multi-factor authentication.
     */
    public function userUid(ServerRequestInterface $request, LoginContext $context): int
    {
        $user = $context === LoginContext::Frontend ? self::frontendUser($request) : self::backendUser();
        if ($user === null) {
            return 0;
        }
        if ($context === LoginContext::Frontend && !\is_array($user->user)) {
            return 0;
        }

        return $user->getSession()->getUserId() ?? 0;
    }

    private static function frontendUser(ServerRequestInterface $request): ?FrontendUserAuthentication
    {
        $user = $request->getAttribute('frontend.user');

        return $user instanceof FrontendUserAuthentication ? $user : null;
    }

    private static function backendUser(): ?BackendUserAuthentication
    {
        $user = $GLOBALS['BE_USER'] ?? null;

        return $user instanceof BackendUserAuthentication ? $user : null;
    }
}
