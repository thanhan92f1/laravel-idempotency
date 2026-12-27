<?php

return [

    /*
     * Request header that carries the key. The IETF draft defines
     * "Idempotency-Key"; change it only for legacy clients.
     */
    'header' => 'Idempotency-Key',

    /*
     * HTTP methods the middleware acts on. Requests with other methods pass
     * through untouched. GET, HEAD, PUT, DELETE and OPTIONS are idempotent by
     * definition, so the defaults are POST and PATCH.
     */
    'methods' => ['POST', 'PATCH'],

    /*
     * When true, requests without the header get a 400 response. Can be
     * overridden per route with "idempotency:required" or
     * "idempotency:optional".
     */
    'required' => false,

    /*
     * How keys are namespaced:
     *   "user"   - per authenticated user, falling back to the client IP
     *   "ip"     - per client IP address
     *   "global" - one namespace for everybody (only for trusted clients)
     */
    'scope' => 'user',

    /*
     * How long a completed response is kept and replayed, in seconds.
     */
    'ttl' => 86400,

    /*
     * Cache store used for responses and locks. Null means the default
     * store. It must support atomic locks (redis, memcached, database,
     * dynamodb, file or array).
     */
    'store' => null,

    /*
     * Prefix for every cache key written by this package.
     */
    'prefix' => 'idempotency',

    /*
     * Maximum time, in seconds, that the first request may hold the lock.
     * Should be longer than your slowest idempotent endpoint.
     */
    'lock_seconds' => 60,

    /*
     * Maximum accepted key length after decoding.
     */
    'max_key_length' => 255,

    /*
     * Responses with a larger body (in bytes) are returned but not stored,
     * so a retry executes the request again.
     */
    'max_response_size' => 1048576,

    /*
     * Whether 5xx responses are stored and replayed. By default they are not,
     * so clients can retry after a server error.
     */
    'store_server_errors' => false,

    /*
     * Response headers copied into the stored response. Everything else,
     * in particular Set-Cookie, is dropped on replay.
     */
    'replay_headers' => [
        'Cache-Control',
        'Content-Language',
        'Content-Type',
        'ETag',
        'Last-Modified',
        'Location',
    ],

    /*
     * Class that computes the request fingerprint. Must implement
     * LaravelIdempotency\Fingerprint\Fingerprinter.
     */
    'fingerprinter' => LaravelIdempotency\Fingerprint\RequestFingerprinter::class,

];
