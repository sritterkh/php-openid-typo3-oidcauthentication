<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Authentication;

use Sritterkh\OidcAuthentication\Provisioning\RecordValue;
use Throwable;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Decides whether a backend user may still sign in with a password (extension setting "backendPasswordLogin").
 *
 * The decision is enforced on the server, in the authentication service; hiding the password form alone would not
 * stop direct requests.
 */
final class PasswordLoginPolicy
{
    public const ALLOWED = 'allowed';
    public const GROUPS = 'groups';
    public const DISABLED = 'disabled';

    /** Field of be_groups marking groups whose members must use OpenID Connect. */
    public const GROUP_FIELD = 'tx_oidcauthentication_require_oidc';

    public function __construct(
        private readonly ExtensionConfiguration $configuration,
        private readonly ConnectionPool $connectionPool,
    ) {}

    public function mode(): string
    {
        try {
            $mode = $this->configuration->get('oidcauthentication', 'backendPasswordLogin');
        } catch (Throwable) {
            $mode = null;
        }

        return \in_array($mode, [self::GROUPS, self::DISABLED], true) ? $mode : self::ALLOWED;
    }

    /**
     * @param array<array-key, mixed> $user the be_users record
     */
    public function allowsPasswordLogin(array $user): bool
    {
        return match ($this->mode()) {
            self::DISABLED => false,
            self::GROUPS => !$this->isInMarkedGroup($user),
            default => true,
        };
    }

    /**
     * @param array<array-key, mixed> $user
     */
    private function isInMarkedGroup(array $user): bool
    {
        $pending = self::ids(\is_scalar($user['usergroup'] ?? null) ? (string) $user['usergroup'] : '');
        $seen = [];
        while ($pending !== []) {
            $pending = array_values(array_diff($pending, $seen));
            if ($pending === []) {
                break;
            }
            $seen = [...$seen, ...$pending];

            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('be_groups');
            $rows = $queryBuilder
                ->select('uid', 'subgroup', self::GROUP_FIELD)
                ->from('be_groups')
                ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($pending, Connection::PARAM_INT_ARRAY)))
                ->executeQuery()
                ->fetchAllAssociative();

            $pending = [];
            foreach ($rows as $row) {
                if (RecordValue::int($row, self::GROUP_FIELD) === 1) {
                    return true;
                }
                $pending = [...$pending, ...self::ids(\is_scalar($row['subgroup'] ?? null) ? (string) $row['subgroup'] : '')];
            }
        }

        return false;
    }

    /**
     * @return list<int>
     */
    private static function ids(string $list): array
    {
        return array_values(array_filter(\array_map('intval', explode(',', $list)), static fn(int $id): bool => $id > 0));
    }
}
