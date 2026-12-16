<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Hooks;

use Sritterkh\OidcAuthentication\Configuration\RecordProviderSource;
use Sritterkh\OidcAuthentication\Environment\SecretEncryptionFactory;
use TYPO3\CMS\Core\DataHandling\DataHandler;

/**
 * Encrypts client secrets, key passphrases and inline private keys of provider records before they are stored.
 * References to environment variables and files are stored as they are.
 */
final class EncryptSecretsOnSave
{
    public const FIELDS = ['client_secret', 'client_key_passphrase', 'client_key', 'tls_client_key_passphrase'];

    public function __construct(private readonly SecretEncryptionFactory $encryption) {}

    /**
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_postProcessFieldArray(string $status, string $table, string|int $id, array &$fieldArray, DataHandler $dataHandler): void
    {
        if ($table !== RecordProviderSource::TABLE) {
            return;
        }
        foreach (self::FIELDS as $field) {
            $value = $fieldArray[$field] ?? null;
            if (\is_string($value) && self::needsEncryption($field, trim($value))) {
                $fieldArray[$field] = $this->encryption->create()->encrypt(trim($value));
            }
        }
    }

    public static function needsEncryption(string $field, string $value): bool
    {
        if ($value === '' || preg_match('#^(typo3-encrypted|env|file)://#', $value) === 1) {
            return false;
        }

        // Keys: only key material (PEM or JWK) is encrypted, not references.
        return $field !== 'client_key' || str_starts_with($value, '-----BEGIN') || str_starts_with($value, '{') || str_starts_with($value, 'inline:');
    }
}
