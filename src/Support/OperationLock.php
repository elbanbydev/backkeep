<?php

declare(strict_types=1);

namespace Backkeep\Support;

use Backkeep\Exceptions\BackkeepException;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;

/**
 * One backup or restore at a time, across every process on the machine.
 *
 * Two restores racing each other, or a backup writing into a database that is
 * being restored, is how a bad afternoon becomes an unrecoverable one. The
 * lock is a cache lock, so it also holds across queue workers.
 */
final class OperationLock
{
    private const KEY = 'backkeep:operation';

    private ?Lock $lock = null;

    public function __construct(private readonly CacheFactory $cache) {}

    public function acquire(int $seconds = 3600): void
    {
        $store = $this->cache->store();
        $concrete = $store instanceof CacheRepository ? $store->getStore() : $store;

        if (! $concrete instanceof LockProvider) {
            throw new BackkeepException(sprintf(
                'The [%s] cache store cannot take a lock, so Backkeep cannot guarantee one backup at a time. Use redis, memcached, database, dynamodb or file.',
                (string) $this->cache->getDefaultDriver(),
            ));
        }

        $lock = $concrete->lock(self::KEY, $seconds);

        if (! $lock->get()) {
            throw new BackkeepException(
                'Another Backkeep backup or restore is already running. Wait for it to finish.',
            );
        }

        $this->lock = $lock;
    }

    /**
     * Drop the lock without holding it: what a person runs after a process
     * died holding it, so they do not have to wait for lock_seconds.
     */
    public function forceRelease(): void
    {
        $store = $this->cache->store();
        $concrete = $store instanceof CacheRepository ? $store->getStore() : $store;

        if ($concrete instanceof LockProvider) {
            $concrete->lock(self::KEY)->forceRelease();
        }

        $this->lock = null;
    }

    public function release(): void
    {
        $this->lock?->release();
        $this->lock = null;
    }
}
