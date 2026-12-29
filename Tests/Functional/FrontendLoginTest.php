<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Sritterkh\Jose\Algorithm\SignatureAlgorithm;
use Sritterkh\Jose\Jwk\JwkSet;
use Sritterkh\Jose\WebToken\WebTokenKeyGenerator;
use Sritterkh\OAuthTestKit\Provider\FakeOpenIdProvider;
use Sritterkh\OidcAuthentication\Authentication\OidcAuthenticationService;
use Sritterkh\OidcAuthentication\Authentication\ProvideLoginRequestToken;
use Sritterkh\OidcAuthentication\Hooks\IdentityRecords;
use Sritterkh\OidcAuthentication\Http\CookieTransactionStore;
use Sritterkh\OidcAuthentication\Http\FrontendLoginCompletion;
use Sritterkh\OidcAuthentication\Http\FrontendLoginEndpoint;
use Sritterkh\OidcAuthentication\Http\LoginRequest;
use Sritterkh\OidcAuthentication\Http\ReturnUrl;
use Sritterkh\OidcAuthentication\Provisioning\IdentityRepository;
use Sritterkh\OidcAuthentication\Provisioning\RecordValue;
use Sritterkh\OidcAuthentication\Provisioning\UserProvisioner;
use Sritterkh\OidcAuthentication\Tests\Functional\Fixtures\Extensions\OidcauthenticationTest\TestProvider;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(FrontendLoginEndpoint::class)]
#[CoversClass(FrontendLoginCompletion::class)]
#[CoversClass(CookieTransactionStore::class)]
#[CoversClass(LoginRequest::class)]
#[CoversClass(ReturnUrl::class)]
#[CoversClass(OidcAuthenticationService::class)]
#[CoversClass(ProvideLoginRequestToken::class)]
#[CoversClass(UserProvisioner::class)]
#[CoversClass(IdentityRepository::class)]
#[CoversClass(RecordValue::class)]
#[CoversClass(IdentityRecords::class)]
final class FrontendLoginTest extends FunctionalTestCase
{
    private const BASE = 'https://website.test';

    /** Paths work in the monorepository, where the root package replaces sritterkh/typo3-oidcauthentication, and in the split. */
    protected array $testExtensionsToLoad = [
        __DIR__ . '/../..',
        __DIR__ . '/Fixtures/Extensions/oidcauthentication_test',
    ];

    protected array $coreExtensionsToLoad = ['frontend'];

    private FakeOpenIdProvider $provider;

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance = [
            'EXTENSIONS' => ['oidcauthentication' => ['providersFile' => __DIR__ . '/Fixtures/providers.yaml']],
        ];
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/pages.csv');
        $this->writeSiteConfiguration(['company', 'linkonly', 'byemail', 'synced', 'backendonly', 'gated', 'roles']);
        // Every test has its own provider with fresh keys; metadata and keys cached by earlier tests must not be used.
        $this->get(CacheManager::class)->getCache('oidcauthentication')->flush();

