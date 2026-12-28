<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Provisioning;

use RuntimeException;

/**
 * No TYPO3 user can be logged in for an otherwise valid authentication.
 */
final class ProvisioningException extends RuntimeException
{
    /** The identity is not linked to a user and the provider does not create users. */
    public const USER_NOT_LINKED = 'user_not_linked';

    /** The linked user is disabled, expired or not yet active. */
    public const USER_DISABLED = 'user_disabled';

    /** The claims do not meet the access conditions of the context (e.g. a required group is missing). */
    public const ACCESS_DENIED = 'access_denied';

    /** The provider configuration does not allow creating users here (e.g. no storage folder). */
    public const NOT_ALLOWED = 'provisioning_not_allowed';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
