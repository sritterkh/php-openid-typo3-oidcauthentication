<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Authentication;

use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Http\LoginRequest;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Authentication\Event\BeforeRequestTokenProcessedEvent;
use TYPO3\CMS\Core\Security\RequestToken;

/**
 * TYPO3 accepts active logins only with a request token, which protects login forms against CSRF. For OpenID
 * Connect logins, the state, PKCE and nonce checks of the validated callback provide this protection, so a token is
 * supplied exactly for such requests.
 */
#[AsEventListener('oidcauthentication/provide-login-request-token')]
final class ProvideLoginRequestToken
{
    public function __invoke(BeforeRequestTokenProcessedEvent $event): void
    {
        $login = $event->getRequest()->getAttribute(LoginRequest::ATTRIBUTE);
        if (!$login instanceof LoginRequest) {
            return;
        }

        $loginType = $login->context === LoginContext::Frontend ? 'fe' : 'be';
        if (strtolower($event->getUser()->loginType) === $loginType) {
            $event->setRequestToken(RequestToken::create('core/user-auth/' . $loginType));
        }
    }
}
