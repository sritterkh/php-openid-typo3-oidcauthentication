<?php

declare(strict_types=1);

$ll = 'LLL:EXT:oidcauthentication/Resources/Private/Language/locallang_db.xlf:tx_oidcauthentication_provider';

return [
    'ctrl' => [
        'title' => $ll,
        'label' => 'title',
        'label_alt' => 'identifier',
        'label_alt_force' => true,
        'sortby' => 'sorting',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'rootLevel' => 1,
        'adminOnly' => true,
        'enablecolumns' => ['disabled' => 'hidden'],
        'searchFields' => 'identifier,title,issuer,client_id',
        'typeicon_classes' => ['default' => 'oidcauthentication-provider'],
    ],
    'columns' => [
        'hidden' => [
            'label' => $ll . '.hidden',
            'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'items' => [['label' => '', 'invertStateDisplay' => true]]],
        ],
        'identifier' => [
            'label' => $ll . '.identifier',
            'description' => $ll . '.identifier.description',
            'config' => ['type' => 'input', 'size' => 30, 'max' => 64, 'required' => true, 'eval' => 'trim,lower,unique', 'placeholder' => 'company'],
        ],
        'title' => [
            'label' => $ll . '.title',
            'config' => ['type' => 'input', 'size' => 40, 'max' => 255, 'required' => true, 'eval' => 'trim'],
        ],
        'provider_type' => [
            'label' => $ll . '.provider_type',
            'description' => $ll . '.provider_type.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll . '.provider_type.generic', 'value' => 'generic'],
                    ['label' => 'Bare.ID', 'value' => 'bare_id'],
                    ['label' => 'Keycloak', 'value' => 'keycloak'],
                    ['label' => 'Microsoft Entra ID', 'value' => 'entra_id'],
                    ['label' => 'Active Directory Federation Services (AD FS)', 'value' => 'adfs'],
                    ['label' => 'Google', 'value' => 'google'],
                    ['label' => 'Auth0', 'value' => 'auth0'],
                ],
                'default' => 'generic',
            ],
        ],
        'account_actions' => [
            'label' => $ll . '.account_actions',
            'description' => $ll . '.account_actions.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll . '.account_actions.auto', 'value' => ''],
                    ['label' => $ll . '.account_actions.on', 'value' => '1'],
                    ['label' => $ll . '.account_actions.off', 'value' => '0'],
                ],
                'default' => '',
            ],
        ],
        'contexts' => [
            'label' => $ll . '.contexts',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectCheckBox',
                'items' => [
                    ['label' => $ll . '.contexts.frontend', 'value' => 'frontend'],
                    ['label' => $ll . '.contexts.backend', 'value' => 'backend'],
                ],
                'default' => 'frontend',
                'minitems' => 1,
            ],
        ],
        'button_label' => [
            'label' => $ll . '.button_label',
            'config' => ['type' => 'input', 'size' => 40, 'max' => 255, 'eval' => 'trim'],
        ],
        'issuer' => [
            'label' => $ll . '.issuer',
            'description' => $ll . '.issuer.description',
            'config' => ['type' => 'input', 'size' => 60, 'max' => 1024, 'required' => true, 'eval' => 'trim', 'placeholder' => 'https://id.example.com/realms/main'],
        ],
        'discovery_mode' => [
            'label' => $ll . '.discovery_mode',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll . '.discovery_mode.openid', 'value' => 'openid'],
                    ['label' => $ll . '.discovery_mode.oauth', 'value' => 'oauth'],
                    ['label' => $ll . '.discovery_mode.auto', 'value' => 'auto'],
                ],
                'default' => 'openid',
            ],
        ],
        'client_id' => [
            'label' => $ll . '.client_id',
            'config' => ['type' => 'input', 'size' => 40, 'max' => 255, 'required' => true, 'eval' => 'trim'],
        ],
        'authentication_method' => [
            'label' => $ll . '.authentication_method',
            'description' => $ll . '.authentication_method.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll . '.authentication_method.auto', 'value' => 'auto'],
                    ['label' => 'private_key_jwt', 'value' => 'private_key_jwt'],
                    ['label' => 'tls_client_auth', 'value' => 'tls_client_auth'],
                    ['label' => 'self_signed_tls_client_auth', 'value' => 'self_signed_tls_client_auth'],
                    ['label' => 'client_secret_jwt', 'value' => 'client_secret_jwt'],
                    ['label' => 'client_secret_basic', 'value' => 'client_secret_basic'],
                    ['label' => 'client_secret_post', 'value' => 'client_secret_post'],
                    ['label' => $ll . '.authentication_method.none', 'value' => 'none'],
                ],
                'default' => 'auto',
            ],
        ],
        'client_secret' => [
            'label' => $ll . '.client_secret',
            'description' => $ll . '.client_secret.description',
            'config' => ['type' => 'password', 'hashed' => false, 'size' => 40, 'autocomplete' => false],
        ],
        'client_key' => [
            'label' => $ll . '.client_key',
            'description' => $ll . '.client_key.description',
            'config' => ['type' => 'input', 'size' => 60, 'max' => 1024, 'eval' => 'trim', 'placeholder' => 'file:///var/www/keys/typo3-client.pem'],
        ],
        'client_key_passphrase' => [
            'label' => $ll . '.client_key_passphrase',
            'config' => ['type' => 'password', 'hashed' => false, 'size' => 40, 'autocomplete' => false],
        ],
        'scopes' => [
            'label' => $ll . '.scopes',
            'config' => ['type' => 'input', 'size' => 60, 'max' => 1024, 'eval' => 'trim', 'default' => 'profile email'],
        ],
        'profiles' => [
            'label' => $ll . '.profiles',
            'description' => $ll . '.profiles.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectCheckBox',
                'items' => [
                    ['label' => $ll . '.profiles.fapi2_security', 'value' => 'fapi2-security'],
                    ['label' => $ll . '.profiles.oauth21', 'value' => 'oauth21'],
                    ['label' => $ll . '.profiles.legacy', 'value' => 'legacy'],
                ],
            ],
        ],
        'pushed_authorization_requests' => [
            'label' => $ll . '.pushed_authorization_requests',
            'description' => $ll . '.pushed_authorization_requests.description',
            'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'default' => 1],
        ],
        'token_signing_algorithms' => [
            'label' => $ll . '.token_signing_algorithms',
            'description' => $ll . '.token_signing_algorithms.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectCheckBox',
                'items' => array_map(
                    static fn(string $algorithm): array => ['label' => $algorithm, 'value' => $algorithm],
                    ['EdDSA', 'PS256', 'ES256', 'PS384', 'ES384', 'PS512', 'ES512', 'RS256', 'RS384', 'RS512'],
                ),
            ],
        ],
        'request_objects' => [
            'label' => $ll . '.request_objects',
            'description' => $ll . '.request_objects.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll . '.request_objects.off', 'value' => 0],
                    ['label' => $ll . '.request_objects.by_value', 'value' => 1],
                    ['label' => $ll . '.request_objects.by_reference', 'value' => 2],
                ],
                'default' => 0,
            ],
        ],
        'dpop' => [
            'label' => $ll . '.dpop',
            'description' => $ll . '.dpop.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll . '.dpop.off', 'value' => ''],
                    ['label' => $ll . '.dpop.required', 'value' => 'required'],
                    ['label' => $ll . '.dpop.optional', 'value' => 'optional'],
                ],
                'default' => '',
            ],
        ],
        'tls_client_certificate' => [
            'label' => $ll . '.tls_client_certificate',
            'description' => $ll . '.tls_client_certificate.description',
            'config' => ['type' => 'input', 'size' => 60, 'max' => 1024, 'eval' => 'trim', 'placeholder' => '/var/www/keys/typo3-client.crt'],
        ],
        'tls_client_key' => [
            'label' => $ll . '.tls_client_key',
            'config' => ['type' => 'input', 'size' => 60, 'max' => 1024, 'eval' => 'trim', 'placeholder' => '/var/www/keys/typo3-client.key'],
        ],
        'tls_client_key_passphrase' => [
            'label' => $ll . '.tls_client_key_passphrase',
            'config' => ['type' => 'password', 'hashed' => false, 'size' => 40, 'autocomplete' => false],
        ],
        'max_clock_skew' => [
            'label' => $ll . '.max_clock_skew',
            'config' => ['type' => 'number', 'size' => 5, 'range' => ['lower' => 0, 'upper' => 600], 'default' => 0],
        ],
        'fetch_userinfo' => [
            'label' => $ll . '.fetch_userinfo',
            'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'default' => 1],
        ],
        'offline_access_requires_consent' => [
            'label' => $ll . '.offline_access_requires_consent',
            'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'default' => 1],
        ],
        'default_max_age' => [
            'label' => $ll . '.default_max_age',
            'description' => $ll . '.default_max_age.description',
            'config' => ['type' => 'number', 'size' => 8, 'range' => ['lower' => 0], 'default' => 0],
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
        'fe_storage_pid' => [
            'label' => $ll . '.fe_storage_pid',
            'config' => ['type' => 'group', 'allowed' => 'pages', 'maxitems' => 1, 'size' => 1],
        ],
        'fe_groups' => [
            'label' => $ll . '.fe_groups',
            'config' => ['type' => 'select', 'renderType' => 'selectMultipleSideBySide', 'foreign_table' => 'fe_groups', 'size' => 5],
        ],
        'be_groups' => [
            'label' => $ll . '.be_groups',
            'config' => ['type' => 'select', 'renderType' => 'selectMultipleSideBySide', 'foreign_table' => 'be_groups', 'size' => 5],
        ],
        'claim_mapping' => [
            'label' => $ll . '.claim_mapping',
            'description' => $ll . '.claim_mapping.description',
            'config' => ['type' => 'text', 'rows' => 5, 'cols' => 40, 'placeholder' => "email = email\nfirst_name = given_name\nlast_name = family_name"],
        ],
        'group_mapping' => [
            'label' => $ll . '.group_mapping',
            'description' => $ll . '.group_mapping.description',
            'config' => ['type' => 'text', 'rows' => 5, 'cols' => 40, 'placeholder' => "groups = editors => backend:4\ngroups = members => frontend:2"],
        ],
        'group_sync' => [
            'label' => $ll . '.group_sync',
            'description' => $ll . '.group_sync.description',
            'config' => ['type' => 'check', 'renderType' => 'checkboxToggle', 'default' => 0],
        ],
        'be_required_acr' => [
            'label' => $ll . '.be_required_acr',
            'description' => $ll . '.be_required_acr.description',
            'config' => ['type' => 'input', 'size' => 30, 'max' => 255, 'eval' => 'trim', 'placeholder' => 'phr'],
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => '
                --div--;' . $ll . '.tab.general, provider_type, title, identifier, contexts, button_label, hidden,
                --div--;' . $ll . '.tab.connection, issuer, discovery_mode, client_id, authentication_method, client_secret, client_key, client_key_passphrase, scopes,
                --div--;' . $ll . '.tab.security, profiles, pushed_authorization_requests, request_objects, dpop, token_signing_algorithms, max_clock_skew, be_required_acr,
                --div--;' . $ll . '.tab.mtls, tls_client_certificate, tls_client_key, tls_client_key_passphrase,
                --div--;' . $ll . '.tab.openid_connect, fetch_userinfo, offline_access_requires_consent, default_max_age, account_actions,
                --div--;' . $ll . '.tab.users, provisioning_mode, link_by_verified_email, fe_storage_pid, fe_groups, be_groups, claim_mapping, group_mapping, group_sync,
            ',
        ],
    ],
];
