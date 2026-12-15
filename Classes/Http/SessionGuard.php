<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Sritterkh\OidcAuthentication\Configuration\LoginContext;
use Sritterkh\OidcAuthentication\Session\SessionRegistry;
use Sritterkh\OidcAuthentication\Session\SessionStore;
use Sritterkh\OidcAuthentication\StepUp\StepUp;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\RedirectResponse;

/**
 * Ends sessions the provider has logged out (back- or front-channel logout), after TYPO3's authentication in the
 * frontend and the backend.
 */
final class SessionGuard implements MiddlewareInterface
{
    public function __construct(
        private readonly SessionStore $sessions,
        private readonly SessionRegistry $registry,
        private readonly UriBuilder $backendUris,
        private readonly LoggerInterface $logger,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getAttribute(LoginRequest::ATTRIBUTE) !== null) {
            return $handler->handle($request);
        }
        $context = StepUp::context($request);
        $identifier = $this->sessions->sessionIdentifier($request, $context);
        if ($identifier === null || $this->sessions->read($request, $context) === null || !$this->registry->isRevoked($context, $identifier)) {
            return $handler->handle($request);
        }

        $this->registry->forget($context, $identifier);
        $this->sessions->logoff($request, $context);
        $this->logger->info('Ended a {context} session logged out by the provider.', ['context' => $context->value]);

        $target = $context === LoginContext::Frontend ? (string) $request->getUri() : (string) $this->backendUris->buildUriFromRoute('login');

        return new RedirectResponse($target, 303)->withHeader('Cache-Control', 'no-store');
    }
}
