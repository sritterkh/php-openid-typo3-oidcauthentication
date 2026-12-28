<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Cache\Backend\FileBackend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;

defined('TYPO3') or die();

// Provider metadata, JWK Sets and replay protection. Entries expire on their own; flushing is always safe.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['oidcauthentication'] ??= [
    'frontend' => VariableFrontend::class,
    'backend' => FileBackend::class,
    'groups' => ['system'],
];

// Parameters appended to return URLs (errors, results of account actions). Without a cHash, TYPO3 answers such
// requests with "page not found"; the login content element that reads them is not cached (USER_INT).
$GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'] = array_values(array_unique([
    ...($GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'] ?? []),
    'oidcauthentication_error',
    'oidcauthentication_action',
    'oidcauthentication_action_status',
]));

// Authenticates users whose OpenID Connect login was validated by an OIDC Authentication endpoint in the same request. The high
// priority lets it answer before the password service; it ignores every request without such a validated login.
TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addService(
    'oidcauthentication',
    'auth',
    Sritterkh\OidcAuthentication\Authentication\OidcAuthenticationService::class,
    [
        'title' => 'OIDC Authentication OpenID Connect authentication',
        'description' => 'Logs in frontend and backend users authenticated by an OpenID Provider.',
        'subtype' => 'getUserFE,authUserFE,getUserBE,authUserBE',
        'available' => true,
        'priority' => 80,
        'quality' => 80,
        'os' => '',
        'exec' => '',
        'className' => Sritterkh\OidcAuthentication\Authentication\OidcAuthenticationService::class,
    ],
);

// Backend login provider. With password login disabled for everyone, the password form is removed as well (the
// authentication service refuses password logins in any case).
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['backend']['loginProviders'][Sritterkh\OidcAuthentication\LoginProvider\OpenIdConnectLoginProvider::IDENTIFIER] = [
    'provider' => Sritterkh\OidcAuthentication\LoginProvider\OpenIdConnectLoginProvider::class,
    'sorting' => 75,
    'iconIdentifier' => 'oidcauthentication-provider',
    'label' => 'LLL:EXT:oidcauthentication/Resources/Private/Language/locallang.xlf:login.provider',
];
if (($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['oidcauthentication']['backendPasswordLogin'] ?? null) === 'disabled') {
    unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['backend']['loginProviders'][1433416747]);
}

// <oidcauthentication:loginProviders>, <oidcauthentication:stepUp.url>, <oidcauthentication:account.actionUrl>, … without namespace declaration.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['fluid']['namespaces']['oidcauthentication'] ??= ['Sritterkh\\OidcAuthentication\\ViewHelpers'];

// Encrypts secrets and inline keys of provider records on save.
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['oidcauthentication'] = Sritterkh\OidcAuthentication\Hooks\EncryptSecretsOnSave::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['oidcauthentication-identities'] = Sritterkh\OidcAuthentication\Hooks\IdentityRecords::class;
