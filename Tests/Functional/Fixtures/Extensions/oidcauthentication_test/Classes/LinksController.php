<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Functional\Fixtures\Extensions\OidcauthenticationTest;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuthentication\StepUp\StepUp;
use Sritterkh\OidcAuthentication\StepUp\StepUpRequirement;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Core\Http\JsonResponse;

/**
 * Exposes the step-up API for the current backend session (public route; the session is still resolved).
 */
#[AsController]
final class LinksController
{
    public function __construct(
        private readonly StepUp $stepUp,
        private readonly \TYPO3\CMS\Backend\Routing\UriBuilder $uriBuilder,
    ) {}

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $requirement = new StepUpRequirement(['phr']);

        return new JsonResponse([
            'satisfied' => $this->stepUp->isSatisfied($request, $requirement),
            'stepUp' => $this->stepUp->url($request, $requirement, 'https://website.test/typo3/done'),
            'action' => $this->stepUp->accountActionUrl($request, 'UPDATE_PASSWORD', 'https://website.test/typo3/done'),
            'acr' => $this->stepUp->state($request)?->acr,
            'module' => $this->moduleUrls(),
        ]);
    }

    /**
     * @return array<string, string>|null
     */
    private function moduleUrls(): ?array
    {
        if (!($GLOBALS['BE_USER'] ?? null) instanceof \TYPO3\CMS\Core\Authentication\BackendUserAuthentication || !\is_array($GLOBALS['BE_USER']->user)) {
            return null;
        }

        return [
            'index' => (string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers'),
            'new' => (string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers.new'),
            'show' => (string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers.show', ['provider' => 'company']),
            'broken' => (string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers.show', ['provider' => 'broken']),
            'byReference' => (string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers.show', ['provider' => 'byreference']),
        ];
    }
}
