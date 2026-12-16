<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Environment;

use DateTimeImmutable;
use LogicException;
use Sritterkh\OAuth\Jar\RequestObjectPublisher;
use Sritterkh\OidcAuthentication\Http\RequestObjects;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Publishes request objects at the provider's request-object endpoint of TYPO3 ({@see RequestObjects}). Created
 * with the configuration, which knows the redirect URI but not the services; those are looked up when publishing.
 */
final class Typo3RequestObjectPublisher implements RequestObjectPublisher
{
    /**
     * @param string|null $redirectUri null while the configuration is only validated
     */
    public function __construct(private readonly ?string $redirectUri) {}

    public function publish(string $requestObject, DateTimeImmutable $expiresAt): string
    {
        if ($this->redirectUri === null) {
            throw new LogicException('Request objects can only be published for a redirect URI.');
        }

        return GeneralUtility::makeInstance(RequestObjects::class)->publisher($this->redirectUri)->publish($requestObject, $expiresAt);
    }
}
