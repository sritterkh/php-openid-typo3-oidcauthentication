<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Provisioning;

use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Links OpenID Connect identities (issuer + subject) to TYPO3 users. The issuer + subject pair is the only stable
 * identifier of a user at a provider; e-mail addresses and usernames can change or be reassigned.
 */
final class IdentityRepository
{
    public const TABLE = 'tx_oidcauthentication_identity';

    public function __construct(private readonly ConnectionPool $connectionPool) {}

    public function findUserUid(LoginContext $context, string $issuer, string $subject): ?int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $uid = $queryBuilder
            ->select('user_uid')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq('context', $queryBuilder->createNamedParameter($context->value)),
                $queryBuilder->expr()->eq('issuer_hash', $queryBuilder->createNamedParameter(self::hash($issuer, $subject))),
            )
            ->executeQuery()
            ->fetchOne();

        return is_numeric($uid) ? (int) $uid : null;
    }

    public function link(LoginContext $context, string $provider, string $issuer, string $subject, int $userUid, int $now): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->insert(self::TABLE, [
            'pid' => 0,
            'crdate' => $now,
            'tstamp' => $now,
            'context' => $context->value,
            'provider' => $provider,
            'issuer' => $issuer,
            'subject' => $subject,
            'issuer_hash' => self::hash($issuer, $subject),
            'user_uid' => $userUid,
            'last_login' => $now,
        ]);
    }

    public function touch(LoginContext $context, string $issuer, string $subject, int $now): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->update(
            self::TABLE,
            ['last_login' => $now, 'tstamp' => $now],
            ['context' => $context->value, 'issuer_hash' => self::hash($issuer, $subject)],
        );
    }

    public function unlink(LoginContext $context, string $issuer, string $subject): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE)->delete(
            self::TABLE,
            ['context' => $context->value, 'issuer_hash' => self::hash($issuer, $subject)],
        );
    }

    /**
     * Issuers can be long URLs; a hash keeps the unique index small and lookups exact.
     */
    private static function hash(string $issuer, string $subject): string
    {
        return hash('sha256', $issuer . "\n" . $subject);
    }
}
