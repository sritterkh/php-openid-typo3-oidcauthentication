<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\Session;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Sritterkh\OidcAuthentication\Configuration\ProviderType;
use Sritterkh\OidcAuthentication\Http\PendingTransaction;
use Sritterkh\OidcAuthentication\Http\Purpose;
use Sritterkh\OidcAuthentication\Session\AuthenticationState;

#[CoversClass(AuthenticationState::class)]
#[CoversClass(PendingTransaction::class)]
#[CoversClass(ProviderType::class)]
final class AuthenticationStateTest extends TestCase
{
    #[Test]
    public function statesRoundTripAndRejectInvalidData(): void
    {
        $state = new AuthenticationState('company', 'https://op.test', 'alice', 'sid', 'phr', 1_800_000_000, ['hwk', 'pin']);

        self::assertEquals($state, AuthenticationState::fromArray($state->toArray()));
        self::assertEquals(new AuthenticationState('p', 'i', 's', null, null, 1, []), AuthenticationState::fromArray(['provider' => 'p', 'iss' => 'i', 'sub' => 's', 'auth_time' => 1, 'amr' => [1, 'x' => 2]]));
        self::assertNull(AuthenticationState::fromArray(null));
        self::assertNull(AuthenticationState::fromArray(['provider' => 'p', 'iss' => 'i', 'sub' => 's', 'auth_time' => '1']));
    }

    #[Test]
    public function pendingTransactionsRoundTripAndRejectInvalidData(): void
    {
        $pending = new PendingTransaction(Purpose::Action, '/account', 'UPDATE_PASSWORD');

        self::assertEquals($pending, PendingTransaction::fromArray($pending->toArray()));
        self::assertNull(PendingTransaction::fromArray(['purpose' => 'other', 'return_url' => '/']));
        self::assertNull(PendingTransaction::fromArray(['purpose' => 'login']));
        self::assertNull(PendingTransaction::fromArray(['purpose' => 'action', 'return_url' => '/', 'action' => 5]));
    }

    #[Test]
    public function accountActionsAreSupportedByKeycloakBasedProducts(): void
    {
        self::assertTrue(ProviderType::BareId->supportsAccountActions());
        self::assertTrue(ProviderType::Keycloak->supportsAccountActions());
        self::assertFalse(ProviderType::EntraId->supportsAccountActions());
        self::assertFalse(ProviderType::Generic->supportsAccountActions());
    }
}
