<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Configuration\RecordMapper;

#[CoversClass(RecordMapper::class)]
final class RecordMapperTest extends TestCase
{
    #[Test]
    public function aCompleteRecordIsMapped(): void
    {
        $config = RecordMapper::toConfig([
            'uid' => 3,
            'identifier' => 'company',
            'title' => ' Company ',
            'provider_type' => 'bare_id',
            'account_actions' => '0',
            'hidden' => 0,
            'button_label' => 'Sign in',
            'issuer' => 'https://id.example.com',
            'discovery_mode' => 'auto',
            'client_id' => 'typo3',
            'authentication_method' => 'private_key_jwt',
            'client_secret' => '',
            'client_key' => 'file:///keys/typo3.pem',
            'client_key_passphrase' => 'typo3-encrypted://abc',
            'scopes' => 'profile, email  offline_access',
            'profiles' => 'oauth21',
            'pushed_authorization_requests' => 0,
            'token_signing_algorithms' => 'PS256,ES256',
            'max_clock_skew' => 30,
            'fetch_userinfo' => 1,
            'offline_access_requires_consent' => 0,
            'default_max_age' => 3600,
        ], [
            [
                'uid' => 7, 'parent' => 3, 'context' => 'frontend', 'hidden' => 0,
                'access_rules' => "groups = members\nemail_verified = true\ninvalid line",
                'access_match' => 'all',
                'provisioning_mode' => 'create_and_link',
                'link_by_verified_email' => 1,
                'storage_pid' => 12,
                'fe_groups' => '1,2',
                'be_groups' => '9',
                'group_mapping' => "roles = premium => 2\ngroups = editors => backend:4\nbroken",
                'group_sync' => 1,
                'claim_mapping' => "email = email\nfirst_name=given_name\ninvalid line",
                'required_acr' => 'ignored',
            ],
            [
                'uid' => 8, 'parent' => 3, 'context' => 'backend', 'hidden' => 0,
                'access_rules' => 'groups = Content Editors',
                'access_match' => '',
                'provisioning_mode' => 'link',
                'link_by_verified_email' => 0,
                'be_groups' => '3',
                'group_mapping' => 'groups = admins => backend:5',
                'group_sync' => 0,
                'claim_mapping' => '',
                'required_acr' => 'phr phrh',
            ],
            ['uid' => 9, 'parent' => 3, 'context' => 'backend', 'hidden' => 0, 'provisioning_mode' => 'create'],
            ['uid' => 10, 'parent' => 3, 'context' => 'api', 'hidden' => 0],
        ]);

        self::assertSame([
            'title' => 'Company',
            'type' => 'bare_id',
            'enabled' => true,
            'contexts' => ['frontend', 'backend'],
            'button_label' => 'Sign in',
            'issuer' => 'https://id.example.com',
            'discovery' => 'auto',
            'client' => ['id' => 'typo3', 'authentication' => ['method' => 'private_key_jwt', 'key' => 'file:///keys/typo3.pem', 'key_passphrase' => 'typo3-encrypted://abc']],
            'scopes' => ['profile', 'email', 'offline_access'],
            'profiles' => ['oauth21'],
            'settings' => ['pushed_authorization_requests' => false, 'token_signing_algorithms' => ['PS256', 'ES256'], 'max_clock_skew' => 30],
            'openid_connect' => ['fetch_userinfo' => true, 'offline_access_requires_consent' => false, 'default_max_age' => 3600],
            'provisioning' => [
                'frontend' => [
                    'mode' => 'create_and_link',
                    'link_by_verified_email' => true,
                    'groups' => [1, 2],
                    'access' => ['match' => 'all', 'rules' => [['claim' => 'groups', 'value' => 'members'], ['claim' => 'email_verified', 'value' => 'true']]],
                    'group_mapping' => [['claim' => 'roles', 'value' => 'premium', 'group' => 2]],
                    'group_sync' => 'sync',
                    'storage_pid' => 12,
                    'claim_mapping' => ['email' => 'email', 'first_name' => 'given_name'],
                ],
                'backend' => [
                    'mode' => 'link',
                    'link_by_verified_email' => false,
                    'groups' => [3],
                    'access' => ['match' => 'any', 'rules' => [['claim' => 'groups', 'value' => 'Content Editors']]],
                    'group_mapping' => [['claim' => 'groups', 'value' => 'admins', 'group' => 5]],
                    'group_sync' => 'add',
                ],
            ],
            'backend' => ['required_acr' => ['phr', 'phrh']],
            'account_actions' => false,
        ], $config);

        self::assertSame(ProviderDefinition::SOURCE_RECORD, ProviderDefinition::fromArray('company', ['client' => ['id' => 'typo3']] + $config + ['issuer' => 'x'], ProviderDefinition::SOURCE_RECORD)->source);
    }

