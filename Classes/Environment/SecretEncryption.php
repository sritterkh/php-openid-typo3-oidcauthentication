<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Environment;

use SensitiveParameter;
use Sritterkh\IntegrationKit\Crypto\SecretBox;
use Sritterkh\OAuth\Exception\ConfigurationException;

/**
 * Encrypts secrets stored in provider records and the login cookies (libsodium secretbox, authenticated encryption).
 *
 * The key is derived from the TYPO3 encryption key, so database dumps alone do not reveal client secrets. Encrypted
 * values have the form "typo3-encrypted://<base64url(nonce || ciphertext)>".
 */
final class SecretEncryption
{
    public const PREFIX = 'typo3-encrypted://';

    private readonly SecretBox $box;

    /**
     * @param string $purpose separates keys for different uses (stored secrets, transaction cookies, …)
     */
    public function __construct(#[SensitiveParameter] ?string $encryptionKey = null, string $purpose = 'secret-encryption')
    {
        $encryptionKey ??= self::configuredEncryptionKey();
        if (\strlen($encryptionKey) < 32) {
            throw ConfigurationException::invalid('The TYPO3 encryption key must be set and have at least 32 characters to store secrets.');
        }
        $this->box = new SecretBox($encryptionKey, $purpose, self::PREFIX, keyChanged: 'The secret cannot be decrypted; was the TYPO3 encryption key changed?');
    }

    private static function configuredEncryptionKey(): string
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $system = \is_array($configuration) ? ($configuration['SYS'] ?? null) : null;
        $key = \is_array($system) ? ($system['encryptionKey'] ?? null) : null;

        return \is_string($key) ? $key : '';
    }

    /**
     * The encryption for short-lived login transactions, with a key separate from that of stored secrets.
     */
    public static function forTransactions(): self
    {
        return new self(null, 'transaction-cookie');
    }

    public function box(): SecretBox
    {
        return $this->box;
    }

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    public function encrypt(#[SensitiveParameter] string $secret): string
    {
        return $this->box->encrypt($secret);
    }

    /**
     * @throws ConfigurationException if the value is not an encrypted secret or was encrypted with another key
     */
    public function decrypt(string $encrypted): string
    {
        return $this->box->decrypt($encrypted);
    }
}
