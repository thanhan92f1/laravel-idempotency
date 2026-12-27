<?php

declare(strict_types=1);

namespace LaravelIdempotency;

use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * A completed response, as kept in the cache.
 *
 * Stored as a plain array rather than a serialized object, so cached entries
 * never trigger class autoloading on read.
 *
 * @internal
 */
final readonly class StoredResponse
{
    /**
     * @param array<string, list<string>> $headers
     */
    public function __construct(
        public string $fingerprint,
        public int $status,
        public array $headers,
        public string $body,
    ) {
    }

    /**
     * @param list<string> $allowedHeaders
     */
    public static function capture(SymfonyResponse $response, string $fingerprint, array $allowedHeaders): self
    {
        $headers = [];
        foreach ($allowedHeaders as $name) {
            $values = array_values(array_filter(
                $response->headers->all(strtolower($name)),
                static fn (?string $v): bool => $v !== null,
            ));
            if ($values !== []) {
                $headers[$name] = $values;
            }
        }

        return new self($fingerprint, $response->getStatusCode(), $headers, (string) $response->getContent());
    }

    public function matches(string $fingerprint): bool
    {
        return hash_equals($this->fingerprint, $fingerprint);
    }

    public function toResponse(): Response
    {
        $response = new Response($this->body, $this->status, $this->headers);
        $response->headers->set('Idempotent-Replayed', 'true');

        return $response;
    }

    /**
     * @return array{v: int, fingerprint: string, status: int, headers: array<string, list<string>>, body: string}
     */
    public function toArray(): array
    {
        return [
            'v' => 1,
            'fingerprint' => $this->fingerprint,
            'status' => $this->status,
            'headers' => $this->headers,
            'body' => $this->body,
        ];
    }

    /**
     * Returns null for anything that is not a well-formed entry, so a
     * corrupted or foreign cache value is treated as "not stored".
     */
    public static function fromArray(mixed $data): ?self
    {
        if (
            !is_array($data)
            || ($data['v'] ?? null) !== 1
            || !is_string($data['fingerprint'] ?? null)
            || !is_int($data['status'] ?? null)
            || !is_array($data['headers'] ?? null)
            || !is_string($data['body'] ?? null)
        ) {
            return null;
        }

        $headers = [];
        foreach ($data['headers'] as $name => $values) {
            if (!is_string($name) || !is_array($values)) {
                return null;
            }
            $list = [];
            foreach ($values as $value) {
                if (!is_string($value)) {
                    return null;
                }
                $list[] = $value;
            }
            $headers[$name] = $list;
        }

        return new self($data['fingerprint'], $data['status'], $headers, $data['body']);
    }
}
