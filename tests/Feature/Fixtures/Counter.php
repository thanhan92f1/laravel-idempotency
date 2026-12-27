<?php

declare(strict_types=1);

namespace LaravelIdempotency\Tests\Feature\Fixtures;

/**
 * Counts how often route handlers actually run.
 */
final class Counter
{
    public static int $count = 0;

    public static function next(): int
    {
        return ++self::$count;
    }
}
