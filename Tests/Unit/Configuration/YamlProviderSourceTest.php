<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Sritterkh\OAuth\Exception\ConfigurationException;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Configuration\YamlProviderSource;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\ApplicationContext;
use TYPO3\CMS\Core\Core\Environment;

#[CoversClass(YamlProviderSource::class)]
final class YamlProviderSourceTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/oidcauthentication-' . bin2hex(random_bytes(6)) . '.yaml';
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    #[Test]
    public function providersAreReadFromTheFile(): void
    {
        file_put_contents($this->file, <<<'YAML'
            providers:
              company:
                title: Company login
                contexts: [frontend, backend]
                issuer: https://id.example.com
                client: { id: typo3, authentication: { method: auto, secret: 'env://OIDC_SECRET' } }
            YAML);

        $source = $this->source($this->file);
        $providers = iterator_to_array($source->providers());

        self::assertSame(ProviderDefinition::SOURCE_YAML, $source->name());
        self::assertSame($this->file, $source->file());
        self::assertSame(['company'], array_keys($providers));
        self::assertNull($providers['company']['uid']);
        self::assertSame('Company login', $providers['company']['config']['title']);
    }

    #[Test]
    public function aMissingFileMeansNoProviders(): void
    {
        self::assertSame([], iterator_to_array($this->source($this->file)->providers()));
    }

    #[Test]
    #[TestWith(["providers: [unclosed", 'not valid YAML'])]
    #[TestWith(["providers: none", 'must be a map of provider identifiers'])]
    #[TestWith(["providers:\n  company: 5", 'must be a map'])]
    public function invalidFilesAreConfigurationErrors(string $content, string $message): void
    {
        file_put_contents($this->file, $content);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage($message);

        iterator_to_array($this->source($this->file)->providers());
    }

    #[Test]
    public function relativePathsAreResolvedAgainstTheProjectAndDefaultsApply(): void
    {
        Environment::initialize(new ApplicationContext('Testing'), true, true, '/project', '/project/public', '/project/var', '/project/config', '/project/vendor/bin/typo3', 'UNIX');

        self::assertSame('/project/config/system/oidcauthentication.yaml', $this->source('')->file());
        self::assertSame('/project/custom/providers.yaml', $this->source('custom/providers.yaml')->file());
    }

    private function source(string $configuredFile): YamlProviderSource
    {
        $configuration = self::createStub(ExtensionConfiguration::class);
        $configuration->method('get')->willReturn($configuredFile);

        return new YamlProviderSource($configuration);
    }
}
