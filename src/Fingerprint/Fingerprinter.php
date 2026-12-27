<?php

declare(strict_types=1);

namespace LaravelIdempotency\Fingerprint;

use Illuminate\Http\Request;

/**
 * Computes a stable fingerprint of a request. Two requests with the same key
 * but different fingerprints are rejected with 422.
 */
interface Fingerprinter
{
    public function fingerprint(Request $request): string;
}
