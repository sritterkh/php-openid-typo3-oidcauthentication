<?php

/*
 * Kept for the TYPO3 Extension Repository and non-Composer installations; the version is set by the release
 * workflow (typo3/tailor). Composer installations use composer.json.
 */
$EM_CONF[$_EXTKEY] = [
    'title' => 'OIDC Authentication: OpenID Connect',
    'description' => 'Single sign-on for TYPO3 frontend and backend users with OpenID Connect: secure by default with PAR and PKCE, security profiles, step-up authentication, account actions (Bare.ID, Keycloak) and a backend module assessing every provider.',
    'category' => 'services',
    'author' => 'The php-oauth-oidc contributors',
    'state' => 'beta',
    'version' => '0.1.0',
    'constraints' => [
        'depends' => [
            'php' => '8.4.0-8.99.99',
            'typo3' => '13.4.0-14.99.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
