<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

/**
 * Converts a row of tx_oidcauthentication_provider and its user mappings (tx_oidcauthentication_mapping) into the
 * provider array schema shared with YAML configuration. The provider is offered in the contexts it has a mapping for.
 */
final class RecordMapper
{
    private function __construct() {}

    /**
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $mappings rows of tx_oidcauthentication_mapping of the provider (not deleted)
     *
     * @return array<string, mixed>
     */
    public static function toConfig(array $row, array $mappings = []): array
    {
        $string = static fn(string $field): string => trim(\is_scalar($row[$field] ?? null) ? (string) $row[$field] : '');
        $int = static fn(string $field): int => (int) $string($field);
        $list = static fn(string $field): array => array_values(array_filter(array_map('trim', self::split('/[\s,]+/', $string($field))), static fn(string $value): bool => $value !== ''));

        $authentication = ['method' => $string('authentication_method') !== '' ? $string('authentication_method') : 'auto'];
        if ($string('client_secret') !== '') {
            $authentication['secret'] = self::secretReference($string('client_secret'));
        }
        if ($string('client_key') !== '') {
            $key = $string('client_key');
            // Pasted key material (normally encrypted on save) becomes an inline reference.
            $authentication['key'] = str_starts_with($key, '-----BEGIN') || str_starts_with($key, '{') ? 'inline:' . $key : $key;
            if ($string('client_key_passphrase') !== '') {
                $authentication['key_passphrase'] = self::secretReference($string('client_key_passphrase'));
            }
        }

        $settings = ['pushed_authorization_requests' => $int('pushed_authorization_requests') === 1];
        if ($list('token_signing_algorithms') !== []) {
            $settings['token_signing_algorithms'] = $list('token_signing_algorithms');
        }
        if ($int('max_clock_skew') > 0) {
            $settings['max_clock_skew'] = $int('max_clock_skew');
        }

        // Sender-constrained tokens and signed requests (RFC 9449, RFC 8705, RFC 9101).
        $extensions = [];
        if (\in_array($int('request_objects'), [1, 2], true)) {
            // Signed with the client key; needed explicitly when the certificate authenticates the client.
            $extensions['jar'] = isset($authentication['key'])
                ? array_filter(['key' => $authentication['key'], 'key_passphrase' => $authentication['key_passphrase'] ?? null], static fn(?string $value): bool => $value !== null)
                : [];
            if ($int('request_objects') === 2) {
                $extensions['jar']['by_reference'] = true;
            }
        }
        if (\in_array($string('dpop'), ['required', 'optional'], true)) {
            $extensions['dpop'] = ['required' => $string('dpop') === 'required'];
        }
        // Only where the form shows the certificate fields: as client authentication or for certificate-bound tokens.
        $usesCertificate = \in_array($authentication['method'], ['tls_client_auth', 'self_signed_tls_client_auth'], true) || $string('dpop') === 'mtls';
        if ($usesCertificate && ($string('tls_client_certificate') !== '' || $string('tls_client_key') !== '')) {
            $extensions['mtls'] = array_filter([
                'certificate' => $string('tls_client_certificate'),
                'key' => $string('tls_client_key'),
                'passphrase' => $string('tls_client_key_passphrase') !== '' ? self::secretReference($string('tls_client_key_passphrase')) : null,
            ], static fn(?string $value): bool => $value !== null);
        }

        $openIdConnect = [
            'fetch_userinfo' => $int('fetch_userinfo') === 1,
            'offline_access_requires_consent' => $int('offline_access_requires_consent') === 1,
        ];
        if ($int('default_max_age') > 0) {
            $openIdConnect['default_max_age'] = $int('default_max_age');
        }

        $config = [
            'title' => $string('title'),
            'type' => $string('provider_type') !== '' ? $string('provider_type') : 'generic',
            'enabled' => $int('hidden') === 0,
            'contexts' => [],
            'button_label' => $string('button_label'),
            'issuer' => $string('issuer'),
            'discovery' => $string('discovery_mode') !== '' ? $string('discovery_mode') : 'openid',
            'client' => ['id' => $string('client_id'), 'authentication' => $authentication],
            'scopes' => $list('scopes'),
            'profiles' => $list('profiles'),
            'settings' => $settings,
            'openid_connect' => $openIdConnect,
            'provisioning' => [],
            'backend' => ['required_acr' => []],
        ];
        foreach ($mappings as $mapping) {
            $context = \is_string($mapping['context'] ?? null) ? LoginContext::tryFrom($mapping['context']) : null;
            if ($context === null || is_numeric($mapping['hidden'] ?? null) && (int) $mapping['hidden'] === 1 || \in_array($context->value, $config['contexts'], true)) {
                continue;
            }
            $config['contexts'][] = $context->value;
            $config['provisioning'][$context->value] = self::mapping($mapping, $context);
            if ($context === LoginContext::Backend) {
                $config['backend']['required_acr'] = self::words(\is_string($mapping['required_acr'] ?? null) ? $mapping['required_acr'] : '');
            }
        }
        if ($extensions !== []) {
            $config['extensions'] = $extensions;
        }
        if (\in_array($string('account_actions'), ['0', '1'], true)) {
            $config['account_actions'] = $string('account_actions') === '1';
        }

        return $config;
    }

