<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

$icons = [
    'oidcauthentication-extension' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauthentication/Resources/Public/Icons/Extension.svg',
    ],
    'oidcauthentication-module' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauthentication/Resources/Public/Icons/Extension.svg',
    ],
    'oidcauthentication-provider' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauthentication/Resources/Public/Icons/provider.svg',
    ],
];
foreach (['bare_id', 'keycloak', 'entra_id', 'adfs', 'google', 'auth0', 'generic'] as $type) {
    $icons['oidcauthentication-provider-' . $type] = [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:oidcauthentication/Resources/Public/Icons/Providers/' . $type . '.svg',
    ];
}

return $icons;
