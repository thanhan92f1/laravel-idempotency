<?php

declare(strict_types=1);

namespace LaravelIdempotency\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Carbon;
use LaravelIdempotency\Tests\Feature\Fixtures\Counter;

final class ScopeAndExpiryTest extends TestCase
{
    public function testKeysAreScopedPerAuthenticatedUser(): void
    {
        $alice = new GenericUser(['id' => 1]);
        $bob = new GenericUser(['id' => 2]);

        $this->actingAs($alice)->postJson('/orders', ['amount' => 5], ['Idempotency-Key' => 'shared'])
            ->assertJsonPath('order', 1);
        $this->actingAs($bob)->postJson('/orders', ['amount' => 5], ['Idempotency-Key' => 'shared'])
            ->assertJsonPath('order', 2)
            ->assertHeaderMissing('Idempotent-Replayed');
        $this->actingAs($alice)->postJson('/orders', ['amount' => 5], ['Idempotency-Key' => 'shared'])
            ->assertJsonPath('order', 1)
            ->assertHeader('Idempotent-Replayed', 'true');

        self::assertSame(2, Counter::$count);
    }

    public function testUserScopeIsIndependentOfIpAddress(): void
    {
        $alice = new GenericUser(['id' => 1]);

        $this->actingAs($alice)
            ->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->postJson('/orders', [], ['Idempotency-Key' => 'roaming']);
        $this->actingAs($alice)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->postJson('/orders', [], ['Idempotency-Key' => 'roaming'])
            ->assertHeader('Idempotent-Replayed', 'true');

        self::assertSame(1, Counter::$count);
    }

    public function testGuestsAreScopedPerIpAddress(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->postJson('/orders', [], ['Idempotency-Key' => 'guest']);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2'])
            ->postJson('/orders', [], ['Idempotency-Key' => 'guest'])
            ->assertHeaderMissing('Idempotent-Replayed');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->postJson('/orders', [], ['Idempotency-Key' => 'guest'])
            ->assertHeader('Idempotent-Replayed', 'true');

        self::assertSame(2, Counter::$count);
    }

    public function testAuthenticatedUserDoesNotSeeGuestEntryFromSameIp(): void
    {
        $this->postJson('/orders', [], ['Idempotency-Key' => 'mixed']);
        $this->actingAs(new GenericUser(['id' => 7]))
            ->postJson('/orders', [], ['Idempotency-Key' => 'mixed'])
            ->assertHeaderMissing('Idempotent-Replayed');

        self::assertSame(2, Counter::$count);
    }

    public function testIpScopeIgnoresTheUser(): void
    {
        config(['idempotency.scope' => 'ip']);

        $this->actingAs(new GenericUser(['id' => 1]))->postJson('/orders', [], ['Idempotency-Key' => 'ip-only']);
        $this->actingAs(new GenericUser(['id' => 2]))->postJson('/orders', [], ['Idempotency-Key' => 'ip-only'])
            ->assertHeader('Idempotent-Replayed', 'true');

        self::assertSame(1, Counter::$count);
    }

    public function testGlobalScopeSharesKeysAcrossClients(): void
    {
        config(['idempotency.scope' => 'global']);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->postJson('/orders', [], ['Idempotency-Key' => 'everyone']);
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2'])
            ->postJson('/orders', [], ['Idempotency-Key' => 'everyone'])
            ->assertHeader('Idempotent-Replayed', 'true');

        self::assertSame(1, Counter::$count);
    }

    public function testStoredResponseExpiresAfterTtl(): void
    {
        config(['idempotency.ttl' => 3600]);
        $this->travelTo(Carbon::parse('2030-01-01 00:00:00'));

        $this->postJson('/orders', [], ['Idempotency-Key' => 'ttl-1']);

        $this->travel(3599)->seconds();
        $this->postJson('/orders', [], ['Idempotency-Key' => 'ttl-1'])->assertHeader('Idempotent-Replayed', 'true');

        $this->travel(2)->seconds();
        $this->postJson('/orders', [], ['Idempotency-Key' => 'ttl-1'])
            ->assertHeaderMissing('Idempotent-Replayed')
            ->assertJsonPath('order', 2);

        self::assertSame(2, Counter::$count);
    }

    public function testKeyCanBeReusedWithNewPayloadAfterExpiry(): void
    {
        config(['idempotency.ttl' => 60]);
        $this->travelTo(Carbon::parse('2030-01-01 00:00:00'));

        $this->postJson('/orders', ['amount' => 1], ['Idempotency-Key' => 'ttl-2'])->assertCreated();
        $this->postJson('/orders', ['amount' => 2], ['Idempotency-Key' => 'ttl-2'])->assertStatus(422);

        $this->travel(61)->seconds();
        $this->postJson('/orders', ['amount' => 2], ['Idempotency-Key' => 'ttl-2'])->assertCreated();

        self::assertSame(2, Counter::$count);
    }
}
