<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

interface ProviderSource
{
    /**
     * @return iterable<string, array{config: array<string, mixed>, uid: int|null}> provider configurations by identifier
     */
    public function providers(): iterable;

    /**
     * {@see ProviderDefinition::SOURCE_RECORD} or {@see ProviderDefinition::SOURCE_YAML}.
     */
    public function name(): string;
}
