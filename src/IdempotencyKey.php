<?php

declare(strict_types=1);

namespace LaravelIdempotency;

/**
 * Parses the value of the Idempotency-Key header.
 *
 * The draft defines the field as a Structured Field String (RFC 9651), for
 * example `Idempotency-Key: "00000000-0000-4000-8000-000000000001"`. Many
 * clients send the bare value without quotes, so an unquoted token of
 * visible ASCII characters is accepted too and treated as the same key.
 */
final class IdempotencyKey
{
    private function __construct()
    {
    }

    /**
     * Returns the decoded key, or null when the value is malformed, empty or
     * longer than `$maxLength`.
     */
    public static function parse(string $value, int $maxLength = 255): ?string
    {
        $value = trim($value, " \t");

        if (str_starts_with($value, '"')) {
            $key = self::decodeString($value);
        } else {
            $key = preg_match('/^[\x21-\x7E]+$/D', $value) === 1 && !str_contains($value, '"') ? $value : null;
        }

        if ($key === null || $key === '' || strlen($key) > $maxLength) {
            return null;
        }

        return $key;
    }

    /**
     * Decodes an sf-string: printable ASCII in double quotes, with only
     * `\"` and `\\` as escape sequences.
     */
    private static function decodeString(string $value): ?string
    {
        if (preg_match('/^"((?:[\x20\x21\x23-\x5B\x5D-\x7E]|\\\\["\\\\])*)"$/D', $value, $m) !== 1) {
            return null;
        }

        return preg_replace('/\\\\(["\\\\])/', '$1', $m[1]);
    }
}
