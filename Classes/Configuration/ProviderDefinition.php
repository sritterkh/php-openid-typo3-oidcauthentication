<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

use Sritterkh\IntegrationKit\Claims\ClaimSet;
use Sritterkh\OAuth\Exception\ConfigurationException;
use Sritterkh\OAuth\Exception\ProfileViolationException;
use Sritterkh\OAuth\Extension\ExtensionRegistry;
use Sritterkh\OAuth\Jar\Jar;
use Sritterkh\OAuth\Mtls\Mtls;
use Sritterkh\OidcAuthentication\Environment\MutualTlsClient;
use Sritterkh\OidcAuthentication\Environment\Typo3RequestObjectPublisher;
use Sritterkh\OpenIdConnect\Configuration\RelyingPartyConfiguration;

/**
 * A login provider as configured in TYPO3, from a record or from YAML.
 *
 * The protocol part uses the array schema of sritterkh/openid-connect; TYPO3 adds title, contexts, provisioning,
 * backend requirements and a button label.
 */
final class ProviderDefinition
{
    public const SOURCE_RECORD = 'record';
    public const SOURCE_YAML = 'yaml';

    private const TYPO3_KEYS = ['title', 'type', 'enabled', 'contexts', 'button_label', 'provisioning', 'backend', 'account_actions'];

    /**
     * @param list<LoginContext>   $contexts
     * @param list<string>         $backendRequiredAcr acr values required for backend logins (one must be achieved)
     * @param array<string, mixed> $protocol           openid-connect array configuration without redirect URIs
     */
    private function __construct(
        public readonly string $identifier,
        public readonly string $title,
        public readonly string $source,
        public readonly ?int $recordUid,
        public readonly bool $enabled,
        public readonly array $contexts,
        public readonly string $buttonLabel,
        public readonly ProvisioningOptions $provisioning,
        public readonly array $backendRequiredAcr,
        private readonly array $protocol,
        public readonly ProviderType $type = ProviderType::Generic,
        public readonly bool $accountActions = false,
    ) {}

    /**
     * @param array<string, mixed> $config
     *
     * @throws ConfigurationException     if TYPO3-specific values are invalid
     * @throws ProfileViolationException  if the protocol configuration violates its security profiles
     */
    public static function fromArray(string $identifier, array $config, string $source, ?int $recordUid = null): self
    {
        if (preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $identifier) !== 1) {
            throw ConfigurationException::invalid(\sprintf('The provider identifier "%s" must consist of lower-case letters, digits, "-" and "_".', $identifier));
        }

        $contexts = [];
        foreach (\is_array($config['contexts'] ?? null) ? $config['contexts'] : ['frontend'] as $context) {
            $contexts[] = (\is_string($context) ? LoginContext::tryFrom($context) : null)
                ?? throw ConfigurationException::invalid(\sprintf('The provider "%s" has an invalid context; use "frontend" and/or "backend".', $identifier));
        }

        $backend = \is_array($config['backend'] ?? null) ? $config['backend'] : [];
        $requiredAcr = $backend['required_acr'] ?? [];
        if (!\is_array($requiredAcr) || array_filter($requiredAcr, \is_string(...)) !== $requiredAcr) {
            throw ConfigurationException::invalid(\sprintf('"backend.required_acr" of the provider "%s" must be a list of strings.', $identifier));
        }

        $provisioning = $config['provisioning'] ?? [];
        if (!\is_array($provisioning)) {
            throw ConfigurationException::invalid(\sprintf('"provisioning" of the provider "%s" must be an object.', $identifier));
        }

        $type = ProviderType::tryFrom(\is_string($config['type'] ?? null) ? $config['type'] : ProviderType::Generic->value)
            ?? throw ConfigurationException::invalid(\sprintf('The provider "%s" has an unknown type; use one of: %s.', $identifier, implode(', ', array_column(ProviderType::cases(), 'value'))));
        $accountActions = $config['account_actions'] ?? $type->supportsAccountActions();
        if (!\is_bool($accountActions)) {
            throw ConfigurationException::invalid(\sprintf('"account_actions" of the provider "%s" must be true or false.', $identifier));
        }

        $title = \is_string($config['title'] ?? null) && $config['title'] !== '' ? $config['title'] : $identifier;
        $protocol = array_diff_key($config, array_flip(self::TYPO3_KEYS));
        unset($protocol['redirect_uris']);

        /** @var array<string, mixed> $provisioning */
        /** @var array<string, mixed> $protocol */
        $definition = new self(
            $identifier,
            $title,
            $source,
            $recordUid,
            ($config['enabled'] ?? true) !== false,
            array_values(array_unique($contexts, \SORT_REGULAR)),
            \is_string($config['button_label'] ?? null) && $config['button_label'] !== '' ? $config['button_label'] : $title,
            ProvisioningOptions::fromArray($provisioning),
            array_values($requiredAcr),
            $protocol,
            $type,
            $accountActions,
        );
        $definition->relyingPartyConfiguration(); // validates the protocol configuration early

        return $definition;
    }

    public function supports(LoginContext $context): bool
    {
        return \in_array($context, $this->contexts, true);
    }

    public function isReadOnly(): bool
    {
        return $this->source === self::SOURCE_YAML;
    }

    /**
     * The protocol configuration for one redirect URI.
     *
     * @throws ConfigurationException
     * @throws ProfileViolationException
     */
    public function relyingPartyConfiguration(?string $redirectUri = null, ?string $postLogoutRedirectUri = null): RelyingPartyConfiguration
    {
        // Mappings referring to claims of the access token ("access_token:roles") need them read.
        $config = ClaimSet::enableAccessTokenClaims($this->protocol, $this->provisioning->claimReferences());
        if ($redirectUri !== null) {
            $config['redirect_uris'] = [$redirectUri];
        }
        if ($postLogoutRedirectUri !== null) {
            $options = \is_array($config['openid_connect'] ?? null) ? $config['openid_connect'] : [];
            $options['post_logout_redirect_uris'] = [$postLogoutRedirectUri];
            $config['openid_connect'] = $options;
        }

        return RelyingPartyConfiguration::fromArray('oidcauthentication-' . $this->identifier, $config, extensions: self::extensions($redirectUri));
    }

    /**
     * Whether request objects are passed by reference, so the provider fetches them from TYPO3.
     */
    public function passesRequestObjectsByReference(): bool
    {
        $extensions = \is_array($this->protocol['extensions'] ?? null) ? $this->protocol['extensions'] : [];

        return \is_array($extensions['jar'] ?? null) && ($extensions['jar']['by_reference'] ?? false) === true;
    }

    /**
     * The built-in extensions plus request objects by reference ({"jar": {"by_reference": true}}) served by TYPO3 and
     * mutual TLS with TYPO3's HTTP client.
     */
    private static function extensions(?string $redirectUri): ExtensionRegistry
    {
        $registry = new ExtensionRegistry();
        $registry->register(Jar::KEY, static function (array $options) use ($redirectUri): Jar {
            $byReference = ($options['by_reference'] ?? false) === true;
            unset($options['by_reference']);
            $jar = Jar::fromArray($options);

            return $byReference ? Jar::byReference(new Typo3RequestObjectPublisher($redirectUri), $jar->key, $jar->algorithm) : $jar;
        });
        $registry->register(Mtls::KEY, static fn(array $options): Mtls => Mtls::withClient(MutualTlsClient::fromOptions($options)));

        return $registry;
    }

    public function issuer(): string
    {
        return \is_string($this->protocol['issuer'] ?? null) ? $this->protocol['issuer'] : $this->relyingPartyConfiguration()->client->issuer;
    }
}
