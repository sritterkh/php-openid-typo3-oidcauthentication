<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Frontend;

use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\OidcAuthentication\Http\FrontendLoginEndpoint;
use Sritterkh\OidcAuthentication\Http\FrontendPaths;
use Sritterkh\OidcAuthentication\Http\ReturnUrl;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The login buttons of the providers available on the current site.
 */
final class LoginButtons
{
    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly FrontendPaths $paths,
    ) {}

    /**
     * @return list<array{identifier: string, label: string, title: string, type: string, url: string, registerUrl: string}>
     */
    public function forRequest(ServerRequestInterface $request, ?string $returnUrl = null): array
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return [];
        }

        $returnUrl = ReturnUrl::sanitize($returnUrl ?? (string) $request->getUri()->withQuery(''), $request->getUri(), (string) $site->getBase());
        $buttons = [];
        foreach ($this->providers->forContext(LoginContext::Frontend) as $provider) {
            if (!FrontendLoginEndpoint::isAvailable($provider, $site)) {
                continue;
            }
            $buttons[] = [
                'identifier' => $provider->identifier,
                'label' => $provider->buttonLabel,
                'title' => $provider->title,
                'type' => $provider->type->value,
                'url' => $this->paths->url($request, $site, $provider, 'login', ['return_url' => $returnUrl]),
                'registerUrl' => $this->paths->url($request, $site, $provider, 'login', ['return_url' => $returnUrl, 'register' => '1']),
            ];
        }

        return $buttons;
    }
}
