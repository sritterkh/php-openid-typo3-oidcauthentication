<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

/**
 * A condition on one claim: it has a value (a string, a number, true/false or a list containing it), or — with the
 * value "*" — it is present and not empty.
 */
final class AccessCondition
{
    public const ANY_VALUE = '*';

    public function __construct(
        public readonly string $claim,
        public readonly string $value,
    ) {}

    /**
     * @param array<string, mixed> $claims
     */
    public function matches(array $claims): bool
    {
        $claim = $claims[$this->claim] ?? null;
        if ($this->value === self::ANY_VALUE) {
            return $claim !== null && $claim !== '' && $claim !== [] && $claim !== false;
        }
        foreach (\is_array($claim) ? $claim : [$claim] as $value) {
            if (self::normalize($value) === $this->value) {
                return true;
            }
        }

        return false;
    }

    private static function normalize(mixed $value): ?string
    {
        return match (true) {
            \is_string($value) => $value,
            \is_bool($value) => $value ? 'true' : 'false',
            \is_int($value), \is_float($value) => (string) $value,
            default => null,
        };
    }
}
