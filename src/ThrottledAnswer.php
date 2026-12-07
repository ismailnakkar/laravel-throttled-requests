<?php

declare(strict_types=1);

namespace ThrottledRequests;

use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Redirect;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The exception handler's render callback for a throttled request; null leaves Laravel's own answer.
 *
 * @internal
 */
final readonly class ThrottledAnswer
{
    public function __construct(private Handler $handler) {}

    public function __invoke(ThrottleRequestsException $exception, Request $request): JsonResponse|RedirectResponse|null
    {
        if ($request->routeIs(...Config::array('throttled-requests.except'))) {
            return null;
        }

        $line = RetryLine::for($exception instanceof LimitReached ? $exception->lines : self::routeLines($request), $exception);

        if ($this->wantsJson($request, $exception)) {
            return new JsonResponse(['message' => $line], $exception->getStatusCode(), $exception->getHeaders());
        }

        // Going back after a safe method would reload the throttled URL: a redirect loop.
        if ($request->isMethodSafe() || ! $request->hasSession()) {
            return null;
        }

        return Redirect::back()
            ->withInput($request->except($this->dontFlash()))
            ->with(['error' => $line, Refusal::KEY => Refusal::throttled->value]);
    }

    /**
     * The app's group for the first `lines` pattern the route matches, else the package's. An entry that isn't a
     * pattern and a group name is skipped, so a slip in the config never turns the 429 into a 500.
     */
    private static function routeLines(Request $request): string
    {
        foreach (Config::array('throttled-requests.lines') as $pattern => $group) {
            if (is_string($pattern) && is_string($group) && $request->routeIs($pattern)) {
                return $group;
            }
        }

        return Refusal::throttled->lines();
    }

    // The handler keeps these protected, with no getter: read through reflection on the handler itself, so an app's
    // subclass that overrides them is followed, as the handler follows it.

    /** As the handler decides, so the app's shouldRenderJsonWhen() holds here too. */
    private function wantsJson(Request $request, ThrottleRequestsException $exception): bool
    {
        return (new ReflectionMethod($this->handler, 'shouldReturnJson'))->invoke($this->handler, $request, $exception) === true;
    }

    /**
     * The inputs never flashed back, as after a validation error: Laravel's and the app's dontFlash().
     *
     * @return array<int, string>
     */
    private function dontFlash(): array
    {
        /** @var array<int, string> */
        return (new ReflectionProperty($this->handler, 'dontFlash'))->getValue($this->handler);
    }
}
