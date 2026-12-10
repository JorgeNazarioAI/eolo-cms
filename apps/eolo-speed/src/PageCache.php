<?php
namespace App\Apps\EoloSpeed;

use App\Core\CacheService;

/**
 * Thin wrapper around the core CacheService with this App's own key
 * namespace ("speed_") so it never collides with PageController's separate
 * page_<slug> cache. Same flat-file storage, same limitation: no per-key
 * enumeration, so invalidation is always clearAll() (see EoloSpeedApp).
 */
final class PageCache
{
    private CacheService $store;
    private int $ttl;

    public function __construct(int $ttlSeconds)
    {
        $this->store = new CacheService();
        $this->ttl   = max(60, $ttlSeconds);
    }

    public function get(string $path)
    {
        return $this->store->getPage('speed_' . $path, $this->ttl);
    }

    public function set(string $path, string $content): void
    {
        $this->store->setPage('speed_' . $path, $content);
    }

    public function purgeAll(): void
    {
        $this->store->clearAll();
    }
}
