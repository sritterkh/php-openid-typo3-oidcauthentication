<?php

declare(strict_types=1);

// Links of provider identities (issuer + subject) to TYPO3 users. Created at the first login; administrators can
// inspect them, link users manually (in the tab "Single sign-on" of the user record) and unlink them by deleting the
// record. Whoever controls a link controls the account, so the table is for administrators only.

$ll = 'LLL:EXT:oidcauthentication/Resources/Private/Language/locallang_db.xlf:tx_oidcauthentication_identity';

return [
    'ctrl' => [
        'title' => $ll,
        'label' => 'subject',
        'label_alt' => 'provider,context',
        'label_alt_force' => true,
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'rootLevel' => -1,
        'adminOnly' => true,
        'searchFields' => 'subject,issuer,provider',
        'default_sortby' => 'context, provider, subject',
        'typeicon_classes' => ['default' => 'oidcauthentication-provider'],
    ],
    'columns' => [
        'context' => [
            'label' => $ll . '.context',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll . '.context.frontend', 'value' => 'frontend'],
                    ['label' => $ll . '.context.backend', 'value' => 'backend'],
                ],
                'default' => 'frontend',
                'readOnly' => true,
            ],
        ],
        'provider' => [
            'label' => $ll . '.provider',
            'description' => $ll . '.provider.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [['label' => '', 'value' => '']],
                'itemsProcFunc' => Sritterkh\OidcAuthentication\Backend\ProviderItems::class . '->addItems',
                'default' => '',
            ],
        ],
        'issuer' => [
            'label' => $ll . '.issuer',
            'description' => $ll . '.issuer.description',
            'config' => ['type' => 'input', 'size' => 60, 'max' => 1024, 'eval' => 'trim'],
        ],
        'subject' => [
            'label' => $ll . '.subject',
            'description' => $ll . '.subject.description',
            'config' => ['type' => 'input', 'size' => 40, 'max' => 255, 'eval' => 'trim', 'required' => true],
        ],
        'user_uid' => [
            'label' => $ll . '.user_uid',
            'config' => ['type' => 'number', 'size' => 10, 'readOnly' => true],
        ],
        'last_login' => [
            'label' => $ll . '.last_login',
            'config' => ['type' => 'datetime', 'readOnly' => true],
        ],
        'crdate' => [
            'label' => $ll . '.crdate',
            'config' => ['type' => 'datetime', 'readOnly' => true],
        ],
        'issuer_hash' => [
            'config' => ['type' => 'passthrough'],
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'provider, subject, issuer, --palette--;;info'],
    ],
    'palettes' => [
        'info' => ['showitem' => 'context, user_uid, --linebreak--, crdate, last_login'],
    ],
];
