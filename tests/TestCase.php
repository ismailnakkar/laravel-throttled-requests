<?php

declare(strict_types=1);

namespace ThrottledRequests\Tests;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Routing\Router;
use Orchestra\Testbench\Attributes\WithConfig;
use Orchestra\Testbench\TestCase as Testbench;
use ThrottledRequests\ThrottledRequestsServiceProvider;

// The 429 view from the README.
#[WithConfig('view.paths', [__DIR__ . '/Fixtures/views'])]
#[WithConfig('view.cache', false)]
// The web group's cookies are encrypted.
#[WithConfig('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=')]
abstract class TestCase extends Testbench
{
    protected function getPackageProviders($app): array
    {
        return [ThrottledRequestsServiceProvider::class];
    }

    protected function defineRoutes($router): void
    {
        // Thrown directly, so the URI sets Retry-After (none when {seconds} is left out).
        $throttled = static function (?int $seconds = null): never {
            throw new ThrottleRequestsException('Too Many Attempts.', headers: $seconds === null ? [] : ['Retry-After' => $seconds, 'X-RateLimit-Limit' => 5]);
        };

        $router->middleware('web')->group(static function (Router $router) use ($throttled): void {
            $router->match(['GET', 'POST'], 'throttled/{seconds?}', $throttled);
            $router->post('webhooks/provider/{seconds?}', $throttled)->name('webhooks.provider');
            $router->post('payouts/{seconds?}', $throttled)->name('payouts.request');
            $router->match(['GET', 'POST'], 'said', static fn (): string => 'sent')->middleware('throttle:said')->name('said');
            $router->post('limited', static fn (): string => 'sent')->middleware('throttle:1,1');
        });

        $router->post('sessionless/{seconds?}', $throttled);
    }
}
