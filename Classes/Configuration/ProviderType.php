<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

/**
 * The product behind a provider. It selects presets and logos in the backend module and enables product-specific
 * features; the protocol itself is always standard OpenID Connect.
 */
enum ProviderType: string
{
    case Generic = 'generic';
    case BareId = 'bare_id';
    case Keycloak = 'keycloak';
    case EntraId = 'entra_id';
    case Adfs = 'adfs';
    case Google = 'google';
    case Auth0 = 'auth0';

    /**
     * Keycloak's application-initiated actions ("kc_action"): password change, second factors, profile, … started
     * from the application for the logged-in user.
     */
    public function supportsAccountActions(): bool
    {
        return $this === self::BareId || $this === self::Keycloak;
    }
}
