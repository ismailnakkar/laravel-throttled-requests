<?php

declare(strict_types=1);

namespace ThrottledRequests;

use Closure;
use Illuminate\Http\Request;

final class ThrottledRequests
{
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
}
