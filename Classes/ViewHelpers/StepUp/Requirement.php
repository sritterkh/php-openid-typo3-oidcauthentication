<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\ViewHelpers\StepUp;

use InvalidArgumentException;
use Sritterkh\OidcAuthentication\StepUp\StepUpRequirement;

/**
 * @internal builds requirements from view helper arguments
 */
final class Requirement
{
    private function __construct() {}

    /**
     * @param array<array-key, mixed> $arguments
     */
    public static function fromArguments(array $arguments): ?StepUpRequirement
    {
        $acr = \is_string($arguments['acr'] ?? null) ? array_values(array_filter(explode(' ', $arguments['acr']), static fn(string $value): bool => $value !== '')) : [];
        $maxAge = $arguments['maxAge'] ?? null;

        try {
            return new StepUpRequirement($acr, \is_int($maxAge) ? $maxAge : null);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
