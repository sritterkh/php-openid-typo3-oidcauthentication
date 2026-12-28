<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\ViewHelpers\StepUp;

use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuthentication\StepUp\StepUp;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * The URL requesting a stronger or fresh authentication; empty if the session was not created through OpenID Connect.
 *
 * ```html
 * <f:if condition="!{oidcauthentication:stepUp.satisfied(acr: 'phr')}">
 *     <a href="{oidcauthentication:stepUp.url(acr: 'phr')}">Confirm with your security key</a>
 * </f:if>
 * ```
 */
final class UrlViewHelper extends AbstractViewHelper
{
    public function __construct(private readonly StepUp $stepUp) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('acr', 'string', 'Required acr values, separated by spaces (one must be achieved), e.g. "phr"', false, '');
        $this->registerArgument('maxAge', 'int', 'Maximum age of the authentication in seconds');
        $this->registerArgument('returnUrl', 'string', 'Where to go afterwards (same host only); default: the current page');
    }

    public function render(): string
    {
        $context = $this->renderingContext;
        $request = $context !== null && $context->hasAttribute(ServerRequestInterface::class) ? $context->getAttribute(ServerRequestInterface::class) : null;
        $requirement = Requirement::fromArguments($this->arguments);
        if ($request === null || $requirement === null) {
            return '';
        }
        $returnUrl = \is_string($this->arguments['returnUrl'] ?? null) ? $this->arguments['returnUrl'] : (string) $request->getUri();

        return $this->stepUp->url($request, $requirement, $returnUrl) ?? '';
    }
}
