<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

use Psr\Log\LoggerInterface;
use Sritterkh\OAuth\Exception\OAuthException;

/**
 * All configured providers from records and YAML. Identifiers are unique; YAML ("as code") wins on conflicts.
 *
 * An invalid provider never breaks the others: it is left out and its error is available via {@see errors()}.
 */
final class ProviderRepository
{
    /** @var array<string, ProviderDefinition>|null */
    private ?array $providers = null;

    /** @var array<string, string> */
    private array $errors = [];

    /**
     */
    /**
     * @param ProviderSource $records providers maintained as records
     * @param ProviderSource $yaml    providers defined as code (they win on identifier conflicts)
     */
    public function __construct(
        private readonly ProviderSource $records,
        private readonly ProviderSource $yaml,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @return array<string, ProviderDefinition>
     */
    public function all(): array
    {
        if ($this->providers !== null) {
            return $this->providers;
        }

        $this->providers = [];
        $this->errors = [];
        foreach ([$this->records, $this->yaml] as $source) {
            try {
                foreach ($source->providers() as $identifier => ['config' => $config, 'uid' => $uid]) {
                    if (isset($this->providers[$identifier]) && $source->name() === ProviderDefinition::SOURCE_YAML) {
                        $this->logger->warning('The provider {identifier} is defined as record and in YAML; the YAML definition is used.', ['identifier' => $identifier]);
                    }
                    try {
                        $this->providers[$identifier] = ProviderDefinition::fromArray($identifier, $config, $source->name(), $uid);
                        unset($this->errors[$identifier]);
                    } catch (OAuthException $e) {
                        unset($this->providers[$identifier]);
                        $this->errors[$identifier] = $e->getMessage();
                        $this->logger->error('The provider {identifier} is invalid: {message}', ['identifier' => $identifier, 'message' => $e->getMessage()]);
                    }
                }
            } catch (OAuthException $e) {
                $this->errors['(' . $source->name() . ')'] = $e->getMessage();
                $this->logger->error('Providers from {source} cannot be loaded: {message}', ['source' => $source->name(), 'message' => $e->getMessage()]);
            }
        }

        return $this->providers;
    }

    public function find(string $identifier): ?ProviderDefinition
    {
        return $this->all()[$identifier] ?? null;
    }

    /**
     * Enabled providers usable in a context, optionally limited to identifiers (e.g. from site settings).
     *
     * @param list<string>|null $identifiers
     *
     * @return list<ProviderDefinition>
     */
    public function forContext(LoginContext $context, ?array $identifiers = null): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn(ProviderDefinition $provider): bool => $provider->enabled
                && $provider->supports($context)
                && ($identifiers === null || \in_array($provider->identifier, $identifiers, true)),
        ));
    }

    /**
     * Errors of providers that could not be loaded, by identifier.
     *
     * @return array<string, string>
     */
    public function errors(): array
    {
        $this->all();

        return $this->errors;
    }

    public function reset(): void
    {
        $this->providers = null;
    }
}
