<?php

declare(strict_types=1);

namespace LaravelIdempotency\Tests\Feature;

use LaravelIdempotency\Tests\Feature\Fixtures\Counter;

final class ReplayTest extends TestCase
{
    public function testFirstRequestExecutesAndRetryIsReplayed(): void
    {
        $first = $this->postJson('/orders', ['amount' => 100], ['Idempotency-Key' => 'order-1']);
        $second = $this->postJson('/orders', ['amount' => 100], ['Idempotency-Key' => 'order-1']);

        $first->assertCreated()->assertHeaderMissing('Idempotent-Replayed');
        $second->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertHeader('Location', '/orders/1')
            ->assertHeader('Content-Type', 'application/json');

        self::assertSame($first->getContent(), $second->getContent());
        self::assertSame(1, Counter::$count);
    }

    public function testOnlyAllowlistedHeadersAreReplayed(): void
    {
        $first = $this->postJson('/orders', [], ['Idempotency-Key' => 'order-2']);
        $second = $this->postJson('/orders', [], ['Idempotency-Key' => 'order-2']);

        $first->assertHeader('X-Request-Count', '1');
        self::assertNotEmpty($first->headers->getCookies());

        $second->assertHeaderMissing('X-Request-Count');
        self::assertSame([], $second->headers->getCookies());
    }

    public function testDifferentKeysExecuteSeparately(): void
    {
        $this->postJson('/orders', ['amount' => 100], ['Idempotency-Key' => 'a'])->assertJsonPath('order', 1);
        $this->postJson('/orders', ['amount' => 100], ['Idempotency-Key' => 'b'])->assertJsonPath('order', 2);

        self::assertSame(2, Counter::$count);
    }

    public function testRequestsWithoutKeyAlwaysExecuteWhenOptional(): void
    {
        $this->postJson('/orders', ['amount' => 100])->assertCreated();
        $this->postJson('/orders', ['amount' => 100])->assertCreated()->assertHeaderMissing('Idempotent-Replayed');

        self::assertSame(2, Counter::$count);
    }

    public function testQuotedStructuredFieldKeyEqualsBareKey(): void
    {
        $this->postJson('/orders', [], ['Idempotency-Key' => '"8e03978e-40d5-43e8-bc93-6894a57f9324"']);
        $this->postJson('/orders', [], ['Idempotency-Key' => '8e03978e-40d5-43e8-bc93-6894a57f9324'])
            ->assertHeader('Idempotent-Replayed', 'true');

        self::assertSame(1, Counter::$count);
    }

    public function testPatchIsCoveredByDefault(): void
    {
        $this->patchJson('/orders/5', ['state' => 'paid'], ['Idempotency-Key' => 'p-1'])->assertOk();
        $this->patchJson('/orders/5', ['state' => 'paid'], ['Idempotency-Key' => 'p-1'])
            ->assertHeader('Idempotent-Replayed', 'true');

        self::assertSame(1, Counter::$count);
    }

    public function testMethodsOutsideTheConfiguredListPassThrough(): void
    {
        $this->getJson('/orders', ['Idempotency-Key' => 'g-1'])->assertOk();
        $this->getJson('/orders', ['Idempotency-Key' => 'g-1'])->assertOk()->assertHeaderMissing('Idempotent-Replayed');

        config(['idempotency.methods' => ['post']]);
        $this->patchJson('/orders/5', [], ['Idempotency-Key' => 'p-2']);
        $this->patchJson('/orders/5', [], ['Idempotency-Key' => 'p-2'])->assertHeaderMissing('Idempotent-Replayed');

        self::assertSame(4, Counter::$count);
    }

    public function testClientErrorsAreStoredAndReplayed(): void
    {
        $this->postJson('/client-error', [], ['Idempotency-Key' => 'c-1'])->assertUnprocessable();
        $this->postJson('/client-error', [], ['Idempotency-Key' => 'c-1'])
            ->assertUnprocessable()
            ->assertHeader('Idempotent-Replayed', 'true');

        self::assertSame(1, Counter::$count);
    }

    public function testServerErrorsAreNotStoredByDefault(): void
    {
        $this->postJson('/server-error', [], ['Idempotency-Key' => 's-1'])->assertStatus(503);
        $this->postJson('/server-error', [], ['Idempotency-Key' => 's-1'])
            ->assertStatus(503)
            ->assertHeaderMissing('Idempotent-Replayed');

        self::assertSame(2, Counter::$count);
    }

    public function testServerErrorsCanBeStored(): void
    {
        config(['idempotency.store_server_errors' => true]);

        $this->postJson('/server-error', [], ['Idempotency-Key' => 's-2'])->assertStatus(503);
        $this->postJson('/server-error', [], ['Idempotency-Key' => 's-2'])
            ->assertStatus(503)
            ->assertHeader('Idempotent-Replayed', 'true');

        self::assertSame(1, Counter::$count);
    }

    public function testExceptionReleasesTheKey(): void
    {
        $this->postJson('/exception', [], ['Idempotency-Key' => 'e-1'])->assertServerError();
        $this->postJson('/exception', [], ['Idempotency-Key' => 'e-1'])->assertServerError();

        self::assertSame(2, Counter::$count);
    }

    public function testExceptionWithoutHandlingStillReleasesTheLock(): void
    {
        $this->withoutExceptionHandling();

        try {
            $this->postJson('/exception', [], ['Idempotency-Key' => 'e-2']);
            self::fail('The exception should propagate.');
        } catch (\RuntimeException $e) {
            self::assertSame('boom', $e->getMessage());
        }

        $store = $this->idempotencyStore();
        $lock = $store->lock($store->id('ip:127.0.0.1', 'e-2'));
        self::assertTrue($lock->get());
        $lock->release();
    }

    public function testLargeResponsesAreNotStored(): void
    {
        config(['idempotency.max_response_size' => 1024]);

        $this->postJson('/large', [], ['Idempotency-Key' => 'l-1'])->assertOk();
        $this->postJson('/large', [], ['Idempotency-Key' => 'l-1'])
            ->assertOk()
            ->assertHeaderMissing('Idempotent-Replayed');

        self::assertSame(2, Counter::$count);
    }

    public function testResponsesAtTheSizeLimitAreStored(): void
    {
        config(['idempotency.max_response_size' => 2048]);

        $this->postJson('/large', [], ['Idempotency-Key' => 'l-2']);
        $this->postJson('/large', [], ['Idempotency-Key' => 'l-2'])->assertHeader('Idempotent-Replayed', 'true');

        self::assertSame(1, Counter::$count);
    }

    public function testStreamedResponsesAreNotStored(): void
    {
        $this->post('/stream', [], ['Idempotency-Key' => 'st-1'])->assertOk();
        $this->post('/stream', [], ['Idempotency-Key' => 'st-1'])
            ->assertOk()
            ->assertHeaderMissing('Idempotent-Replayed');

        self::assertSame(2, Counter::$count);
    }

    public function testConfiguredCacheStoreIsUsed(): void
    {
        config(['idempotency.store' => 'secondary']);

        $this->postJson('/orders', [], ['Idempotency-Key' => 'k-1'])->assertCreated();

        $id = $this->idempotencyStore()->id('ip:127.0.0.1', 'k-1');
        self::assertNotNull($this->idempotencyStore()->find($id));

        config(['idempotency.store' => null]);
        self::assertNull($this->idempotencyStore()->find($id));
    }
}
