<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Functional;

use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Sritterkh\OAuth\Credential\SecretReference;
use Sritterkh\OAuthTestKit\Provider\FakeOpenIdProvider;
use Sritterkh\OidcAuthentication\Backend\ProviderAssessment;
use Sritterkh\OidcAuthentication\Backend\ProviderPreset;
use Sritterkh\OidcAuthentication\Backend\ProviderPresets;
use Sritterkh\OidcAuthentication\Backend\RedirectUris;
use Sritterkh\OidcAuthentication\Command\AssessCommand;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\OidcAuthentication\Configuration\ProvisioningMode;
use Sritterkh\OidcAuthentication\Controller\ProviderModuleController;
use Sritterkh\OidcAuthentication\Environment\Typo3KeyProvider;
use Sritterkh\OidcAuthentication\Hooks\EncryptSecretsOnSave;
use Sritterkh\OidcAuthentication\Http\CookieTransactionStore;
use Sritterkh\OidcAuthentication\Tests\Functional\Fixtures\Extensions\OidcauthenticationTest\TestProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(ProviderModuleController::class)]
#[CoversClass(ProviderPresets::class)]
#[CoversClass(ProviderPreset::class)]
#[CoversClass(ProviderAssessment::class)]
#[CoversClass(RedirectUris::class)]
#[CoversClass(AssessCommand::class)]
#[CoversClass(EncryptSecretsOnSave::class)]
#[CoversClass(Typo3KeyProvider::class)]
final class BackendModuleTest extends FunctionalTestCase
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
            'EXTENSIONS' => ['oidcauthentication' => ['providersFile' => __DIR__ . '/Fixtures/providers.yaml', 'backendPasswordLogin' => 'allowed']],
        ];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/be_groups.csv');
        $directory = $this->instancePath . '/typo3conf/sites/website';
        if (!is_dir($directory)) {
            mkdir($directory, 0o777, true);
        }
        file_put_contents($directory . '/config.yaml', \Symfony\Component\Yaml\Yaml::dump([
            'rootPageId' => 1,
            'base' => self::BASE . '/',
            'dependencies' => ['oidcauthentication/frontend'],
            'languages' => [['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/']],
        ], 10));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('oidcauthentication')->flush();

        $this->provider = TestProvider::reset()
            ->registerClient('typo3', 'a-client-secret-with-at-least-32-bytes!', [self::BASE . '/typo3/oidcauthentication/staff/callback'])
            ->addUser('bob', ['preferred_username' => 'bob']);
    }

    #[Test]
    public function theModuleListsProvidersPresetsAndAssessments(): void
    {
        $module = $this->administratorModuleUrls();

        $html = $this->page($module['index']);
        self::assertStringContainsString('id="oidcauthentication-bareid"', $html, 'the Bare.ID promotion is shown');
        self::assertStringContainsString('data-oidcauthentication-provider="company"', $html);
        self::assertStringContainsString('data-oidcauthentication-provider="kc"', $html);
        self::assertStringContainsString('YAML (read-only)', $html);
        self::assertStringNotContainsString('Risk of being locked out', $html);

        $html = $this->page($module['new']);
        preg_match_all('/data-oidcauthentication-preset="([a-z_0-9]+)"/', $html, $presets);
        self::assertSame(['keycloak', 'entra_id', 'google', 'adfs', 'auth0', 'generic', 'bare_id'], $presets[1], 'the most common products first, all presets alike');
        self::assertStringContainsString('defVals%5Btx_oidcauthentication_provider%5D%5Bprovider_type%5D=bare_id', $html);
        self::assertStringContainsString('https://login.microsoftonline.com/&lt;tenant-id&gt;/v2.0', $html);

        $html = $this->page($module['show']);
        self::assertStringContainsString('<code>' . self::BASE . '/_oidcauthentication/company/callback</code>', $html);
        self::assertStringContainsString('<code>' . self::BASE . '/typo3/oidcauthentication/company/callback</code>', $html);
        self::assertMatchesRegularExpression('/id="oidcauthentication-grade" class="badge badge-\w+">Grade: [A-F]</', $html);
        self::assertStringContainsString('id="oidcauthentication-negotiated"', $html);
        self::assertStringContainsString('id="oidcauthentication-findings"', $html);

        $html = $this->page($module['byReference']);
        self::assertStringContainsString('<tr data-kind="request_uris">', $html);
        self::assertStringContainsString('<code>' . self::BASE . '/typo3/oidcauthentication/byreference/request-object?id=</code>', $html);

        $html = $this->page($module['broken']);
        self::assertStringContainsString('id="oidcauthentication-connection-error"', $html);
    }

    #[Test]
    public function theBareIdSectionCanBeHidden(): void
    {
        $module = $this->administratorModuleUrls();
        $this->additionalConfiguration(['showBareIdPromotion' => '0']);

        try {
            $html = $this->page($module['index']);
            self::assertStringNotContainsString('id="oidcauthentication-bareid"', $html);
            self::assertStringContainsString('data-oidcauthentication-provider="company"', $html);
        } finally {
            $this->additionalConfiguration([]);
        }
    }

    #[Test]
    public function theModuleWarnsAboutTheRiskOfBeingLockedOut(): void
    {
        $module = $this->administratorModuleUrls();
        $this->additionalConfiguration(['providersFile' => __DIR__ . '/Fixtures/frontend-only.yaml', 'backendPasswordLogin' => 'groups']);
        file_put_contents(__DIR__ . '/Fixtures/frontend-only.yaml', "providers: {}\n");

        try {
            self::assertStringContainsString('Risk of being locked out', $this->page($module['index']));
        } finally {
            unlink(__DIR__ . '/Fixtures/frontend-only.yaml');
            $this->additionalConfiguration([]);
        }
    }

    #[Test]
    public function secretsAndInlineKeysAreEncryptedOnSave(): void
    {
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Database/be_users.csv');
        $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');

        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        self::assertTrue(openssl_pkey_export($key, $pem));
        self::assertIsString($pem);

        $dataHandler = $this->get(DataHandler::class);
        $dataHandler->start([
            'tx_oidcauthentication_provider' => [
                'NEW1' => ['pid' => 0, 'identifier' => 'rec', 'title' => 'Record', 'issuer' => 'https://op.test', 'client_id' => 'typo3', 'authentication_method' => 'client_secret_basic', 'client_secret' => 'a-client-secret-with-at-least-32-bytes!', 'frontend_mapping' => 'NEW10', 'backend_mapping' => 'NEW11'],
                'NEW2' => ['pid' => 0, 'identifier' => 'keyed', 'title' => 'Keyed', 'issuer' => 'https://op.test', 'client_id' => 'typo3', 'authentication_method' => 'private_key_jwt', 'client_key' => $pem],
                'NEW3' => ['pid' => 0, 'identifier' => 'envref', 'title' => 'Env', 'issuer' => 'https://op.test', 'client_id' => 'typo3', 'client_secret' => 'env://OIDC_SECRET'],
            ],
            // User mappings as created inline in the provider form.
            'tx_oidcauthentication_mapping' => [
                'NEW10' => ['pid' => 0, 'storage_pid' => 2, 'access_rules' => 'groups = members'],
                'NEW11' => ['pid' => 0, 'provisioning_mode' => 'link', 'access_rules' => "groups = editors\nemail_verified = true", 'access_match' => 'all', 'required_acr' => 'phr'],
            ],
        ], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        $rows = $this->get(ConnectionPool::class)->getConnectionForTable('tx_oidcauthentication_provider')->select(['identifier', 'client_secret', 'client_key'], 'tx_oidcauthentication_provider')->fetchAllAssociative();
        $byIdentifier = array_column($rows, null, 'identifier');
        self::assertIsString($byIdentifier['rec']['client_secret']);
        self::assertStringStartsWith('typo3-encrypted://', $byIdentifier['rec']['client_secret']);
        self::assertIsString($byIdentifier['keyed']['client_key']);
        self::assertStringStartsWith('typo3-encrypted://', $byIdentifier['keyed']['client_key']);
        self::assertSame('env://OIDC_SECRET', $byIdentifier['envref']['client_secret']);

        $keys = $this->get(Typo3KeyProvider::class);
        self::assertSame('a-client-secret-with-at-least-32-bytes!', $keys->secret(SecretReference::fromString($byIdentifier['rec']['client_secret'])));
        self::assertCount(1, $keys->keys(\Sritterkh\OAuth\Credential\KeyReference::fromString($byIdentifier['keyed']['client_key'])));

        $repository = $this->get(ProviderRepository::class);
        $repository->reset();
        self::assertNotNull($repository->find('keyed'));
        self::assertSame([], $repository->find('keyed')->contexts, 'without a user mapping, a provider is offered nowhere');
        $record = $repository->find('rec');
        self::assertNotNull($record);
        self::assertSame([LoginContext::Frontend, LoginContext::Backend], $record->contexts);
        self::assertSame(2, $record->provisioning->frontend->storagePid);
        self::assertTrue($record->provisioning->frontend->access->allows(['groups' => ['members']]));
        self::assertSame(ProvisioningMode::Link, $record->provisioning->backend->mode);
        self::assertFalse($record->provisioning->backend->access->allows(['groups' => ['editors']]), 'all conditions are required');
        self::assertSame(['phr'], $record->backendRequiredAcr);
        self::assertSame([], array_intersect(['rec', 'keyed', 'envref'], array_keys($repository->errors())));
    }

    #[Test]
    public function theCommandAssessesProvidersForPipelines(): void
    {
        $tester = new CommandTester($this->get(AssessCommand::class));

        self::assertSame(Command::FAILURE, $tester->execute([]), 'the unreachable provider fails');
        self::assertMatchesRegularExpression('/staff\s+[A-F] \(\d+\)/', $tester->getDisplay(), 'backend-only providers are assessed');
        self::assertStringContainsString('connection failed', $tester->getDisplay());
        self::assertMatchesRegularExpression('/company\s+\|?\s*[A-F] \(\d+\)/', $tester->getDisplay());

        self::assertSame(Command::SUCCESS, $tester->execute(['provider' => ['company'], '--details' => true]));
        self::assertSame(Command::FAILURE, $tester->execute(['provider' => ['company'], '--min-grade' => 'A']), 'graded B by the test provider');
        self::assertSame(Command::INVALID, $tester->execute(['--min-grade' => 'Z']));
    }

    /**
     * Logs in through OpenID Connect, grants administrator rights and returns module URLs with valid tokens.
     *
     * @return array<string, string>
     */
    private function administratorModuleUrls(): array
    {
        $response = $this->executeBackendRequest(self::BASE . '/typo3/oidcauthentication/staff/login');
        self::assertSame(1, preg_match('/oidcauthentication_tx=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $transaction));
        $response = $this->executeBackendRequest($this->provider->authorize($response->getHeaderLine('Location'), 'bob'), [CookieTransactionStore::COOKIE => $transaction[1]]);
        self::assertSame(1, preg_match('/be_typo_user=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $session));
        $this->get(ConnectionPool::class)->getConnectionForTable('be_users')->update('be_users', ['admin' => 1], ['username' => 'bob']);
        $this->cookies = ['be_typo_user' => $session[1]];

        $data = json_decode((string) $this->executeBackendRequest(self::BASE . '/typo3/oidcauthentication-test/links', $this->cookies)->getBody(), true);
        self::assertIsArray($data);
        self::assertIsArray($data['module']);

        /** @var array<string, string> */
        return $data['module'];
    }

    /** @var array<string, string> */
    private array $cookies = [];

    /**
     * Overrides extension settings for the following requests (an empty array removes the overrides).
     *
     * @param array<string, string> $settings
     */
    private function additionalConfiguration(array $settings): void
    {
        $file = $this->instancePath . '/typo3conf/system/additional.php';
        $code = "<?php\n";
        foreach ($settings as $name => $value) {
            $code .= '$GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTENSIONS\'][\'oidcauthentication\'][' . var_export($name, true) . '] = ' . var_export($value, true) . ";\n";
        }
        file_put_contents($file, $code);
    }

    private function page(string $path): string
    {
        $response = $this->executeBackendRequest(self::BASE . $path, $this->cookies);
        self::assertSame(200, $response->getStatusCode(), $response->getHeaderLine('Location'));

        return (string) $response->getBody();
    }
}
