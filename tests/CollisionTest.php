<?php

declare(strict_types=1);

namespace ThrottledRequests\Tests;

use Illuminate\Contracts\Debug\ExceptionHandler;
use NunoMaduro\Collision\Adapters\Laravel\CollisionServiceProvider;
use NunoMaduro\Collision\Adapters\Laravel\ExceptionHandler as CollisionExceptionHandler;

final class CollisionTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        // Collision wraps the handler on a console run outside the testing environment. Testbench registers providers
        // before defineEnvironment(), so the environment is set here. Package discovery registers this package first.
        $app['env'] = 'local';

        return [...parent::getPackageProviders($app), CollisionServiceProvider::class];
    }

    public function test_the_package_answers_through_collisions_handler(): void
    {
        $this->assertInstanceOf(CollisionExceptionHandler::class, app(ExceptionHandler::class));

        $this->getJson('/throttled/90')
            ->assertStatus(429)
            ->assertExactJson(['message' => 'Too many attempts. Please try again in 1 minute and 30 seconds.']);
    }
}
