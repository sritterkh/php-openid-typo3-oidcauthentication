<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

use Sritterkh\IntegrationKit\Access\AccessCondition;
use Sritterkh\IntegrationKit\Claims\ClaimSet;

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
     * The claim is a reference of {@see ClaimSet}, e.g. "groups" or "access_token:realm_access.roles".
     *
     * @param ClaimSet|array<string, mixed> $claims
     */
    public function matches(ClaimSet|array $claims): bool
    {
        return new AccessCondition($this->claim, $this->value)->matches($claims);
    }
}
