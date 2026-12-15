<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OidcAuthentication\Configuration\ProviderDefinition;
use Sritterkh\OidcAuthentication\Configuration\RelyingPartyFactory;
use Sritterkh\OidcAuthentication\Session\SessionRegistry;
use Sritterkh\OpenIdConnect\Exception\InvalidLogoutTokenException;
use Sritterkh\OpenIdConnect\Logout\FrontChannelLogout;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\Response;

/**
 * Back- and front-channel logout requests of a provider: revoke the TYPO3 sessions (frontend and backend) of the
 * provider session; {@see SessionGuard} ends them on their next request.
 */
final class LogoutChannels
{
    public function __construct(
        private readonly RelyingPartyFactory $relyingParties,
        private readonly SessionRegistry $sessions,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * OpenID Connect Back-Channel Logout 1.0, section 2.8: 200 on success, 400 for invalid tokens.
     */
    public function backChannel(ServerRequestInterface $request, ProviderDefinition $provider, string $redirectUri): ResponseInterface
    {
        try {
            $token = $this->relyingParties->create($provider, $redirectUri)->backChannelLogout()->handle($request);
        } catch (InvalidLogoutTokenException $exception) {
            $this->logger->warning('Rejected back-channel logout of provider "{provider}": {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage()]);

            return new JsonResponse(['error' => 'invalid_request', 'error_description' => 'The logout token is invalid.'], 400, ['Cache-Control' => 'no-store']);
        } catch (OAuthException $exception) {
            // e.g. the provider's keys cannot be loaded: the provider may retry
            $this->logger->error('Back-channel logout of provider "{provider}" failed: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage()]);

            return new Response('php://temp', 503, ['Cache-Control' => 'no-store']);
        }

        $count = $this->sessions->revoke($token->issuer, $token->subject, $token->sessionId);
        $this->logger->info('Back-channel logout of provider "{provider}" revoked {count} session(s).', ['provider' => $provider->identifier, 'count' => $count]);

        return new Response('php://temp', 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * OpenID Connect Front-Channel Logout 1.0: only sessions bound to the named provider session are revoked.
     */
    public function frontChannel(ServerRequestInterface $request, ProviderDefinition $provider, string $redirectUri): ResponseInterface
    {
        try {
            $logout = $this->relyingParties->create($provider, $redirectUri)->frontChannelLogout()->handle($request);
        } catch (InvalidLogoutTokenException|OAuthException $exception) {
            $this->logger->warning('Rejected front-channel logout of provider "{provider}": {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage()]);

            return new HtmlResponse('', 400, FrontChannelLogout::RESPONSE_HEADERS);
        }

        $this->sessions->revoke($logout['issuer'], null, $logout['sessionId']);

        return new HtmlResponse('<!DOCTYPE html><title>Logout</title>', 200, FrontChannelLogout::RESPONSE_HEADERS);
    }
}
