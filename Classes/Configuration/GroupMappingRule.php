<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

/**
 * Grants a group if a claim contains a value, e.g. "groups" contains "editors" → backend group 4.
 */
final class GroupMappingRule
{
    public function __construct(
        public readonly string $claim,
        public readonly string $value,
        public readonly LoginContext $context,
        public readonly int $group,
    ) {}

    /**
     * @param array<string, mixed> $claims
     */
    public function matches(array $claims): bool
    {
        $values = $claims[$this->claim] ?? null;

        return \is_array($values) ? \in_array($this->value, $values, true) : $values === $this->value;
    }
}
