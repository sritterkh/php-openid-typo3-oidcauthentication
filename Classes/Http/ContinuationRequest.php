<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OpenIdConnect\AuthenticationResult;

/**
 * A validated step-up or account action response on its way to the session it belongs to; checked and applied after
 * TYPO3's authentication by {@see ContinuationHandler}.
 */
final class ContinuationRequest
{
    public const ATTRIBUTE = 'oidcauthentication.continuation';

    public function __construct(
        public readonly ProviderDefinition $provider,
        public readonly LoginContext $context,
        public readonly PendingTransaction $pending,
        public readonly AuthenticationResult $result,
        public readonly ?string $actionStatus = null,
    ) {}
}
