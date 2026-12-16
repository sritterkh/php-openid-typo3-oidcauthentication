<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Backend;

use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Http\FrontendLoginEndpoint;
use Sritterkh\OidcAuthentication\Http\FrontendPaths;
use Sritterkh\OidcAuthentication\Http\RequestObjects;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\BackendEntryPointResolver;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The redirect URIs to register at a provider: one per site offering it, and one for the backend.
 */
final class RedirectUris
{
    public function __construct(
        private readonly SiteFinder $sites,
        private readonly FrontendPaths $paths,
        private readonly BackendEntryPointResolver $entryPoint,
    ) {}

    /**
     * @param ServerRequestInterface|null $request the current request (host of relative site bases); null on the CLI
     *
     * @return list<array{context: string, label: string, uri: string, kind: string}>
     */
    public function forProvider(ProviderDefinition $provider, ?ServerRequestInterface $request): array
    {
        $uris = [];
        $hostRequest = $request;
        foreach ($this->sites->getAllSites() as $site) {
            $siteRequest = $request ?? self::requestFor((string) $site->getBase());
            $hostRequest ??= $siteRequest;
            if (!FrontendLoginEndpoint::isAvailable($provider, $site)) {
                continue;
            }
            if ($siteRequest !== null) {
                foreach (['callback' => 'redirect_uri', 'logged-out' => 'post_logout_redirect_uri', 'backchannel-logout' => 'backchannel_logout_uri', 'frontchannel-logout' => 'frontchannel_logout_uri'] as $action => $kind) {
                    $uris[] = ['context' => LoginContext::Frontend->value, 'label' => $site->getIdentifier(), 'uri' => $this->paths->url($siteRequest, $site, $provider, $action), 'kind' => $kind];
                }
                if ($provider->passesRequestObjectsByReference()) {
                    $uris[] = ['context' => LoginContext::Frontend->value, 'label' => $site->getIdentifier(), 'uri' => RequestObjects::baseUrl($this->paths->redirectUri($siteRequest, $site, $provider)), 'kind' => 'request_uris'];
                }
            }
        }

        if ($provider->supports(LoginContext::Backend)) {
            // On the CLI, the host of the first site with an absolute base stands in for the backend's host.
            if ($hostRequest !== null) {
                foreach (['callback' => 'redirect_uri', 'backchannel-logout' => 'backchannel_logout_uri', 'frontchannel-logout' => 'frontchannel_logout_uri'] as $action => $kind) {
                    $uris[] = ['context' => LoginContext::Backend->value, 'label' => 'Backend', 'uri' => (string) $this->entryPoint->getUriFromRequest($hostRequest, '/oidcauthentication/' . $provider->identifier . '/' . $action), 'kind' => $kind];
                }
                if ($provider->passesRequestObjectsByReference()) {
                    $uris[] = ['context' => LoginContext::Backend->value, 'label' => 'Backend', 'uri' => RequestObjects::baseUrl((string) $this->entryPoint->getUriFromRequest($hostRequest, '/oidcauthentication/' . $provider->identifier . '/callback')), 'kind' => 'request_uris'];
                }
            }
        }

        return $uris;
    }

    private static function requestFor(string $url): ?ServerRequestInterface
    {
        $parts = parse_url($url);
        if (!\is_array($parts) || !isset($parts['host'])) {
            return null;
        }
        $https = ($parts['scheme'] ?? 'https') === 'https';

        return new ServerRequest($url, 'GET', null, [], ['HTTP_HOST' => $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''), 'HTTPS' => $https ? 'on' : 'off', 'SCRIPT_NAME' => '/index.php']);
    }
}
