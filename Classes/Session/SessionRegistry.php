<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Session;

use Psr\Clock\ClockInterface;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Remembers which TYPO3 sessions belong to which provider session, so back- and front-channel logout can end them.
 *
 * Revoked sessions are ended by {@see \Sritterkh\OidcAuthentication\Http\SessionGuard} on their next request; this works with
 * every TYPO3 session backend. Identifiers are stored as hashes only.
 */
final class SessionRegistry
{
    public const TABLE = 'tx_oidcauthentication_session';

    /** Entries older than this are removed when new sessions are registered. */
    public const RETENTION = 30 * 86400;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly ClockInterface $clock,
    ) {}

    public function register(LoginContext $context, string $sessionIdentifier, AuthenticationState $state, int $userUid): void
    {
        $now = $this->clock->now()->getTimestamp();
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        $connection->delete(self::TABLE, ['context' => $context->value, 'session_hash' => self::hash($sessionIdentifier)]);
        $connection->insert(self::TABLE, [
            'crdate' => $now,
            'context' => $context->value,
            'session_hash' => self::hash($sessionIdentifier),
            'provider' => $state->provider,
            'issuer_hash' => self::hash($state->issuer),
            'subject_hash' => self::hash($state->subject),
            'sid_hash' => $state->sessionId !== null ? self::hash($state->sessionId) : '',
            'user_uid' => $userUid,
        ]);

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->delete(self::TABLE)
            ->where($queryBuilder->expr()->lt('crdate', $queryBuilder->createNamedParameter($now - self::RETENTION, Connection::PARAM_INT)))
            ->executeStatement();
    }

    /**
     * Marks the sessions of a provider session ("sid") or — without sid — of a subject as revoked.
     *
     * @return int the number of revoked sessions
     */
    public function revoke(string $issuer, ?string $subject, ?string $sessionId): int
    {
        if ($subject === null && $sessionId === null) {
            return 0;
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->update(self::TABLE)
            ->set('revoked', $this->clock->now()->getTimestamp())
            ->where($queryBuilder->expr()->eq('issuer_hash', $queryBuilder->createNamedParameter(self::hash($issuer))));
        if ($subject !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('subject_hash', $queryBuilder->createNamedParameter(self::hash($subject))));
        }
        if ($sessionId !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('sid_hash', $queryBuilder->createNamedParameter(self::hash($sessionId))));
        }

        return $queryBuilder->executeStatement();
    }

    public function isRevoked(LoginContext $context, string $sessionIdentifier): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $revoked = $queryBuilder->select('revoked')->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('context', $queryBuilder->createNamedParameter($context->value)),
                $queryBuilder->expr()->eq('session_hash', $queryBuilder->createNamedParameter(self::hash($sessionIdentifier))),
            )
            ->executeQuery()->fetchOne();

        return is_numeric($revoked) && (int) $revoked > 0;
    }

    public function forget(LoginContext $context, string $sessionIdentifier): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->delete(self::TABLE, ['context' => $context->value, 'session_hash' => self::hash($sessionIdentifier)]);
    }

    private static function hash(string $value): string
    {
        return hash('sha256', 'oidcauthentication-session-registry' . "\n" . $value);
    }
}
