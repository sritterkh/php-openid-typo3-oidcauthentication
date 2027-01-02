<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sritterkh\OAuth\Exception\ConfigurationException;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Configuration\ProviderRepository;

#[CoversClass(ProviderRepository::class)]
final class ProviderRepositoryTest extends TestCase
{
    private const VALID = ['issuer' => 'https://id.example.com', 'client' => ['id' => 'c']];

    #[Test]
    public function providersOfBothSourcesAreMergedWithYamlWinning(): void
    {
        $repository = new ProviderRepository(
            new FixedSource(ProviderDefinition::SOURCE_RECORD, ['a' => ['title' => 'Record A'] + self::VALID, 'b' => ['title' => 'Record B'] + self::VALID]),
            new FixedSource(ProviderDefinition::SOURCE_YAML, ['b' => ['title' => 'YAML B'] + self::VALID]),
            new NullLogger(),
        );

        self::assertSame(['a', 'b'], array_keys($repository->all()));
        self::assertSame('YAML B', $repository->find('b')?->title);
        $b = $repository->find('b');
        self::assertTrue($b->isReadOnly());
        self::assertSame(1, $repository->find('a')?->recordUid);
        self::assertNull($repository->find('missing'));
        self::assertSame([], $repository->errors());
    }

    #[Test]
    public function invalidProvidersAreReportedWithoutBreakingOthers(): void
    {
        $repository = new ProviderRepository(
            new FixedSource(ProviderDefinition::SOURCE_RECORD, ['good' => self::VALID, 'bad' => ['issuer' => 'https://id.example.com']]),
            new FixedSource(ProviderDefinition::SOURCE_YAML, [], ConfigurationException::invalid('Broken YAML.')),
            new NullLogger(),
        );

        self::assertSame(['good'], array_keys($repository->all()));
        self::assertArrayHasKey('bad', $repository->errors());
        self::assertSame('Broken YAML.', $repository->errors()['(yaml)'] ?? null);
    }

    #[Test]
    public function providersAreFilteredByContextStateAndIdentifiers(): void
    {
        $repository = new ProviderRepository(
            new FixedSource(ProviderDefinition::SOURCE_RECORD, [
                'fe' => self::VALID,
                'be' => ['contexts' => ['backend']] + self::VALID,
                'both' => ['contexts' => ['frontend', 'backend']] + self::VALID,
                'off' => ['enabled' => false, 'contexts' => ['frontend', 'backend']] + self::VALID,
            ]),
            new FixedSource(ProviderDefinition::SOURCE_YAML, []),
            new NullLogger(),
        );

        $identifiers = static fn(array $providers): array => \array_map(static fn(mixed $p): string => $p instanceof ProviderDefinition ? $p->identifier : '', $providers);
        self::assertSame(['fe', 'both'], $identifiers($repository->forContext(LoginContext::Frontend)));
        self::assertSame(['be', 'both'], $identifiers($repository->forContext(LoginContext::Backend)));
        self::assertSame(['both'], $identifiers($repository->forContext(LoginContext::Frontend, ['both', 'be'])));
    }

    #[Test]
    public function theRepositoryCanBeReset(): void
    {
        $source = new FixedSource(ProviderDefinition::SOURCE_RECORD, ['a' => self::VALID]);
        $repository = new ProviderRepository($source, new FixedSource(ProviderDefinition::SOURCE_YAML, []), new NullLogger());
        $repository->all();
        $source->providers = ['b' => self::VALID];

        self::assertSame(['a'], array_keys($repository->all()));
        $repository->reset();
        self::assertSame(['b'], array_keys($repository->all()));
    }
}
