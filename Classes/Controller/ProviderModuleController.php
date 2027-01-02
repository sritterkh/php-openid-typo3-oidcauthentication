<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Sritterkh\OAuth\Security\Finding;
use Sritterkh\OidcAuthentication\Authentication\PasswordLoginPolicy;
use Sritterkh\OidcAuthentication\Backend\ProviderAssessment;
use Sritterkh\OidcAuthentication\Backend\ProviderPresets;
use Sritterkh\OidcAuthentication\Backend\RedirectUris;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\OidcAuthentication\Configuration\RecordProviderSource;
use Throwable;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\Buttons\LinkButton;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use ValueError;

/**
 * Backend module "OpenID Connect": providers, presets for new providers, connection test and security assessment.
 */
#[AsController]
final class ProviderModuleController
{
    public function __construct(
        private readonly ModuleTemplateFactory $moduleTemplates,
        private readonly ProviderRepository $providers,
        private readonly ProviderPresets $presets,
        private readonly ProviderAssessment $assessment,
        private readonly RedirectUris $redirectUris,
        private readonly PasswordLoginPolicy $passwordLogin,
        private readonly UriBuilder $uriBuilder,
        private readonly IconFactory $icons,
        private readonly ExtensionConfiguration $configuration,
    ) {}

    public function indexAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->providers->reset();
        $providers = [];
        foreach ($this->providers->all() as $provider) {
            $providers[] = [
                'definition' => $provider,
                'icon' => 'oidcauthentication-provider-' . $provider->type->value,
                'contexts' => \array_map(static fn(LoginContext $context): string => $context->value, $provider->contexts),
                'showUrl' => (string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers.show', ['provider' => $provider->identifier]),
                'editUrl' => $provider->recordUid !== null ? $this->editUrl($request, $provider->recordUid) : null,
            ];
        }
        $backendProviders = $this->providers->forContext(LoginContext::Backend);

        $view = $this->moduleTemplate($request);
        $this->addButton($view, (string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers.new'), 'actions-plus', 'module.button.add');

        return $view->assignMultiple([
            'providers' => $providers,
            'errors' => $this->providers->errors(),
            'passwordLogin' => $this->passwordLogin->mode(),
            'lockoutRisk' => $this->passwordLogin->mode() !== PasswordLoginPolicy::ALLOWED && $backendProviders === [],
            'newUrl' => (string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers.new'),
            'bareIdUrl' => $this->newRecordUrl($request, 'bare_id'),
            'showBareIdPromotion' => $this->showBareIdPromotion(),
        ])->renderResponse('ProviderModule/Index');
    }

    public function newAction(ServerRequestInterface $request): ResponseInterface
    {
        $presets = [];
        foreach ($this->presets->all() as $preset) {
            $presets[] = [
                'preset' => $preset,
                'type' => $preset->type->value,
                'icon' => $preset->icon(),
                'description' => $preset->descriptionKey(),
                'url' => $this->newRecordUrl($request, $preset->type->value),
            ];
        }

        $view = $this->moduleTemplate($request);
        $this->addButton($view, (string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers'), 'actions-view-go-back', 'module.button.back');

        return $view->assignMultiple([
            'presets' => $presets,
        ])->renderResponse('ProviderModule/New');
    }

    public function showAction(ServerRequestInterface $request): ResponseInterface
    {
        $identifier = $request->getQueryParams()['provider'] ?? null;
        $provider = \is_string($identifier) ? $this->providers->find($identifier) : null;
        if ($provider === null) {
            return new RedirectResponse((string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers'), 303);
        }

        $redirectUris = $this->redirectUris->forProvider($provider, $request);
        $assessment = $redirectUris !== [] ? $this->assessment->assess($provider, $redirectUris[0]['uri']) : null;
        $report = $assessment['report'] ?? null;

        $view = $this->moduleTemplate($request);
        $this->addButton($view, (string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers'), 'actions-view-go-back', 'module.button.back');
        if ($provider->recordUid !== null) {
            $this->addButton($view, $this->editUrl($request, $provider->recordUid), 'actions-open', 'module.button.edit');
        }

        return $view->assignMultiple([
            'provider' => $provider,
            'icon' => 'oidcauthentication-provider-' . $provider->type->value,
            'readOnly' => $provider->isReadOnly(),
            'contexts' => \array_map(static fn(LoginContext $context): string => $context->value, $provider->contexts),
            'redirectUris' => $redirectUris,
            'assessment' => $assessment,
            'negotiated' => isset($assessment['negotiated']) ? $assessment['negotiated']->describe() : null,
            'findings' => $report !== null ? \array_map(self::finding(...), $report->findings) : [],
            'grade' => $report?->grade(),
            'score' => $report?->score,
            'gradeSeverity' => $report !== null ? self::severity($report->rating->value) : null,
        ])->renderResponse('ProviderModule/Show');
    }

    /**
     * The Bare.ID section can be hidden with the extension setting "showBareIdPromotion".
     */
    private function showBareIdPromotion(): bool
    {
        try {
            $value = $this->configuration->get('oidcauthentication', 'showBareIdPromotion');
        } catch (Throwable) {
            return true;
        }

        return !\in_array($value, [false, 0, '0', ''], true);
    }

    private function moduleTemplate(ServerRequestInterface $request): ModuleTemplate
    {
        $view = $this->moduleTemplates->create($request);
        $view->setTitle('OpenID Connect');

        return $view;
    }

    private function addButton(ModuleTemplate $view, string $url, string $icon, string $label): void
    {
        $buttonBar = $view->getDocHeaderComponent()->getButtonBar();
        $button = self::linkButton($buttonBar);
        $buttonBar->addButton(
            $button
                ->setHref($url)
                ->setTitle(self::translate($label))
                ->setShowLabelText(true)
                ->setIcon($this->icons->getIcon($icon, IconSize::SMALL)),
            ButtonBar::BUTTON_POSITION_LEFT,
        );
    }

    /**
     * TYPO3 14 creates buttons with the ComponentFactory; TYPO3 13 only has ButtonBar::makeLinkButton().
     */
    private static function linkButton(ButtonBar $buttonBar): LinkButton
    {
        $factoryClass = 'TYPO3\\CMS\\Backend\\Template\\Components\\ComponentFactory';
        if (class_exists($factoryClass)) {
            $factory = GeneralUtility::getContainer()->get($factoryClass);
            $button = \is_object($factory) && method_exists($factory, 'createLinkButton') ? $factory->createLinkButton() : null;
            if ($button instanceof LinkButton) {
                return $button;
            }
        }

        return $buttonBar->makeLinkButton();
    }

    private function newRecordUrl(ServerRequestInterface $request, string $type): string
    {
        $preset = $this->presets->get($type);
        $defaults = $preset !== null ? $preset->defaults : [];

        return (string) $this->uriBuilder->buildUriFromRoute('record_edit', [
            'edit' => [RecordProviderSource::TABLE => [0 => 'new']],
            'defVals' => [RecordProviderSource::TABLE => $defaults],
            'returnUrl' => (string) $this->uriBuilder->buildUriFromRoute('oidcauthentication_providers'),
        ]);
    }

    private function editUrl(ServerRequestInterface $request, int $uid): string
    {
        return (string) $this->uriBuilder->buildUriFromRoute('record_edit', [
            'edit' => [RecordProviderSource::TABLE => [$uid => 'edit']],
            'returnUrl' => (string) $request->getUri(),
        ]);
    }

    /**
     * A finding of the security assessment with texts in the backend language; findings without translation keep the
     * English texts of the library.
     *
     * @return array{rating: string, severity: string, message: string, recommendation: string|null, reference: string|null}
     */
    private static function finding(Finding $finding): array
    {
        $recommendationKey = $finding->recommendationKey();

        return [
            'rating' => self::label('rating.' . $finding->rating->value, [], $finding->rating->value),
            'severity' => self::severity($finding->rating->value),
            'message' => self::label('finding.' . $finding->messageKey(), $finding->parameters, $finding->message),
            'recommendation' => $recommendationKey !== null ? self::label('finding.' . $recommendationKey . '.recommendation', $finding->parameters, (string) $finding->recommendation) : null,
            'reference' => $finding->reference,
        ];
    }

    /**
     * @param list<string> $parameters values for the "%s" placeholders
     */
    private static function label(string $key, array $parameters, string $fallback): string
    {
        $language = $GLOBALS['LANG'] ?? null;
        $label = $language instanceof \TYPO3\CMS\Core\Localization\LanguageService ? $language->sL('LLL:EXT:oidcauthentication/Resources/Private/Language/locallang_mod.xlf:' . $key) : '';
        if ($label === '') {
            return $fallback;
        }
        try {
            return $parameters === [] ? $label : vsprintf($label, $parameters);
        } catch (ValueError) {
            return $fallback; // a translation with other placeholders than the English text
        }
    }

    private static function severity(string $rating): string
    {
        return match ($rating) {
            'excellent', 'good' => 'success',
            'acceptable' => 'info',
            'weak' => 'warning',
            default => 'danger',
        };
    }

    private static function translate(string $key): string
    {
        $language = $GLOBALS['LANG'] ?? null;

        return $language instanceof \TYPO3\CMS\Core\Localization\LanguageService ? $language->sL('LLL:EXT:oidcauthentication/Resources/Private/Language/locallang_mod.xlf:' . $key) : $key;
    }
}
