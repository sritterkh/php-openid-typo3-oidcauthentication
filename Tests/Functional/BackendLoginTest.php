<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Sritterkh\OAuthTestKit\Provider\FakeOpenIdProvider;
use Sritterkh\OidcAuthentication\Authentication\OidcAuthenticationService;
use Sritterkh\OidcAuthentication\Authentication\PasswordLoginPolicy;
use Sritterkh\OidcAuthentication\Authentication\ProvideLoginRequestToken;
use Sritterkh\OidcAuthentication\Http\BackendLoginCompletion;
use Sritterkh\OidcAuthentication\Http\BackendLoginEndpoint;
use Sritterkh\OidcAuthentication\Http\CookieTransactionStore;
use Sritterkh\OidcAuthentication\Http\LoginRequest;
use Sritterkh\OidcAuthentication\LoginProvider\OpenIdConnectLoginProvider;
use Sritterkh\OidcAuthentication\Provisioning\IdentityRepository;
use Sritterkh\OidcAuthentication\Provisioning\RecordValue;
use Sritterkh\OidcAuthentication\Provisioning\UserProvisioner;
use Sritterkh\OidcAuthentication\Tests\Functional\Fixtures\Extensions\OidcauthenticationTest\TestProvider;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(BackendLoginEndpoint::class)]
#[CoversClass(BackendLoginCompletion::class)]
#[CoversClass(OpenIdConnectLoginProvider::class)]
#[CoversClass(PasswordLoginPolicy::class)]
#[CoversClass(OidcAuthenticationService::class)]
#[CoversClass(ProvideLoginRequestToken::class)]
#[CoversClass(CookieTransactionStore::class)]
#[CoversClass(LoginRequest::class)]
#[CoversClass(UserProvisioner::class)]
#[CoversClass(IdentityRepository::class)]
#[CoversClass(RecordValue::class)]
final class BackendLoginTest extends FunctionalTestCase
{
    use BackendRequestTrait;

    private const BASE = 'https://website.test';

    protected array $testExtensionsToLoad = [
        __DIR__ . '/../..',
        __DIR__ . '/Fixtures/Extensions/oidcauthentication_test',
    ];

    protected array $coreExtensionsToLoad = ['frontend'];

    private FakeOpenIdProvider $provider;

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance = [
            'EXTENSIONS' => ['oidcauthentication' => ['providersFile' => __DIR__ . '/Fixtures/providers.yaml', 'backendPasswordLogin' => 'allowed']],
        ];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/be_groups.csv');
        $this->get(CacheManager::class)->getCache('oidcauthentication')->flush();

