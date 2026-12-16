<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OAuth\Jar\CacheRequestObjectPublisher;
use Sritterkh\OidcAuthentication\Environment\Typo3Cache;
use TYPO3\CMS\Core\Http\Response;

/**
 * Request objects passed by reference (RFC 9101, section 5.2): the provider fetches the signed request object from
 * ".../{provider}/request-object?id=…" next to the callback, in the frontend and in the backend. They are kept in
 * TYPO3's caching framework under random identifiers until they expire.
 */
final class RequestObjects
{
    public const ACTION = 'request-object';

    public function __construct(
        private readonly Typo3Cache $cache,
        private readonly ClockInterface $clock,
    ) {}

    /**
     * The URL prefix of the request objects of a redirect URI (".../callback").
     */
    public static function baseUrl(string $redirectUri): string
    {
        return (string) preg_replace('#/callback$#', '/' . self::ACTION, $redirectUri) . '?id=';
    }

    public function publisher(string $redirectUri): CacheRequestObjectPublisher
    {
        return new CacheRequestObjectPublisher($this->cache, self::baseUrl($redirectUri), $this->clock);
    }

    /**
     * Serves a request object to the provider.
     */
    public function serve(ServerRequestInterface $request): ResponseInterface
    {
        $id = $request->getQueryParams()['id'] ?? null;
        $requestObject = \is_string($id) ? new CacheRequestObjectPublisher($this->cache, '', $this->clock)->find($id) : null;

        $response = new Response()->withHeader('Cache-Control', 'no-store');
        if ($requestObject === null) {
            return $response->withStatus(404);
        }
        $response->getBody()->write($requestObject);

        return $response->withHeader('Content-Type', CacheRequestObjectPublisher::CONTENT_TYPE);
    }
}
