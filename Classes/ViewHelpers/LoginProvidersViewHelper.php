<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\ViewHelpers;

use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuthentication\Frontend\LoginButtons;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Provides the login providers of the current site, for custom login buttons.
 *
 * ```html
 * <html xmlns:oidcauthentication="http://typo3.org/ns/OIDC Authentication/Typo3/ViewHelpers" data-namespace-typo3-fluid="true">
 * <oidcauthentication:loginProviders as="providers" returnUrl="/account">
 *     <f:for each="{providers}" as="provider">
 *         <a href="{provider.url}" class="btn btn-provider-{provider.type}">{provider.label}</a>
 *     </f:for>
 * </oidcauthentication:loginProviders>
 * ```
 *
 * Each provider has: identifier, label, title, type (generic, bare_id, keycloak, entra_id, adfs, google), url and
 * registerUrl (asks the provider for sign-up).
 */
final class LoginProvidersViewHelper extends AbstractViewHelper
{
    protected $escapeOutput = false;

    public function __construct(private readonly LoginButtons $buttons) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('as', 'string', 'Name of the variable with the providers', false, 'providers');
        $this->registerArgument('returnUrl', 'string', 'Where to go after login (same host only); default: the current page');
    }

    public function render(): mixed
    {
        $context = $this->renderingContext;
        $request = $context !== null && $context->hasAttribute(ServerRequestInterface::class) ? $context->getAttribute(ServerRequestInterface::class) : null;
        $returnUrl = $this->arguments['returnUrl'] ?? null;
        $as = \is_string($this->arguments['as'] ?? null) ? $this->arguments['as'] : 'providers';
        $providers = $request !== null ? $this->buttons->forRequest($request, \is_string($returnUrl) ? $returnUrl : null) : [];

        if ($context === null) {
            return $this->renderChildren();
        }
        $variables = $context->getVariableProvider();
        $variables->add($as, $providers);
        $content = $this->renderChildren();
        $variables->remove($as);

        return $content;
    }
}
