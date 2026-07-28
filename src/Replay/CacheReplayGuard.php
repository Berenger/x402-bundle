<?php

declare(strict_types=1);

namespace X402\Bundle\Replay;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Lock\LockFactory;

final readonly class CacheReplayGuard implements ReplayGuardInterface
{
    private const string CACHE_PREFIX = 'x402_replay_';
    private const float LOCK_TTL = 5.0;

    public function __construct(
        private CacheItemPoolInterface $cache,
        private LockFactory $lockFactory,
        private int $ttl,
    ) {
    }

    public function claim(string $id): bool
    {
        $key = $this->key($id);
        $lock = $this->lockFactory->createLock($key, self::LOCK_TTL);
        if (!$lock->acquire(false)) {
            return false;
        }

        try {
            $item = $this->cache->getItem($key);

            if ($item->isHit()) {
                return false;
            }

            $item->set(true);
            $item->expiresAfter($this->ttl);
            $this->cache->save($item);

            return true;
        } finally {
            $lock->release();
        }
    }

    public function release(string $id): void
    {
        $this->cache->deleteItem($this->key($id));
    }

    private function key(string $id): string
    {
        return self::CACHE_PREFIX . hash('sha256', $id);
    }
}
