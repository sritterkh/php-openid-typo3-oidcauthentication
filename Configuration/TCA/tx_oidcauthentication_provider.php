<?php

declare(strict_types=1);

$ll = 'LLL:EXT:oidcauthentication/Resources/Private/Language/locallang_db.xlf:tx_oidcauthentication_provider';

// Credential fields are only shown for the authentication methods that use them (RecordMapper applies the same rules,
// so values left in hidden fields have no effect).
$usesSecret = 'FIELD:authentication_method:IN:auto,client_secret_basic,client_secret_post,client_secret_jwt';
$usesKey = ['OR' => [
    'FIELD:authentication_method:IN:auto,private_key_jwt',
    // With a certificate as client authentication, signed request objects are signed with the client key.
    'AND' => ['FIELD:authentication_method:IN:tls_client_auth,self_signed_tls_client_auth', 'FIELD:request_objects:>:0'],
]];
$usesCertificate = ['OR' => ['FIELD:authentication_method:IN:tls_client_auth,self_signed_tls_client_auth', 'FIELD:dpop:=:mtls']];

// The user mapping of one context: at most one record, whose type (context) is set by the field it belongs to. The
// provider is offered in the contexts it has a mapping for.
$mapping = static fn(string $context): array => [
    'type' => 'inline',
    'foreign_table' => 'tx_oidcauthentication_mapping',
    'foreign_field' => 'parent',
    'foreign_match_fields' => ['context' => $context],
    'maxitems' => 1,
    'appearance' => [
        'collapseAll' => false,
        'expandSingle' => false,
        'showPossibleLocalizationRecords' => false,
        'useSortable' => false,
        'newRecordLinkTitle' => $ll . '.' . $context . '_mapping.new',
    ],
];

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
                    ['label' => 'Keycloak', 'value' => 'keycloak'],
                    ['label' => 'Microsoft Entra ID', 'value' => 'entra_id'],
                    ['label' => 'Google', 'value' => 'google'],
                    ['label' => 'Active Directory Federation Services (AD FS)', 'value' => 'adfs'],
                    ['label' => 'Auth0', 'value' => 'auth0'],
                    ['label' => 'Bare.ID', 'value' => 'bare_id'],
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
            'onChange' => 'reload',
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
            'displayCond' => $usesSecret,
            'label' => $ll . '.client_secret',
            'description' => $ll . '.client_secret.description',
            'config' => ['type' => 'password', 'hashed' => false, 'size' => 40, 'autocomplete' => false],
        ],
        'client_key' => [
            'displayCond' => $usesKey,
            'label' => $ll . '.client_key',
            'description' => $ll . '.client_key.description',
            'config' => ['type' => 'input', 'size' => 60, 'max' => 1024, 'eval' => 'trim', 'placeholder' => 'file:///var/www/keys/typo3-client.pem'],
        ],
        'client_key_passphrase' => [
            'displayCond' => $usesKey,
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
            'onChange' => 'reload',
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
            'onChange' => 'reload',
            'label' => $ll . '.dpop',
            'description' => $ll . '.dpop.description',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $ll . '.dpop.off', 'value' => ''],
                    ['label' => $ll . '.dpop.required', 'value' => 'required'],
                    ['label' => $ll . '.dpop.optional', 'value' => 'optional'],
                    ['label' => $ll . '.dpop.mtls', 'value' => 'mtls'],
                ],
                'default' => '',
            ],
        ],
        'tls_client_certificate' => [
            'displayCond' => $usesCertificate,
            'label' => $ll . '.tls_client_certificate',
            'description' => $ll . '.tls_client_certificate.description',
            'config' => ['type' => 'input', 'size' => 60, 'max' => 1024, 'eval' => 'trim', 'placeholder' => '/var/www/keys/typo3-client.crt'],
        ],
        'tls_client_key' => [
            'displayCond' => $usesCertificate,
            'label' => $ll . '.tls_client_key',
            'config' => ['type' => 'input', 'size' => 60, 'max' => 1024, 'eval' => 'trim', 'placeholder' => '/var/www/keys/typo3-client.key'],
        ],
        'tls_client_key_passphrase' => [
            'displayCond' => $usesCertificate,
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
        'frontend_mapping' => [
            'label' => $ll . '.frontend_mapping',
            'description' => $ll . '.frontend_mapping.description',
            'config' => $mapping('frontend'),
        ],
        'backend_mapping' => [
            'label' => $ll . '.backend_mapping',
            'description' => $ll . '.backend_mapping.description',
            'config' => $mapping('backend'),
        ],
    ],
    'palettes' => [
        'authentication' => ['showitem' => 'authentication_method, --linebreak--, client_secret, --linebreak--, client_key, --linebreak--, client_key_passphrase'],
        'mtls' => ['showitem' => 'tls_client_certificate, --linebreak--, tls_client_key, --linebreak--, tls_client_key_passphrase'],
    ],
    'types' => [
        '0' => [
            'showitem' => '
                --div--;' . $ll . '.tab.general, provider_type, title, identifier, button_label, hidden,
                --div--;' . $ll . '.tab.connection, issuer, discovery_mode, client_id, --palette--;' . $ll . '.palette.authentication;authentication, --palette--;' . $ll . '.palette.mtls;mtls, scopes,
                --div--;' . $ll . '.tab.security, profiles, pushed_authorization_requests, request_objects, dpop, token_signing_algorithms, max_clock_skew,
                --div--;' . $ll . '.tab.openid_connect, fetch_userinfo, offline_access_requires_consent, default_max_age, account_actions,
                --div--;' . $ll . '.tab.users, frontend_mapping, backend_mapping,
            ',
        ],
    ],
];
