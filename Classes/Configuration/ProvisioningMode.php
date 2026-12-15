<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Configuration;

/**
 * How users are created or found on their first login with a provider.
 */
enum ProvisioningMode: string
{
    /** Only existing users can log in; they must already be linked (or be found by verified e-mail if enabled). */
    case Link = 'link';

    /** Every unknown identity gets a new user. */
    case Create = 'create';

    /** Link existing users if possible, otherwise create a new one. */
    case CreateAndLink = 'create_and_link';
}
