<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Provisioning;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\OidcAuthentication\Configuration\ContextProvisioning;
use Sritterkh\OidcAuthentication\Configuration\GroupMappingRule;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProvisioningMode;
use Sritterkh\OidcAuthentication\Configuration\ProvisioningOptions;
use Sritterkh\OidcAuthentication\Http\LoginRequest;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * Resolves, links, creates and updates the TYPO3 user for a validated authentication.
 *
 * First, the claims must meet the access conditions of the context. Then: existing identity → (optional) user with
 * the same verified e-mail → new user, depending on the provisioning mode of the context. Mapped fields and groups
 * are updated on every login; protected fields never change.
 */
final class UserProvisioner
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly IdentityRepository $identities,
        private readonly PasswordHashFactory $passwordHashFactory,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @return array<string, mixed> the user record
     *
     * @throws ProvisioningException
     */
    public function provision(LoginRequest $login): array
    {
        $context = $login->context;
        $options = $login->provider->provisioning->for($context);
        $idToken = $login->result->idToken;
        $claims = $login->result->claims()->all();
        $now = $this->clock->now()->getTimestamp();
        $table = self::table($context);

        if (!$options->access->allows($claims)) {
            throw new ProvisioningException(ProvisioningException::ACCESS_DENIED, \sprintf('The claims do not meet the access conditions for the %s.', $context->value));
        }

        $uid = $this->identities->findUserUid($context, $idToken->issuer(), $idToken->subject());
        if ($uid !== null) {
            $user = $this->fetchUser($table, $uid);
            if ($user === null) {
                // The linked user was deleted: forget the identity and treat the login like a first login.
                $this->identities->unlink($context, $idToken->issuer(), $idToken->subject());
            } else {
                $this->assertActive($user, $now);
                $this->identities->touch($context, $idToken->issuer(), $idToken->subject(), $now);

                return $this->update($table, $user, $options, $claims, $context);
            }
        }

        if ($options->linkByVerifiedEmail && $options->mode !== ProvisioningMode::Create) {
            $user = $this->findByVerifiedEmail($table, $context, $options, $claims);
            if ($user !== null) {
                $this->assertActive($user, $now);
                $this->identities->link($context, $login->provider->identifier, $idToken->issuer(), $idToken->subject(), RecordValue::int($user, 'uid'), $now);
                $this->logger->info('Linked {context} user {uid} to {issuer} by verified e-mail.', ['context' => $context->value, 'uid' => RecordValue::int($user, 'uid'), 'issuer' => $idToken->issuer()]);

                return $this->update($table, $user, $options, $claims, $context);
            }
        }

        if ($options->mode === ProvisioningMode::Link) {
            throw new ProvisioningException(ProvisioningException::USER_NOT_LINKED, 'The identity is not linked to a user, and the provider does not create users.');
        }

        $user = $this->create($table, $login, $options, $claims, $now);
        $this->identities->link($context, $login->provider->identifier, $idToken->issuer(), $idToken->subject(), RecordValue::int($user, 'uid'), $now);
        $this->logger->info('Created {context} user {uid} for {issuer}.', ['context' => $context->value, 'uid' => RecordValue::int($user, 'uid'), 'issuer' => $idToken->issuer()]);

        return $user;
    }

    public static function table(LoginContext $context): string
    {
        return $context === LoginContext::Frontend ? 'fe_users' : 'be_users';
    }

    /**
     * @param array<string, mixed> $claims
     *
     * @return array<string, mixed>
     */
    private function create(string $table, LoginRequest $login, ContextProvisioning $options, array $claims, int $now): array
    {
        $context = $login->context;
        if ($context === LoginContext::Frontend && $options->storagePid === 0) {
            throw new ProvisioningException(ProvisioningException::NOT_ALLOWED, 'No storage folder for frontend users is configured.');
        }

        $pid = $context === LoginContext::Frontend ? $options->storagePid : 0;
        $groups = self::applyGroupMapping($options->groups, $options, $claims);
        $record = $this->mappedFields($table, $options, $claims) + [
            'pid' => $pid,
            'crdate' => $now,
            'tstamp' => $now,
            'username' => $this->uniqueUsername($table, $pid, $context, self::usernameCandidate($login->provider->provisioning, $claims, $login->result->subject())),
            // A random, never disclosed password: the account is used through OpenID Connect only.
            'password' => $this->passwordHashFactory->getDefaultHashInstance($context === LoginContext::Frontend ? 'FE' : 'BE')->getHashedPassword(bin2hex(random_bytes(32))),
            'usergroup' => implode(',', $groups),
        ];
        if ($table === 'be_users') {
            $record['admin'] = 0;
        }

        $connection = $this->connectionPool->getConnectionForTable($table);
        $connection->insert($table, $record);
        $uid = (int) $connection->lastInsertId();

        return $this->fetchUser($table, $uid) ?? throw new ProvisioningException(ProvisioningException::NOT_ALLOWED, 'The new user cannot be read back.');
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $claims
     *
     * @return array<string, mixed>
     */
    private function update(string $table, array $user, ContextProvisioning $options, array $claims, LoginContext $context): array
    {
        $changes = $this->mappedFields($table, $options, $claims);

        $currentGroups = array_values(array_filter(array_map('intval', explode(',', \is_scalar($user['usergroup'] ?? null) ? (string) $user['usergroup'] : '')), static fn(int $group): bool => $group > 0));
        $groups = self::applyGroupMapping($currentGroups, $options, $claims);
        if ($groups !== $currentGroups) {
            $changes['usergroup'] = implode(',', $groups);
        }

        $changes = array_filter($changes, static fn(mixed $value, string $field): bool => ($user[$field] ?? null) !== $value, \ARRAY_FILTER_USE_BOTH);
        if ($changes === []) {
            return $user;
        }

        $changes['tstamp'] = $this->clock->now()->getTimestamp();
        $this->connectionPool->getConnectionForTable($table)->update($table, $changes, ['uid' => RecordValue::int($user, 'uid')]);

        return $changes + $user;
    }

    /**
     * Values of mapped fields that exist in the table and are not protected.
     *
     * @param array<string, mixed> $claims
     *
     * @return array<string, string|int>
     */
    private function mappedFields(string $table, ContextProvisioning $options, array $claims): array
    {
        $columns = array_keys($this->connectionPool->getConnectionForTable($table)->createSchemaManager()->listTableColumns($table));
        $columns = array_map('strtolower', $columns);

        $fields = [];
        foreach ($options->claimMapping as $field => $claim) {
            $value = $claims[$claim] ?? null;
            if (\in_array($field, ProvisioningOptions::PROTECTED_FIELDS, true) || !\in_array(strtolower($field), $columns, true)) {
                continue;
            }
            if (\is_string($value) || \is_int($value)) {
                $fields[$field] = \is_string($value) ? mb_substr($value, 0, 255) : $value;
            } elseif (\is_bool($value)) {
                $fields[$field] = (int) $value;
            }
        }

        return $fields;
    }

    /**
     * Adds groups whose rules match; with group synchronisation, removes mapped groups whose rules no longer match.
     *
     * @param list<int>            $groups
     * @param array<string, mixed> $claims
     *
     * @return list<int>
     */
    private static function applyGroupMapping(array $groups, ContextProvisioning $options, array $claims): array
    {
        $rules = $options->groupMapping;
        $granted = array_map(static fn(GroupMappingRule $rule): int => $rule->group, array_filter($rules, static fn(GroupMappingRule $rule): bool => $rule->matches($claims)));
        if ($options->synchronizeGroups) {
            $managed = array_map(static fn(GroupMappingRule $rule): int => $rule->group, $rules);
            $groups = array_diff($groups, $managed);
        }

        return array_values(array_unique([...$groups, ...$granted]));
    }

    /**
     * @param array<string, mixed> $claims
     *
     * @return array<string, mixed>|null
     */
    private function findByVerifiedEmail(string $table, LoginContext $context, ContextProvisioning $options, array $claims): ?array
    {
        $email = $claims['email'] ?? null;
        if (($claims['email_verified'] ?? null) !== true || !\is_string($email) || $email === '') {
            return null;
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $queryBuilder->select('*')->from($table)->where($queryBuilder->expr()->eq('email', $queryBuilder->createNamedParameter($email)));
        if ($context === LoginContext::Frontend && $options->storagePid > 0) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($options->storagePid, Connection::PARAM_INT)));
        }
        $rows = $queryBuilder->setMaxResults(2)->executeQuery()->fetchAllAssociative();

        // Ambiguous addresses are never linked.
        return \count($rows) === 1 ? $rows[0] : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchUser(string $table, int $uid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $row = $queryBuilder->select('*')->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()->fetchAssociative();

        return \is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $user
     */
    private function assertActive(array $user, int $now): void
    {
        $start = RecordValue::int($user, 'starttime');
        $end = RecordValue::int($user, 'endtime');
        if (RecordValue::int($user, 'disable') === 1 || ($start > 0 && $start > $now) || ($end > 0 && $end <= $now)) {
            throw new ProvisioningException(ProvisioningException::USER_DISABLED, 'The linked user is disabled or not active.');
        }
    }

    /**
     * @param array<string, mixed> $claims
     */
    private static function usernameCandidate(ProvisioningOptions $options, array $claims, string $subject): string
    {
        $candidate = $claims[$options->usernameClaim] ?? $claims['preferred_username'] ?? $claims['email'] ?? null;
        $candidate = \is_string($candidate) && $candidate !== '' ? $candidate : 'oidc-' . substr(hash('sha256', $subject), 0, 16);
        $candidate = mb_strtolower((string) preg_replace('/[^\p{L}\p{N}@._-]+/u', '', $candidate));

        return mb_substr($candidate !== '' ? $candidate : 'oidc-user', 0, 200);
    }

    private function uniqueUsername(string $table, int $pid, LoginContext $context, string $candidate): string
    {
        $username = $candidate;
        for ($suffix = 2; $this->usernameExists($table, $pid, $context, $username); ++$suffix) {
            $username = $candidate . '-' . $suffix;
        }

        return $username;
    }

    private function usernameExists(string $table, int $pid, LoginContext $context, string $username): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        // Deleted users count as well: restoring one must not produce two users with the same name.
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder->count('uid')->from($table)->where($queryBuilder->expr()->eq('username', $queryBuilder->createNamedParameter($username)));
        if ($context === LoginContext::Frontend) {
            // Frontend usernames are unique per storage folder.
            $queryBuilder->andWhere($queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pid, Connection::PARAM_INT)));
        }

        return RecordValue::int(['count' => $queryBuilder->executeQuery()->fetchOne()], 'count') > 0;
    }
}
