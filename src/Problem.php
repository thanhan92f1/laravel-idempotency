<?php

declare(strict_types=1);

namespace LaravelIdempotency;

use Illuminate\Http\JsonResponse;

/**
 * Error responses in the Problem Details format (RFC 9457), using the status
 * codes recommended by the Idempotency-Key draft.
 *
 * @internal
 */
final class Problem
{
    private function __construct()
    {
    }

    public static function missingKey(string $header): JsonResponse
    {
        return self::make(400, 'Idempotency key required', "This request requires an {$header} header.");
    }

    public static function invalidKey(string $header, int $maxLength): JsonResponse
    {
        return self::make(
            400,
            'Invalid idempotency key',
            "The {$header} header must be a string of 1 to {$maxLength} printable ASCII characters.",
        );
    }

    public static function inFlight(int $retryAfter): JsonResponse
    {
        $response = self::make(
            409,
            'Request already in progress',
            'A request with the same idempotency key is still being processed. Retry later.',
        );
        $response->headers->set('Retry-After', (string) $retryAfter);

        return $response;
    }

    public static function keyReused(string $header): JsonResponse
    {
        return self::make(
            422,
            'Idempotency key reused',
            "This {$header} was already used for a different request.",
        );
    }

    private static function make(int $status, string $title, string $detail): JsonResponse
    {
        return new JsonResponse(
            ['title' => $title, 'status' => $status, 'detail' => $detail],
            $status,
            ['Content-Type' => 'application/problem+json'],
        );
    }
}
