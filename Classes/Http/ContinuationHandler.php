<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\OidcAuthentication\Session\AuthenticationState;
use Sritterkh\OidcAuthentication\Session\SessionStore;
use TYPO3\CMS\Core\Http\RedirectResponse;

/**
 * Applies a validated step-up or account action response to the current session — only if it was performed by the
 * user the session belongs to.
 */
final class ContinuationHandler
{
    public function __construct(
        private readonly SessionStore $sessions,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(ServerRequestInterface $request, ContinuationRequest $continuation): ResponseInterface
    {
        $returnUrl = $continuation->pending->returnUrl;
        $state = $this->sessions->read($request, $continuation->context);
        if ($state === null) {
            return self::redirect(ReturnUrl::withError($returnUrl, 'not_logged_in'));
        }
        if (!$state->isSameUserAs($continuation->result)) {
            $this->logger->warning('A {purpose} with provider "{provider}" was performed by another user than the one of the session.', ['purpose' => $continuation->pending->purpose->value, 'provider' => $continuation->provider->identifier]);

            return self::redirect(ReturnUrl::withError($returnUrl, 'session_mismatch'));
        }

        // The provider authenticated the user again: keep the session's authentication information current.
        $this->sessions->write($request, $continuation->context, AuthenticationState::fromResult($continuation->provider, $continuation->result));

        if ($continuation->pending->purpose === Purpose::Action) {
            $returnUrl .= (str_contains($returnUrl, '?') ? '&' : '?') . http_build_query([
                'oidcauthentication_action' => $continuation->pending->action,
                'oidcauthentication_action_status' => $continuation->actionStatus ?? 'success',
            ], '', '&', \PHP_QUERY_RFC3986);
        }

        return self::redirect($returnUrl);
    }

    private static function redirect(string $url): ResponseInterface
    {
        return new RedirectResponse($url, 303)->withHeader('Cache-Control', 'no-store');
    }
}
