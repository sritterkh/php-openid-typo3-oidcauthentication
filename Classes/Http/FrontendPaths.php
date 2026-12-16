<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Throwable;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The URLs of the frontend endpoints. The path segment ("_oidcauthentication" by default) is configurable globally (extension
 * setting "frontendPathSegment") and per site (site setting "oidcauthentication.frontend.pathSegment").
 */
final class FrontendPaths
{
    public const DEFAULT_SEGMENT = '_oidcauthentication';
    public const SEGMENT_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9._-]{0,63}$/';
    public const ACTIONS = ['login', 'callback', 'initiate', 'action', 'stepup', 'logout', 'logged-out', 'backchannel-logout', 'frontchannel-logout', 'request-object'];

    public function __construct(
        private readonly ExtensionConfiguration $configuration,
        private readonly LoggerInterface $logger,
    ) {}

    public function segment(Site $site): string
    {
        $segment = $site->getSettings()->get('oidcauthentication.frontend.pathSegment', '');
        if (!\is_string($segment) || $segment === '') {
            try {
                $segment = $this->configuration->get('oidcauthentication', 'frontendPathSegment');
            } catch (Throwable) {
                $segment = null;
            }
        }
        if (!\is_string($segment) || $segment === '') {
            return self::DEFAULT_SEGMENT;
        }
        if (preg_match(self::SEGMENT_PATTERN, $segment) !== 1) {
            $this->logger->warning('Invalid path segment "{segment}" for OIDC Authentication endpoints, using "{default}".', ['segment' => $segment, 'default' => self::DEFAULT_SEGMENT]);

            return self::DEFAULT_SEGMENT;
        }

        return $segment;
    }

    /**
     * @return array{provider: string, action: string}|null
     */
    public function match(string $path, Site $site): ?array
    {
        $pattern = '#/' . preg_quote($this->segment($site), '#') . '/(?<provider>[a-z0-9][a-z0-9_-]{0,63})/(?<action>' . implode('|', self::ACTIONS) . ')$#';

        return preg_match($pattern, $path, $match) === 1 && isset($match['provider'], $match['action']) ? ['provider' => $match['provider'], 'action' => $match['action']] : null;
    }

    /**
     * The absolute URL of an endpoint, below the base of the site's default language (one redirect URI per site).
     *
     * @param array<string, string> $query
     */
    public function url(ServerRequestInterface $request, Site $site, ProviderDefinition $provider, string $action, array $query = []): string
    {
        $base = $site->getDefaultLanguage()->getBase();
        $uri = $base->getHost() !== '' ? $base : $request->getUri()->withPath($base->getPath());

        return (string) $uri
            ->withPath(rtrim($uri->getPath(), '/') . '/' . $this->segment($site) . '/' . $provider->identifier . '/' . $action)
            ->withQuery(http_build_query($query, '', '&', \PHP_QUERY_RFC3986))
            ->withFragment('');
    }

    public function redirectUri(ServerRequestInterface $request, Site $site, ProviderDefinition $provider): string
    {
        return $this->url($request, $site, $provider, 'callback');
    }
}
