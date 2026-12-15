<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Environment;

/**
 * Creates {@see SecretEncryption} lazily, so a missing encryption key only matters when secrets are actually used.
 */
final class SecretEncryptionFactory
{
    private ?SecretEncryption $encryption = null;

    public function create(): SecretEncryption
    {
        return $this->encryption ??= new SecretEncryption();
    }
}
