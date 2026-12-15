<?php

declare(strict_types=1);

use Sritterkh\OidcAuthentication\Controller\BackendAccountController;

return [
    'oidcauthentication_step_up' => [
        'path' => '/oidcauthentication/step-up',
        'target' => BackendAccountController::class . '::stepUpAction',
    ],
    'oidcauthentication_account_action' => [
        'path' => '/oidcauthentication/account-action',
        'target' => BackendAccountController::class . '::accountActionAction',
    ],
    'oidcauthentication_continue' => [
        'path' => '/oidcauthentication/continue',
        'target' => BackendAccountController::class . '::continueAction',
    ],
];