        $this->provider = TestProvider::reset()
            ->registerClient('typo3', 'a-client-secret-with-at-least-32-bytes!', [
                self::BASE . '/typo3/oidcauthentication/staff/callback',
                self::BASE . '/typo3/oidcauthentication/strict/callback',
                self::BASE . '/typo3/oidcauthentication/company/callback',
                self::BASE . '/typo3/oidcauthentication/gated/callback',
                self::BASE . '/_oidcauthentication/company/callback',
            ])
            ->addUser('bob', ['email' => 'bob@example.org', 'email_verified' => true, 'preferred_username' => 'bob', 'name' => 'Bob Example']);
    }

    #[Test]
    public function aBackendLoginCreatesAnEditorAndStartsASession(): void
    {
        $response = $this->login('staff');

        self::assertSame(303, $response->getStatusCode(), (string) $response->getBody());
        self::assertStringStartsWith('/typo3/main', $response->getHeaderLine('Location'));
        self::assertStringContainsString('be_typo_user=', $response->getHeaderLine('Set-Cookie'));

        $users = $this->rows('be_users');
        self::assertCount(1, $users);
        self::assertSame('bob', $users[0]['username']);
        self::assertSame('1', $users[0]['usergroup']);
        self::assertSame(0, RecordValue::int($users[0], 'admin'), 'never an administrator');
        self::assertSame('backend', $this->rows(IdentityRepository::TABLE)[0]['context']);
    }

    #[Test]
    public function requiredAuthenticationStrengthIsEnforced(): void
    {
        $response = $this->login('strict');
        self::assertStringContainsString('oidcauthentication_error=security.authentication_requirement_not_met', $response->getHeaderLine('Location'));
        self::assertSame([], $this->rows('be_users'));

        $this->provider->achieveAcr('phr');
        self::assertStringStartsWith('/typo3/main', $this->login('strict')->getHeaderLine('Location'));
    }

    #[Test]
    public function accessConditionsDecideWhoMayEnterTheBackend(): void
    {
        $response = $this->login('gated');
        self::assertStringContainsString('oidcauthentication_error=access_denied', $response->getHeaderLine('Location'), 'bob is no editor');
        self::assertSame([], $this->rows('be_users'));

        $this->provider->addUser('bob', ['email' => 'bob@example.org', 'email_verified' => false, 'preferred_username' => 'bob', 'groups' => ['editors']]);
        self::assertStringContainsString('oidcauthentication_error=access_denied', $this->login('gated')->getHeaderLine('Location'), 'all conditions must be met');

        $this->provider->addUser('bob', ['email' => 'bob@example.org', 'email_verified' => true, 'preferred_username' => 'bob', 'groups' => ['editors']]);
        self::assertStringStartsWith('/typo3/main', $this->login('gated')->getHeaderLine('Location'));
        self::assertSame('1', $this->rows('be_users')[0]['usergroup']);
    }

    #[Test]
    public function frontendTransactionsCannotCompleteBackendLogins(): void
    {
        $this->writeSiteConfiguration();
        $response = $this->executeFrontendSubRequest(new InternalRequest(self::BASE . '/_oidcauthentication/company/login'));
        self::assertSame(303, $response->getStatusCode());
        self::assertSame(1, preg_match('/oidcauthentication_tx=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $cookie));

        // The frontend login has none of the backend's requirements; its response is sent to the backend endpoint.
        $frontendCallback = $this->provider->authorize($response->getHeaderLine('Location'), 'bob');
        $backendCallback = str_replace('/_oidcauthentication/', '/typo3/oidcauthentication/', $frontendCallback);

        $response = $this->executeBackendRequest($backendCallback, [CookieTransactionStore::COOKIE => $cookie[1]]);

        self::assertStringContainsString('oidcauthentication_error=security.invalid_response', $response->getHeaderLine('Location'));
        self::assertSame([], $this->rows('be_users'));
    }

    #[Test]
    public function failedLoginsReturnToTheLoginScreenWithAnError(): void
    {
        [$authorizationUrl, $cookie] = $this->startLogin('staff');

        $response = $this->executeBackendRequest($this->provider->deny($authorizationUrl), [CookieTransactionStore::COOKIE => $cookie]);

        self::assertStringContainsString('/typo3/login?loginProvider=oidcauthentication&oidcauthentication_error=protocol.access_denied', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function unknownAndFrontendOnlyProvidersAreNotFound(): void
    {
        self::assertSame(404, $this->executeBackendRequest(self::BASE . '/typo3/oidcauthentication/unknown/login')->getStatusCode());
        self::assertSame(404, $this->executeBackendRequest(self::BASE . '/typo3/oidcauthentication/linkonly/login')->getStatusCode());
    }

    #[Test]
    public function theLoginScreenOffersTheBackendProviders(): void
    {
        $response = $this->executeBackendRequest(self::BASE . '/typo3/login?loginProvider=oidcauthentication&oidcauthentication_error=user_not_linked');
        $html = (string) $response->getBody();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('href="' . self::BASE . '/typo3/oidcauthentication/staff/login"', $html);
        self::assertStringContainsString('Sign in with Staff ID', $html);
        self::assertStringContainsString('data-oidcauthentication-provider="company"', $html);
        self::assertStringNotContainsString('data-oidcauthentication-provider="linkonly"', $html, 'frontend-only providers are not offered');
        self::assertStringContainsString('is not linked to a TYPO3 user', $html);
    }

    #[Test]
    public function passwordLoginsCanBeDisabledGloballyOrPerGroup(): void
    {
        $policy = $this->get(PasswordLoginPolicy::class);
        $user = static fn(string $groups): array => ['uid' => 5, 'usergroup' => $groups];

        self::assertTrue($policy->allowsPasswordLogin($user('2')));

        self::passwordLoginMode('groups');
        self::assertTrue($policy->allowsPasswordLogin($user('1')));
        self::assertTrue($policy->allowsPasswordLogin($user('')));
        self::assertFalse($policy->allowsPasswordLogin($user('1,2')));
        self::assertFalse($policy->allowsPasswordLogin($user('3')), 'through subgroups');

        self::passwordLoginMode('disabled');
        self::assertFalse($policy->allowsPasswordLogin($user('1')));
    }

    #[Test]
    public function theAuthenticationServiceRefusesForbiddenPasswordLogins(): void
    {
        self::passwordLoginMode('groups');
        $service = new OidcAuthenticationService();
        $request = new \TYPO3\CMS\Core\Http\ServerRequest(self::BASE . '/typo3/login');
        $authentication = self::createStub(\TYPO3\CMS\Core\Authentication\BackendUserAuthentication::class);

        $service->initAuth('authUserBE', ['status' => 'login', 'uname' => 'x', 'uident' => 'y'], ['request' => $request, 'db_user' => ['table' => 'be_users']], $authentication);
        self::assertSame(0, $service->authUser(['uid' => 5, 'usergroup' => '2']));
        self::assertSame(100, $service->authUser(['uid' => 5, 'usergroup' => '1']));

        $service->initAuth('authUserFE', ['status' => 'login', 'uname' => 'x', 'uident' => 'y'], ['request' => $request, 'db_user' => ['table' => 'fe_users']], $authentication);
        self::assertSame(100, $service->authUser(['uid' => 5, 'usergroup' => '2']), 'frontend logins are not affected');
        self::assertFalse($service->getUser());
    }

    private function login(string $provider): ResponseInterface
    {
        [$authorizationUrl, $cookie] = $this->startLogin($provider);

        return $this->executeBackendRequest($this->provider->authorize($authorizationUrl, 'bob'), [CookieTransactionStore::COOKIE => $cookie]);
    }

    /**
     * @return array{string, string}
     */
    private function startLogin(string $provider): array
    {
        $response = $this->executeBackendRequest(self::BASE . '/typo3/oidcauthentication/' . $provider . '/login');
        self::assertSame(303, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame(1, preg_match('/oidcauthentication_tx=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $cookie));

        return [$response->getHeaderLine('Location'), $cookie[1]];
    }

    private static function passwordLoginMode(string $mode): void
    {
        $configuration = \is_array($GLOBALS['TYPO3_CONF_VARS'] ?? null) ? $GLOBALS['TYPO3_CONF_VARS'] : [];
        $GLOBALS['TYPO3_CONF_VARS'] = array_replace_recursive($configuration, ['EXTENSIONS' => ['oidcauthentication' => ['backendPasswordLogin' => $mode]]]);
    }

    private function writeSiteConfiguration(): void
    {
        $directory = $this->instancePath . '/typo3conf/sites/website';
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/pages.csv');
        file_put_contents($directory . '/config.yaml', \Symfony\Component\Yaml\Yaml::dump([
            'rootPageId' => 1,
            'base' => self::BASE . '/',
            'dependencies' => ['oidcauthentication/frontend'],
            'languages' => [['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/']],
        ], 10));
        $this->get(CacheManager::class)->getCache('core')->flush();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $table): array
    {
        $queryBuilder = $this->get(ConnectionPool::class)->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder->select('*')->from($table)->orderBy('uid')->executeQuery()->fetchAllAssociative();
    }
}
