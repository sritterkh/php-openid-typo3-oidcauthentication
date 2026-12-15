<?php

declare(strict_types=1);

return [
    'oidcauthentication_test_links' => [
        'path' => '/oidcauthentication-test/links',
        'access' => 'public',
        'target' => Sritterkh\OidcAuthentication\Tests\Functional\Fixtures\Extensions\OidcauthenticationTest\LinksController::class,
    ],
];
