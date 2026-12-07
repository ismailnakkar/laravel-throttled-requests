<?php

declare(strict_types=1);

namespace ThrottledRequests\Tests;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\RateLimiter;
use LogicException;
use ThrottledRequests\Tests\Fixtures\Limiter;
use ThrottledRequests\ThrottledRequests;

/** word() wraps a limiter as defined, wherever that is, and picks each limit's line by its window. */
final class WordTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Lang::addLines([
            'throttles.minute.retry-in' => 'Minute: wait :time.',
            'throttles.hour.retry-in'   => 'Hour: wait :time.',
            'throttles.day.retry-in'    => 'Day: wait :time.',
            'throttles.own.retry-in'    => 'Its own line.',
        ], 'en');
    }

    public function test_each_limit_is_worded_by_its_window(): void
    {
        RateLimiter::for('said', static fn (): array => [Limit::perDay(1)->by('day'), Limit::perMinute(5)->by('minute')]);
        ThrottledRequests::word('said', 'throttles');

        $this->from('/form')->post('/said')->assertOk();
        $this->from('/form')->post('/said')->assertSessionHas('error', 'Day: wait 1 day.');
    }

    /** Every limit of a list is worded, not only the first. */
    public function test_the_limit_that_trips_words_the_refusal_wherever_it_is_listed(): void
    {
        RateLimiter::for('said', static fn (): array => [Limit::perDay(5)->by('day'), Limit::perMinute(1)->by('minute')]);
        ThrottledRequests::word('said', 'throttles');

        $this->post('/said');
        $this->from('/form')->post('/said')->assertSessionHas('error', 'Minute: wait 1 minute.');
    }

    /** Laravel's own fallback keys keep them apart; the README's example leans on it. */
    public function test_limits_sharing_a_key_still_count_apart(): void
    {
        RateLimiter::for('said', static fn (): array => [Limit::perDay(2)->by('member'), Limit::perMinute(3)->by('member')]);
        ThrottledRequests::word('said', 'throttles');

        $this->post('/said')->assertOk();
        $this->post('/said')->assertOk();
        $this->from('/form')->post('/said')->assertSessionHas('error', 'Day: wait 1 day.');
    }

    /** Kept a collection: Laravel rewrites duplicate keys in an array, never in a collection. */
    public function test_a_collection_of_limits_is_worded_and_stays_a_collection(): void
    {
        RateLimiter::for('said', static fn (): Collection => new Collection([Limit::perDay(1)]));
        ThrottledRequests::word('said', 'throttles');

        $this->assertInstanceOf(Collection::class, RateLimiter::limiter('said')?->__invoke(request()));
        $this->post('/said');
        $this->from('/form')->post('/said')->assertSessionHas('error', 'Day: wait 1 day.');
    }

    public function test_a_limiter_named_by_an_enum_is_worded(): void
    {
        RateLimiter::for(Limiter::said, static fn (): Limit => Limit::perDay(1));
        ThrottledRequests::word(Limiter::said, 'throttles');

        $this->post('/said');
        $this->from('/form')->post('/said')->assertSessionHas('error', 'Day: wait 1 day.');
    }

    public function test_a_second_word_on_the_same_limiter_keeps_the_first_group(): void
    {
        RateLimiter::for('said', static fn (): Limit => Limit::perDay(1));
        ThrottledRequests::word('said', 'throttles');
        ThrottledRequests::word('said', 'other');

        $this->post('/said');
        $this->from('/form')->post('/said')->assertSessionHas('error', 'Day: wait 1 day.');
    }

    public function test_a_minute_window_reads_the_minute_line_and_an_hour_window_the_hour_line(): void
    {
        RateLimiter::for('said', static fn (): Limit => Limit::perMinutes(30, 1));
        ThrottledRequests::word('said', 'throttles');
        $this->post('/said');
        $this->from('/form')->post('/said')->assertSessionHas('error', 'Minute: wait 30 minutes.');

        RateLimiter::for('said', static fn (): Limit => Limit::perHour(1)->by('hour'));
        ThrottledRequests::word('said', 'throttles');
        $this->post('/said');
        $this->from('/form')->post('/said')->assertSessionHas('error', 'Hour: wait 1 hour.');
    }

    /** No `day` lines in this group: the package's own line, never the raw key. */
    public function test_a_window_the_group_doesnt_word_reads_the_packages_line(): void
    {
        RateLimiter::for('said', static fn (): Limit => Limit::perDay(1));
        ThrottledRequests::word('said', 'other');

        $this->post('/said');
        $this->from('/form')->post('/said')->assertSessionHas('error', 'Too many attempts. Please try again in 1 day.');
    }

    public function test_a_limit_with_its_own_response_keeps_it(): void
    {
        RateLimiter::for('said', static fn (): Limit => Limit::perMinute(1)->response(ThrottledRequests::lines('throttles.own')));
        ThrottledRequests::word('said', 'throttles');

        $this->post('/said');
        $this->from('/form')->post('/said')->assertSessionHas('error', 'Its own line.');
    }

    public function test_an_unlimited_answer_and_a_response_pass_through(): void
    {
        RateLimiter::for('said', static fn (): Limit => Limit::none());
        ThrottledRequests::word('said', 'throttles');
        $this->post('/said')->assertOk();
        $this->post('/said')->assertOk();

        RateLimiter::for('said', static fn (): Response => new Response('the limiter answered', 418));
        ThrottledRequests::word('said', 'throttles');
        $this->post('/said')->assertStatus(418)->assertSee('the limiter answered');
    }

    public function test_a_limiter_not_defined_yet_is_refused(): void
    {
        $this->expectExceptionObject(new LogicException('No rate limiter named [missing] to word: define it first.'));

        ThrottledRequests::word('missing', 'throttles');
    }

    /** Named by its value, the name Laravel registers it under. */
    public function test_an_undefined_enum_limiter_is_refused_by_its_value(): void
    {
        $this->expectExceptionObject(new LogicException('No rate limiter named [not-defined] to word: define it first.'));

        ThrottledRequests::word(Limiter::undefined, 'throttles');
    }
}
