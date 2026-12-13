<?php

declare(strict_types=1);

namespace ThrottledRequests\Tests;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Lang;
use Orchestra\Testbench\Attributes\ResolvesLaravel;
use Orchestra\Testbench\Attributes\WithConfig;
use Throwable;

final class ThrottledAnswerTest extends TestCase
{
    public function test_a_form_goes_back_with_its_input_and_the_wait_in_words(): void
    {
        // As an app adds one with withExceptions()->dontFlash().
        $this->handler()->dontFlash('recovery_code');

        $this->from('/form')->post('/throttled/30', [
            'email'                 => 'member@example.com',
            'current_password'      => 'old-secret',
            'password'              => 'new-secret',
            'password_confirmation' => 'new-secret',
            'recovery_code'         => 'abcd-efgh',
        ])
            ->assertRedirect('/form')
            ->assertSessionHas('error', 'Too many attempts. Please try again in 30 seconds.')
            ->assertSessionHas('throttled-requests.refusal', 'throttled')
            ->assertSessionHasInput('email', 'member@example.com')
            ->assertSessionMissing('_old_input.current_password')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation')
            ->assertSessionMissing('_old_input.recovery_code');
    }

    public function test_a_script_gets_a_429_with_the_line_and_the_exception_headers(): void
    {
        $this->postJson('/throttled/90')
            ->assertStatus(429)
            ->assertExactJson(['message' => 'Too many attempts. Please try again in 1 minute and 30 seconds.'])
            ->assertHeader('Retry-After', '90')
            ->assertHeader('X-RateLimit-Limit', '5');

        $this->getJson('/throttled/90')
            ->assertStatus(429)
            ->assertExactJson(['message' => 'Too many attempts. Please try again in 1 minute and 30 seconds.']);
    }

    /** An app's own Handler that overrides shouldReturnJson() decides too, as it does for every other exception. */
    public function test_an_app_handler_overriding_should_return_json_is_followed(): void
    {
        app()->singleton(ExceptionHandler::class, static fn (Application $app): Handler => new class($app) extends Handler
        {
            protected function shouldReturnJson($request, Throwable $e): bool
            {
                return true;
            }
        });

        $this->from('/form')->post('/throttled/90')
            ->assertStatus(429)
            ->assertExactJson(['message' => 'Too many attempts. Please try again in 1 minute and 30 seconds.']);
    }

    public function test_the_apps_should_render_json_when_picks_json(): void
    {
        $this->handler()->shouldRenderJsonWhen(static fn (): bool => true);

        $this->from('/form')->post('/throttled/90')
            ->assertStatus(429)
            ->assertExactJson(['message' => 'Too many attempts. Please try again in 1 minute and 30 seconds.']);
        $this->post('/sessionless/90')
            ->assertStatus(429)
            ->assertExactJson(['message' => 'Too many attempts. Please try again in 1 minute and 30 seconds.']);
    }

    public function test_a_page_keeps_the_429_view_with_the_wait(): void
    {
        $this->get('/throttled/30')
            ->assertStatus(429)
            ->assertHeader('Retry-After', '30')
            ->assertSee('You can try again in about 30 seconds.');
    }

    public function test_a_post_without_a_session_keeps_the_429_view(): void
    {
        $this->post('/sessionless/30')
            ->assertStatus(429)
            ->assertSee('You can try again in about 30 seconds.');
    }

    #[WithConfig('throttled-requests.lines', ['webhooks.*' => 'throttles.webhook', 'payouts.*' => 'throttles.payout', '*' => 'throttles.any'])]
    public function test_a_route_named_by_lines_gets_the_apps_own_line_and_the_first_match_wins(): void
    {
        Lang::addLines([
            'throttles.payout.retry-in'   => 'You asked for a payout several times in a row. Wait :time, then try again.',
            'throttles.payout.retry-soon' => 'You asked for a payout several times in a row. Wait a moment, then try again.',
            'throttles.any.retry-in'      => 'Not this one.',
        ], 'en');

        $this->from('/form')->post('/payouts/90')
            ->assertRedirect('/form')
            ->assertSessionHas('error', 'You asked for a payout several times in a row. Wait 1 minute and 30 seconds, then try again.');
        $this->from('/form')->post('/payouts')
            ->assertSessionHas('error', 'You asked for a payout several times in a row. Wait a moment, then try again.');
        $this->postJson('/payouts/90')
            ->assertStatus(429)
            ->assertExactJson(['message' => 'You asked for a payout several times in a row. Wait 1 minute and 30 seconds, then try again.']);
    }

