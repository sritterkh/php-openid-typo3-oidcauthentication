<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\ViewHelpers\StepUp;

use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuthentication\StepUp\StepUp;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Whether the session's authentication meets a requirement, e.g. {oidcauthentication:stepUp.satisfied(acr: 'phr', maxAge: 600)}.
 */
final class SatisfiedViewHelper extends AbstractViewHelper
{
    public function __construct(private readonly StepUp $stepUp) {}

    public function initializeArguments(): void
    {
        $this->registerArgument('acr', 'string', 'Required acr values, separated by spaces (one must be achieved)', false, '');
        $this->registerArgument('maxAge', 'int', 'Maximum age of the authentication in seconds');
    }

    public function render(): bool
    {
        $context = $this->renderingContext;
        $request = $context !== null && $context->hasAttribute(ServerRequestInterface::class) ? $context->getAttribute(ServerRequestInterface::class) : null;
        $requirement = Requirement::fromArguments($this->arguments);

        return $request !== null && $requirement !== null && $this->stepUp->isSatisfied($request, $requirement);
    }
}
