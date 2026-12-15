<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Tests\Functional;

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Http\Application;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\ClassLoadingInformation;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\FrameworkState;

/**
 * Runs backend requests through the complete backend middleware stack, like the testing framework does for frontend
 * requests.
 */
trait BackendRequestTrait
{
    /**
     * @param array<string, string>      $cookies
     * @param array<string, string>|null $body
     */
    private function executeBackendRequest(string $url, array $cookies = [], string $method = 'GET', ?array $body = null): ResponseInterface
    {
        $outputBufferLevel = ob_get_level();
        FrameworkState::push();
        FrameworkState::reset();
        $uri = new \TYPO3\CMS\Core\Http\Uri($url);
        $_SERVER['HTTP_HOST'] = $_SERVER['SERVER_NAME'] = $uri->getHost();
        $_SERVER['SCRIPT_NAME'] = '/index.php';

        try {
            $container = Bootstrap::init(ClassLoadingInformation::getClassLoader());
            // Like separate HTTP requests: nothing (e.g. form protection bound to an earlier user object) carries over.
            $container->get(\TYPO3\CMS\Core\Cache\CacheManager::class)->getCache('runtime')->flush();
            parse_str($uri->getQuery(), $query);
            $request = new ServerRequest($uri, $method, 'php://input', [], [
                'HTTP_HOST' => $uri->getHost(),
                'SERVER_NAME' => $uri->getHost(),
                'HTTPS' => $uri->getScheme() === 'https' ? 'on' : 'off',
                'SCRIPT_NAME' => '/index.php',
                'REMOTE_ADDR' => '127.0.0.1',
                'REQUEST_URI' => $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : ''),
            ]);
            $request = $request->withQueryParams($query)->withCookieParams($cookies)->withParsedBody($body);

            return $container->get(Application::class)->handle($request);
        } finally {
            // The backend opens output buffers it does not close in a sub-request.
            while (ob_get_level() > $outputBufferLevel) {
                ob_end_clean();
            }
            FrameworkState::pop();
        }
    }
}
