<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

use Psr\Http\Message\UriInterface;

/**
 * Validates where users are sent after login. Only paths and URLs of the same host are accepted, so the login cannot
 * be abused as an open redirect.
 */
final class ReturnUrl
{
    private function __construct() {}

    public static function sanitize(?string $url, UriInterface $current, string $fallback): string
    {
        if ($url === null || $url === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $url) === 1) {
            return $fallback;
        }

        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return $url;
        }

        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host']) || !\in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return $fallback;
        }

        $samePort = ($parts['port'] ?? null) === $current->getPort();

        return strtolower($parts['host']) === strtolower($current->getHost()) && $samePort && !isset($parts['user']) ? $url : $fallback;
    }

    /**
     * Appends an error code, e.g. "oidcauthentication_error=user_not_linked", so the target page can show a message.
     */
    public static function withError(string $url, string $error): string
    {
        return $url . (str_contains($url, '?') ? '&' : '?') . 'oidcauthentication_error=' . rawurlencode($error);
    }
}
