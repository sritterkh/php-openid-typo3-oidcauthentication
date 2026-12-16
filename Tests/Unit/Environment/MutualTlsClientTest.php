<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\Environment;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Sritterkh\OAuth\Exception\ConfigurationException;
use Sritterkh\OAuthTestKit\Http\MockHttpClient;
use Sritterkh\OidcAuthentication\Environment\MutualTlsClient;

#[CoversClass(MutualTlsClient::class)]
final class MutualTlsClientTest extends TestCase
{
    #[Test]
    public function guzzleSendsTheCertificateWithEveryRequest(): void
    {
        $options = [];
        $mock = new MockHandler([new Response(400, [], '{"error":"invalid_request"}')]);
        $stack = HandlerStack::create($mock);
        $stack->push(static function (callable $handler) use (&$options): callable {
            return static function (RequestInterface $request, array $requestOptions) use ($handler, &$options) {
                $options = $requestOptions;

                return $handler($request, $requestOptions);
            };
        });
        $client = MutualTlsClient::fromOptions(['certificate' => 'file:///keys/client.crt', 'key' => '/keys/client.key'], new Client(['handler' => $stack]));

        $response = $client->sendRequest(new Request('POST', 'https://id.example.com/mtls/token'));

        self::assertSame(400, $response->getStatusCode(), 'HTTP errors are responses, as PSR-18 requires');
        self::assertSame('/keys/client.crt', $options['cert'] ?? null);
        self::assertSame('/keys/client.key', $options['ssl_key'] ?? null);
        self::assertFalse($options['allow_redirects'] ?? null);
    }

    #[Test]
    public function otherClientsGetTheRequestAsItIs(): void
    {
        $inner = new MockHttpClient();
        $inner->queueResponse(200, []);

        MutualTlsClient::fromOptions(['certificate' => '/c.crt', 'key' => '/c.key'], $inner)->sendRequest(new Request('GET', 'https://id.example.com/'));

        self::assertCount(1, $inner->requests);
    }

    #[Test]
    public function certificateAndKeyAreRequired(): void
    {
        $this->expectException(ConfigurationException::class);

        MutualTlsClient::fromOptions(['certificate' => '/keys/client.crt', 'key' => ' ']);
    }
}
