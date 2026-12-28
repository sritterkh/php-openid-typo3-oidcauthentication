<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Backend;

use Sritterkh\OidcAuthentication\Configuration\ProviderRepository;

/**
 * The providers as select items, e.g. for the provider of an identity.
 */
final class ProviderItems
{
    public function __construct(private readonly ProviderRepository $providers) {}

    /**
     * @param array<string, mixed> $parameters
     */
    public function addItems(array &$parameters): void
    {
        $items = \is_array($parameters['items'] ?? null) ? $parameters['items'] : [];
        foreach ($this->providers->all() as $provider) {
            $items[] = ['label' => $provider->title . ' (' . $provider->identifier . ')', 'value' => $provider->identifier, 'icon' => 'oidcauthentication-provider-' . $provider->type->value];
        }
        $parameters['items'] = $items;
    }
}
