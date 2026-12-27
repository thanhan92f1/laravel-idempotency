<?php

declare(strict_types=1);

namespace LaravelIdempotency;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use LaravelIdempotency\Fingerprint\Fingerprinter;
use LaravelIdempotency\Fingerprint\RequestFingerprinter;
use LaravelIdempotency\Http\Middleware\EnsureIdempotency;

final class IdempotencyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__) . '/config/idempotency.php', 'idempotency');

        $this->app->bind(Fingerprinter::class, static function (Application $app): Fingerprinter {
            $class = $app->make('config')->get('idempotency.fingerprinter', RequestFingerprinter::class);
            $fingerprinter = is_string($class) ? $app->make($class) : null;

            if (!$fingerprinter instanceof Fingerprinter) {
                throw new InvalidArgumentException(
                    'idempotency.fingerprinter must name a class implementing ' . Fingerprinter::class . '.',
                );
            }

            return $fingerprinter;
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                dirname(__DIR__) . '/config/idempotency.php' => config_path('idempotency.php'),
            ], 'idempotency-config');
        }

        $this->callAfterResolving('router', static function (Router $router): void {
            $router->aliasMiddleware('idempotency', EnsureIdempotency::class);
        });
    }
}
