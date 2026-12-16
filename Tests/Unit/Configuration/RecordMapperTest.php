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
            'contexts' => 'frontend,backend',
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
            'provisioning_mode' => 'link',
            'link_by_verified_email' => 1,
            'fe_storage_pid' => 12,
            'fe_groups' => '1,2',
            'be_groups' => '3',
            'claim_mapping' => "email = email\nfirst_name=given_name\ninvalid line",
            'group_mapping' => "groups = editors => backend:4, frontend:5\nroles = member => frontend:2\nbroken",
            'group_sync' => 1,
            'be_required_acr' => 'phr phrh',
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
                'mode' => 'link',
                'link_by_verified_email' => true,
                'frontend' => ['storage_pid' => 12, 'groups' => [1, 2]],
                'backend' => ['groups' => [3]],
                'claim_mapping' => ['email' => 'email', 'first_name' => 'given_name'],
                'group_mapping' => [
                    ['claim' => 'groups', 'value' => 'editors', 'backend_group' => 4, 'frontend_group' => 5],
                    ['claim' => 'roles', 'value' => 'member', 'frontend_group' => 2],
                ],
                'group_sync' => 'sync',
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
        self::assertIsArray($config['provisioning']);
        self::assertSame('create_and_link', $config['provisioning']['mode']);
        self::assertNull($config['provisioning']['claim_mapping']);
        self::assertSame('add', $config['provisioning']['group_sync']);
        self::assertArrayNotHasKey('extensions', $config);
    }

    #[Test]
    public function securityExtensionsAreMapped(): void
    {
        $config = RecordMapper::toConfig([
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
        self::assertSame(['dpop' => ['required' => false], 'mtls' => ['certificate' => '/keys/client.crt', 'key' => '']], $optional['extensions']);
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
