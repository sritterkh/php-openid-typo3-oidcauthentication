<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Environment;

use SensitiveParameter;
use Sritterkh\OAuth\Exception\ConfigurationException;

/**
 * Encrypts secrets stored in provider records (libsodium secretbox, authenticated encryption).
 *
 * The key is derived from the TYPO3 encryption key, so database dumps alone do not reveal client secrets. Encrypted
 * values have the form "typo3-encrypted://<base64url(nonce || ciphertext)>".
 */
final class SecretEncryption
{
    public const PREFIX = 'typo3-encrypted://';

    private readonly string $key;

    /**
     * @param string $purpose separates keys for different uses (stored secrets, transaction cookies, …)
     */
    public function __construct(#[SensitiveParameter] ?string $encryptionKey = null, string $purpose = 'secret-encryption')
    {
        $encryptionKey ??= self::configuredEncryptionKey();
        if (\strlen($encryptionKey) < 32) {
            throw ConfigurationException::invalid('The TYPO3 encryption key must be set and have at least 32 characters to store secrets.');
        }
        $this->key = hash_hmac('sha256', 'oidcauthentication:' . $purpose . ':v1', $encryptionKey, true);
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

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    public function encrypt(#[SensitiveParameter] string $secret): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return self::PREFIX . rtrim(strtr(base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, $this->key)), '+/', '-_'), '=');
    }

    /**
     * @throws ConfigurationException if the value is not an encrypted secret or was encrypted with another key
     */
    public function decrypt(string $encrypted): string
    {
        if (!self::isEncrypted($encrypted)) {
            throw ConfigurationException::invalid('The value is not an encrypted secret.');
        }

        $data = base64_decode(strtr(substr($encrypted, \strlen(self::PREFIX)), '-_', '+/'), true);
        if ($data === false || \strlen($data) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + \SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw ConfigurationException::invalid('The encrypted secret is malformed.');
        }

        $secret = sodium_crypto_secretbox_open(
            substr($data, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($data, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );
        if ($secret === false) {
            throw ConfigurationException::invalid('The secret cannot be decrypted; was the TYPO3 encryption key changed?');
        }

        return $secret;
    }
}