        $this->provider = TestProvider::reset()
            ->registerClient('typo3', 'a-client-secret-with-at-least-32-bytes!', [
                self::BASE . '/_oidcauthentication/company/callback',
                self::BASE . '/_oidcauthentication/linkonly/callback',
                self::BASE . '/_oidcauthentication/byemail/callback',
                self::BASE . '/_oidcauthentication/synced/callback',
                self::BASE . '/_oidcauthentication/gated/callback',
                self::BASE . '/_oidcauthentication/roles/callback',
            ])
            ->addUser('alice', [
                'email' => 'alice@example.org',
                'email_verified' => true,
                'given_name' => 'Alice',
                'family_name' => 'Example',
                'preferred_username' => 'alice',
                'groups' => ['members'],
            ]);
    }

    #[Test]
    public function aFirstLoginCreatesAndLogsInTheUser(): void
    {
        $response = $this->login('company', '/welcome');

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/welcome', $response->getHeaderLine('Location'));
        self::assertStringContainsString('fe_typo_user=', $response->getHeaderLine('Set-Cookie'));
        self::assertStringContainsString(CookieTransactionStore::COOKIE . '=; Max-Age=0', $response->getHeaderLine('Set-Cookie'), 'the transaction is consumed');

        $users = $this->rows('fe_users');
        self::assertCount(1, $users);
        self::assertSame('alice', $users[0]['username']);
        self::assertSame('alice@example.org', $users[0]['email']);
        self::assertSame('Alice', $users[0]['first_name']);
        self::assertSame(2, RecordValue::int($users[0], 'pid'));
        self::assertSame('1,2', $users[0]['usergroup'], 'default group and mapped group');

        $identities = $this->rows(IdentityRepository::TABLE);
        self::assertCount(1, $identities);
        self::assertSame('https://op.test', $identities[0]['issuer']);
        self::assertSame('alice', $identities[0]['subject']);
        self::assertSame(RecordValue::int($users[0], 'uid'), RecordValue::int($identities[0], 'user_uid'));
    }

    #[Test]
    public function laterLoginsReuseAndUpdateTheLinkedUser(): void
    {
        $this->login('company', '/');
        $this->provider->addUser('alice', ['email' => 'alice@new.example', 'email_verified' => true, 'preferred_username' => 'alice', 'groups' => []]);

        $response = $this->login('company', '/');

        self::assertSame(303, $response->getStatusCode());
        $users = $this->rows('fe_users');
        self::assertCount(1, $users);
        self::assertSame('alice@new.example', $users[0]['email']);
        self::assertSame('1,2', $users[0]['usergroup'], 'without group synchronisation, groups are only added');
    }

    #[Test]
    public function linkOnlyProvidersRefuseUnknownIdentities(): void
    {
        $response = $this->login('linkonly', '/account');

        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/account?oidcauthentication_error=user_not_linked', $response->getHeaderLine('Location'));
        self::assertStringNotContainsString('fe_typo_user=', $response->getHeaderLine('Set-Cookie'));
        self::assertSame([], $this->rows('fe_users'));
    }

    #[Test]
    public function accessConditionsDecideWhoMaySignIn(): void
    {
        self::assertSame('/account', $this->login('gated', '/account')->getHeaderLine('Location'), 'alice is a member');
        self::assertCount(1, $this->rows('fe_users'));

        // Without the group, neither a new nor an already linked user gets in.
        $this->provider->addUser('alice', ['preferred_username' => 'alice', 'groups' => ['guests']]);
        $response = $this->login('gated', '/account');

        self::assertSame('/account?oidcauthentication_error=access_denied', $response->getHeaderLine('Location'));
        self::assertStringNotContainsString('fe_typo_user=', $response->getHeaderLine('Set-Cookie'));
        self::assertCount(1, $this->rows('fe_users'));
    }

    #[Test]
    public function mappingsReadClaimsOfTheAccessTokenAndTheUserInfoResponse(): void
    {
        $this->provider
            ->issueJwtAccessTokens(['alice' => ['realm_access' => ['roles' => ['member', 'editor']]]])
            ->addUserInfoClaims('alice', ['locality' => 'Berlin']);

        self::assertSame('/account', $this->login('roles', '/account')->getHeaderLine('Location'));

        $user = $this->rows('fe_users')[0];
        self::assertSame('1,2', $user['usergroup'], 'the group mapped from the roles in the access token');
        self::assertSame('Berlin', $user['city'], 'the field mapped from the UserInfo response');
    }

    #[Test]
    public function accessConditionsOnTheAccessTokenRefuseUsersWithoutTheRole(): void
    {
        $this->provider->issueJwtAccessTokens(['alice' => ['realm_access' => ['roles' => ['guest']]]]);

        self::assertSame('/account?oidcauthentication_error=access_denied', $this->login('roles', '/account')->getHeaderLine('Location'));
        self::assertCount(0, $this->rows('fe_users'));
    }

    #[Test]
    public function administratorsLinkAndUnlinkIdentitiesManually(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/be_users.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('fe_users');
        $connection->insert('fe_users', ['pid' => 2, 'username' => 'existing', 'password' => 'x']);
        $existing = (int) $connection->lastInsertId();
        $connection->insert('fe_users', ['pid' => 2, 'username' => 'other', 'password' => 'x']);
        $other = (int) $connection->lastInsertId();

        // Link: as in the tab "Single sign-on" of the user record; the issuer comes from the provider.
        $this->dataHandler([
            'fe_users' => [$existing => ['tx_oidcauthentication_identities' => 'NEW1']],
            IdentityRepository::TABLE => ['NEW1' => ['pid' => 2, 'provider' => 'company', 'subject' => 'alice']],
        ]);
        $identities = $this->rows(IdentityRepository::TABLE);
        self::assertCount(1, $identities);
        self::assertSame(['frontend', 'https://op.test', $existing], [$identities[0]['context'], $identities[0]['issuer'], RecordValue::int($identities[0], 'user_uid')]);

        $this->login('company', '/');
        self::assertCount(2, $this->rows('fe_users'), 'the login used the linked user');

        // An identity belongs to one user only.
        $errors = $this->dataHandler([
            'fe_users' => [$other => ['tx_oidcauthentication_identities' => 'NEW2']],
            IdentityRepository::TABLE => ['NEW2' => ['pid' => 2, 'issuer' => 'https://op.test', 'subject' => 'alice']],
        ]);
        self::assertNotSame([], $errors);
        self::assertCount(1, $this->rows(IdentityRepository::TABLE));

        // Unlink: the next login is a first login again.
        $this->dataHandler([], [IdentityRepository::TABLE => [RecordValue::int($identities[0], 'uid') => ['delete' => 1]]]);
        self::assertSame([], $this->rows(IdentityRepository::TABLE));
        $this->login('company', '/');
        self::assertCount(3, $this->rows('fe_users'));
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @param array<string, array<int|string, array<string, mixed>>> $commands
     *
     * @return array<array-key, mixed> the error log
     */
    private function dataHandler(array $data, array $commands = []): array
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, $commands);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();

        return $dataHandler->errorLog;
    }

    #[Test]
    public function deniedLoginsReturnWithAnError(): void
    {
        [$authorizationUrl, $cookie] = $this->startLogin('company', '/account');

        $response = $this->request($this->provider->deny($authorizationUrl), $cookie);

        self::assertSame('/account?oidcauthentication_error=protocol.access_denied', $response->getHeaderLine('Location'));
        self::assertSame([], $this->rows('fe_users'));
    }

    /**
     * The parameters appended to return URLs are excluded from the cHash calculation; otherwise TYPO3 answers the
     * redirect after a failed login or an account action with "page not found".
     */
    #[Test]
    public function returnUrlsWithResultParametersAreNotRejectedForAMissingCacheHash(): void
    {
        foreach (['oidcauthentication_error=protocol.access_denied', 'oidcauthentication_action=UPDATE_PASSWORD&oidcauthentication_action_status=success'] as $query) {
            $response = $this->request(self::BASE . '/?' . $query);

            self::assertNotSame(404, $response->getStatusCode(), $query);
            self::assertStringNotContainsString('cHash', (string) $response->getBody(), $query);
        }
        self::assertSame(404, $this->request(self::BASE . '/?unknown=1')->getStatusCode(), 'other parameters still need a cHash');
    }

    #[Test]
    public function callbacksWithoutTheTransactionCookieAreRejected(): void
    {
        [$authorizationUrl] = $this->startLogin('company', '/account');

        $response = $this->request($this->provider->authorize($authorizationUrl));

        self::assertSame(self::BASE . '/?oidcauthentication_error=transaction.not_found', $response->getHeaderLine('Location'));
        self::assertSame([], $this->rows('fe_users'));
    }

    #[Test]
    public function foreignReturnUrlsAreReplacedByTheSiteBase(): void
    {
        $response = $this->login('company', 'https://attacker.example/');

        self::assertSame(self::BASE . '/', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function providersNotAvailableForTheFrontendOrSiteAreNotFound(): void
    {
        self::assertSame(404, $this->request(self::BASE . '/_oidcauthentication/backendonly/login')->getStatusCode());
        self::assertSame(404, $this->request(self::BASE . '/_oidcauthentication/unknown/login')->getStatusCode());

        $this->writeSiteConfiguration(['linkonly']);
        self::assertSame(404, $this->request(self::BASE . '/_oidcauthentication/company/login')->getStatusCode());
    }

    #[Test]
    public function pushedAuthorizationRequestsAreUsedWhenSupported(): void
    {
        [$authorizationUrl] = $this->startLogin('company', '/');

        parse_str((string) parse_url($authorizationUrl, \PHP_URL_QUERY), $query);
        self::assertSame(['client_id', 'request_uri'], array_keys($query), 'the browser only sees the request URI');
    }

    /**
     * A provider record from the backend module with the FAPI 2.0 profile: private_key_jwt, PAR with a signed
     * request object and DPoP-bound tokens.
     */
    #[Test]
    public function providerRecordsCanUseFapiWithRequestObjectsAndDpop(): void
    {
        $key = new WebTokenKeyGenerator()->generateSigningKey(SignatureAlgorithm::ES256, 'typo3-fapi');
        $this->provider->registerClient('typo3-fapi', null, [self::BASE . '/_oidcauthentication/fapi/callback'], new JwkSet($key)->toPublic());
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_oidcauthentication_provider')->insert('tx_oidcauthentication_provider', [
            'pid' => 0,
            'identifier' => 'fapi',
            'title' => 'FAPI',
            'issuer' => 'https://op.test',
            'client_id' => 'typo3-fapi',
            'authentication_method' => 'private_key_jwt',
            'client_key' => (string) json_encode($key->toArray()),
            'scopes' => 'profile email',
            'profiles' => 'fapi2-security',
            'pushed_authorization_requests' => 1,
            'request_objects' => 1,
            'dpop' => 'required',
        ]);
        $this->addFrontendMapping();
        $this->writeSiteConfiguration(['fapi']);

        $response = $this->login('fapi', '/');

        self::assertSame(303, $response->getStatusCode(), (string) $response->getBody());
        self::assertCount(1, $this->rows('fe_users'));
        self::assertSame('ES256', $this->provider->requestObjects[0]['header']['alg'] ?? null, 'the pushed request was a signed request object');
        self::assertArrayHasKey('dpop_jkt', $this->provider->requestObjects[0]['claims']);
        self::assertNotEmpty(array_filter($this->provider->dpopProofs, static fn(array $claims): bool => ($claims['htm'] ?? null) === 'POST'), 'the token request carried a DPoP proof');
    }

    /**
     * RFC 9101, section 5.2: without PAR, the provider fetches the signed request object from TYPO3.
     */
    #[Test]
    public function requestObjectsArePassedByReference(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('tx_oidcauthentication_provider')->insert('tx_oidcauthentication_provider', [
            'pid' => 0,
            'identifier' => 'byref',
            'title' => 'By reference',
            'issuer' => 'https://op.test',
            'client_id' => 'typo3',
            'authentication_method' => 'client_secret_basic',
            'client_secret' => 'a-client-secret-with-at-least-32-bytes!',
            'scopes' => 'profile email',
            'pushed_authorization_requests' => 0,
            'request_objects' => 2,
        ]);
        $this->addFrontendMapping();
        $this->provider->registerClient('typo3', 'a-client-secret-with-at-least-32-bytes!', [self::BASE . '/_oidcauthentication/byref/callback'])
            ->requireSignedRequestObjects()
            ->withMetadata(['pushed_authorization_request_endpoint' => null]);
        $fetched = [];
        $this->provider->fetchRequestObjectsWith(function (string $uri) use (&$fetched): ?string {
            $fetched[] = $uri;
            $response = $this->request($uri);

            return $response->getStatusCode() === 200 && $response->getHeaderLine('Content-Type') === 'application/oauth-authz-req+jwt' ? (string) $response->getBody() : null;
        });
        $this->writeSiteConfiguration(['byref']);

        [$authorizationUrl, $cookie] = $this->startLogin('byref', '/');
        parse_str((string) parse_url($authorizationUrl, \PHP_URL_QUERY), $query);
        $requestUri = $query['request_uri'] ?? null;
        self::assertIsString($requestUri);
        self::assertStringStartsWith(self::BASE . '/_oidcauthentication/byref/request-object?id=', $requestUri);
        $response = $this->request($this->provider->authorize($authorizationUrl, 'alice'), $cookie);

        self::assertSame(303, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([$requestUri], $fetched);
        self::assertSame('HS256', $this->provider->requestObjects[0]['header']['alg'] ?? null, 'signed with the client secret');
        self::assertCount(1, $this->rows('fe_users'));
        self::assertSame(404, $this->request(self::BASE . '/_oidcauthentication/byref/request-object?id=unknown')->getStatusCode());
    }

    #[Test]
    public function verifiedEmailsLinkExistingUsersOnlyWhenEnabled(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('fe_users')->insert('fe_users', ['pid' => 2, 'username' => 'existing', 'email' => 'alice@example.org', 'usergroup' => '1']);

        $response = $this->login('linkonly', '/');
        self::assertSame('/?oidcauthentication_error=user_not_linked', $response->getHeaderLine('Location'), 'linking by e-mail is off by default');

        $response = $this->login('byemail', '/');
        self::assertSame('/', $response->getHeaderLine('Location'));
        self::assertCount(1, $this->rows('fe_users'));
        self::assertSame(1, RecordValue::int($this->rows(IdentityRepository::TABLE)[0], 'user_uid'));
    }

    #[Test]
    public function unverifiedEmailsNeverLinkUsers(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('fe_users')->insert('fe_users', ['pid' => 2, 'username' => 'existing', 'email' => 'alice@example.org']);
        $this->provider->addUser('alice', ['email' => 'alice@example.org', 'email_verified' => false]);

        self::assertSame('/?oidcauthentication_error=user_not_linked', $this->login('byemail', '/')->getHeaderLine('Location'));
    }

    #[Test]
    public function disabledUsersCannotLogIn(): void
    {
        $this->login('company', '/');
        $this->get(ConnectionPool::class)->getConnectionForTable('fe_users')->update('fe_users', ['disable' => 1], ['username' => 'alice']);

        $response = $this->login('company', '/');

        self::assertSame('/?oidcauthentication_error=user_disabled', $response->getHeaderLine('Location'));
        self::assertStringNotContainsString('fe_typo_user=', $response->getHeaderLine('Set-Cookie'));
    }

    #[Test]
    public function deletedUsersAreProvisionedAgain(): void
    {
        $this->login('company', '/');
        $this->get(ConnectionPool::class)->getConnectionForTable('fe_users')->update('fe_users', ['deleted' => 1], ['username' => 'alice']);

        self::assertSame('/', $this->login('company', '/')->getHeaderLine('Location'));

        $users = $this->rows('fe_users');
        self::assertCount(2, $users);
        self::assertSame('alice-2', $users[1]['username'], 'usernames stay unique, deleted users included');
        self::assertSame(RecordValue::int($users[1], 'uid'), RecordValue::int($this->rows(IdentityRepository::TABLE)[0], 'user_uid'));
    }

    #[Test]
    public function groupSynchronisationRemovesGroupsNoLongerGranted(): void
    {
        $this->login('synced', '/');
        self::assertSame('1,2', $this->rows('fe_users')[0]['usergroup']);

        $this->provider->addUser('alice', ['preferred_username' => 'alice', 'groups' => []]);
        $this->login('synced', '/');

        self::assertSame('1', $this->rows('fe_users')[0]['usergroup'], 'manually assigned groups stay');
    }

    /**
     * The user mapping for frontend users of the provider record inserted last.
     */
    private function addFrontendMapping(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tx_oidcauthentication_provider');
        $connection->insert('tx_oidcauthentication_mapping', ['pid' => 0, 'parent' => (int) $connection->lastInsertId(), 'context' => 'frontend', 'storage_pid' => 2]);
    }

    private function login(string $provider, string $returnUrl): ResponseInterface
    {
        [$authorizationUrl, $cookie] = $this->startLogin($provider, $returnUrl);

        return $this->request($this->provider->authorize($authorizationUrl, 'alice'), $cookie);
    }

    /**
     * @return array{string, string}
     */
    private function startLogin(string $provider, string $returnUrl): array
    {
        $response = $this->request(self::BASE . '/_oidcauthentication/' . $provider . '/login?return_url=' . rawurlencode($returnUrl));
        self::assertSame(303, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertMatchesRegularExpression('/oidcauthentication_tx=([^;]+); Max-Age=3600; Path=\/; HttpOnly; SameSite=Lax; Secure/', $response->getHeaderLine('Set-Cookie'));
        preg_match('/oidcauthentication_tx=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $cookie);

        return [$response->getHeaderLine('Location'), $cookie[1]];
    }

    private function request(string $url, ?string $transactionCookie = null): ResponseInterface
    {
        $request = new InternalRequest($url);
        if ($transactionCookie !== null) {
            $request = $request->withCookieParams([CookieTransactionStore::COOKIE => $transactionCookie]);
        }

        return $this->executeFrontendSubRequest($request);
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

    /**
     * @param list<string> $providers
     */
    private function writeSiteConfiguration(array $providers): void
    {
        $directory = $this->instancePath . '/typo3conf/sites/website';
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }
        file_put_contents($directory . '/config.yaml', \Symfony\Component\Yaml\Yaml::dump([
            'rootPageId' => 1,
            'base' => self::BASE . '/',
            // Includes "oidcauthentication/frontend" and renders pages, so redirect targets can be requested.
            'dependencies' => ['oidcauthentication-test/page'],
            'settings' => ['oidcauthentication' => ['frontend' => ['providers' => $providers]]],
            'languages' => [['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/']],
        ], 10));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('runtime')->flush();
    }
}
