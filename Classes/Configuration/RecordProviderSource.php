<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * Providers maintained as records (table tx_oidcauthentication_provider, with user mappings in
 * tx_oidcauthentication_mapping) in the backend module.
 */
final class RecordProviderSource implements ProviderSource
{
    public const TABLE = 'tx_oidcauthentication_provider';
    public const MAPPING_TABLE = 'tx_oidcauthentication_mapping';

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

        $mappings = [];
        if ($rows !== []) {
            $mappingQuery = $this->connectionPool->getQueryBuilderForTable(self::MAPPING_TABLE);
            $mappingQuery->getRestrictions()->removeAll()->add(new DeletedRestriction());
            foreach ($mappingQuery->select('*')->from(self::MAPPING_TABLE)->orderBy('uid')->executeQuery()->fetchAllAssociative() as $mapping) {
                $mappings[is_numeric($mapping['parent'] ?? null) ? (int) $mapping['parent'] : 0][] = $mapping;
            }
        }

        foreach ($rows as $row) {
            $identifier = \is_string($row['identifier'] ?? null) ? $row['identifier'] : '';
            $uid = is_numeric($row['uid'] ?? null) ? (int) $row['uid'] : null;
            yield $identifier => ['config' => RecordMapper::toConfig($row, $mappings[$uid ?? 0] ?? []), 'uid' => $uid];
        }
    }
}
