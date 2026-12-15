<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\Environment;

use DateInterval;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sritterkh\Jose\Algorithm\SignatureAlgorithm;
use Sritterkh\Jose\WebToken\WebTokenKeyGenerator;
use Sritterkh\OAuth\Credential\KeyReference;
use Sritterkh\OAuth\Credential\SecretReference;
use Sritterkh\OAuth\Exception\ConfigurationException;
use Sritterkh\OidcAuthentication\Environment\SecretEncryption;
use Sritterkh\OidcAuthentication\Environment\SecretEncryptionFactory;
use Sritterkh\OidcAuthentication\Environment\Typo3Cache;
use Sritterkh\OidcAuthentication\Environment\Typo3KeyProvider;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;

#[CoversClass(SecretEncryption::class)]
#[CoversClass(SecretEncryptionFactory::class)]
#[CoversClass(Typo3KeyProvider::class)]
#[CoversClass(Typo3Cache::class)]
final class EnvironmentTest extends TestCase
{
    private const ENCRYPTION_KEY = 'a-typo3-encryption-key-for-tests-with-enough-length-0123456789';

    protected function setUp(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = ['SYS' => ['encryptionKey' => self::ENCRYPTION_KEY]];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']);
    }

    #[Test]
    public function secretsAreEncryptedAuthenticated(): void
    {
        $encryption = new SecretEncryption();
        $encrypted = $encryption->encrypt('client-secret');

        self::assertTrue(SecretEncryption::isEncrypted($encrypted));
        self::assertStringNotContainsString('client-secret', $encrypted);
        self::assertNotSame($encrypted, $encryption->encrypt('client-secret'), 'a fresh nonce is used every time');
        self::assertSame('client-secret', $encryption->decrypt($encrypted));
        self::assertFalse(SecretEncryption::isEncrypted('env://X'));
    }

    #[Test]
    public function anotherEncryptionKeyCannotDecrypt(): void
    {
        $encrypted = new SecretEncryption()->encrypt('client-secret');

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('encryption key changed');

        new SecretEncryption(str_repeat('x', 40))->decrypt($encrypted);
    }

    #[Test]
    public function malformedValuesAreRejected(): void
    {
        $encryption = new SecretEncryption();

        foreach (['plain', SecretEncryption::PREFIX . 'abc', SecretEncryption::PREFIX . '!!!'] as $value) {
            try {
                $encryption->decrypt($value);
                self::fail('Expected an exception for ' . $value);
            } catch (ConfigurationException) {
                self::addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function aWeakEncryptionKeyIsRefused(): void
    {
        $GLOBALS['TYPO3_CONF_VARS'] = ['SYS' => ['encryptionKey' => 'short']];

        $this->expectException(ConfigurationException::class);

        new SecretEncryption();
    }

    #[Test]
    public function theKeyProviderDecryptsStoredSecretsAndPassphrases(): void
    {
        $encryption = new SecretEncryption();
        $provider = new Typo3KeyProvider(new SecretEncryptionFactory());

        self::assertSame('stored', $provider->secret(SecretReference::fromString($encryption->encrypt('stored'))));
        self::assertSame('plain', $provider->secret(SecretReference::plain('plain')));

        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        self::assertTrue(openssl_pkey_export($key, $pem, 'pass phrase'));
        self::assertIsString($pem);
        $reference = KeyReference::inline($pem)->withPassphrase(SecretReference::fromString($encryption->encrypt('pass phrase')));

        self::assertCount(1, $provider->keys($reference));
        self::assertCount(1, $provider->keys(KeyReference::inline((string) json_encode(new WebTokenKeyGenerator()->generateSigningKey(SignatureAlgorithm::ES256)->toArray()))));
    }

    #[Test]
    public function theCacheAdapterMapsPsr16ToTheCachingFramework(): void
    {
        $storage = [];
        $lifetimes = [];
        $frontend = $this->createMock(FrontendInterface::class);
        $frontend->method('set')->willReturnCallback(static function (string $id, mixed $value, array $tags, ?int $lifetime) use (&$storage, &$lifetimes): void {
            $storage[$id] = $value;
            $lifetimes[$id] = $lifetime;
        });
        $frontend->method('get')->willReturnCallback(static function (string $id) use (&$storage): mixed {
            return $storage[$id] ?? false;
        });
        $frontend->method('has')->willReturnCallback(static function (string $id) use (&$storage): bool {
            return isset($storage[$id]);
        });
        $frontend->method('remove')->willReturnCallback(static function (string $id) use (&$storage): bool {
            unset($storage[$id]);

            return true;
        });
        $frontend->expects(self::once())->method('flush');
        $cache = new Typo3Cache($frontend);

        self::assertTrue($cache->set('oidcauthentication.metadata.https://op.example', ['a' => 1], 600));
        self::assertSame(['a' => 1], $cache->get('oidcauthentication.metadata.https://op.example'));
        self::assertTrue($cache->has('oidcauthentication.metadata.https://op.example'));
        self::assertSame('default', $cache->get('missing', 'default'));
        self::assertMatchesRegularExpression('/^oidcauthentication_[a-f0-9]{64}$/', (string) array_key_first($storage), 'keys are valid cache identifiers');
        self::assertSame([600], array_values($lifetimes));

        $cache->setMultiple(['x' => 1, 'y' => 2], new DateInterval('PT1M'));
        self::assertSame(['x' => 1, 'y' => 2, 'z' => null], iterator_to_array($cache->getMultiple(['x', 'y', 'z'])));
        self::assertContains(60, $lifetimes);

        $cache->set('x', 3, 0);
        self::assertFalse($cache->has('x'), 'a zero TTL deletes the entry');
        $cache->deleteMultiple(['y']);
        self::assertFalse($cache->has('y'));
        self::assertTrue($cache->clear());
    }
}
