<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

/**
 * Converts a row of tx_oidcauthentication_provider into the provider array schema shared with YAML configuration.
 */
final class RecordMapper
{
    private function __construct() {}

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function toConfig(array $row): array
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
        if ($string('tls_client_certificate') !== '' || $string('tls_client_key') !== '') {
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
            'contexts' => $list('contexts'),
            'button_label' => $string('button_label'),
            'issuer' => $string('issuer'),
            'discovery' => $string('discovery_mode') !== '' ? $string('discovery_mode') : 'openid',
            'client' => ['id' => $string('client_id'), 'authentication' => $authentication],
            'scopes' => $list('scopes'),
            'profiles' => $list('profiles'),
            'settings' => $settings,
            'openid_connect' => $openIdConnect,
            'provisioning' => [
                'mode' => $string('provisioning_mode') !== '' ? $string('provisioning_mode') : 'create_and_link',
                'link_by_verified_email' => $int('link_by_verified_email') === 1,
                'frontend' => ['storage_pid' => $int('fe_storage_pid'), 'groups' => array_map('intval', $list('fe_groups'))],
                'backend' => ['groups' => array_map('intval', $list('be_groups'))],
                'claim_mapping' => self::claimMapping($string('claim_mapping')),
                'group_mapping' => self::groupMapping($string('group_mapping')),
                'group_sync' => $int('group_sync') === 1 ? 'sync' : 'add',
            ],
            'backend' => ['required_acr' => $list('be_required_acr')],
        ];
        if ($extensions !== []) {
            $config['extensions'] = $extensions;
        }
        if (\in_array($string('account_actions'), ['0', '1'], true)) {
            $config['account_actions'] = $string('account_actions') === '1';
        }

        return $config;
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
     * Lines of the form "claim = value => frontend:3, backend:4", e.g. "groups = editors => backend:4".
     *
     * @return list<array{claim: string, value: string, frontend_group?: int, backend_group?: int}>
     */
    private static function groupMapping(string $text): array
    {
        $rules = [];
        foreach (self::split('/\R/', $text) as $line) {
            if (preg_match('/^\s*([A-Za-z0-9_.:\/-]+)\s*=\s*(.+?)\s*=>\s*(.+)$/', $line, $match) !== 1) {
                continue;
            }
            $rule = ['claim' => $match[1], 'value' => $match[2]];
            foreach (self::split('/\s*,\s*/', trim($match[3])) as $target) {
                if (preg_match('/^(frontend|backend):(\d+)$/', $target, $group) === 1) {
                    $rule[$group[1] . '_group'] = (int) $group[2];
                }
            }
            $rules[] = $rule;
        }

        return $rules;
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
