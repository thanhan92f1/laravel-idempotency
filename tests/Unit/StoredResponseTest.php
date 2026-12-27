<?php

declare(strict_types=1);

namespace LaravelIdempotency\Tests\Unit;

use Illuminate\Http\JsonResponse;
use LaravelIdempotency\StoredResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StoredResponseTest extends TestCase
{
    public function testCapturesStatusBodyAndAllowlistedHeaders(): void
    {
        $response = new JsonResponse(['id' => 7], 201, [
            'Location' => '/orders/7',
            'X-Secret' => 'do-not-store',
            'Set-Cookie' => 'session=abc',
        ]);

        $stored = StoredResponse::capture($response, 'fp', ['Location', 'Content-Type', 'ETag']);

        self::assertSame(201, $stored->status);
        self::assertSame('{"id":7}', $stored->body);
        self::assertSame(['Location' => ['/orders/7'], 'Content-Type' => ['application/json']], $stored->headers);
    }

    public function testHeaderAllowlistIsCaseInsensitive(): void
    {
        $response = new JsonResponse([], 200, ['location' => '/x']);

        $stored = StoredResponse::capture($response, 'fp', ['LOCATION']);

        self::assertSame(['LOCATION' => ['/x']], $stored->headers);
    }

    public function testRoundTripsThroughArray(): void
    {
        $stored = new StoredResponse('fp', 202, ['Location' => ['/a', '/b']], 'body');

        self::assertEquals($stored, StoredResponse::fromArray($stored->toArray()));
    }

    public function testReplayResponseCarriesMarkerHeader(): void
    {
        $response = (new StoredResponse('fp', 201, ['Location' => ['/orders/7']], '{"id":7}'))->toResponse();

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('{"id":7}', $response->getContent());
        self::assertSame('/orders/7', $response->headers->get('Location'));
        self::assertSame('true', $response->headers->get('Idempotent-Replayed'));
    }

    public function testMatchesComparesFingerprints(): void
    {
        $stored = new StoredResponse('abc', 200, [], '');

        self::assertTrue($stored->matches('abc'));
        self::assertFalse($stored->matches('abd'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformed(): iterable
    {
        $valid = (new StoredResponse('fp', 200, ['A' => ['b']], 'x'))->toArray();

        yield 'null' => [null];
        yield 'string' => ['serialized'];
        yield 'empty array' => [[]];
        yield 'unknown version' => [['v' => 2] + $valid];
        yield 'status as string' => [['status' => '200'] + $valid];
        yield 'missing body' => [array_diff_key($valid, ['body' => true])];
        yield 'header values not a list of strings' => [['headers' => ['A' => [1]]] + $valid];
        yield 'header value not an array' => [['headers' => ['A' => 'b']] + $valid];
        yield 'numeric header name' => [['headers' => [['b']]] + $valid];
    }

    #[DataProvider('malformed')]
    public function testMalformedCacheEntriesAreIgnored(mixed $data): void
    {
        self::assertNull(StoredResponse::fromArray($data));
    }
}
