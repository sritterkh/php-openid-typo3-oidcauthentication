<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\Configuration;

use Sritterkh\OAuth\Exception\ConfigurationException;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Configuration\ProviderSource;

final class FixedSource implements ProviderSource
{
    /**
     * @param array<string, array<string, mixed>> $providers
     */
    public function __construct(
        private readonly string $name,
        public array $providers,
        private readonly ?ConfigurationException $exception = null,
    ) {}

    public function providers(): iterable
    {
        if ($this->exception !== null) {
            throw $this->exception;
        }
        $uid = 0;
        foreach ($this->providers as $identifier => $config) {
            yield $identifier => ['config' => $config, 'uid' => $this->name === ProviderDefinition::SOURCE_RECORD ? ++$uid : null];
        }
    }

    public function name(): string
    {
        return $this->name;
    }
}
