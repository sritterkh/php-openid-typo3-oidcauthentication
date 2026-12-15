<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Functional\Fixtures\Extensions\OidcauthenticationTest;

use DateTimeImmutable;
use Sritterkh\OAuthTestKit\Clock\FrozenClock;
use Sritterkh\OAuthTestKit\Provider\FakeOpenIdProvider;

/**
 * Holds one provider for a whole test. The testing framework boots a new container for every frontend sub-request,
 * so the provider (with its issued codes and pushed requests) must outlive containers.
 */
final class TestProvider
{
    private static ?FakeOpenIdProvider $provider = null;

    public static function get(): FakeOpenIdProvider
    {
        return self::$provider ??= new FakeOpenIdProvider('https://op.test');
    }

    public static function clock(): FrozenClock
    {
        return self::get()->clock;
    }

    public static function reset(): FakeOpenIdProvider
    {
        return self::$provider = new FakeOpenIdProvider('https://op.test', new FrozenClock(new DateTimeImmutable()));
    }
}
