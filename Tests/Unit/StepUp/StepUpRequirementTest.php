<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Unit\StepUp;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Sritterkh\OidcAuthentication\Http\AccountAction;
use Sritterkh\OidcAuthentication\StepUp\StepUpRequirement;
use Sritterkh\OpenIdConnect\Request\Prompt;

#[CoversClass(StepUpRequirement::class)]
#[CoversClass(AccountAction::class)]
final class StepUpRequirementTest extends TestCase
{
    #[Test]
    public function requirementsRoundTripThroughTheQuery(): void
    {
        $requirement = StepUpRequirement::fromQuery(['acr' => 'phr  phrh', 'max_age' => '300']);

        self::assertNotNull($requirement);
        self::assertSame(['phr', 'phrh'], $requirement->acr);
        self::assertSame(300, $requirement->maxAge);
        self::assertSame(['acr' => 'phr phrh', 'max_age' => '300'], $requirement->toQuery());
        self::assertEquals(new StepUpRequirement(), StepUpRequirement::fromQuery([]));
    }

    /**
     * @param array<string, mixed> $query
     */
    #[Test]
    #[TestWith([['max_age' => '-1']])]
    #[TestWith([['max_age' => 'soon']])]
    #[TestWith([['max_age' => ['1']]])]
    #[TestWith([['max_age' => '86401']])]
    #[TestWith([['acr' => 'phr <script>']])]
    public function invalidQueriesAreRejected(array $query): void
    {
        self::assertNull(StepUpRequirement::fromQuery($query));
    }

    #[Test]
    public function theAuthenticationRequestForcesAFreshOrStrongerAuthentication(): void
    {
        $request = new StepUpRequirement(['phr'], 60)->authenticationRequest();
        self::assertNotNull($request->claims, 'acr is requested as essential claim');
        self::assertSame(60, $request->maxAge);
        self::assertSame([], $request->prompt);

        $request = new StepUpRequirement(['phr'])->authenticationRequest();
        self::assertSame([Prompt::Login], $request->prompt, 'without max_age, the user must sign in again');
        self::assertSame(300, StepUpRequirement::recentAuthentication()->maxAge);
    }

    #[Test]
    public function invalidRequirementsCannotBeCreated(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new StepUpRequirement([], -5);
    }

    #[Test]
    #[TestWith(['UPDATE_PASSWORD', true])]
    #[TestWith(['webauthn-register-passwordless', true])]
    #[TestWith(['delete_credential:5d1c-4a2b', true])]
    #[TestWith(['', false])]
    #[TestWith(['UPDATE PASSWORD', false])]
    #[TestWith(['a:b:c', false])]
    #[TestWith(['<script>', false])]
    public function accountActionsAreRestrictedToSafeNames(string $action, bool $valid): void
    {
        self::assertSame($valid, AccountAction::isValid($action));
    }
}
