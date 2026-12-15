<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\StepUp;

use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\OidcAuthentication\Http\AccountAction;
use Sritterkh\OidcAuthentication\Http\FrontendPaths;
use Sritterkh\OidcAuthentication\Session\AuthenticationState;
use Sritterkh\OidcAuthentication\Session\SessionStore;
use Sritterkh\OpenIdConnect\Request\EapAcr;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The API for extensions: check how the current user authenticated, request a stronger or fresh authentication
 * (step-up) for sensitive actions, and link to account actions at the provider.
 *
 * ```php
 * $requirement = new StepUpRequirement(acr: [EapAcr::PHISHING_RESISTANT], maxAge: 600);
 * if (!$stepUp->isSatisfied($request, $requirement)) {
 *     return new RedirectResponse($stepUp->url($request, $requirement, (string) $request->getUri()));
 * }
 * ```
 */
final class StepUp
{
    public function __construct(
        private readonly SessionStore $sessions,
        private readonly ProviderRepository $providers,
        private readonly FrontendPaths $paths,
        private readonly UriBuilder $backendUris,
        private readonly ClockInterface $clock,
    ) {}

    /**
     * How the current user authenticated, or null if the session was not created through OpenID Connect.
     */
    public function state(ServerRequestInterface $request): ?AuthenticationState
    {
        return $this->sessions->read($request, self::context($request));
    }

    public function isSatisfied(ServerRequestInterface $request, StepUpRequirement $requirement): bool
    {
        $state = $this->state($request);
        if ($state === null) {
            return false;
        }
        if ($requirement->acr !== [] && !EapAcr::satisfies($state->acr, $requirement->acr)) {
            return false;
        }

        return $requirement->maxAge === null || $this->clock->now()->getTimestamp() - $state->authTime <= $requirement->maxAge;
    }

    /**
     * The URL starting the step-up with the provider of the session, or null if no step-up is possible (the session
     * was not created through OpenID Connect, or its provider is no longer available).
     */
    public function url(ServerRequestInterface $request, StepUpRequirement $requirement, string $returnUrl): ?string
    {
        return $this->endpoint($request, 'stepup', $requirement->toQuery() + ['return_url' => $returnUrl]);
    }

    /**
     * Whether the provider of the session supports account actions ({@see AccountAction}).
     */
    public function supportsAccountActions(ServerRequestInterface $request): bool
    {
        return $this->provider($request)?->accountActions === true;
    }

    /**
     * The URL starting an account action, e.g. {@see AccountAction::UPDATE_PASSWORD}. After it, the user returns to
     * the return URL with "oidcauthentication_action" and "oidcauthentication_action_status" (success, cancelled, error).
     */
    public function accountActionUrl(ServerRequestInterface $request, string $action, string $returnUrl): ?string
    {
        if (!AccountAction::isValid($action) || !$this->supportsAccountActions($request)) {
            return null;
        }

        return $this->endpoint($request, 'action', ['name' => $action, 'return_url' => $returnUrl]);
    }

    /**
     * The frontend URL ending the session here and at the provider (RP-initiated logout), or null if the session was
     * not created through OpenID Connect (use TYPO3's logout then).
     */
    public function logoutUrl(ServerRequestInterface $request, string $returnUrl): ?string
    {
        if (self::context($request) !== LoginContext::Frontend) {
            return null;
        }

        return $this->endpoint($request, 'logout', ['return_url' => $returnUrl]);
    }

    /**
     * The provider of the current session, if still available for the context.
     */
    public function provider(ServerRequestInterface $request): ?ProviderDefinition
    {
        $state = $this->state($request);
        $provider = $state !== null ? $this->providers->find($state->provider) : null;

        return $provider !== null && $provider->enabled && $provider->supports(self::context($request)) ? $provider : null;
    }

    public static function context(ServerRequestInterface $request): LoginContext
    {
        return ApplicationType::fromRequest($request)->isBackend() ? LoginContext::Backend : LoginContext::Frontend;
    }

    /**
     * @param array<string, string> $query
     */
    private function endpoint(ServerRequestInterface $request, string $action, array $query): ?string
    {
        $provider = $this->provider($request);
        if ($provider === null) {
            return null;
        }
        if (self::context($request) === LoginContext::Backend) {
            return (string) $this->backendUris->buildUriFromRoute($action === 'stepup' ? 'oidcauthentication_step_up' : 'oidcauthentication_account_action', ['provider' => $provider->identifier] + $query);
        }
        $site = $request->getAttribute('site');

        return $site instanceof Site ? $this->paths->url($request, $site, $provider, $action, $query) : null;
    }
}
