<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

/**
 * Where a provider can be used for login.
 */
enum LoginContext: string
{
    case Frontend = 'frontend';
    case Backend = 'backend';
}
