<?php

declare(strict_types=1);

use Sritterkh\OidcAuthentication\Http\BackendLoginCompletion;
use Sritterkh\OidcAuthentication\Http\BackendLoginEndpoint;
use Sritterkh\OidcAuthentication\Http\FrontendAccountEndpoint;
use Sritterkh\OidcAuthentication\Http\FrontendLoginCompletion;
use Sritterkh\OidcAuthentication\Http\FrontendLoginEndpoint;
use Sritterkh\OidcAuthentication\Http\SessionGuard;

return [
    'backend' => [
        'oidcauthentication/backend-login-endpoint' => [
            'target' => BackendLoginEndpoint::class,
            'after' => ['typo3/cms-core/normalized-params-attribute', 'typo3/cms-backend/https-redirector', 'typo3/cms-backend/locked-backend'],
            'before' => ['typo3/cms-backend/backend-routing'],
        ],
        'oidcauthentication/backend-session-guard' => [
            'target' => SessionGuard::class,
            'after' => ['typo3/cms-backend/authentication'],
            'before' => ['oidcauthentication/backend-login-completion'],
        ],
        'oidcauthentication/backend-login-completion' => [
            'target' => BackendLoginCompletion::class,
            'after' => ['typo3/cms-backend/authentication'],
            'before' => ['typo3/cms-backend/backend-module-validator'],
        ],
    ],
    'frontend' => [
        'oidcauthentication/frontend-login-endpoint' => [
            'target' => FrontendLoginEndpoint::class,
            'after' => ['typo3/cms-frontend/base-redirect-resolver'],
            'before' => ['typo3/cms-frontend/static-route-resolver', 'typo3/cms-frontend/authentication'],
        ],
        'oidcauthentication/frontend-session-guard' => [
            'target' => SessionGuard::class,
            'after' => ['typo3/cms-frontend/authentication'],
            'before' => ['oidcauthentication/frontend-login-completion'],
        ],
        'oidcauthentication/frontend-login-completion' => [
            'target' => FrontendLoginCompletion::class,
            'after' => ['typo3/cms-frontend/authentication'],
            'before' => ['typo3/cms-frontend/page-resolver'],
        ],
        'oidcauthentication/frontend-account-endpoint' => [
            'target' => FrontendAccountEndpoint::class,
            'after' => ['oidcauthentication/frontend-login-completion'],
            'before' => ['typo3/cms-frontend/page-resolver'],
        ],
    ],
];
