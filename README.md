# laravel-idempotency

[![CI](https://github.com/thanhan92f1/laravel-idempotency/actions/workflows/ci.yml/badge.svg)](https://github.com/thanhan92f1/laravel-idempotency/actions/workflows/ci.yml)

Route middleware for Laravel that implements the `Idempotency-Key` HTTP
request header from the IETF draft
[draft-ietf-httpapi-idempotency-key-header](https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/).

A client sends a unique key with a `POST` (or `PATCH`). If the network drops
the response and the client retries with the same key, the API returns the
original response instead of charging the card or creating the order twice.

```http
POST /payments HTTP/1.1
Idempotency-Key: "00000000-0000-4000-8000-000000000001"
Content-Type: application/json

{"amount": 100000, "currency": "VND"}
```

| Situation | Response |
| --- | --- |
| First request with a key | Runs normally; the response is stored |
| Retry with the same key and the same request | Stored response, plus `Idempotent-Replayed: true` |
| Same key, different method, path, query or body | `422` problem response |
| Same key while the first request is still running | `409` problem response with `Retry-After: 1` |
| Key missing on a route that requires it | `400` problem response |
| Malformed key (empty, too long, non-ASCII) | `400` problem response |

## Why

Laravel has no built-in support for idempotent requests, yet retries are
everywhere: mobile clients on bad networks, queue workers, payment provider
webhooks, users double-clicking "Pay". The usual advice is "use an
idempotency key", which leaves every team to rebuild the same parts: key
scoping, payload fingerprinting, a lock for concurrent duplicates and safe
response replay.

* The IETF HTTPAPI working group is standardizing the header, including the
  400 / 409 / 422 error semantics used here:
  [draft-ietf-httpapi-idempotency-key-header](https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/).
* The question of how to stop a second thread or retry from creating a
  duplicate order keeps coming up on
  [Laracasts](https://laracasts.com/discuss/replies/831233); the answer is
  usually "atomic locks plus a check", written by hand each time.
* Write-ups such as
  [Prevent double charges: idempotent APIs in Laravel](https://dev.to/iprajapatiparesh/prevent-double-charges-idempotent-apis-in-laravel-223l)
  show the pattern, but as code to copy rather than a tested package.

This package focuses on getting the subtle parts right and keeping the
public surface small: one middleware, one config file.

## Installation

The package is not published on Packagist. Add the repository to your
`composer.json`, then require it:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/thanhan92f1/laravel-idempotency" }
]
```

```bash
composer require thanhan92f1/laravel-idempotency:^0.1
php artisan vendor:publish --tag=idempotency-config   # optional
```

Each GitHub release also has a source zip with a `SHA256SUMS` file.

Requirements: PHP 8.2 to 8.4, Laravel 11 or 12, and a cache store with atomic
locks (Redis, Memcached, database, DynamoDB, file or array). For more than one
application server, use a shared store such as Redis.

## Usage

The service provider is discovered automatically and registers the
`idempotency` middleware alias.

```php
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'idempotency'])->group(function () {
    Route::post('/orders', [OrderController::class, 'store']);
});

// Make the header mandatory for one route, whatever the config says:
Route::post('/payments', [PaymentController::class, 'store'])
    ->middleware(['auth:sanctum', 'idempotency:required']);

// Or optional, even when config says required:
Route::post('/feedback', FeedbackController::class)->middleware('idempotency:optional');
```

Put `idempotency` **after** your authentication middleware so that keys are
scoped to the authenticated user.

### Configuration

`config/idempotency.php`:

| Key | Default | Meaning |
| --- | --- | --- |
| `header` | `Idempotency-Key` | Request header name |
| `methods` | `['POST', 'PATCH']` | Methods the middleware acts on; others pass through |
| `required` | `false` | Reject requests without the header (400) |
| `scope` | `user` | `user` (falls back to client IP for guests), `ip` or `global` |
| `ttl` | `86400` | Seconds a completed response is kept and replayed |
| `store` | `null` | Cache store name; `null` is the default store |
| `prefix` | `idempotency` | Prefix for cache keys |
| `lock_seconds` | `60` | Longest time the first request may hold the lock |
| `max_key_length` | `255` | Maximum decoded key length |
| `max_response_size` | `1048576` | Larger response bodies (bytes) are returned but not stored |
| `store_server_errors` | `false` | Store and replay 5xx responses |
| `replay_headers` | `Cache-Control`, `Content-Language`, `Content-Type`, `ETag`, `Last-Modified`, `Location` | Response headers kept for replay; everything else (including `Set-Cookie`) is dropped |
| `fingerprinter` | `RequestFingerprinter` | Class implementing `LaravelIdempotency\Fingerprint\Fingerprinter` |

### How it works

1. The key is parsed as a Structured Field String (`"abc"`); a bare token
   (`abc`) is accepted too and treated as the same key.
2. The key is combined with the scope (`user:42`, `ip:198.51.100.7` or
   `global`) and hashed with SHA-256. Raw client keys never reach the cache.
3. A fingerprint of the request is computed: SHA-256 over the method, the
   path, the normalized query string and a SHA-256 of the raw body.
4. An atomic lock is taken for the key. If another request holds it, the
   middleware returns 409, or 422 when that request has a different
   fingerprint.
5. If a response is already stored, it is replayed when the fingerprint
   matches and rejected with 422 when it does not.
6. Otherwise the request runs. The response is stored for `ttl` seconds
   unless it is a 5xx (by default), streamed or file download, or larger than
   `max_response_size`. The lock is released in every case, including
   exceptions, so a failed request can be retried.

### Custom fingerprint

The default fingerprint compares the body byte for byte, so the same JSON
with a different key order counts as a different request. To compare
semantically or to ignore volatile fields, bind your own implementation:

```php
use Illuminate\Http\Request;
use LaravelIdempotency\Fingerprint\Fingerprinter;

final class JsonFingerprinter implements Fingerprinter
{
    public function fingerprint(Request $request): string
    {
        $data = $request->json()->all();
        unset($data['client_timestamp']);
        ksort($data);

        return hash('sha256', $request->method() . ' ' . $request->path() . ' ' . json_encode($data));
    }
}
```

```php
// config/idempotency.php
'fingerprinter' => App\Http\JsonFingerprinter::class,
```

## Limitations

* **Not exactly-once side effects.** The middleware stops duplicate HTTP
  requests from running your controller twice within the TTL. It cannot undo
  side effects of a request that crashed half-way (for example a charge sent
  to a payment provider before an exception). Pass the same key on to
  downstream APIs that support it, and use database constraints for the last
  line of defence.
* **Lock timeout.** If a request runs longer than `lock_seconds`, the lock
  expires and a retry can run concurrently. Set it above your slowest
  endpoint.
* **Stored data.** Response bodies are stored in your cache as-is. Do not use
  an untrusted or shared cache for endpoints that return secrets, and keep
  the TTL as short as your clients allow.
* **Response size.** Large responses are not stored, so retries of those
  requests run again. Raise `max_response_size` if needed.
* The `Idempotent-Replayed` response header is a convention of this package
  (the draft does not define a replay header).
* Laravel 11 no longer receives security fixes upstream. It is still tested
  here, but new projects should use Laravel 12.

## Development

```bash
composer install
composer test
composer analyse   # PHPStan level 8 with Larastan
composer lint      # PSR-12
```

See [CONTRIBUTING.md](CONTRIBUTING.md). Security issues: see
[SECURITY.md](SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).
