<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Environment;

use Sritterkh\Jose\Jwk\JwkSet;
use Sritterkh\OAuth\Credential\DefaultKeyProvider;
use Sritterkh\OAuth\Credential\KeyProvider;
use Sritterkh\OAuth\Credential\KeyReference;
use Sritterkh\OAuth\Credential\SecretReference;

/**
 * Resolves the references of the default key provider plus secrets encrypted in provider records.
 */
final class Typo3KeyProvider implements KeyProvider
{
    private readonly DefaultKeyProvider $default;

    public function __construct(private readonly SecretEncryptionFactory $encryption)
    {
        $this->default = new DefaultKeyProvider();
    }

    public function keys(KeyReference $reference): JwkSet
    {
        if ($reference->scheme() === 'typo3-encrypted') {
            // Key material stored encrypted in a provider record (PEM or JWK, see EncryptSecretsOnSave).
            $material = $this->encryption->create()->decrypt($reference->uri);
            $decrypted = KeyReference::fromString(str_starts_with($material, 'inline:') ? $material : 'inline:' . $material);
            $reference = $reference->passphrase !== null ? $decrypted->withPassphrase($reference->passphrase) : $decrypted;
        }
        if ($reference->passphrase !== null && $reference->passphrase->scheme() === 'typo3-encrypted') {
            $reference = KeyReference::fromString($reference->uri)->withPassphrase(SecretReference::plain($this->secret($reference->passphrase)));
        }

        return $this->default->keys($reference);
    }

    public function secret(SecretReference $reference): string
    {
        if ($reference->scheme() === 'typo3-encrypted') {
            return $this->encryption->create()->decrypt($reference->uri);
        }

        return $this->default->secret($reference);
    }
}
