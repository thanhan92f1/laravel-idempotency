<?php

declare(strict_types=1);

namespace LaravelIdempotency\Tests\Unit;

use Illuminate\Http\Request;
use LaravelIdempotency\Fingerprint\RequestFingerprinter;
use PHPUnit\Framework\TestCase;

final class RequestFingerprinterTest extends TestCase
{
    /**
     * @param array<string, string> $server
     */
    private function fingerprint(
        string $uri,
        string $method = 'POST',
        ?string $body = '{"amount":100}',
        array $server = [],
    ): string {
        return (new RequestFingerprinter())->fingerprint(Request::create($uri, $method, [], [], [], $server, $body));
    }

    public function testIsAHexSha256(): void
    {
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->fingerprint('/orders'));
    }

    public function testIsStableForIdenticalRequests(): void
    {
        self::assertSame($this->fingerprint('/orders'), $this->fingerprint('/orders'));
    }

    public function testDependsOnBody(): void
    {
        self::assertNotSame($this->fingerprint('/orders'), $this->fingerprint('/orders', body: '{"amount":101}'));
        self::assertNotSame($this->fingerprint('/orders'), $this->fingerprint('/orders', body: null));
    }

    public function testBodyIsComparedByteForByte(): void
    {
        self::assertNotSame(
            $this->fingerprint('/orders', body: '{"a":1,"b":2}'),
            $this->fingerprint('/orders', body: '{"b":2,"a":1}'),
        );
    }

    public function testDependsOnMethod(): void
    {
        self::assertNotSame($this->fingerprint('/orders'), $this->fingerprint('/orders', 'PATCH'));
    }

    public function testDependsOnPath(): void
    {
        self::assertNotSame($this->fingerprint('/orders'), $this->fingerprint('/orders/1'));
        self::assertNotSame($this->fingerprint('/orders'), $this->fingerprint('/payments'));
    }

    public function testDependsOnQueryButNotOnParameterOrder(): void
    {
        self::assertNotSame($this->fingerprint('/orders'), $this->fingerprint('/orders?coupon=x'));
        self::assertSame($this->fingerprint('/orders?a=1&b=2'), $this->fingerprint('/orders?b=2&a=1'));
    }

    public function testIgnoresHeadersAndHost(): void
    {
        self::assertSame(
            $this->fingerprint('/orders'),
            $this->fingerprint('/orders', server: [
                'HTTP_USER_AGENT' => 'retrying-client/2.0',
                'HTTP_IDEMPOTENCY_KEY' => 'abc',
                'REMOTE_ADDR' => '198.51.100.9',
            ]),
        );
    }
}
