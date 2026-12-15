<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\Http;

use DateTimeImmutable;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Sritterkh\OAuth\Grant\AuthorizationCode\AuthorizationTransaction;
use Sritterkh\OidcAuthentication\Environment\SecretEncryption;
use Sritterkh\OidcAuthentication\Http\CookieTransactionStore;
use Sritterkh\OidcAuthentication\Http\PendingTransaction;
use Sritterkh\OidcAuthentication\Http\Purpose;

#[CoversClass(CookieTransactionStore::class)]
#[CoversClass(PendingTransaction::class)]
final class CookieTransactionStoreTest extends TestCase
{
    private const NOW = 1_800_000_000;

    private SecretEncryption $encryption;

    protected function setUp(): void
    {
        $this->encryption = new SecretEncryption(str_repeat('k', 64), 'transaction-cookie');
    }

    #[Test]
    public function transactionsRoundTripThroughTheCookieOnce(): void
    {
        $store = $this->store(null);
        $store->savePending(self::transaction('s1'), new PendingTransaction(Purpose::StepUp, '/account'));
        $response = $store->applyTo(new Response(), true);

        $header = $response->getHeaderLine('Set-Cookie');
        self::assertStringContainsString('; Max-Age=3600; Path=/; HttpOnly; SameSite=Lax; Secure', $header);
        self::assertStringNotContainsString('/account', $header, 'the content is encrypted');

        $next = $this->store(self::cookie($response));
        self::assertNull($next->take('unknown'));
        self::assertSame('s1', $next->take('s1')?->state);
        $pending = $next->pendingOf('s1');
        self::assertNotNull($pending);
        self::assertSame('/account', $pending->returnUrl);
        self::assertSame(Purpose::StepUp, $pending->purpose);
        self::assertNull($next->take('s1'), 'single use');
        self::assertStringContainsString('oidcauthentication_tx=; Max-Age=0', $next->applyTo(new Response(), false)->getHeaderLine('Set-Cookie'));
    }

    #[Test]
    public function unchangedStoresDoNotTouchTheCookie(): void
    {
        self::assertFalse($this->store(null)->applyTo(new Response(), true)->hasHeader('Set-Cookie'));
    }

    #[Test]
    public function tamperedForeignAndOutdatedCookiesAreIgnored(): void
    {
        $store = $this->store(null);
        $store->save(self::transaction('s1'));
        $cookie = self::cookie($store->applyTo(new Response(), true));

        self::assertNull($this->store(substr($cookie, 0, -2) . 'xx')->take('s1'));
        self::assertNull(CookieTransactionStore::fromRequest(self::request($cookie), new SecretEncryption(str_repeat('o', 64), 'transaction-cookie'), self::NOW)->take('s1'));
        self::assertNull(CookieTransactionStore::fromRequest(self::request($cookie), $this->encryption, self::NOW + 7200)->take('s1'), 'expired');
        self::assertNull($this->store('not-encrypted')->take('s1'));
        $notJson = substr($this->encryption->encrypt('[1, 2'), \strlen(SecretEncryption::PREFIX));
        self::assertNull($this->store($notJson)->take('s1'));
        $wrongShape = substr($this->encryption->encrypt('{"s1": {"transaction": "x"}}'), \strlen(SecretEncryption::PREFIX));
        self::assertNull($this->store($wrongShape)->take('s1'));
        $invalidTransaction = substr($this->encryption->encrypt('{"s1": {"transaction": {"expires_at": ' . (self::NOW + 60) . '}, "purpose": "login", "return_url": "/"}}'), \strlen(SecretEncryption::PREFIX));
        self::assertNull($this->store($invalidTransaction)->take('s1'));
    }

    #[Test]
    public function onlyTheNewestTransactionsAreKept(): void
    {
        $store = $this->store(null);
        foreach (['s1', 's2', 's3', 's4'] as $state) {
            $store->save(self::transaction($state));
        }
        $next = $this->store(self::cookie($store->applyTo(new Response(), true)));

        self::assertNull($next->take('s1'));
        self::assertNotNull($next->take('s2'));
        self::assertNotNull($next->take('s4'));
    }

    private function store(?string $cookie): CookieTransactionStore
    {
        return CookieTransactionStore::fromRequest(self::request($cookie), $this->encryption, self::NOW);
    }

    private static function request(?string $cookie): ServerRequest
    {
        $request = new ServerRequest('GET', 'https://www.example.com/_oidcauthentication/p/callback');

        return $cookie === null ? $request : $request->withCookieParams([CookieTransactionStore::COOKIE => $cookie]);
    }

    private static function cookie(ResponseInterface $response): string
    {
        self::assertSame(1, preg_match('/oidcauthentication_tx=([^;]+)/', $response->getHeaderLine('Set-Cookie'), $match));

        return $match[1];
    }

    private static function transaction(string $state): AuthorizationTransaction
    {
        return new AuthorizationTransaction($state, 'https://op.example', 'oidcauthentication-p', 'https://www.example.com/_oidcauthentication/p/callback', ['openid'], new DateTimeImmutable('@' . (self::NOW - 10)), new DateTimeImmutable('@' . (self::NOW + 600)));
    }
}
