<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Backend;

use Sritterkh\OidcAuthentication\Configuration\ProviderType;

/**
 * The presets offered when adding a provider, the most common products first. Every preset uses secure defaults; the
 * best protocol options are negotiated from the provider's metadata at runtime.
 */
final class ProviderPresets
{
    /**
     * @return list<ProviderPreset>
     */
    public function all(): array
    {
        return [
            new ProviderPreset(
                ProviderType::Keycloak,
                'Keycloak',
                ['provider_type' => 'keycloak', 'identifier' => 'keycloak', 'title' => 'Keycloak', 'button_label' => 'Sign in', 'scopes' => 'profile email'],
                'https://<host>/realms/<realm>',
                'https://www.keycloak.org/docs/latest/server_admin/#_oidc_clients',
            ),
            new ProviderPreset(
                ProviderType::EntraId,
                'Microsoft Entra ID',
                ['provider_type' => 'entra_id', 'identifier' => 'entra', 'title' => 'Microsoft Entra ID', 'button_label' => 'Sign in with Microsoft', 'scopes' => 'profile email', 'claim_mapping' => "email = email\nfirst_name = given_name\nlast_name = family_name\nname = name"],
                'https://login.microsoftonline.com/<tenant-id>/v2.0',
                'https://learn.microsoft.com/entra/identity-platform/v2-protocols-oidc',
            ),
            new ProviderPreset(
                ProviderType::Google,
                'Google',
                ['provider_type' => 'google', 'identifier' => 'google', 'title' => 'Google', 'button_label' => 'Sign in with Google', 'issuer' => 'https://accounts.google.com', 'scopes' => 'profile email'],
                'https://accounts.google.com',
                'https://developers.google.com/identity/openid-connect/openid-connect',
            ),
            new ProviderPreset(
                ProviderType::Adfs,
                'Active Directory Federation Services',
                ['provider_type' => 'adfs', 'identifier' => 'adfs', 'title' => 'AD FS', 'button_label' => 'Sign in with your company account', 'scopes' => 'profile email'],
                'https://<adfs-host>/adfs',
                'https://learn.microsoft.com/windows-server/identity/ad-fs/development/ad-fs-openid-connect-oauth-concepts',
            ),
            new ProviderPreset(
                ProviderType::Auth0,
                'Auth0',
                ['provider_type' => 'auth0', 'identifier' => 'auth0', 'title' => 'Auth0', 'button_label' => 'Sign in', 'scopes' => 'profile email'],
                'https://<tenant>.<region>.auth0.com/',
                'https://auth0.com/docs/authenticate/protocols/openid-connect-protocol',
            ),
            new ProviderPreset(
                ProviderType::Generic,
                'OpenID Connect',
                ['provider_type' => 'generic', 'scopes' => 'profile email'],
                'https://id.example.com',
                'https://openid.net/specs/openid-connect-discovery-1_0.html',
            ),
            new ProviderPreset(
                ProviderType::BareId,
                'Bare.ID',
                ['provider_type' => 'bare_id', 'identifier' => 'bareid', 'title' => 'Bare.ID', 'button_label' => 'Sign in with Bare.ID', 'scopes' => 'profile email', 'contexts' => 'frontend,backend'],
                'shown in the Bare.ID administration',
                'https://www.bare.id',
            ),
        ];
    }

    public function get(string $type): ?ProviderPreset
    {
        foreach ($this->all() as $preset) {
            if ($preset->type->value === $type) {
                return $preset;
            }
        }

        return null;
    }
}
