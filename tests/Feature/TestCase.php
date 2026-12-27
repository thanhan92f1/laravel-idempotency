<?php

declare(strict_types=1);

namespace LaravelIdempotency\Tests\Feature;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use LaravelIdempotency\Http\Middleware\EnsureIdempotency;
use LaravelIdempotency\IdempotencyServiceProvider;
use LaravelIdempotency\IdempotencyStore;
use LaravelIdempotency\Options;
use LaravelIdempotency\Tests\Feature\Fixtures\Counter;
use Orchestra\Testbench\TestCase as Orchestra;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Counter::$count = 0;
    }

    /**
     * @param Application $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [IdempotencyServiceProvider::class];
    }

    /**
     * @param Application $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('cache.stores.secondary', ['driver' => 'array']);
    }

    /**
     * @param Router $router
     */
    protected function defineRoutes($router): void
    {
        $router->post('/orders', static function (Request $request): JsonResponse {
            $n = Counter::next();

            return (new JsonResponse(['order' => $n, 'input' => $request->all()], 201, [
                'Location' => "/orders/{$n}",
                'X-Request-Count' => (string) $n,
            ]))->withCookie(cookie('tracking', 'abc'));
        })->middleware('idempotency');

        $router->patch('/orders/{id}', static fn (): JsonResponse => new JsonResponse(['n' => Counter::next()]))
            ->middleware('idempotency');

        $router->get('/orders', static fn (): JsonResponse => new JsonResponse(['n' => Counter::next()]))
            ->middleware('idempotency');

        $router->post('/required', static fn (): JsonResponse => new JsonResponse(['n' => Counter::next()], 201))
            ->middleware('idempotency:required');

        $router->post('/optional', static fn (): JsonResponse => new JsonResponse(['n' => Counter::next()], 201))
            ->middleware('idempotency:optional');

        $router->post('/server-error', static function (): Response {
            Counter::next();

            return response('Service unavailable', 503);
        })->middleware('idempotency');

        $router->post('/exception', static function (): never {
            Counter::next();

            throw new RuntimeException('boom');
        })->middleware('idempotency');

        $router->post('/client-error', static function (): JsonResponse {
            Counter::next();

            return new JsonResponse(['message' => 'The amount field is required.'], 422);
        })->middleware('idempotency');

        $router->post('/large', static function (): Response {
            Counter::next();

            return response(str_repeat('x', 2048));
        })->middleware('idempotency');

        $router->post('/stream', static function (): StreamedResponse {
            Counter::next();

            return response()->stream(static function (): void {
                echo 'streamed';
            });
        })->middleware('idempotency');

        // Sends a genuine second request with the same key while this one
        // still holds the lock.
        $router->post('/nested', static function (Request $request): JsonResponse {
            Counter::next();

            $inner = Request::create('/nested', 'POST', [], [], [], [
                'HTTP_IDEMPOTENCY_KEY' => (string) $request->header('Idempotency-Key'),
                'REMOTE_ADDR' => (string) $request->ip(),
            ]);
            $response = app(Kernel::class)->handle($inner);

            return new JsonResponse([
                'inner_status' => $response->getStatusCode(),
                'inner_retry_after' => $response->headers->get('Retry-After'),
            ]);
        })->middleware('idempotency');
    }

    protected function idempotencyStore(): IdempotencyStore
    {
        return EnsureIdempotency::store(app('cache'), Options::fromConfig(app('config')));
    }
}
