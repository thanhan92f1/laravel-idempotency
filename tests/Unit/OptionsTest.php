<?php

declare(strict_types=1);

namespace LaravelIdempotency\Tests\Unit;

use Illuminate\Config\Repository;
use InvalidArgumentException;
use LaravelIdempotency\Options;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OptionsTest extends TestCase
{
    public function testDefaultsMatchThePublishedConfig(): void
    {
        $config = new Repository(['idempotency' => require dirname(__DIR__, 2) . '/config/idempotency.php']);

        $options = Options::fromConfig($config);

        self::assertSame('Idempotency-Key', $options->header);
        self::assertSame(['POST', 'PATCH'], $options->methods);
        self::assertFalse($options->required);
        self::assertSame('user', $options->scope);
        self::assertSame(86400, $options->ttl);
        self::assertNull($options->store);
        self::assertFalse($options->storeServerErrors);
        self::assertContains('Location', $options->replayHeaders);
        self::assertNotContains('Set-Cookie', $options->replayHeaders);
    }

    public function testMethodsAreUpperCased(): void
    {
        $options = Options::fromConfig(new Repository(['idempotency' => ['methods' => ['post', 'Patch']]]));

        self::assertSame(['POST', 'PATCH'], $options->methods);
    }

    public function testNumericStringsFromEnvironmentAreAccepted(): void
    {
        $options = Options::fromConfig(new Repository(['idempotency' => ['ttl' => '600']]));

        self::assertSame(600, $options->ttl);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'unknown scope' => [['scope' => 'tenant']];
        yield 'zero ttl' => [['ttl' => 0]];
        yield 'ttl not numeric' => [['ttl' => 'a day']];
        yield 'negative lock' => [['lock_seconds' => -1]];
        yield 'empty header' => [['header' => '']];
        yield 'methods not a list' => [['methods' => 'POST']];
        yield 'replay headers with non-string' => [['replay_headers' => ['Location', 5]]];
    }

    /**
     * @param array<string, mixed> $settings
     */
    #[DataProvider('invalid')]
    public function testRejectsInvalidConfiguration(array $settings): void
    {
        $this->expectException(InvalidArgumentException::class);

        Options::fromConfig(new Repository(['idempotency' => $settings]));
    }
}
