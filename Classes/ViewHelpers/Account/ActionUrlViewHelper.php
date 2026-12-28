<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\ViewHelpers\Account;

use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuthentication\StepUp\StepUp;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * The URL of an account action at the provider of the session (Keycloak, Bare.ID); empty if not supported.
 *
 * ```html
 * <f:variable name="url" value="{oidcauthentication:account.actionUrl(name: 'UPDATE_PASSWORD')}" />
 * <f:if condition="{url}"><a href="{url}">Change password</a></f:if>
 * ```
 *
 * Common actions: UPDATE_PASSWORD, CONFIGURE_TOTP, webauthn-register, webauthn-register-passwordless,
 * UPDATE_PROFILE, UPDATE_EMAIL, delete_account. Afterwards, the return URL receives "oidcauthentication_action" and
 * "oidcauthentication_action_status" (success, cancelled, error).
 */
final class ActionUrlViewHelper extends AbstractViewHelper
{
    public function __construct(private readonly StepUp $stepUp) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('name', 'string', 'The action, e.g. UPDATE_PASSWORD', true);
        $this->registerArgument('returnUrl', 'string', 'Where to go afterwards (same host only); default: the current page');
    }

    public function render(): string
    {
        $context = $this->renderingContext;
        $request = $context !== null && $context->hasAttribute(ServerRequestInterface::class) ? $context->getAttribute(ServerRequestInterface::class) : null;
        $name = $this->arguments['name'] ?? null;
        if ($request === null || !\is_string($name)) {
            return '';
        }
        $returnUrl = \is_string($this->arguments['returnUrl'] ?? null) ? $this->arguments['returnUrl'] : (string) $request->getUri()->withQuery('');

        return $this->stepUp->accountActionUrl($request, $name, $returnUrl) ?? '';
    }
}
