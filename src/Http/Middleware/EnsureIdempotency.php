<?php

declare(strict_types=1);

namespace LaravelIdempotency\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use InvalidArgumentException;
use LaravelIdempotency\Fingerprint\Fingerprinter;
use LaravelIdempotency\IdempotencyKey;
use LaravelIdempotency\IdempotencyStore;
use LaravelIdempotency\Options;
use LaravelIdempotency\Problem;
use LaravelIdempotency\StoredResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware, alias "idempotency".
 *
 *     Route::post('/payments', ...)->middleware('idempotency');           // config decides
 *     Route::post('/payments', ...)->middleware('idempotency:required');  // header mandatory
 *     Route::post('/payments', ...)->middleware('idempotency:optional');  // header optional
 */
final class EnsureIdempotency
{
    public function __construct(
        private readonly Config $config,
        private readonly CacheFactory $cache,
        private readonly Fingerprinter $fingerprinter,
    ) {
    }

    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next, string $mode = ''): Response
    {
        if ($mode !== '' && $mode !== 'required' && $mode !== 'optional') {
            throw new InvalidArgumentException("Unknown idempotency middleware mode \"{$mode}\".");
        }

        $options = Options::fromConfig($this->config);

        if (!in_array(strtoupper($request->getMethod()), $options->methods, true)) {
            return $next($request);
        }

        $header = $request->headers->get($options->header);
        if ($header === null) {
            $required = $mode === 'required' || ($mode === '' && $options->required);

            return $required ? Problem::missingKey($options->header) : $next($request);
        }

        $key = IdempotencyKey::parse($header, $options->maxKeyLength);
        if ($key === null) {
            return Problem::invalidKey($options->header, $options->maxKeyLength);
        }

        $store = self::store($this->cache, $options);
        $id = $store->id($this->scope($request, $options), $key);
        $fingerprint = $this->fingerprinter->fingerprint($request);

        $lock = $store->lock($id);
        if (!$lock->get()) {
            return $this->rejectConcurrent($store, $id, $fingerprint, $options);
        }

        try {
            $stored = $store->find($id);
            if ($stored !== null) {
                return $this->replay($stored, $fingerprint, $options);
            }

            $store->markInFlight($id, $fingerprint);

            $response = $next($request);

            if ($this->shouldStore($response, $options)) {
                $store->save($id, StoredResponse::capture($response, $fingerprint, $options->replayHeaders));
            }

            return $response;
        } finally {
            $store->clearInFlight($id);
            $lock->release();
        }
    }

    /**
     * Builds the store for the given options. Public so that applications
     * (and tests) can inspect or purge entries with the same addressing.
     */
    public static function store(CacheFactory $cache, Options $options): IdempotencyStore
    {
        return new IdempotencyStore(
            $cache->store($options->store),
            $options->prefix,
            $options->ttl,
            $options->lockSeconds,
        );
    }

    private function rejectConcurrent(
        IdempotencyStore $store,
        string $id,
        string $fingerprint,
        Options $options,
    ): Response {
        // The first request may have finished between our lookup and now.
        $stored = $store->find($id);
        if ($stored !== null) {
            return $this->replay($stored, $fingerprint, $options);
        }

        $inFlight = $store->inFlightFingerprint($id);
        if ($inFlight !== null && !hash_equals($inFlight, $fingerprint)) {
            return Problem::keyReused($options->header);
        }

        return Problem::inFlight(1);
    }

    private function replay(StoredResponse $stored, string $fingerprint, Options $options): Response
    {
        return $stored->matches($fingerprint) ? $stored->toResponse() : Problem::keyReused($options->header);
    }

    private function shouldStore(Response $response, Options $options): bool
    {
        if ($response->getStatusCode() >= 500 && !$options->storeServerErrors) {
            return false;
        }

        $content = $response->getContent();

        // Streamed and file responses have no buffered content to replay.
        return $content !== false && strlen($content) <= $options->maxResponseSize;
    }

    private function scope(Request $request, Options $options): string
    {
        if ($options->scope === 'global') {
            return 'global';
        }

        if ($options->scope === 'user') {
            $identifier = $request->user()?->getAuthIdentifier();
            if (is_scalar($identifier) && $identifier !== '') {
                return 'user:' . $identifier;
            }
        }

        return 'ip:' . ($request->ip() ?? 'unknown');
    }
}
