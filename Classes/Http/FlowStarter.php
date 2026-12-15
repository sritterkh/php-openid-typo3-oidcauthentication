<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Configuration\RelyingPartyFactory;
use Sritterkh\OidcAuthentication\Environment\SecretEncryption;
use Sritterkh\OpenIdConnect\Request\AuthenticationRequest;
use TYPO3\CMS\Core\Http\RedirectResponse;

/**
 * Starts an authorization request (login, step-up or account action) and remembers it in the transaction cookie.
 */
final class FlowStarter
{
    public function __construct(
        private readonly RelyingPartyFactory $relyingParties,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param string $errorUrl where to send the user if the request cannot be started; "oidcauthentication_error" is appended
     */
    public function start(ServerRequestInterface $request, ProviderDefinition $provider, string $redirectUri, AuthenticationRequest $authenticationRequest, PendingTransaction $pending, string $errorUrl): ResponseInterface
    {
        try {
            $redirect = $this->relyingParties->create($provider, $redirectUri)->authorize($authenticationRequest);
        } catch (OAuthException $exception) {
            $this->logger->error('Starting the {purpose} with provider "{provider}" failed: {message}', ['purpose' => $pending->purpose->value, 'provider' => $provider->identifier, 'message' => $exception->getMessage(), 'exception' => $exception]);

            return new RedirectResponse(ReturnUrl::withError($errorUrl, $exception->errorCode()->value), 303);
        }

        $store = $this->store($request);
        $store->savePending($redirect->transaction, $pending);

        return $store->applyTo(new RedirectResponse($redirect->url, 303)->withHeader('Cache-Control', 'no-store'), self::isSecure($request));
    }

    public function store(ServerRequestInterface $request): CookieTransactionStore
    {
        return CookieTransactionStore::fromRequest($request, SecretEncryption::forTransactions(), $this->clock->now()->getTimestamp());
    }

    public static function isSecure(ServerRequestInterface $request): bool
    {
        return $request->getUri()->getScheme() === 'https';
    }
}
