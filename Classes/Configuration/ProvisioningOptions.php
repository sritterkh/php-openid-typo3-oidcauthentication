<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

use Sritterkh\IntegrationKit\Access\AccessRules;
use Sritterkh\OAuth\Exception\ConfigurationException;

/**
 * Rules for admitting, creating, linking and updating TYPO3 users from OpenID Connect claims, separately for frontend
 * and backend users ({@see ContextProvisioning}).
 *
 * Array schema ("provisioning" of a provider):
 *
 * ```yaml
 * mode: create_and_link            # defaults for both contexts: mode, link_by_verified_email,
 * claim_mapping: { email: email }  # claim_mapping and group_sync
 * frontend:
 *   storage_pid: 12
 *   groups: [1]
 *   access: { match: any, rules: [{ claim: groups, value: members }] }
 *   group_mapping: [{ claim: groups, value: premium, group: 3 }]
 * backend:
 *   mode: link
 *   groups: [2]
 *   access: [{ claim: groups, value: editors }]
 * ```
 *
 * The shared list "group_mapping" with "frontend_group" and "backend_group" per rule is supported as well.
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

    public function __construct(
        public readonly ContextProvisioning $frontend = new ContextProvisioning(LoginContext::Frontend),
        public readonly ContextProvisioning $backend = new ContextProvisioning(LoginContext::Backend),
        public readonly string $usernameClaim = 'preferred_username',
    ) {}

    public function for(LoginContext $context): ContextProvisioning
    {
        return $context === LoginContext::Frontend ? $this->frontend : $this->backend;
    }

    /**
     * The claims referenced by both contexts and the username.
     *
     * @return list<string>
     */
    public function claimReferences(): array
    {
        return [...$this->frontend->claimReferences(), ...$this->backend->claimReferences(), $this->usernameClaim];
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws ConfigurationException
     */
    public static function fromArray(array $config): self
    {
        $sharedRules = self::sharedGroupMapping($config['group_mapping'] ?? []);

        return new self(
            self::context(LoginContext::Frontend, $config, $sharedRules),
            self::context(LoginContext::Backend, $config, $sharedRules),
            \is_string($config['username_claim'] ?? null) && $config['username_claim'] !== '' ? $config['username_claim'] : 'preferred_username',
        );
    }

    /**
     * @param array<string, mixed>   $config
     * @param list<GroupMappingRule> $sharedRules
     */
    private static function context(LoginContext $context, array $config, array $sharedRules): ContextProvisioning
    {
        $key = 'provisioning.' . $context->value;
        $block = $config[$context->value] ?? [];
        if (!\is_array($block)) {
            throw ConfigurationException::invalid(\sprintf('"%s" must be an object.', $key));
        }

        $modeValue = $block['mode'] ?? $config['mode'] ?? ProvisioningMode::CreateAndLink->value;
        $mode = ProvisioningMode::tryFrom(\is_string($modeValue) ? $modeValue : '')
            ?? throw ConfigurationException::invalid(\sprintf('"%s.mode" must be one of: link, create, create_and_link.', $key));

        $claimMapping = $block['claim_mapping'] ?? $config['claim_mapping'] ?? null;
        if ($claimMapping !== null && (!\is_array($claimMapping) || array_filter($claimMapping, \is_string(...)) !== $claimMapping)) {
            throw ConfigurationException::invalid(\sprintf('"%s.claim_mapping" must map user fields to claim names.', $key));
        }

        $rules = [];
        if (isset($block['group_mapping'])) {
            if (!\is_array($block['group_mapping'])) {
                throw ConfigurationException::invalid(\sprintf('"%s.group_mapping" must be a list of rules.', $key));
            }
            foreach ($block['group_mapping'] as $rule) {
                if (!\is_array($rule) || !\is_string($rule['claim'] ?? null) || !\is_string($rule['value'] ?? null)) {
                    throw ConfigurationException::invalid(\sprintf('Every rule of "%s.group_mapping" needs "claim", "value" and "group".', $key));
                }
                $rules[] = new GroupMappingRule($rule['claim'], $rule['value'], $context, self::positiveInt($rule['group'] ?? null, $key . '.group_mapping'));
            }
        } else {
            $rules = array_values(array_filter($sharedRules, static fn(GroupMappingRule $rule): bool => $rule->context === $context));
        }

        $sync = $block['group_sync'] ?? $config['group_sync'] ?? 'add';
        $link = $block['link_by_verified_email'] ?? $config['link_by_verified_email'] ?? false;

        /** @var array<string, string>|null $claimMapping */
        return new ContextProvisioning(
            $context,
            $mode,
            $link === true,
            $context === LoginContext::Frontend ? self::positiveInt($block['storage_pid'] ?? 0, $key . '.storage_pid', allowZero: true) : 0,
            self::intList($block['groups'] ?? [], $key . '.groups'),
            $claimMapping ?? ContextProvisioning::DEFAULT_CLAIM_MAPPING,
            $rules,
            $sync === 'sync',
            AccessRules::fromArray($block['access'] ?? null, $key . '.access'),
        );
    }

    /**
     * The shared list with "frontend_group" and/or "backend_group" per rule.
     *
     * @return list<GroupMappingRule>
     */
    private static function sharedGroupMapping(mixed $mapping): array
    {
        if (!\is_array($mapping)) {
            throw ConfigurationException::invalid('"provisioning.group_mapping" must be a list of rules.');
        }
        $rules = [];
        foreach ($mapping as $rule) {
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

        return $rules;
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

        return array_values(\array_map(static fn(mixed $value): int => self::positiveInt($value, $key), $values));
    }
}
