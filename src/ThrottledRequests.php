<?php

declare(strict_types=1);

namespace ThrottledRequests;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\RateLimiting\Unlimited;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use LogicException;
use UnitEnum;

use function Illuminate\Support\enum_value;

final class ThrottledRequests
{
    private const int SECONDS_PER_HOUR = CarbonInterface::SECONDS_PER_MINUTE * CarbonInterface::MINUTES_PER_HOUR;

    private const int SECONDS_PER_DAY = self::SECONDS_PER_HOUR * CarbonInterface::HOURS_PER_DAY;

    /**
     * A Limit::response() callback that words this limit's refusal with your lang group ($group.retry-in, given
     * :time, and $group.retry-soon). It throws rather than responding, so the package still answers the request.
     *
     * @return Closure(Request, array<array-key, mixed>): never
     */
    public static function lines(string $group): Closure
    {
        return static fn (Request $request, array $headers): never => throw new LimitReached($group, $headers);
    }

    /**
     * Words each limit of the named limiter by its window, from your lang group's `minute` (a window under an hour),
     * `hour` (under a day) and `day` lines, each with `retry-in` and `retry-soon`. It wraps the limiter as defined, so
     * its numbers and keys stay where they are; call it after the definition, as your AppServiceProvider boots after
     * a package's. A limit with its own response() keeps it, so a second word() on the same limiter keeps the first
     * group.
     */
    public static function word(UnitEnum|string $limiter, string $group): void
    {
        $name = enum_value($limiter);
        $defined = RateLimiter::limiter($limiter)
            ?? throw new LogicException('No rate limiter named [' . (is_string($name) || is_int($name) ? $name : '') . '] to word: define it first.');

        RateLimiter::for($limiter, static function (mixed ...$arguments) use ($defined, $group): mixed {
            $limits = $defined(...$arguments);

            $word = static fn (mixed $limit): mixed => $limit instanceof Limit ? self::worded($limit, $group) : $limit;

            // Each shape kept as returned: Laravel rewrites duplicate keys in an array, never in a collection.
            return match (true) {
                $limits instanceof Limit      => $word($limits),
                $limits instanceof Collection => $limits->map($word),
                is_array($limits)             => array_map($word, $limits),
                default                       => $limits,
            };
        });
    }

    private static function worded(Limit $limit, string $group): Limit
    {
        if ($limit instanceof Unlimited || $limit->responseCallback !== null) {
            return $limit;
        }

        $window = match (true) {
            $limit->decaySeconds < self::SECONDS_PER_HOUR => 'minute',
            $limit->decaySeconds < self::SECONDS_PER_DAY  => 'hour',
            default                                       => 'day',
        };

        return $limit->response(self::lines("{$group}.{$window}"));
    }
}
