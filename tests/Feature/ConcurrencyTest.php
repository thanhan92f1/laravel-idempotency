<?php

declare(strict_types=1);

namespace LaravelIdempotency\Tests\Feature;

use Illuminate\Http\Request;
use LaravelIdempotency\Fingerprint\Fingerprinter;
use LaravelIdempotency\Tests\Feature\Fixtures\Counter;

final class ConcurrencyTest extends TestCase
{
    public function testDuplicateWhileFirstIsInFlightGets409(): void
    {
        $store = $this->idempotencyStore();
        $id = $store->id('ip:127.0.0.1', 'busy-1');
        $lock = $store->lock($id);
        self::assertTrue($lock->get());

        $this->postJson('/orders', ['amount' => 1], ['Idempotency-Key' => 'busy-1'])
            ->assertStatus(409)
            ->assertHeader('Retry-After', '1')
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('title', 'Request already in progress');
        self::assertSame(0, Counter::$count);

        $lock->release();

        $this->postJson('/orders', ['amount' => 1], ['Idempotency-Key' => 'busy-1'])->assertCreated();
        self::assertSame(1, Counter::$count);
    }

    public function testDifferentPayloadWhileInFlightGets422(): void
    {
        $store = $this->idempotencyStore();
        $id = $store->id('ip:127.0.0.1', 'busy-2');
        $lock = $store->lock($id);
        self::assertTrue($lock->get());
        $store->markInFlight($id, hash('sha256', 'some other request'));

        $this->postJson('/orders', ['amount' => 1], ['Idempotency-Key' => 'busy-2'])->assertStatus(422);

        $lock->release();
    }

    public function testSamePayloadWhileInFlightGets409(): void
    {
        $store = $this->idempotencyStore();
        $id = $store->id('ip:127.0.0.1', 'busy-3');
        $lock = $store->lock($id);
        self::assertTrue($lock->get());

        $request = Request::create('/orders', 'POST', [], [], [], [], '{"amount":1}');
        $store->markInFlight($id, $this->app?->make(Fingerprinter::class)->fingerprint($request) ?? '');

        $this->postJson('/orders', ['amount' => 1], ['Idempotency-Key' => 'busy-3'])->assertStatus(409);

        $lock->release();
    }

    public function testRequestFinishedWhileLockIsHeldElsewhereIsReplayed(): void
    {
        $this->postJson('/orders', [], ['Idempotency-Key' => 'done-1'])->assertCreated();

        $store = $this->idempotencyStore();
        $lock = $store->lock($store->id('ip:127.0.0.1', 'done-1'));
        self::assertTrue($lock->get());

        $this->postJson('/orders', [], ['Idempotency-Key' => 'done-1'])
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true');

        $lock->release();
        self::assertSame(1, Counter::$count);
    }

    public function testRealNestedDuplicateIsRejectedWith409(): void
    {
        $this->post('/nested', [], ['Idempotency-Key' => 'nested-1'])
            ->assertOk()
            ->assertJson(['inner_status' => 409, 'inner_retry_after' => '1']);

        self::assertSame(1, Counter::$count);
    }

    public function testInFlightMarkerIsClearedAfterCompletion(): void
    {
        $this->postJson('/server-error', [], ['Idempotency-Key' => 'clear-1']);

        $store = $this->idempotencyStore();
        self::assertNull($store->inFlightFingerprint($store->id('ip:127.0.0.1', 'clear-1')));
    }
}
