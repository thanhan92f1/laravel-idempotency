<?php

declare(strict_types=1);

namespace LaravelIdempotency\Fingerprint;

use Illuminate\Http\Request;

/**
 * SHA-256 over the method, the path, the normalized query string and a hash
 * of the raw body.
 *
 * The body is compared byte for byte: a JSON payload with the same data in a
 * different key order produces a different fingerprint. Bind your own
 * Fingerprinter if you need semantic comparison.
 */
final class RequestFingerprinter implements Fingerprinter
{
    public function fingerprint(Request $request): string
    {
        $body = $request->getContent();

        return hash('sha256', implode("\n", [
            strtoupper($request->getMethod()),
            $request->getPathInfo(),
            $request->getQueryString() ?? '',
            hash('sha256', $body),
        ]));
    }
}
