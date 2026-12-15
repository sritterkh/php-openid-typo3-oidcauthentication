<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

/**
 * What an authorization transaction was started for. All purposes share the provider's one redirect URI.
 */
enum Purpose: string
{
    /** Log a user in. */
    case Login = 'login';

    /** Raise the authentication of the current session (stronger method, fresh authentication). */
    case StepUp = 'step_up';

    /** Let the current user perform an account action at the provider (e.g. change the password). */
    case Action = 'action';
}
