<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

use Sritterkh\IntegrationKit\Access\AccessRules;
use Sritterkh\OAuth\Exception\ConfigurationException;

/**
 * How users of one context (frontend or backend) are admitted, created, linked and updated.
 */
final class ContextProvisioning
{
    public const DEFAULT_CLAIM_MAPPING = ['email' => 'email', 'first_name' => 'given_name', 'last_name' => 'family_name', 'name' => 'name'];

    /**
     * @param list<int>              $groups       groups of new users
     * @param array<string, string>  $claimMapping user field => claim name
     * @param list<GroupMappingRule> $groupMapping
     * @param int                    $storagePid   folder of new frontend users (frontend only)
     */
    public function __construct(
        public readonly LoginContext $context,
        public readonly ProvisioningMode $mode = ProvisioningMode::CreateAndLink,
        public readonly bool $linkByVerifiedEmail = false,
        public readonly int $storagePid = 0,
        public readonly array $groups = [],
        public readonly array $claimMapping = self::DEFAULT_CLAIM_MAPPING,
        public readonly array $groupMapping = [],
        public readonly bool $synchronizeGroups = false,
        public readonly AccessRules $access = new AccessRules(),
    ) {
        foreach (array_keys($claimMapping) as $field) {
            if (\in_array($field, ProvisioningOptions::PROTECTED_FIELDS, true) || preg_match('/^[a-z][a-z0-9_]*$/i', $field) !== 1) {
                throw ConfigurationException::invalid(\sprintf('The user field "%s" cannot be set from claims.', $field));
            }
        }
        foreach ($groupMapping as $rule) {
            if ($rule->context !== $context) {
                throw ConfigurationException::invalid('A group mapping rule belongs to another context.'); // @codeCoverageIgnore
            }
        }
    }

    /**
     * The claims referenced by access conditions, group and field mapping.
     *
     * @return list<string>
     */
    public function claimReferences(): array
    {
        return [...$this->access->references(), ...array_values($this->claimMapping), ...\array_map(static fn(GroupMappingRule $rule): string => $rule->claim, $this->groupMapping)];
    }
}
