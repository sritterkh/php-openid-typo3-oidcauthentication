<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

ExtensionManagementUtility::addTCAcolumns('be_groups', [
    'tx_oidcauthentication_require_oidc' => [
        'exclude' => true,
        'label' => 'LLL:EXT:oidcauthentication/Resources/Private/Language/locallang_db.xlf:be_groups.tx_oidcauthentication_require_oidc',
        'description' => 'LLL:EXT:oidcauthentication/Resources/Private/Language/locallang_db.xlf:be_groups.tx_oidcauthentication_require_oidc.description',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
        ],
    ],
]);
ExtensionManagementUtility::addToAllTCAtypes('be_groups', 'tx_oidcauthentication_require_oidc', '', 'after:hidden');
