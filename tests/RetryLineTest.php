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

        foreach (['en', 'fr', 'es', 'ar'] as $locale) {
            Lang::addLines(['wait.retry-in' => ':time', 'wait.retry-soon' => 'soon'], $locale);
        }
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function waits(): iterable
    {
        $waits = [
            'seconds'                                 => [59, '59 seconds', '59 secondes', '59 segundos', '59 ثانية'],
            '1 minute'                                => [60, '1 minute', '1 minute', '1 minuto', 'دقيقة'],
            '90 seconds'                              => [90, '1 minute and 30 seconds', '1 minute et 30 secondes', '1 minuto y 30 segundos', 'دقيقة و 30 ثانية'],
            '2 minutes'                               => [120, '2 minutes', '2 minutes', '2 minutos', 'دقيقتين'],
            '5 minutes'                               => [300, '5 minutes', '5 minutes', '5 minutos', '5 دقائق'],
            '60 minutes'                              => [3600, '1 hour', '1 heure', '1 hora', 'ساعة'],
            '90 minutes'                              => [5400, '1 hour and 30 minutes', '1 heure et 30 minutes', '1 hora y 30 minutos', 'ساعة و 30 دقيقة'],
            '120 minutes'                             => [7200, '2 hours', '2 heures', '2 horas', 'ساعتين'],
            '1 day'                                   => [86400, '1 day', '1 jour', '1 día', 'يوم'],
            '2 days'                                  => [172800, '2 days', '2 jours', '2 días', 'يومين'],
            'a cut part rounds up'                    => [3661, '1 hour and 2 minutes', '1 heure et 2 minutes', '1 hora y 2 minutos', 'ساعة و دقيقتين'],
            'a second short of a day rounds up to it' => [86399, '1 day', '1 jour', '1 día', 'يوم'],
            'a week stays in days'                    => [8 * 86400, '8 days', '8 jours', '8 días', '8 أيام'],
            'a month stays in days'                   => [30 * 86400, '30 days', '30 jours', '30 días', '30 يوم'],
        ];

        foreach ($waits as $name => [$seconds, $en, $fr, $es, $ar]) {
            foreach (['en' => $en, 'fr' => $fr, 'es' => $es, 'ar' => $ar] as $locale => $words) {
                yield "{$name}, {$locale}" => [$locale, $seconds, $words];
            }
        }
    }

    #[DataProvider('waits')]
    public function test_the_wait_reads_in_carbons_words_in_the_lines_locale(string $locale, int $seconds, string $words): void
    {
        app()->setLocale($locale);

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
        $this->assertSame('1 Minute und 30 Sekunden', self::line(['Retry-After' => 90]));

        app()->setLocale('it');
        $this->assertSame('1 minute and 30 seconds', self::line(['Retry-After' => 90]));
    }

    /** @param array<string, mixed> $headers */
    private static function line(array $headers): string
    {
        return RetryLine::for('wait', new ThrottleRequestsException(headers: $headers));
    }
}
