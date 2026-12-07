<?php

declare(strict_types=1);

namespace ThrottledRequests;

use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

/** @internal */
final class ThrottledRequestsServiceProvider extends ServiceProvider
{
    private const string CONFIG = __DIR__ . '/../config/throttled-requests.php';

    private const string LANG = __DIR__ . '/../lang';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'throttled-requests');

        // withExceptions()'s own hook: the app's render callbacks, added first, answer first, and a wrapper around the
        // ExceptionHandler contract (Collision's) doesn't hide the handler.
        $this->app->afterResolving(Handler::class, static function (Handler $handler): void {
            $handler->renderable(new ThrottledAnswer($handler));
        });
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(self::LANG, 'throttled-requests');

        View::composer('errors::429', RetryLineComposer::class);

        $this->publishes([self::CONFIG => config_path('throttled-requests.php')], 'throttled-requests-config');
        $this->publishes([self::LANG => $this->app->langPath('vendor/throttled-requests')], 'throttled-requests-lang');
    }
}
