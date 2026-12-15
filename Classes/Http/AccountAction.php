<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

/**
 * Keycloak application-initiated actions ("kc_action"), as supported by Keycloak and Bare.ID. Which actions are
 * available depends on the required actions enabled in the realm.
 */
final class AccountAction
{
    public const UPDATE_PASSWORD = 'UPDATE_PASSWORD';
    public const CONFIGURE_TOTP = 'CONFIGURE_TOTP';
    public const REGISTER_SECURITY_KEY = 'webauthn-register';
    public const REGISTER_PASSKEY = 'webauthn-register-passwordless';
    public const UPDATE_PROFILE = 'UPDATE_PROFILE';
    public const UPDATE_EMAIL = 'UPDATE_EMAIL';
    public const DELETE_ACCOUNT = 'delete_account';

    /** Statuses returned by the provider in "kc_action_status". */
    public const STATUSES = ['success', 'cancelled', 'error'];

    private function __construct() {}

    /**
     * Known actions plus custom ones and "delete_credential:{id}"; restricted to a safe character set.
     */
    public static function isValid(string $action): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{1,64}(:[A-Za-z0-9_-]{1,128})?$/', $action) === 1;
    }
}
