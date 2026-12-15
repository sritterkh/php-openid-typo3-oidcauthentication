<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Frontend;

use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Session\SessionStore;
use Sritterkh\OidcAuthentication\StepUp\StepUp;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Renders the content element "oidcauthentication_login": login buttons, or the account actions and logout for logged-in
 * users. Templates can be overridden with the TypoScript settings templateRootPaths, partialRootPaths, layoutRootPaths.
 */
final class LoginContentElement
{
    private ?ContentObjectRenderer $cObj = null;

    public function __construct(
        private readonly LoginButtons $buttons,
        private readonly SessionStore $sessions,
        private readonly StepUp $stepUp,
        private readonly ViewFactoryInterface $viewFactory,
    ) {}

    public function setContentObjectRenderer(ContentObjectRenderer $cObj): void
    {
        $this->cObj = $cObj;
    }

    /**
     * @param array<array-key, mixed> $configuration
     */
    #[AsAllowedCallable]
    public function render(string $content, array $configuration, ServerRequestInterface $request): string
    {
        $paths = static fn(string $key, string $default): array => [0 => $default] + (\is_array($configuration[$key . '.'] ?? null) ? array_filter($configuration[$key . '.'], static fn(mixed $path): bool => \is_string($path) && $path !== '') : []);
        $view = $this->viewFactory->create(new ViewFactoryData(
            templateRootPaths: $paths('templateRootPaths', 'EXT:oidcauthentication/Resources/Private/Templates/Frontend'),
            partialRootPaths: $paths('partialRootPaths', 'EXT:oidcauthentication/Resources/Private/Partials/Frontend'),
            layoutRootPaths: $paths('layoutRootPaths', 'EXT:oidcauthentication/Resources/Private/Layouts/Frontend'),
            request: $request,
        ));

        $loggedIn = $this->sessions->userUid($request, LoginContext::Frontend) > 0;
        $currentPage = (string) $request->getUri()->withQuery('');
        $actions = [];
        if ($loggedIn && $this->stepUp->supportsAccountActions($request)) {
            foreach (['UPDATE_PASSWORD' => 'updatePassword', 'webauthn-register-passwordless' => 'registerPasskey', 'CONFIGURE_TOTP' => 'configureTotp', 'UPDATE_PROFILE' => 'updateProfile'] as $action => $label) {
                $actions[] = ['name' => $action, 'label' => $label, 'url' => $this->stepUp->accountActionUrl($request, $action, $currentPage)];
            }
        }
        $query = $request->getQueryParams();

        $view->assignMultiple([
            'data' => $this->cObj !== null ? $this->cObj->data : [],
            'loggedIn' => $loggedIn,
            'providers' => $loggedIn ? [] : $this->buttons->forRequest($request),
            'actions' => $actions,
            'logoutUrl' => ($loggedIn ? $this->stepUp->logoutUrl($request, $currentPage) : null) ?? $currentPage . '?logintype=logout',
            'error' => \is_string($query['oidcauthentication_error'] ?? null) && preg_match('/^[a-z_.]{1,64}$/', $query['oidcauthentication_error']) === 1 ? $query['oidcauthentication_error'] : null,
            'actionStatus' => \is_string($query['oidcauthentication_action_status'] ?? null) && \in_array($query['oidcauthentication_action_status'], ['success', 'cancelled', 'error'], true) ? $query['oidcauthentication_action_status'] : null,
        ]);

        return $view->render('Login');
    }
}
