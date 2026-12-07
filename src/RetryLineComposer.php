<?php

declare(strict_types=1);

namespace ThrottledRequests;

use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Gives the 429 view its `$retryLine`.
 *
 * @internal
 */
final class RetryLineComposer
{
    private const string LINES = 'throttled-requests::messages.page';

    public function compose(View $view): void
    {
        $exception = $view->getData()['exception'] ?? null;

        $view->with('retryLine', RetryLine::for(self::LINES, $exception instanceof HttpExceptionInterface ? $exception : null));
    }
}