    /**
     * The provisioning of one context from a mapping record.
     *
     * @param array<string, mixed> $mapping
     *
     * @return array<string, mixed>
     */
    private static function mapping(array $mapping, LoginContext $context): array
    {
        $string = static fn(string $field): string => trim(\is_scalar($mapping[$field] ?? null) ? (string) $mapping[$field] : '');
        $groups = array_map('intval', self::words($string($context === LoginContext::Frontend ? 'fe_groups' : 'be_groups')));

        $block = [
            'mode' => $string('provisioning_mode') !== '' ? $string('provisioning_mode') : 'create_and_link',
            'link_by_verified_email' => (int) $string('link_by_verified_email') === 1,
            'groups' => array_values(array_filter($groups, static fn(int $group): bool => $group > 0)),
            'access' => ['match' => $string('access_match') === 'all' ? 'all' : 'any', 'rules' => self::accessRules($string('access_rules'))],
            'group_mapping' => self::contextGroupMapping($string('group_mapping'), $context),
            'group_sync' => (int) $string('group_sync') === 1 ? 'sync' : 'add',
        ];
        if ($context === LoginContext::Frontend) {
            $block['storage_pid'] = (int) $string('storage_pid');
        }
        $claimMapping = self::claimMapping($string('claim_mapping'));
        if ($claimMapping !== null) {
            $block['claim_mapping'] = $claimMapping;
        }

        return $block;
    }

    /**
     * Lines of the form "claim = value", e.g. "groups = editors"; "claim = *" requires the claim to be present.
     *
     * @return list<array{claim: string, value: string}>
     */
    private static function accessRules(string $text): array
    {
        $rules = [];
        foreach (self::split('/\R/', $text) as $line) {
            if (preg_match('/^\s*([A-Za-z0-9_.:\/-]+)\s*=\s*(.+?)\s*$/', $line, $match) === 1) {
                $rules[] = ['claim' => $match[1], 'value' => $match[2]];
            }
        }

        return $rules;
    }

    /**
     * Lines of the form "claim = value => group", e.g. "groups = editors => 4" (also "=> backend:4").
     *
     * @return list<array{claim: string, value: string, group: int}>
     */
    private static function contextGroupMapping(string $text, LoginContext $context): array
    {
        $rules = [];
        foreach (self::split('/\R/', $text) as $line) {
            if (preg_match('/^\s*([A-Za-z0-9_.:\/-]+)\s*=\s*(.+?)\s*=>\s*(?:(frontend|backend):)?(\d+)\s*$/', $line, $match) === 1
                && ($match[3] === '' || $match[3] === $context->value)) {
                $rules[] = ['claim' => $match[1], 'value' => $match[2], 'group' => (int) $match[4]];
            }
        }

        return $rules;
    }

    /**
     * @return list<string>
     */
    private static function words(string $value): array
    {
        return array_values(array_filter(array_map('trim', self::split('/[\s,]+/', $value)), static fn(string $word): bool => $word !== ''));
    }

    /**
     * Encrypted secrets are stored as "typo3-encrypted://…"; references ("env://", "file://") are used as they are.
     */
    private static function secretReference(string $value): string
    {
        return preg_match('/^(typo3-encrypted|env|file):\/\//', $value) === 1 ? $value : 'plain:' . $value;
    }

    /**
     * Lines of the form "field = claim", e.g. "first_name = given_name". An empty text means the defaults.
     *
     * @return array<string, string>|null
     */
    private static function claimMapping(string $text): ?array
    {
        $mapping = [];
        foreach (self::split('/\R/', $text) as $line) {
            if (preg_match('/^\s*([A-Za-z0-9_]+)\s*=\s*([A-Za-z0-9_.:\/-]+)\s*$/', $line, $match) === 1) {
                $mapping[$match[1]] = $match[2];
            }
        }

        return $mapping === [] ? null : $mapping;
    }


    /**
     * @return list<string>
     */
    private static function split(string $pattern, string $value): array
    {
        $parts = preg_split($pattern, $value);

        return $parts === false ? [] : $parts;
    }
}
