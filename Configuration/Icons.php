<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

$icons = [
    'oidcauthentication-extension' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauthentication/Resources/Public/Icons/Extension.svg',
    ],
    // In the style of the core's module icons: "currentColor" with the accent color for the plume.
    'oidcauthentication-module' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauthentication/Resources/Public/Icons/Module.svg',
    ],
    'oidcauthentication-provider' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauthentication/Resources/Public/Icons/provider.svg',
    ],
];
foreach (['keycloak', 'entra_id', 'google', 'adfs', 'auth0', 'generic', 'bare_id'] as $type) {
    $icons['oidcauthentication-provider-' . $type] = [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauthentication/Resources/Public/Icons/Providers/' . $type . '.svg',
    ];
}

return $icons;
