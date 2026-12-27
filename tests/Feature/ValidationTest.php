<?php

declare(strict_types=1);

namespace LaravelIdempotency\Tests\Feature;

use LaravelIdempotency\Tests\Feature\Fixtures\Counter;
use PHPUnit\Framework\Attributes\DataProvider;

final class ValidationTest extends TestCase
{
    public function testMissingKeyIsRejectedWhenRouteRequiresIt(): void
    {
        $this->postJson('/required', [])
            ->assertStatus(400)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJson([
                'status' => 400,
                'title' => 'Idempotency key required',
                'detail' => 'This request requires an Idempotency-Key header.',
            ]);

        $this->postJson('/required', [], ['Idempotency-Key' => 'r-1'])->assertCreated();

        self::assertSame(1, Counter::$count);
    }

    public function testMissingKeyIsRejectedWhenConfigRequiresIt(): void
    {
        config(['idempotency.required' => true]);

        $this->postJson('/orders', [])->assertStatus(400);
        $this->postJson('/optional', [])->assertCreated();

        self::assertSame(1, Counter::$count);
    }

    public function testCustomHeaderName(): void
    {
        config(['idempotency.header' => 'X-Idempotency-Key', 'idempotency.required' => true]);

        $this->postJson('/orders', [], ['Idempotency-Key' => 'h-1'])
            ->assertStatus(400)
            ->assertJsonPath('detail', 'This request requires an X-Idempotency-Key header.');
        $this->postJson('/orders', [], ['X-Idempotency-Key' => 'h-1'])->assertCreated();
        $this->postJson('/orders', [], ['X-Idempotency-Key' => 'h-1'])->assertHeader('Idempotent-Replayed', 'true');

        self::assertSame(1, Counter::$count);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('k', 256)];
        yield 'space inside bare key' => ['two words'];
        yield 'non-ascii' => ['khóa'];
        yield 'unterminated quote' => ['"abc'];
        yield 'empty quoted' => ['""'];
        yield 'bad escape' => ['"a\\nb"'];
    }

    #[DataProvider('invalidKeys')]
    public function testMalformedKeysAreRejected(string $key): void
    {
        $this->postJson('/orders', [], ['Idempotency-Key' => $key])
            ->assertStatus(400)
            ->assertJsonPath('title', 'Invalid idempotency key');

        self::assertSame(0, Counter::$count);
    }

    public function testMaxKeyLengthIsConfigurable(): void
    {
        config(['idempotency.max_key_length' => 8]);

        $this->postJson('/orders', [], ['Idempotency-Key' => '123456789'])->assertStatus(400);
        $this->postJson('/orders', [], ['Idempotency-Key' => '12345678'])->assertCreated();
    }

    public function testReuseWithDifferentBodyIsRejected(): void
    {
        $this->postJson('/orders', ['amount' => 100], ['Idempotency-Key' => 'm-1'])->assertCreated();

        $this->postJson('/orders', ['amount' => 999], ['Idempotency-Key' => 'm-1'])
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('title', 'Idempotency key reused');

        self::assertSame(1, Counter::$count);
    }

    public function testReuseOnDifferentPathOrQueryIsRejected(): void
    {
        $this->postJson('/orders', [], ['Idempotency-Key' => 'm-2'])->assertCreated();

        $this->postJson('/orders?coupon=1', [], ['Idempotency-Key' => 'm-2'])->assertStatus(422);
        $this->postJson('/client-error', [], ['Idempotency-Key' => 'm-2'])->assertStatus(422);

        self::assertSame(1, Counter::$count);
    }

    public function testUnknownMiddlewareModeIsAConfigurationError(): void
    {
        $this->app?->make('router')->post('/typo', static fn (): string => 'ok')->middleware('idempotency:requird');

        $this->withoutExceptionHandling();
        $this->expectException(\InvalidArgumentException::class);

        $this->postJson('/typo', [], ['Idempotency-Key' => 't-1']);
    }
}
