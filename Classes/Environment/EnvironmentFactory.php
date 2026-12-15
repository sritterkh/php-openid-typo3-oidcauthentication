<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Environment;

use Psr\Clock\ClockInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\Jose\WebToken\WebTokenJoseProvider;
use Sritterkh\OAuth\Http\Environment;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\StreamFactory;

/**
 * Builds the OIDC Authentication {@see Environment} from TYPO3 services: the core's Guzzle client (honouring HTTP settings
 * such as proxies), PSR-17 factories, the "oidcauthentication" cache and the logging framework.
 */
final class EnvironmentFactory
{
    private ?Environment $environment = null;

    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly RequestFactory $requestFactory,
        private readonly StreamFactory $streamFactory,
        private readonly Typo3Cache $cache,
        private readonly Typo3KeyProvider $keys,
        private readonly LoggerInterface $logger,
        private readonly ClockInterface $clock,
    ) {}

    public function create(): Environment
    {
        if ($this->environment !== null) {
            return $this->environment;
        }

        return $this->environment = new Environment(
            $this->httpClient,
            $this->requestFactory,
            $this->streamFactory,
            $this->cache,
            new WebTokenJoseProvider(),
            clock: $this->clock,
            keys: $this->keys,
            logger: $this->logger,
        );
    }
}