    #[WithConfig('throttled-requests.lines', ['payouts.*' => 'throttles.payout'])]
    public function test_a_route_lines_doesnt_name_keeps_the_packages_line(): void
    {
        $this->from('/form')->post('/throttled/30')
            ->assertSessionHas('error', 'Too many attempts. Please try again in 30 seconds.');
    }

    /** The lines themselves rather than a group's name: the entry is skipped, not a 500. */
    #[WithConfig('throttled-requests.lines', ['payouts.*' => ['retry-in' => 'Wait :time.', 'retry-soon' => 'Wait.']])]
    public function test_a_lines_entry_that_isnt_a_group_name_keeps_the_packages_line(): void
    {
        $this->from('/form')->post('/payouts/30')
            ->assertRedirect('/form')
            ->assertSessionHas('error', 'Too many attempts. Please try again in 30 seconds.');
        $this->postJson('/payouts/30')
            ->assertStatus(429)
            ->assertExactJson(['message' => 'Too many attempts. Please try again in 30 seconds.'])
            ->assertHeader('Retry-After', '30');
    }

    /** retry-soon only reads when Retry-After is gone, so it is the line an app most often forgets. */
    #[WithConfig('throttled-requests.lines', ['payouts.*' => 'throttles.partial'])]
    public function test_a_group_missing_a_line_uses_the_packages_never_the_raw_key(): void
    {
        Lang::addLines(['throttles.partial.retry-in' => 'Partial: wait :time.'], 'en');

        $this->from('/form')->post('/payouts/30')->assertSessionHas('error', 'Partial: wait 30 seconds.');
        $this->from('/form')->post('/payouts')->assertSessionHas('error', 'Too many attempts. Please try again shortly.');
    }

    /** Group names with no route pattern: nothing matches. */
    #[WithConfig('throttled-requests.lines', ['throttles.payout'])]
    public function test_a_lines_list_keeps_the_packages_line(): void
    {
        Lang::addLines(['throttles.payout.retry-in' => 'Not this one.'], 'en');

        $this->from('/form')->post('/payouts/30')
            ->assertSessionHas('error', 'Too many attempts. Please try again in 30 seconds.');
    }

    #[WithConfig('throttled-requests.except', ['webhooks.*'])]
    public function test_an_except_route_keeps_laravels_answer(): void
    {
        $this->from('/form')->post('/webhooks/provider/30')
            ->assertStatus(429)
            ->assertSee('You can try again in about 30 seconds.');

        $this->postJson('/webhooks/provider/30')
            ->assertStatus(429)
            ->assertExactJson(['message' => 'Too Many Attempts.']);
    }

    public function test_laravels_own_throttle_is_answered_with_no_app_code(): void
    {
        $this->freezeTime();

        $this->from('/form')->post('/limited')->assertOk();

        $this->from('/form')->post('/limited', ['email' => 'member@example.com'])
            ->assertRedirect('/form')
            ->assertSessionHas('error', 'Too many attempts. Please try again in 1 minute.')
            ->assertSessionHasInput('email', 'member@example.com');
    }

    #[ResolvesLaravel('registerAppRenderCallback')]
    public function test_an_app_render_callback_answers_first(): void
    {
        $this->from('/form')->post('/throttled/30')->assertStatus(429)->assertSeeText('the app’s own');
    }

    /** As withExceptions() registers one: before any provider. */
    protected function registerAppRenderCallback(Application $app): void
    {
        $app->afterResolving(Handler::class, static function (Handler $handler): void {
            $handler->renderable(static fn (ThrottleRequestsException $e): Response => new Response('the app’s own', 429));
        });
    }

    private function handler(): Handler
    {
        $handler = app(ExceptionHandler::class);
        $this->assertInstanceOf(Handler::class, $handler);

        return $handler;
    }
}
