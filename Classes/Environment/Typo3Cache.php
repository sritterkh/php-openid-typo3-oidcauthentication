<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuthentication\Environment;

use DateInterval;
use DateTimeImmutable;
use Psr\SimpleCache\CacheInterface;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;

/**
 * PSR-16 adapter for a cache of the TYPO3 caching framework.
 *
 * Keys are hashed, because TYPO3 cache identifiers allow fewer characters than PSR-16 keys.
 */
final class Typo3Cache implements CacheInterface
{
    public function __construct(private readonly FrontendInterface $cache) {}

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->cache->get(self::identifier($key));

        return $value === false ? $default : $value;
    }

    public function set(string $key, mixed $value, DateInterval|int|null $ttl = null): bool
    {
        $lifetime = self::lifetime($ttl);
        if ($lifetime !== null && $lifetime <= 0) {
            return $this->delete($key);
        }

        $this->cache->set(self::identifier($key), $value, [], $lifetime);

        return true;
    }

    public function delete(string $key): bool
    {
        $this->cache->remove(self::identifier($key));

        return true;
    }

    public function clear(): bool
    {
        $this->cache->flush();

        return true;
    }

    /**
     * @param iterable<string> $keys
     *
     * @return iterable<string, mixed>
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = $this->get($key, $default);
        }

        return $values;
    }

    /**
     * @param iterable<mixed, mixed> $values
     */
    public function setMultiple(iterable $values, DateInterval|int|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set(\is_string($key) ? $key : (string) json_encode($key), $value, $ttl);
        }

        return true;
    }

    /**
     * @param iterable<string> $keys
     */
    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return $this->cache->has(self::identifier($key));
    }

    private static function identifier(string $key): string
    {
        return 'oidcauthentication_' . hash('sha256', $key);
    }

    private static function lifetime(DateInterval|int|null $ttl): ?int
    {
        if ($ttl instanceof DateInterval) {
            $now = new DateTimeImmutable();

            return $now->add($ttl)->getTimestamp() - $now->getTimestamp();
        }

        return $ttl;
    }
}
