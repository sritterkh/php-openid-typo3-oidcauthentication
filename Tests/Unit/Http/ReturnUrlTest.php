<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\Http;

use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Sritterkh\OidcAuthentication\Http\ReturnUrl;

#[CoversClass(ReturnUrl::class)]
final class ReturnUrlTest extends TestCase
{
    #[Test]
    #[TestWith(['/account', '/account'])]
    #[TestWith(['/account?tab=1#top', '/account?tab=1#top'])]
    #[TestWith(['https://www.example.com/account', 'https://www.example.com/account'])]
    #[TestWith(['https://WWW.example.com/', 'https://WWW.example.com/'])]
    #[TestWith(['http://www.example.com/', 'http://www.example.com/'])]
    #[TestWith([null, '/fallback'])]
    #[TestWith(['', '/fallback'])]
    #[TestWith(['//attacker.example/', '/fallback'])]
    #[TestWith(['/\\attacker.example/', '/fallback'])]
    #[TestWith(["/account\r\nSet-Cookie: x", '/fallback'])]
    #[TestWith(['https://attacker.example/', '/fallback'])]
    #[TestWith(['https://www.example.com.attacker.example/', '/fallback'])]
    #[TestWith(['https://user@www.example.com/', '/fallback'])]
    #[TestWith(['https://www.example.com:8443/', '/fallback'])]
    #[TestWith(['javascript:alert(1)', '/fallback'])]
    #[TestWith(['account', '/fallback'])]
    public function onlyUrlsOfTheSameHostAreAccepted(?string $url, string $expected): void
    {
        self::assertSame($expected, ReturnUrl::sanitize($url, new Uri('https://www.example.com/_oidcauthentication/p/login'), '/fallback'));
    }

    #[Test]
    public function errorsAreAppended(): void
    {
        self::assertSame('/a?oidcauthentication_error=user_not_linked', ReturnUrl::withError('/a', 'user_not_linked'));
        self::assertSame('/a?b=1&oidcauthentication_error=x%20y', ReturnUrl::withError('/a?b=1', 'x y'));
    }
}
