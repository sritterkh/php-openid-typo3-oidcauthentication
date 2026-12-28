<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Sritterkh\OAuthTestKit\Provider\FakeOpenIdProvider;
use Sritterkh\OidcAuthentication\Controller\BackendAccountController;
use Sritterkh\OidcAuthentication\Frontend\LoginButtons;
use Sritterkh\OidcAuthentication\Frontend\LoginContentElement;
use Sritterkh\OidcAuthentication\Http\AccountAction;
use Sritterkh\OidcAuthentication\Http\BackendLoginCompletion;
use Sritterkh\OidcAuthentication\Http\BackendLoginEndpoint;
use Sritterkh\OidcAuthentication\Http\ContinuationHandler;
use Sritterkh\OidcAuthentication\Http\ContinuationRequest;
use Sritterkh\OidcAuthentication\Http\CookieTransactionStore;
use Sritterkh\OidcAuthentication\Http\FlowStarter;
use Sritterkh\OidcAuthentication\Http\FrontendAccountEndpoint;
use Sritterkh\OidcAuthentication\Http\FrontendLoginEndpoint;
use Sritterkh\OidcAuthentication\Http\FrontendPaths;
use Sritterkh\OidcAuthentication\Http\PendingTransaction;
use Sritterkh\OidcAuthentication\Session\AuthenticationState;
use Sritterkh\OidcAuthentication\Session\SessionStore;
use Sritterkh\OidcAuthentication\StepUp\StepUp;
use Sritterkh\OidcAuthentication\StepUp\StepUpRequirement;
use Sritterkh\OidcAuthentication\Tests\Functional\Fixtures\Extensions\OidcauthenticationTest\TestProvider;
use Sritterkh\OidcAuthentication\ViewHelpers\Account\ActionUrlViewHelper;
use Sritterkh\OidcAuthentication\ViewHelpers\LoginProvidersViewHelper;
use Sritterkh\OidcAuthentication\ViewHelpers\StepUp\Requirement;
use Sritterkh\OidcAuthentication\ViewHelpers\StepUp\SatisfiedViewHelper;
use Sritterkh\OidcAuthentication\ViewHelpers\StepUp\UrlViewHelper;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(FrontendPaths::class)]
#[CoversClass(FrontendLoginEndpoint::class)]
#[CoversClass(FrontendAccountEndpoint::class)]
#[CoversClass(BackendLoginEndpoint::class)]
#[CoversClass(BackendLoginCompletion::class)]
#[CoversClass(BackendAccountController::class)]
#[CoversClass(ContinuationHandler::class)]
#[CoversClass(ContinuationRequest::class)]
#[CoversClass(FlowStarter::class)]
#[CoversClass(PendingTransaction::class)]
#[CoversClass(AccountAction::class)]
#[CoversClass(SessionStore::class)]
#[CoversClass(AuthenticationState::class)]
#[CoversClass(StepUp::class)]
#[CoversClass(StepUpRequirement::class)]
#[CoversClass(LoginButtons::class)]
#[CoversClass(LoginContentElement::class)]
#[CoversClass(LoginProvidersViewHelper::class)]
#[CoversClass(UrlViewHelper::class)]
#[CoversClass(SatisfiedViewHelper::class)]
#[CoversClass(ActionUrlViewHelper::class)]
#[CoversClass(Requirement::class)]
final class AccountFeaturesTest extends FunctionalTestCase
{
    use BackendRequestTrait;

    private const BASE = 'https://website.test';

    protected array $testExtensionsToLoad = [
        __DIR__ . '/../..',
        __DIR__ . '/Fixtures/Extensions/oidcauthentication_test',
    ];

    protected array $coreExtensionsToLoad = ['frontend', 'fluid'];

    private FakeOpenIdProvider $provider;

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance = [
            'EXTENSIONS' => ['oidcauthentication' => ['providersFile' => __DIR__ . '/Fixtures/providers.yaml']],
        ];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/content.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/be_groups.csv');
        $this->writeSiteConfiguration();
        $this->get(CacheManager::class)->getCache('oidcauthentication')->flush();

