<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * Providers maintained as records (table tx_oidcauthentication_provider) in the backend module.
 */
final class RecordProviderSource implements ProviderSource
{
    public const TABLE = 'tx_oidcauthentication_provider';

    public function __construct(private readonly ConnectionPool $connectionPool) {}

    public function name(): string
    {
        return ProviderDefinition::SOURCE_RECORD;
    }

    public function providers(): iterable
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $rows = $queryBuilder->select('*')->from(self::TABLE)->orderBy('sorting')->executeQuery()->fetchAllAssociative();

        foreach ($rows as $row) {
            $identifier = \is_string($row['identifier'] ?? null) ? $row['identifier'] : '';
            yield $identifier => ['config' => RecordMapper::toConfig($row), 'uid' => is_numeric($row['uid'] ?? null) ? (int) $row['uid'] : null];
        }
    }
}
