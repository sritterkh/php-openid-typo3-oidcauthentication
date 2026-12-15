<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

use Sritterkh\OAuth\Exception\ConfigurationException;

/**
 * Rules for creating, linking and updating TYPO3 users from OpenID Connect claims.
 */
final class ProvisioningOptions
{
    /**
     * Fields that are never set from claims, whatever the configuration says: they control privileges, credentials,
     * access restrictions or record integrity.
     */
    public const PROTECTED_FIELDS = [
        'uid', 'pid', 'admin', 'password', 'disable', 'deleted', 'starttime', 'endtime', 'usergroup', 'tstamp', 'crdate',
        'lockToDomain', 'db_mountpoints', 'file_mountpoints', 'file_permissions', 'workspace_perms', 'options', 'TSconfig',
        'userMods', 'allowed_languages', 'mfa', 'lastlogin', 'uc', 'felogin_forgotHash', 'is_online', 'workspace_id',
        'category_perms', 'tables_select', 'tables_modify', 'non_exclude_fields', 'explicit_allowdeny',
    ];

    /**
     * @param array<string, string>  $claimMapping   user field => claim name
     * @param list<int>              $frontendGroups groups of new frontend users
     * @param list<int>              $backendGroups  groups of new backend users
     * @param list<GroupMappingRule> $groupMapping
     */
    public function __construct(
        public readonly ProvisioningMode $mode = ProvisioningMode::CreateAndLink,
        public readonly bool $linkByVerifiedEmail = false,
        public readonly int $frontendStoragePid = 0,
        public readonly array $frontendGroups = [],
        public readonly array $backendGroups = [],
        public readonly array $claimMapping = ['email' => 'email', 'first_name' => 'given_name', 'last_name' => 'family_name', 'name' => 'name'],
        public readonly array $groupMapping = [],
        public readonly bool $synchronizeGroups = false,
        public readonly string $usernameClaim = 'preferred_username',
    ) {
        foreach (array_keys($claimMapping) as $field) {
            if (\in_array($field, self::PROTECTED_FIELDS, true) || preg_match('/^[a-z][a-z0-9_]*$/i', $field) !== 1) {
                throw ConfigurationException::invalid(\sprintf('The user field "%s" cannot be set from claims.', $field));
            }
        }
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws ConfigurationException
     */
    public static function fromArray(array $config): self
    {
        $mode = ProvisioningMode::tryFrom(\is_string($config['mode'] ?? null) ? $config['mode'] : ProvisioningMode::CreateAndLink->value)
            ?? throw ConfigurationException::invalid('"provisioning.mode" must be one of: link, create, create_and_link.');

        $frontend = self::map($config, 'frontend');
        $backend = self::map($config, 'backend');

        $claimMapping = $config['claim_mapping'] ?? null;
        if ($claimMapping !== null && (!\is_array($claimMapping) || array_filter($claimMapping, is_string(...)) !== $claimMapping)) {
            throw ConfigurationException::invalid('"provisioning.claim_mapping" must map user fields to claim names.');
        }

        $rules = [];
        foreach (\is_array($config['group_mapping'] ?? null) ? $config['group_mapping'] : [] as $rule) {
            if (!\is_array($rule) || !\is_string($rule['claim'] ?? null) || !\is_string($rule['value'] ?? null)) {
                throw ConfigurationException::invalid('Every "provisioning.group_mapping" rule needs "claim" and "value".');
            }
            foreach ([LoginContext::Frontend, LoginContext::Backend] as $context) {
                $group = $rule[$context->value . '_group'] ?? null;
                if ($group !== null) {
                    $rules[] = new GroupMappingRule($rule['claim'], $rule['value'], $context, self::positiveInt($group, 'provisioning.group_mapping'));
                }
            }
        }

        /** @var array<string, string>|null $claimMapping */
        return new self(
            $mode,
            ($config['link_by_verified_email'] ?? false) === true,
            self::positiveInt($frontend['storage_pid'] ?? 0, 'provisioning.frontend.storage_pid', allowZero: true),
            self::intList($frontend['groups'] ?? [], 'provisioning.frontend.groups'),
            self::intList($backend['groups'] ?? [], 'provisioning.backend.groups'),
            $claimMapping ?? new self()->claimMapping,
            $rules,
            ($config['group_sync'] ?? 'add') === 'sync',
            \is_string($config['username_claim'] ?? null) ? $config['username_claim'] : 'preferred_username',
        );
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private static function map(array $config, string $key): array
    {
        $value = $config[$key] ?? [];
        if (!\is_array($value)) {
            throw ConfigurationException::invalid(\sprintf('"provisioning.%s" must be an object.', $key));
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    private static function positiveInt(mixed $value, string $key, bool $allowZero = false): int
    {
        if (\is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }
        if (!\is_int($value) || $value < ($allowZero ? 0 : 1)) {
            throw ConfigurationException::invalid(\sprintf('"%s" must be a %s integer.', $key, $allowZero ? 'non-negative' : 'positive'));
        }

        return $value;
    }

    /**
     * @return list<int>
     */
    private static function intList(mixed $values, string $key): array
    {
        if (!\is_array($values)) {
            throw ConfigurationException::invalid(\sprintf('"%s" must be a list of group IDs.', $key));
        }

        return array_values(array_map(static fn(mixed $value): int => self::positiveInt($value, $key), $values));
    }
}