        $callbacks = [];
        foreach (['company', 'kc'] as $provider) {
            $callbacks[] = self::BASE . '/_oidcauthentication/' . $provider . '/callback';
            $callbacks[] = self::BASE . '/anmelden/' . $provider . '/callback';
            $callbacks[] = self::BASE . '/typo3/oidcauthentication/' . $provider . '/callback';
        }
        $this->provider = TestProvider::reset()
            ->registerClient('typo3', 'a-client-secret-with-at-least-32-bytes!', $callbacks)
            ->addUser('alice', ['email' => 'alice@example.org', 'email_verified' => true, 'preferred_username' => 'alice'])
            ->addUser('mallory', ['preferred_username' => 'mallory']);
    }

    #[Test]
    public function thePathSegmentIsConfigurablePerSite(): void
    {
        $this->writeSiteConfiguration(['pathSegment' => 'anmelden']);

        $response = $this->frontend('/anmelden/company/login?return_url=/account');
        self::assertSame(303, $response->getStatusCode());
        self::assertSame(1, preg_match('/oidcauthentication_tx=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $cookie));
        self::assertNotSame(303, $this->frontend('/_oidcauthentication/company/login')->getStatusCode());

        $callback = $this->provider->authorize($response->getHeaderLine('Location'), 'alice');
        self::assertStringStartsWith(self::BASE . '/anmelden/company/callback?', $callback, 'the redirect URI uses the segment');
        self::assertSame('/account', $this->frontend($callback, [CookieTransactionStore::COOKIE => $cookie[1]])->getHeaderLine('Location'));
    }

    #[Test]
    public function invalidSegmentsFallBackToTheDefault(): void
    {
        $this->writeSiteConfiguration(['pathSegment' => '../x']);

        self::assertSame(303, $this->frontend('/_oidcauthentication/company/login')->getStatusCode());
    }

    #[Test]
    public function theContentElementOffersTheProvidersAndTheAccountAfterLogin(): void
    {
        $html = (string) $this->frontend('/')->getBody();
        self::assertStringContainsString('data-oidcauthentication-provider="company"', $html);
        self::assertStringContainsString('oidcauthentication-login__button--keycloak', $html);
        self::assertStringContainsString('href="' . self::BASE . '/_oidcauthentication/kc/login?return_url=' . rawurlencode(self::BASE . '/') . '"', $html);
        self::assertStringContainsString('class="vh-login" href="' . self::BASE . '/_oidcauthentication/company/login?return_url=%2Faccount"', $html);
        self::assertStringContainsString('<span class="vh-satisfied">no</span>', $html);

        $session = $this->login('kc');
        $html = (string) $this->frontend('/', $session)->getBody();
        self::assertStringNotContainsString('data-oidcauthentication-provider="company"', $html);
        self::assertStringContainsString('data-oidcauthentication-action="UPDATE_PASSWORD"', $html);
        self::assertStringContainsString('href="' . self::BASE . '/_oidcauthentication/kc/logout?return_url=', $html, 'logout ends the session at the provider too');
        self::assertStringContainsString('class="vh-action" href="' . self::BASE . '/_oidcauthentication/kc/action?name=UPDATE_PASSWORD&amp;return_url=%2Faccount"', $html);
        self::assertStringContainsString('class="vh-stepup" href="' . self::BASE . '/_oidcauthentication/kc/stepup?acr=phr&amp;max_age=300&amp;return_url=%2Fsecure"', $html);
    }

    #[Test]
    public function stepUpRaisesTheAuthenticationOfTheSession(): void
    {
        $session = $this->login('company');
        $this->provider->achieveAcr('phr');

        $response = $this->frontend('/_oidcauthentication/company/stepup?acr=phr&return_url=/secure', $session);
        self::assertSame(303, $response->getStatusCode());
        $cookies = $session + $this->transactionCookie($response);

        $response = $this->frontend($this->provider->authorize($response->getHeaderLine('Location'), 'alice'), $cookies);
        self::assertSame('/secure', $response->getHeaderLine('Location'));
        self::assertStringNotContainsString('fe_typo_user=', $response->getHeaderLine('Set-Cookie'), 'the session is kept');

        self::assertStringContainsString('<span class="vh-satisfied">yes</span>', (string) $this->frontend('/', $session)->getBody());
    }

    #[Test]
    public function stepUpsByAnotherUserAreRejected(): void
    {
        $session = $this->login('company');

        $response = $this->frontend('/_oidcauthentication/company/stepup?max_age=0&return_url=/secure', $session);
        $response = $this->frontend($this->provider->authorize($response->getHeaderLine('Location'), 'mallory'), $session + $this->transactionCookie($response));

        self::assertSame('/secure?oidcauthentication_error=session_mismatch', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function stepUpsNeedASessionAndValidRequirements(): void
    {
        self::assertSame('/secure?oidcauthentication_error=not_logged_in', $this->frontend('/_oidcauthentication/company/stepup?return_url=/secure')->getHeaderLine('Location'));

        $session = $this->login('company');
        self::assertSame('/secure?oidcauthentication_error=invalid_request', $this->frontend('/_oidcauthentication/company/stepup?max_age=x&return_url=/secure', $session)->getHeaderLine('Location'));
        self::assertSame('/a?oidcauthentication_error=action_not_supported', $this->frontend('/_oidcauthentication/company/action?name=UPDATE_PASSWORD&return_url=/a', $session)->getHeaderLine('Location'), 'not a Keycloak provider');
    }

    #[Test]
    public function accountActionsAreRequestedWithKcActionAndReportTheirStatus(): void
    {
        $session = $this->login('kc');

        $response = $this->frontend('/_oidcauthentication/kc/action?name=UPDATE_PASSWORD&return_url=/account', $session);
        self::assertStringContainsString('kc_action=UPDATE_PASSWORD', $response->getHeaderLine('Location'));
        $callback = $this->provider->authorize($response->getHeaderLine('Location'), 'alice') . '&kc_action_status=success';

        $response = $this->frontend($callback, $session + $this->transactionCookie($response));
        self::assertSame('/account?oidcauthentication_action=UPDATE_PASSWORD&oidcauthentication_action_status=success', $response->getHeaderLine('Location'));

        $response = $this->frontend('/_oidcauthentication/kc/action?name=CONFIGURE_TOTP&return_url=/account', $session);
        $callback = $this->provider->deny($response->getHeaderLine('Location')) . '&kc_action_status=cancelled';
        $response = $this->frontend($callback, $session + $this->transactionCookie($response));
        self::assertSame('/account?oidcauthentication_action=CONFIGURE_TOTP&oidcauthentication_action_status=cancelled', $response->getHeaderLine('Location'));

        self::assertSame('/account?oidcauthentication_error=action_not_supported', $this->frontend('/_oidcauthentication/kc/action?name=' . rawurlencode('<script>') . '&return_url=/account', $session)->getHeaderLine('Location'));
    }

    #[Test]
    public function backendUsersCanStepUpAndUseAccountActions(): void
    {
        [$authorizationUrl, $transaction] = $this->backendStart('/typo3/oidcauthentication/kc/login');
        $response = $this->executeBackendRequest($this->provider->authorize($authorizationUrl, 'alice'), [CookieTransactionStore::COOKIE => $transaction]);
        self::assertSame(1, preg_match('/be_typo_user=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $session));
        $cookies = ['be_typo_user' => $session[1]];

        $links = $this->backendLinks($cookies);
        self::assertFalse($links['satisfied']);
        self::assertIsString($links['stepUp']);
        self::assertIsString($links['action']);
        self::assertStringContainsString('/typo3/oidcauthentication/step-up?token=', $links['stepUp']);

        $this->provider->achieveAcr('phr');
        $response = $this->executeBackendRequest(self::BASE . $links['stepUp'], $cookies);
        self::assertSame(303, $response->getStatusCode());
        $response = $this->executeBackendRequest($this->provider->authorize($response->getHeaderLine('Location'), 'alice'), $cookies + $this->transactionCookie($response));
        self::assertSame(self::BASE . '/typo3/done', $response->getHeaderLine('Location'));
        self::assertTrue($this->backendLinks($cookies)['satisfied']);

        $response = $this->executeBackendRequest(self::BASE . $links['action'], $cookies);
        self::assertStringContainsString('kc_action=UPDATE_PASSWORD', $response->getHeaderLine('Location'));
        $response = $this->executeBackendRequest($this->provider->authorize($response->getHeaderLine('Location'), 'alice') . '&kc_action_status=success', $cookies + $this->transactionCookie($response));
        self::assertSame(self::BASE . '/typo3/done?oidcauthentication_action=UPDATE_PASSWORD&oidcauthentication_action_status=success', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function theStepUpApiWithoutAnOpenIdConnectSession(): void
    {
        // Frontend: without a session, step-up and account action links are empty.
        $html = (string) $this->frontend('/')->getBody();
        self::assertStringContainsString('class="vh-stepup" href=""', $html);
        self::assertStringContainsString('class="vh-action" href=""', $html);

        // Backend: a password session (no OpenID Connect state) offers neither.
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/be_users.csv');
        $this->setUpBackendUser(1);
        $links = $this->get(StepUp::class);
        $request = new \TYPO3\CMS\Core\Http\ServerRequest(self::BASE . '/typo3/main');
        $request = $request->withAttribute('applicationType', \TYPO3\CMS\Core\Core\SystemEnvironmentBuilder::REQUESTTYPE_BE);
        self::assertNull($links->state($request));
        self::assertFalse($links->isSatisfied($request, new StepUpRequirement()));
        self::assertNull($links->url($request, new StepUpRequirement(), '/'));
        self::assertNull($links->accountActionUrl($request, 'UPDATE_PASSWORD', '/'));
        self::assertFalse($links->supportsAccountActions($request));
        self::assertSame(['acr' => 'phr', 'max_age' => '60'], new StepUpRequirement(['phr'], 60)->toQuery());
        self::assertSame(['max_age' => '300'], StepUpRequirement::recentAuthentication()->toQuery());
    }

    /**
     * @return array<string, string> the frontend session cookie
     */
    private function login(string $provider): array
    {
        $response = $this->frontend('/_oidcauthentication/' . $provider . '/login');
        $response = $this->frontend($this->provider->authorize($response->getHeaderLine('Location'), 'alice'), $this->transactionCookie($response));
        self::assertSame(1, preg_match('/fe_typo_user=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $session), $response->getHeaderLine('Location'));

        return ['fe_typo_user' => $session[1]];
    }

    /**
     * @return array{string, string}
     */
    private function backendStart(string $path): array
    {
        $response = $this->executeBackendRequest(self::BASE . $path);
        self::assertSame(303, $response->getStatusCode());

        return [$response->getHeaderLine('Location'), $this->transactionCookie($response)[CookieTransactionStore::COOKIE]];
    }

    /**
     * @param array<string, string> $cookies
     *
     * @return array<string, mixed>
     */
    private function backendLinks(array $cookies): array
    {
        $data = json_decode((string) $this->executeBackendRequest(self::BASE . '/typo3/oidcauthentication-test/links', $cookies)->getBody(), true);
        self::assertIsArray($data);

        /** @var array<string, mixed> $data */
        return $data;
    }

    /**
     * @return array<string, string>
     */
    private function transactionCookie(ResponseInterface $response): array
    {
        self::assertSame(1, preg_match('/oidcauthentication_tx=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $cookie), 'transaction cookie');

        return [CookieTransactionStore::COOKIE => $cookie[1]];
    }

    /**
     * @param array<string, string> $cookies
     */
    private function frontend(string $url, array $cookies = []): ResponseInterface
    {
        $request = new InternalRequest(str_starts_with($url, 'http') ? $url : self::BASE . $url);

        return $this->executeFrontendSubRequest($request->withCookieParams($cookies));
    }

    /**
     * @param array<string, string> $frontendSettings
     */
    private function writeSiteConfiguration(array $frontendSettings = []): void
    {
        $directory = $this->instancePath . '/typo3conf/sites/website';
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }
        file_put_contents($directory . '/config.yaml', \Symfony\Component\Yaml\Yaml::dump([
            'rootPageId' => 1,
            'base' => self::BASE . '/',
            'dependencies' => ['oidcauthentication-test/page'],
            'settings' => ['oidcauthentication' => ['frontend' => $frontendSettings + ['providers' => ['company', 'kc']]]],
            'languages' => [['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/']],
        ], 10));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
    }
}
