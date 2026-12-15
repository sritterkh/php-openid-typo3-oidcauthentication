<?php

declare(strict_types=1);

use Sritterkh\OidcAuthentication\Controller\ProviderModuleController;

return [
    'oidcauthentication_providers' => [
        'parent' => 'system',
        'access' => 'admin',
        'workspaces' => 'live',
        'path' => '/module/system/oidcauthentication',
        'iconIdentifier' => 'oidcauthentication-module',
        'labels' => 'LLL:EXT:oidcauthentication/Resources/Private/Language/locallang_mod.xlf',
        'routes' => [
            '_default' => ['target' => ProviderModuleController::class . '::indexAction'],
            'new' => ['target' => ProviderModuleController::class . '::newAction'],
            'show' => ['target' => ProviderModuleController::class . '::showAction'],
        ],
    ],
];
