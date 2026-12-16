<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Environment;

use GuzzleHttp\ClientInterface as GuzzleClient;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Sritterkh\OAuth\Credential\SecretReference;
use Sritterkh\OAuth\Exception\ConfigurationException;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The HTTP client for mutual TLS (RFC 8705): TYPO3's HTTP client (with its settings such as proxy, CA bundle and
 * allowed hosts) sending the client certificate with every request. A passphrase is only decrypted when needed.
 *
 * Configuration ("extensions" of a provider): {"mtls": {"certificate": "/path/client.crt", "key": "/path/client.key",
 * "passphrase": "env://CLIENT_KEY_PASSPHRASE"}}.
 */
final class MutualTlsClient implements ClientInterface
{
    private function __construct(
        public readonly string $certificate,
        public readonly string $key,
        private readonly ?string $passphrase,
        private readonly ?ClientInterface $client,
    ) {}

    /**
     * @param array<string, mixed> $options
     * @param ClientInterface|null $client  the underlying client; default: TYPO3's HTTP client
     *
     * @throws ConfigurationException
     */
    public static function fromOptions(array $options, ?ClientInterface $client = null): self
    {
        $certificate = self::path($options['certificate'] ?? null);
        $key = self::path($options['key'] ?? null);
        if ($certificate === null || $key === null) {
            throw ConfigurationException::invalid('Mutual TLS needs "certificate" and "key" (file paths).');
        }
        $passphrase = $options['passphrase'] ?? null;

        return new self($certificate, $key, \is_string($passphrase) && $passphrase !== '' ? $passphrase : null, $client);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $client = $this->client ?? GeneralUtility::getContainer()->get(ClientInterface::class);
        if (!$client instanceof ClientInterface) {
            throw ConfigurationException::invalid('No HTTP client is available for mutual TLS.'); // @codeCoverageIgnore
        }

        // Guzzle takes the certificate per request; other clients (e.g. in tests) get the request as it is.
        return $client instanceof GuzzleClient ? $client->send($request, $this->requestOptions()) : $client->sendRequest($request);
    }

    /**
     * Guzzle request options: the client certificate, and PSR-18 semantics (no exceptions for HTTP errors, no
     * redirects).
     *
     * @return array{cert: string|array{string, string}, ssl_key: string|array{string, string}, http_errors: false, allow_redirects: false}
     */
    public function requestOptions(): array
    {
        $passphrase = $this->passphrase === null ? null : GeneralUtility::makeInstance(Typo3KeyProvider::class)->secret(SecretReference::fromString(self::secretUri($this->passphrase)));

        return [
            'cert' => $passphrase === null ? $this->certificate : [$this->certificate, $passphrase],
            'ssl_key' => $passphrase === null ? $this->key : [$this->key, $passphrase],
            'http_errors' => false,
            'allow_redirects' => false,
        ];
    }

    private static function path(mixed $value): ?string
    {
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }

        return str_starts_with($value, 'file://') ? substr($value, 7) : trim($value);
    }

    /**
     * Encrypted values and references are used as they are; anything else is a plain passphrase.
     */
    private static function secretUri(string $value): string
    {
        return preg_match('/^(typo3-encrypted|env|file):\/\//', $value) === 1 || str_starts_with($value, 'plain:') ? $value : 'plain:' . $value;
    }
}
