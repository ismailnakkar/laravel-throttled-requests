<?php

declare(strict_types=1);

namespace ThrottledRequests;

use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Lang;
use LengthOfTime\LengthOfTime;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * A lang group's `retry-in` line with the Retry-After wait in words, or its `retry-soon` line when there is none.
 *
 * @internal
 */
final class RetryLine
{
    public static function for(string $group, ?HttpExceptionInterface $exception): string
    {
        $seconds = self::seconds($exception);
        $line = $seconds === null ? 'retry-soon' : 'retry-in';
        // A group missing the line, here and in the fallback locale, takes the package's: never the raw key.
        $key = Lang::has("{$group}.{$line}") ? "{$group}.{$line}" : Refusal::throttled->lines() . ".{$line}";
        // The wait is worded in the line's locale: the fallback one when the current locale has no line.
        // ponytail: a Lang::determineLocalesUsing() chain can still resolve the line elsewhere; walk it if that matters.
        $locale = Lang::hasForLocale($key) ? Lang::getLocale() : Lang::getFallback();

        $time = $seconds === null ? [] : ['time' => LengthOfTime::wait(CarbonInterval::seconds($seconds), $locale)];

        return Lang::string($key, $time, $locale, false);
    }

    /** Retry-After in seconds; null when missing, an HTTP date, or under 1. */
    private static function seconds(?HttpExceptionInterface $exception): ?int
    {
        $seconds = filter_var($exception?->getHeaders()['Retry-After'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $seconds === false ? null : $seconds;
    }
}
