<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OidcAuthentication\Environment\EnvironmentFactory;
use Sritterkh\OpenIdConnect\RelyingParty;

/**
 * Creates the relying party of a provider for a redirect URI (which depends on the site or on the backend URL).
 */
final class RelyingPartyFactory
{
    /** @var array<string, RelyingParty> */
    private array $relyingParties = [];

    public function __construct(private readonly EnvironmentFactory $environmentFactory) {}

    /**
     * @throws OAuthException
     */
    /**
     * @param string|null $postLogoutRedirectUri the registered return URI for RP-initiated logout, if used
     */
    public function create(ProviderDefinition $provider, string $redirectUri, ?string $postLogoutRedirectUri = null): RelyingParty
    {
        return $this->relyingParties[$provider->identifier . "\n" . $redirectUri . "\n" . $postLogoutRedirectUri] ??= RelyingParty::create(
            $provider->relyingPartyConfiguration($redirectUri, $postLogoutRedirectUri),
            $this->environmentFactory->create(),
        );
    }
}
