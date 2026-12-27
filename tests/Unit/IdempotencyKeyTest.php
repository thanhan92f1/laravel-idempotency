<?php

declare(strict_types=1);

namespace LaravelIdempotency\Tests\Unit;

use LaravelIdempotency\IdempotencyKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IdempotencyKeyTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function valid(): iterable
    {
        yield 'uuid' => ['8e03978e-40d5-43e8-bc93-6894a57f9324', '8e03978e-40d5-43e8-bc93-6894a57f9324'];
        yield 'quoted uuid' => ['"8e03978e-40d5-43e8-bc93-6894a57f9324"', '8e03978e-40d5-43e8-bc93-6894a57f9324'];
        yield 'quoted with spaces' => ['"order 42 retry"', 'order 42 retry'];
        yield 'escaped quote' => ['"say \\"hi\\""', 'say "hi"'];
        yield 'escaped backslash' => ['"a\\\\b"', 'a\\b'];
        yield 'surrounding whitespace' => ["  abc\t", 'abc'];
        yield 'single character' => ['x', 'x'];
        yield 'punctuation' => ['order:42/attempt#1', 'order:42/attempt#1'];
    }

    #[DataProvider('valid')]
    public function testParsesValidKeys(string $header, string $expected): void
    {
        self::assertSame($expected, IdempotencyKey::parse($header));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalid(): iterable
    {
        yield 'empty' => [''];
        yield 'only spaces' => ['   '];
        yield 'empty quoted string' => ['""'];
        yield 'space in bare token' => ['two words'];
        yield 'quote inside bare token' => ['ab"c'];
        yield 'unterminated' => ['"abc'];
        yield 'trailing data after string' => ['"abc"def'];
        yield 'unknown escape' => ['"a\\tb"'];
        yield 'raw backslash at end' => ['"abc\\"'];
        yield 'non-ascii' => ['khóa'];
        yield 'quoted non-ascii' => ['"khóa"'];
        yield 'control character' => ["ab\x01c"];
        yield 'too long' => [str_repeat('a', 256)];
        yield 'too long when decoded' => ['"' . str_repeat('a', 256) . '"'];
    }

    #[DataProvider('invalid')]
    public function testRejectsInvalidKeys(string $header): void
    {
        self::assertNull(IdempotencyKey::parse($header));
    }

    public function testMaximumLengthIsInclusive(): void
    {
        self::assertSame(str_repeat('a', 10), IdempotencyKey::parse(str_repeat('a', 10), 10));
        self::assertNull(IdempotencyKey::parse(str_repeat('a', 11), 10));
        self::assertSame('abcd', IdempotencyKey::parse('"abcd"', 4));
    }
}
