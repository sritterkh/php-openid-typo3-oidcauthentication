<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

ExtensionManagementUtility::addTCAcolumns('fe_users', [
    'tx_oidcauthentication_identities' => Sritterkh\OidcAuthentication\Backend\IdentityField::column('frontend'),
]);
ExtensionManagementUtility::addToAllTCAtypes('fe_users', '--div--;LLL:EXT:oidcauthentication/Resources/Private/Language/locallang_db.xlf:tab.single_sign_on, tx_oidcauthentication_identities');
