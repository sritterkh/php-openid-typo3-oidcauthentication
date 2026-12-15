<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Backend;

use Sritterkh\OidcAuthentication\Configuration\ProviderType;

/**
 * A starting point for a new provider record: values for the form, hints and documentation.
 */
final class ProviderPreset
{
    /**
     * @param array<string, string> $defaults values of tx_oidcauthentication_provider fields for the new record
     */
    public function __construct(
        public readonly ProviderType $type,
        public readonly string $title,
        public readonly array $defaults,
        public readonly string $issuerHint,
        public readonly string $documentation,
        public readonly bool $featured = false,
    ) {}

    public function icon(): string
    {
        return 'oidcauthentication-provider-' . $this->type->value;
    }

    /**
     * Key of the description in locallang_mod.xlf.
     */
    public function descriptionKey(): string
    {
        return 'preset.' . $this->type->value . '.description';
    }
}
