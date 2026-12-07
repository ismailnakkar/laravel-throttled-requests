<?php

declare(strict_types=1);

namespace ThrottledRequests\Tests;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\DataProvider;
use ThrottledRequests\RetryLine;

final class RetryLineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Lang::addLines(['wait.retry-in' => ':time', 'wait.retry-soon' => 'soon'], 'en');
    }

    /** @return iterable<string, array{int, string}> */
    public static function waits(): iterable
    {
        yield 'seconds stay seconds' => [59, '59 seconds'];
        yield 'a minute' => [60, '1 minute'];
        yield 'a second past a minute rounds up' => [61, '2 minutes'];
        yield 'short of an hour stays minutes' => [3540, '59 minutes'];
        yield 'a second short of an hour rounds up to it' => [3599, '1 hour'];
        yield 'a second past an hour rounds up' => [3601, '2 hours'];
        yield 'short of a day rounds up to it' => [86000, '1 day'];
        yield 'a month reads in weeks' => [30 * 86400, '5 weeks'];
        yield 'a year reads in weeks' => [365 * 86400, '53 weeks'];
    }

    #[DataProvider('waits')]
    public function test_the_wait_reads_in_its_largest_unit_rounded_up(int $seconds, string $words): void
    {
        $this->assertSame($words, self::line(['Retry-After' => $seconds]));
    }

    public function test_a_retry_after_sent_as_a_string_counts(): void
    {
        $this->assertSame('30 seconds', self::line(['Retry-After' => '30']));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function noWait(): iterable
    {
        yield 'no Retry-After' => [[]];
        yield 'none left' => [['Retry-After' => 0]];
        yield 'an HTTP date' => [['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT']];
    }

    /** @param array<string, mixed> $headers */
    #[DataProvider('noWait')]
    public function test_no_wait_reads_the_retry_soon_line(array $headers): void
    {
        $this->assertSame('soon', self::line($headers));
        $this->assertSame('soon', RetryLine::for('wait', null));
    }

    public function test_the_wait_is_worded_in_the_locale_of_its_line(): void
    {
        Lang::addLines(['wait.retry-in' => ':time'], 'de');

        app()->setLocale('de');
        $this->assertSame('2 Minuten', self::line(['Retry-After' => 90]));

        app()->setLocale('it');
        $this->assertSame('2 minutes', self::line(['Retry-After' => 90]));
    }

    /** @param array<string, mixed> $headers */
    private static function line(array $headers): string
    {
        return RetryLine::for('wait', new ThrottleRequestsException(headers: $headers));
    }
}
