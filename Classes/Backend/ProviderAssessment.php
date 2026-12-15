<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Backend;

use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OAuth\Security\NegotiatedSecurity;
use Sritterkh\OAuth\Security\SecurityNegotiator;
use Sritterkh\OAuth\Security\SecurityReport;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Configuration\RelyingPartyFactory;
use Sritterkh\OidcAuthentication\Environment\EnvironmentFactory;

/**
 * Connects to a provider (discovery, metadata validation) and assesses the resulting configuration.
 */
final class ProviderAssessment
{
    public function __construct(
        private readonly RelyingPartyFactory $relyingParties,
        private readonly EnvironmentFactory $environment,
    ) {}

    /**
     * @return array{
     *     ok: bool,
     *     error: string|null,
     *     errorCode: string|null,
     *     report: SecurityReport|null,
     *     negotiated: NegotiatedSecurity|null,
     *     endpoints: array<string, string|null>,
     *     publicJwks: string|null
     * }
     */
    public function assess(ProviderDefinition $provider, string $redirectUri): array
    {
        $result = ['ok' => false, 'error' => null, 'errorCode' => null, 'report' => null, 'negotiated' => null, 'endpoints' => [], 'publicJwks' => null];
        try {
            $relyingParty = $this->relyingParties->create($provider, $redirectUri);
            $metadata = $relyingParty->oauth->metadata();
            $result['endpoints'] = [
                'issuer' => $metadata->issuer,
                'authorization' => $metadata->authorizationEndpoint(),
                'token' => $metadata->tokenEndpoint(),
                'pushed_authorization_request' => $metadata->pushedAuthorizationRequestEndpoint(),
                'userinfo' => $relyingParty->providerMetadata()->userInfoEndpoint(),
                'end_session' => $relyingParty->providerMetadata()->endSessionEndpoint(),
                'jwks' => $metadata->jwksUri(),
            ];
            $result['negotiated'] = new SecurityNegotiator($this->environment->create())->negotiate($relyingParty->oauth->configuration(), $metadata);
            $result['report'] = $relyingParty->assessSecurity();
            $jwks = $relyingParty->publicJwks();
            $result['publicJwks'] = ($jwks['keys'] ?? []) !== [] ? json_encode($jwks, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR) : null;
            $result['ok'] = true;
        } catch (OAuthException $exception) {
            $result['error'] = $exception->getMessage();
            $result['errorCode'] = $exception->errorCode()->value;
        }

        return $result;
    }
}
