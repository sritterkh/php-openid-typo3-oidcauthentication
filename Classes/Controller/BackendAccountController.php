<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\OidcAuthentication\Http\AccountAction;
use Sritterkh\OidcAuthentication\Http\BackendLoginEndpoint;
use Sritterkh\OidcAuthentication\Http\FlowStarter;
use Sritterkh\OidcAuthentication\Http\PendingTransaction;
use Sritterkh\OidcAuthentication\Http\Purpose;
use Sritterkh\OidcAuthentication\Http\ReturnUrl;
use Sritterkh\OidcAuthentication\Session\SessionStore;
use Sritterkh\OidcAuthentication\StepUp\StepUpRequirement;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;

/**
 * Starts step-ups and account actions for the logged-in backend user (routes "oidcauthentication_step_up" and
 * "oidcauthentication_account_action", protected by TYPO3's route tokens).
 */
#[AsController]
final class BackendAccountController
{
    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly SessionStore $sessions,
        private readonly FlowStarter $flows,
        private readonly BackendLoginEndpoint $endpoint,
        private readonly UriBuilder $uriBuilder,
    ) {}

    public function stepUpAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->start($request, Purpose::StepUp);
    }

    public function accountActionAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->start($request, Purpose::Action);
    }

    /**
     * Target of the continuation route; responses are handled by the middleware before, so this is only reached
     * when the route is called directly.
     */
    public function continueAction(): ResponseInterface
    {
        return new RedirectResponse((string) $this->uriBuilder->buildUriFromRoute('main'), 303);
    }

    private function start(ServerRequestInterface $request, Purpose $purpose): ResponseInterface
    {
        $query = $request->getQueryParams();
        $returnUrl = ReturnUrl::sanitize(\is_string($query['return_url'] ?? null) ? $query['return_url'] : null, $request->getUri(), (string) $this->uriBuilder->buildUriFromRoute('main'));
        $provider = $this->providers->find(\is_string($query['provider'] ?? null) ? $query['provider'] : '');
        $state = $this->sessions->read($request, LoginContext::Backend);
        if ($provider === null || !$provider->enabled || !$provider->supports(LoginContext::Backend)) {
            return new HtmlResponse('The login provider is not available.', 404);
        }
        if ($state === null || $state->issuer !== $provider->issuer()) {
            return new RedirectResponse(ReturnUrl::withError($returnUrl, 'not_logged_in'), 303);
        }

        if ($purpose === Purpose::StepUp) {
            $requirement = StepUpRequirement::fromQuery($query);
            if ($requirement === null) {
                return new RedirectResponse(ReturnUrl::withError($returnUrl, 'invalid_request'), 303);
            }

            return $this->flows->start($request, $provider, $this->endpoint->redirectUri($request, $provider), $requirement->authenticationRequest(), new PendingTransaction(Purpose::StepUp, $returnUrl), $returnUrl);
        }

        $action = \is_string($query['name'] ?? null) ? $query['name'] : '';
        if (!$provider->accountActions || !AccountAction::isValid($action)) {
            return new RedirectResponse(ReturnUrl::withError($returnUrl, 'action_not_supported'), 303);
        }

        return $this->flows->start($request, $provider, $this->endpoint->redirectUri($request, $provider), new AuthenticationRequest()->withParameter('kc_action', $action), new PendingTransaction(Purpose::Action, $returnUrl, $action), $returnUrl);
    }
}
