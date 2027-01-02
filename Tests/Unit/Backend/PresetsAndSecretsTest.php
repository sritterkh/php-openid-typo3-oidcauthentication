<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\Backend;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Sritterkh\OidcAuthentication\Backend\ProviderPreset;
use Sritterkh\OidcAuthentication\Backend\ProviderPresets;
use Sritterkh\OidcAuthentication\Configuration\ProviderType;
use Sritterkh\OidcAuthentication\Hooks\EncryptSecretsOnSave;

#[CoversClass(ProviderPresets::class)]
#[CoversClass(ProviderPreset::class)]
#[CoversClass(EncryptSecretsOnSave::class)]
final class PresetsAndSecretsTest extends TestCase
{
    #[Test]
    public function everyProductHasAPresetWithTheMostCommonFirst(): void
    {
        $presets = new ProviderPresets();

        self::assertEqualsCanonicalizing(array_column(ProviderType::cases(), 'value'), \array_map(static fn(ProviderPreset $preset): string => $preset->type->value, $presets->all()));
        self::assertSame([ProviderType::Keycloak, ProviderType::EntraId], [$presets->all()[0]->type, $presets->all()[1]->type]);
        self::assertSame(ProviderType::BareId, $presets->all()[\count($presets->all()) - 1]->type);
        self::assertSame('oidcauthentication-provider-google', $presets->get('google')?->icon());
        self::assertSame('https://accounts.google.com', $presets->get('google')?->defaults['issuer'] ?? null);
        self::assertSame('preset.entra_id.description', $presets->get('entra_id')?->descriptionKey());
        self::assertNull($presets->get('okta'));
        foreach ($presets->all() as $preset) {
            self::assertSame($preset->type->value, $preset->defaults['provider_type']);
            self::assertStringStartsWith('https://', $preset->documentation);
        }
    }

    #[Test]
    #[TestWith(['client_secret', 'a-secret', true])]
    #[TestWith(['client_secret', '', false])]
    #[TestWith(['client_secret', 'env://OIDC_SECRET', false])]
    #[TestWith(['client_secret', 'file:///run/secrets/oidc', false])]
    #[TestWith(['client_secret', 'typo3-encrypted://abc', false])]
    #[TestWith(['client_key_passphrase', 'pass phrase', true])]
    #[TestWith(['client_key', '-----BEGIN PRIVATE KEY-----', true])]
    #[TestWith(['client_key', '{"kty":"EC"}', true])]
    #[TestWith(['client_key', 'inline:{"kty":"EC"}', true])]
    #[TestWith(['client_key', 'file:///keys/client.pem', false])]
    public function onlySecretValuesAreEncrypted(string $field, string $value, bool $expected): void
    {
        self::assertSame($expected, EncryptSecretsOnSave::needsEncryption($field, $value));
    }
}
