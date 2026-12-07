<?php

declare(strict_types=1);

namespace ThrottledRequests\Tests;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\RateLimiter;
use Orchestra\Testbench\Attributes\WithConfig;
use ThrottledRequests\ThrottledRequests;

final class LimitLinesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Lang::addLines([
            'throttles.minute.retry-in'  => 'You asked several times in a minute. Wait :time.',
            'throttles.daily.retry-in'   => "You've reached today's requests. Try again in :time.",
            'throttles.daily.retry-soon' => "You've reached today's requests. Try again later.",
            'throttles.route.retry-in'   => 'The route line, not the limit one.',
        ], 'en');
    }

    /** The second request trips the daily limit, not the per-minute one. */
    public function test_each_limit_gets_its_own_line(): void
    {
        RateLimiter::for('said', static fn (): array => [
            Limit::perMinute(5)->by('minute')->response(ThrottledRequests::lines('throttles.minute')),
            Limit::perDay(1)->by('daily')->response(ThrottledRequests::lines('throttles.daily')),
        ]);

        $this->from('/form')->post('/said')->assertOk();
        $this->from('/form')->post('/said')
            ->assertRedirect('/form')
            ->assertSessionHas('error', "You've reached today's requests. Try again in 1 day.")
            ->assertSessionHas('throttled-requests.refusal', 'throttled');
        $this->postJson('/said')
            ->assertStatus(429)
            ->assertExactJson(['message' => "You've reached today's requests. Try again in 1 day."])
            ->assertHeader('X-RateLimit-Limit', '1')
            ->assertHeader('Retry-After');
    }

    #[WithConfig('throttled-requests.lines', ['said' => 'throttles.route'])]
    public function test_the_limits_line_wins_over_the_routes(): void
    {
        $this->freezeTime();

        RateLimiter::for('said', static fn (): Limit => Limit::perMinute(1)->response(ThrottledRequests::lines('throttles.minute')));

        $this->from('/form')->post('/said');
        $this->from('/form')->post('/said')->assertSessionHas('error', 'You asked several times in a minute. Wait 1 minute.');
    }

    public function test_the_429_page_keeps_the_packages_line(): void
    {
        $this->freezeTime();

        RateLimiter::for('said', static fn (): Limit => Limit::perMinute(1)->response(ThrottledRequests::lines('throttles.minute')));

        $this->get('/said')->assertOk();
        $this->get('/said')
            ->assertStatus(429)
            ->assertSee('You can try again in about 1 minute.')
            ->assertDontSee('You asked several times');
    }
}