    #[Test]
    public function emptyRecordsGetDefaults(): void
    {
        $config = RecordMapper::toConfig(['hidden' => 1]);

        self::assertFalse($config['enabled']);
        self::assertSame('openid', $config['discovery']);
        self::assertSame(['id' => '', 'authentication' => ['method' => 'auto']], $config['client']);
        self::assertSame(['pushed_authorization_requests' => false], $config['settings']);
        self::assertSame([], $config['contexts'], 'without mappings, the provider is offered nowhere');
        self::assertSame([], $config['provisioning']);
        self::assertSame(['required_acr' => []], $config['backend']);

        $hidden = RecordMapper::toConfig([], [['context' => 'frontend', 'hidden' => 1], ['context' => 'backend', 'hidden' => 0]]);
        self::assertSame(['backend'], $hidden['contexts'], 'disabled mappings are ignored');
        self::assertIsArray($hidden['provisioning']);
        self::assertIsArray($hidden['provisioning']['backend'] ?? null);
        self::assertSame('create_and_link', $hidden['provisioning']['backend']['mode'] ?? null);
        self::assertArrayNotHasKey('extensions', $config);
    }

    #[Test]
    public function securityExtensionsAreMapped(): void
    {
        $config = RecordMapper::toConfig([
            'authentication_method' => 'tls_client_auth',
            'request_objects' => 1,
            'dpop' => 'required',
            'tls_client_certificate' => '/keys/client.crt',
            'tls_client_key' => 'file:///keys/client.key',
            'tls_client_key_passphrase' => 'typo3-encrypted://xyz',
        ]);

        self::assertSame([
            'jar' => [],
            'dpop' => ['required' => true],
            'mtls' => ['certificate' => '/keys/client.crt', 'key' => 'file:///keys/client.key', 'passphrase' => 'typo3-encrypted://xyz'],
        ], $config['extensions']);

        $withKey = RecordMapper::toConfig(['request_objects' => 1, 'client_key' => 'file:///keys/typo3.pem', 'client_key_passphrase' => 'env://PASS']);
        self::assertSame(['jar' => ['key' => 'file:///keys/typo3.pem', 'key_passphrase' => 'env://PASS']], $withKey['extensions']);

        self::assertSame(['jar' => ['by_reference' => true]], RecordMapper::toConfig(['request_objects' => 2])['extensions']);

        $optional = RecordMapper::toConfig(['dpop' => 'optional', 'tls_client_certificate' => '/keys/client.crt']);
        self::assertSame(['dpop' => ['required' => false]], $optional['extensions'], 'a certificate hidden in the form has no effect');

        $bound = RecordMapper::toConfig(['authentication_method' => 'private_key_jwt', 'dpop' => 'mtls', 'tls_client_certificate' => '/keys/client.crt', 'tls_client_key' => '/keys/client.key']);
        self::assertSame(['mtls' => ['certificate' => '/keys/client.crt', 'key' => '/keys/client.key']], $bound['extensions'], 'certificate-bound tokens without certificate authentication');
        self::assertArrayNotHasKey('extensions', RecordMapper::toConfig(['dpop' => 'unknown']));
    }

    #[Test]
    #[TestWith(['my-secret', 'plain:my-secret'])]
    #[TestWith(['env://OIDC_SECRET', 'env://OIDC_SECRET'])]
    #[TestWith(['file:///run/secrets/oidc', 'file:///run/secrets/oidc'])]
    #[TestWith(['typo3-encrypted://abc', 'typo3-encrypted://abc'])]
    public function secretsBecomeReferences(string $stored, string $reference): void
    {
        $config = RecordMapper::toConfig(['client_secret' => $stored]);

        self::assertIsArray($config['client']);
        self::assertIsArray($config['client']['authentication']);
        self::assertSame($reference, $config['client']['authentication']['secret'] ?? null);
    }
}
