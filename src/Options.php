<?php

declare(strict_types=1);

namespace LaravelIdempotency;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;

/**
 * Typed view of config/idempotency.php, read on every request so that
 * runtime config changes (and tests) take effect immediately.
 *
 * @internal
 */
final readonly class Options
{
    /**
     * @param list<string> $methods Upper-case HTTP methods.
     * @param list<string> $replayHeaders
     */
    public function __construct(
        public string $header,
        public array $methods,
        public bool $required,
        public string $scope,
        public int $ttl,
        public ?string $store,
        public string $prefix,
        public int $lockSeconds,
        public int $maxKeyLength,
        public int $maxResponseSize,
        public bool $storeServerErrors,
        public array $replayHeaders,
    ) {
        if (!in_array($scope, ['user', 'ip', 'global'], true)) {
            throw new InvalidArgumentException('idempotency.scope must be "user", "ip" or "global".');
        }
        if ($ttl < 1 || $lockSeconds < 1 || $maxKeyLength < 1 || $maxResponseSize < 0) {
            throw new InvalidArgumentException('idempotency ttl, lock_seconds and max_key_length must be positive.');
        }
    }

    public static function fromConfig(Repository $config): self
    {
        return new self(
            header: self::string($config, 'header', 'Idempotency-Key'),
            methods: array_map('strtoupper', self::strings($config, 'methods', ['POST', 'PATCH'])),
            required: (bool) $config->get('idempotency.required', false),
            scope: self::string($config, 'scope', 'user'),
            ttl: self::int($config, 'ttl', 86400),
            store: self::nullableString($config, 'store'),
            prefix: self::string($config, 'prefix', 'idempotency'),
            lockSeconds: self::int($config, 'lock_seconds', 60),
            maxKeyLength: self::int($config, 'max_key_length', 255),
            maxResponseSize: self::int($config, 'max_response_size', 1048576),
            storeServerErrors: (bool) $config->get('idempotency.store_server_errors', false),
            replayHeaders: self::strings($config, 'replay_headers', []),
        );
    }

    private static function string(Repository $config, string $key, string $default): string
    {
        $value = $config->get("idempotency.{$key}", $default);

        if (!is_string($value) || $value === '') {
            throw new InvalidArgumentException("idempotency.{$key} must be a non-empty string.");
        }

        return $value;
    }

    private static function nullableString(Repository $config, string $key): ?string
    {
        $value = $config->get("idempotency.{$key}");

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function int(Repository $config, string $key, int $default): int
    {
        $value = $config->get("idempotency.{$key}", $default);

        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw new InvalidArgumentException("idempotency.{$key} must be an integer.");
        }

        return (int) $value;
    }

    /**
     * @param list<string> $default
     * @return list<string>
     */
    private static function strings(Repository $config, string $key, array $default): array
    {
        $value = $config->get("idempotency.{$key}", $default);

        if (!is_array($value)) {
            throw new InvalidArgumentException("idempotency.{$key} must be a list of strings.");
        }

        $result = [];
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new InvalidArgumentException("idempotency.{$key} must be a list of strings.");
            }
            $result[] = $item;
        }

        return $result;
    }
}
