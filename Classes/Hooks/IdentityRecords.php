<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Hooks;

use Sritterkh\OidcAuthentication\Configuration\ProviderRepository;
use Sritterkh\OidcAuthentication\Provisioning\IdentityRepository;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\SysLog\Action\Database as DatabaseAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Identities linked manually in the backend: the issuer is taken from the selected provider if left empty, the
 * lookup hash is computed, and an identity can belong to one user only (per context). Identities violating that are
 * not saved; the editor gets an error message.
 */
final class IdentityRecords
{
    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly ConnectionPool $connectionPool,
    ) {}

    public function processDatamap_beforeStart(DataHandler $dataHandler): void
    {
        $records = $dataHandler->datamap[IdentityRepository::TABLE] ?? null;
        if (!\is_array($records)) {
            return;
        }

        $seen = [];
        foreach ($records as $id => $incoming) {
            if (!\is_array($incoming)) {
                continue;
            }
            $current = MathUtility::canBeInterpretedAsInteger($id) ? (BackendUtility::getRecord(IdentityRepository::TABLE, (int) $id) ?? []) : [];
            $value = static fn(string $field): string => trim((string) (\is_scalar($incoming[$field] ?? null) ? $incoming[$field] : (\is_scalar($current[$field] ?? null) ? $current[$field] : '')));

            $provider = $this->providers->find($value('provider'));
            $issuer = $value('issuer') !== '' ? $value('issuer') : ($provider?->issuer() ?? '');
            $subject = $value('subject');
            $context = $value('context') !== '' ? $value('context') : 'frontend';

            if ($issuer === '' || $subject === '') {
                $this->reject($dataHandler, $id, 'An identity needs a subject and a provider or issuer.');
                continue;
            }
            $hash = IdentityRepository::hash($issuer, $subject);
            if (isset($seen[$context . $hash]) || $this->isLinkedElsewhere($context, $hash, $id)) {
                $this->reject($dataHandler, $id, \sprintf('The identity "%s" of %s is already linked to another %s user.', $subject, $issuer, $context));
                continue;
            }
            $seen[$context . $hash] = true;

            $dataHandler->datamap[IdentityRepository::TABLE][$id]['issuer'] = $issuer;
            $dataHandler->datamap[IdentityRepository::TABLE][$id]['issuer_hash'] = $hash;
        }
    }

    private function isLinkedElsewhere(string $context, string $hash, int|string $id): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(IdentityRepository::TABLE);
        $queryBuilder->select('uid')->from(IdentityRepository::TABLE)->where(
            $queryBuilder->expr()->eq('context', $queryBuilder->createNamedParameter($context)),
            $queryBuilder->expr()->eq('issuer_hash', $queryBuilder->createNamedParameter($hash)),
        );
        if (MathUtility::canBeInterpretedAsInteger($id)) {
            $queryBuilder->andWhere($queryBuilder->expr()->neq('uid', $queryBuilder->createNamedParameter((int) $id, \TYPO3\CMS\Core\Database\Connection::PARAM_INT)));
        }

        return $queryBuilder->executeQuery()->fetchOne() !== false;
    }

    private function reject(DataHandler $dataHandler, int|string $id, string $message): void
    {
        unset($dataHandler->datamap[IdentityRepository::TABLE][$id]);
        $dataHandler->log(IdentityRepository::TABLE, MathUtility::canBeInterpretedAsInteger($id) ? (int) $id : 0, DatabaseAction::UPDATE, null, SystemLogErrorClassification::USER_ERROR, $message);
    }
}
