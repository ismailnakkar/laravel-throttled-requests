<?php

declare(strict_types=1);

namespace ThrottledRequests;

use Carbon\CarbonInterface;
use Carbon\Unit;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * A lang group's `retry-in` line with the Retry-After wait in words, or its `retry-soon` line when there is none.
 *
 * @internal
 */
final class RetryLine
{
    /** Each unit with how many of the one before it make one. */
    private const array UNITS = [
        [Unit::Minute, CarbonInterface::SECONDS_PER_MINUTE],
        [Unit::Hour, CarbonInterface::MINUTES_PER_HOUR],
        [Unit::Day, CarbonInterface::HOURS_PER_DAY],
        [Unit::Week, CarbonInterface::DAYS_PER_WEEK],
    ];

    public static function for(string $group, ?HttpExceptionInterface $exception): string
    {
        $seconds = self::seconds($exception);
        $line = $seconds === null ? 'retry-soon' : 'retry-in';
        // A group missing the line, here and in the fallback locale, takes the package's: never the raw key.
        $key = Lang::has("{$group}.{$line}") ? "{$group}.{$line}" : Refusal::throttled->lines() . ".{$line}";
        // The wait is worded in the line's locale: the fallback one when the current locale has no line.
        // ponytail: a Lang::determineLocalesUsing() chain can still resolve the line elsewhere; walk it if that matters.
        $locale = Lang::hasForLocale($key) ? Lang::getLocale() : Lang::getFallback();

        return Lang::string($key, $seconds === null ? [] : ['time' => self::inWords($seconds, $locale)], $locale, false);
    }

    /** Retry-After in seconds; null when missing, an HTTP date, or under 1. */
    private static function seconds(?HttpExceptionInterface $exception): ?int
    {
        $seconds = filter_var($exception?->getHeaders()['Retry-After'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $seconds === false ? null : $seconds;
    }

    /** In the largest unit it fills, rounded up so it never names less than the wait: 61 is "2 minutes". */
    private static function inWords(int $seconds, string $locale): string
    {
        [$count, $unit] = [$seconds, Unit::Second];

        foreach (self::UNITS as [$next, $perNext]) {
            if ($count < $perNext) {
                break;
            }

            [$count, $unit] = [(int)ceil($count / $perNext), $next];
        }

        return $unit->interval($count)->locale($locale)->forHumans();
    }
}
