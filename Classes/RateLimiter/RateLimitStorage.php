<?php

declare(strict_types=1);

namespace Datamints\Analytics\RateLimiter;

use Symfony\Component\RateLimiter\LimiterStateInterface;
use Symfony\Component\RateLimiter\Policy\Window;
use Symfony\Component\RateLimiter\Storage\StorageInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;

/**
 * Rate limiter storage over the extension-owned cache "datamints_analytics_ratelimit"
 * (FileBackend: respects lifetimes and is cleaned by the core garbage collection).
 */
class RateLimitStorage implements StorageInterface
{
    public const CACHE_IDENTIFIER = 'datamints_analytics_ratelimit';

    private FrontendInterface $cache;

    public function __construct(CacheManager $cacheManager)
    {
        $this->cache = $cacheManager->getCache(self::CACHE_IDENTIFIER);
    }

    public function save(LimiterStateInterface $limiterState): void
    {
        $this->cache->set(
            sha1($limiterState->getId()),
            serialize($limiterState),
            [],
            max(1, $limiterState->getExpirationTime() ?? 120)
        );
    }

    public function fetch(string $limiterStateId): ?LimiterStateInterface
    {
        $item = $this->cache->get(sha1($limiterStateId));
        if (!$item) {
            return null;
        }
        $value = unserialize($item, ['allowed_classes' => [Window::class]]);

        return $value instanceof LimiterStateInterface ? $value : null;
    }

    public function delete(string $limiterStateId): void
    {
        $this->cache->remove(sha1($limiterStateId));
    }
}
