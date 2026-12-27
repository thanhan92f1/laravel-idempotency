<?php

declare(strict_types=1);

namespace LaravelIdempotency;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use RuntimeException;

/**
 * Cache-backed storage for completed responses, in-flight markers and locks.
 *
 * Every entry is addressed by a hash of the scope and the key, so raw keys
 * (which clients choose freely) never reach the cache backend.
 */
final class IdempotencyStore
{
    public function __construct(
        private readonly Repository $cache,
        private readonly string $prefix,
        private readonly int $ttl,
        private readonly int $lockSeconds,
    ) {
    }

    /**
     * Identifier of a key within a scope, e.g. "user:42" + "order-123".
     */
    public function id(string $scope, string $key): string
    {
        return hash('sha256', $scope . "\0" . $key);
    }

    public function find(string $id): ?StoredResponse
    {
        return StoredResponse::fromArray($this->cache->get($this->responseKey($id)));
    }

    public function save(string $id, StoredResponse $response): void
    {
        $this->cache->put($this->responseKey($id), $response->toArray(), $this->ttl);
    }

    public function forget(string $id): void
    {
        $this->cache->forget($this->responseKey($id));
        $this->cache->forget($this->inFlightKey($id));
    }

    public function lock(string $id): Lock
    {
        $store = $this->cache->getStore();

        if (!$store instanceof LockProvider) {
            throw new RuntimeException(sprintf(
                'The cache store %s does not support atomic locks, which laravel-idempotency requires.',
                $store::class,
            ));
        }

        return $store->lock($this->prefix . ':lock:' . $id, $this->lockSeconds);
    }

    /**
     * Remembers the fingerprint of the request that holds the lock, so that a
     * concurrent request with a different payload can be told apart (422)
     * from a plain duplicate (409).
     */
    public function markInFlight(string $id, string $fingerprint): void
    {
        $this->cache->put($this->inFlightKey($id), $fingerprint, $this->lockSeconds);
    }

    public function inFlightFingerprint(string $id): ?string
    {
        $value = $this->cache->get($this->inFlightKey($id));

        return is_string($value) ? $value : null;
    }

    public function clearInFlight(string $id): void
    {
        $this->cache->forget($this->inFlightKey($id));
    }

    private function responseKey(string $id): string
    {
        return $this->prefix . ':response:' . $id;
    }

    private function inFlightKey(string $id): string
    {
        return $this->prefix . ':inflight:' . $id;
    }
}
