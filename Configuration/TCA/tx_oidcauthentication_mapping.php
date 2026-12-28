<?php

declare(strict_types=1);

// User mapping of a provider for one context (frontend or backend): who may sign in, how users are created and linked,
// and which fields and groups they get. Edited inline in the provider record (fields "frontend_mapping" and
// "backend_mapping"), which also set the context.

$ll = 'LLL:EXT:oidcauthentication/Resources/Private/Language/locallang_db.xlf:tx_oidcauthentication_mapping';

$common = '--palette--;' . $ll . '.palette.access;access, provisioning_mode, link_by_verified_email';
$mapping = 'group_mapping, group_sync, claim_mapping';

return [
    'ctrl' => [
        'title' => $ll,
        'label' => 'context',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'type' => 'context',
        'rootLevel' => 1,
        'adminOnly' => true,
        'hideTable' => true,
        'enablecolumns' => ['disabled' => 'hidden'],
        'typeicon_classes' => ['default' => 'oidcauthentication-provider'],
    ],
    'columns' => [
        'hidden' => [
            'label' => $ll . '.hidden',
            'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'items' => [['label' => '', 'invertStateDisplay' => true]]],
        ],
        'parent' => [
            'config' => ['type' => 'passthrough'],
        ],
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
        'access_rules' => [
            'label' => $ll . '.access_rules',
            'description' => $ll . '.access_rules.description',
            'config' => ['type' => 'text', 'rows' => 4, 'cols' => 40, 'placeholder' => "groups = editors\nemail_verified = true"],
        ],
        'access_match' => [
            'label' => $ll . '.access_match',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll . '.access_match.any', 'value' => 'any'],
                    ['label' => $ll . '.access_match.all', 'value' => 'all'],
                ],
                'default' => 'any',
            ],
        ],
        'required_acr' => [
            'label' => $ll . '.required_acr',
            'description' => $ll . '.required_acr.description',
            'config' => ['type' => 'input', 'size' => 30, 'max' => 255, 'eval' => 'trim', 'placeholder' => 'phr'],
        ],
        'provisioning_mode' => [
            'label' => $ll . '.provisioning_mode',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll . '.provisioning_mode.create_and_link', 'value' => 'create_and_link'],
                    ['label' => $ll . '.provisioning_mode.create', 'value' => 'create'],
                    ['label' => $ll . '.provisioning_mode.link', 'value' => 'link'],
                ],
                'default' => 'create_and_link',
            ],
        ],
        'link_by_verified_email' => [
            'label' => $ll . '.link_by_verified_email',
            'description' => $ll . '.link_by_verified_email.description',
            'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'default' => 0],
        ],
        'storage_pid' => [
            'label' => $ll . '.storage_pid',
            'description' => $ll . '.storage_pid.description',
            'config' => ['type' => 'group', 'allowed' => 'pages', 'maxitems' => 1, 'size' => 1],
        ],
        'fe_groups' => [
            'label' => $ll . '.groups',
            'config' => ['type' => 'select', 'renderType' => 'selectMultipleSideBySide', 'foreign_table' => 'fe_groups', 'size' => 5],
        ],
        'be_groups' => [
            'label' => $ll . '.groups',
            'config' => ['type' => 'select', 'renderType' => 'selectMultipleSideBySide', 'foreign_table' => 'be_groups', 'size' => 5],
        ],
        'group_mapping' => [
            'label' => $ll . '.group_mapping',
            'description' => $ll . '.group_mapping.description',
            'config' => ['type' => 'text', 'rows' => 4, 'cols' => 40, 'placeholder' => "groups = editors => 4\nroles = admin => 5"],
        ],
        'group_sync' => [
            'label' => $ll . '.group_sync',
            'description' => $ll . '.group_sync.description',
            'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'default' => 0],
        ],
        'claim_mapping' => [
            'label' => $ll . '.claim_mapping',
            'description' => $ll . '.claim_mapping.description',
            'config' => ['type' => 'text', 'rows' => 4, 'cols' => 40, 'placeholder' => "email = email\nfirst_name = given_name\nlast_name = family_name"],
        ],
    ],
    'palettes' => [
        'access' => ['showitem' => 'access_rules, --linebreak--, access_match'],
    ],
    'types' => [
        'frontend' => ['showitem' => $common . ', storage_pid, fe_groups, ' . $mapping . ', hidden'],
        'backend' => ['showitem' => $common . ', be_groups, ' . $mapping . ', required_acr, hidden'],
    ],
];
