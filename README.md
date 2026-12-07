# laravel-throttled-requests

Turns Laravel's bare 429 into a message the user can act on, with the wait in their language. Works with the
`throttle` middleware, named rate limiters and any thrown `ThrottleRequestsException`, with no setup.

| Request                                    | Answer                                                                                          |
|--------------------------------------------|-------------------------------------------------------------------------------------------------|
| A form (`POST`, `PUT`, `PATCH`, `DELETE`)  | Redirected back with its input, and `error` flashed: "Too many attempts. Please try again in 2 minutes." |
| JSON                                       | 429 `{"message": "Too many attempts. Please try again in 2 minutes."}`, rate-limit headers kept |
| Anything else (a `GET`, no session)        | Laravel's 429 page, with the wait in words for your view                                        |

## Installation

Needs PHP 8.3+, Laravel 13.15+, and Laravel's exception handler (the default with `withExceptions()` in
`bootstrap/app.php`) or a subclass of `Illuminate\Foundation\Exceptions\Handler`.

```bash
composer require ismailnakkar/laravel-throttled-requests
```

That's it: the service provider is auto-discovered and hooks into the exception handler. Publish the config only to
change it:

```bash
php artisan vendor:publish --tag=throttled-requests-config
```

## How a throttled request is answered

Checked in this order:

1. Your own `$exceptions->render()` callback for `ThrottleRequestsException`, if it returns a response (return `null`
   to hand over to the package).
2. A route listed in `except` keeps Laravel's own answer.
3. A request Laravel answers with JSON (`$request->expectsJson()`, or your `$exceptions->shouldRenderJsonWhen()`) gets
   a 429 `{"message": "..."}` with the exception's headers (`Retry-After`, `X-RateLimit-*`).
4. A form with a session is redirected back with its input and the message flashed under `error`. The inputs Laravel
   never flashes after a validation error stay out: `current_password`, `password`, `password_confirmation`, and any
   you add with `$exceptions->dontFlash()`.
5. Anything else keeps Laravel's 429 page (see [The 429 page](#the-429-page)).

The wait comes from the `Retry-After` header, in the largest unit it fills and rounded up, so it never promises less
than the real wait: 61 seconds reads "2 minutes", 30 days "5 weeks". If `Retry-After` is missing, zero or an HTTP date,
the message names no time: "Too many attempts. Please try again shortly."

> [!NOTE]
> A `$exceptions->respond()` callback also runs on the redirect. If it swaps responses based on the exception's 429,
> the input and the message are lost: check `$response->getStatusCode()` instead.

## Configuration

| Key      | Default | What it does |
|----------|---------|--------------|
| `except` | `[]`    | Route-name patterns (`*` wildcards) that keep Laravel's own 429. Use it for a route in a session group (`web`) whose caller must see the 429, such as a webhook; otherwise a `POST` there is redirected back. |
| `lines`  | `[]`    | Route-name patterns mapped to the name of your own lang group (not the lines themselves), used instead of the package's flash and JSON message on that route; the 429 page keeps its `$retryLine`. The first match wins; a [per-limit message](#per-limit-messages) wins over it. |

```php
// config/throttled-requests.php
'except' => ['webhooks.*'],
'lines'  => ['payouts.store' => 'payouts.throttled.route'],
```

`lines` suits routes throttled with `throttle:6,1`, which have no `Limit` to word, and routes another package throttles:
one wording, with its limits left where it defines them.

A lang group needs both keys. A locale without them uses your `fallback_locale`'s; a key missing there too uses the
package's line, never the raw key:

```php
// lang/en/payouts.php
return [
    'throttled' => [
        'route' => [
            'retry-in'   => 'You asked for a payout several times in a row. Wait :time, then try again.',
            'retry-soon' => 'You asked for a payout several times in a row. Wait a moment, then try again.',
        ],
    ],
];
```

## Per-limit messages

A limiter with several limits can word each one. Give the `Limit` the package's response callback with your lang
group (same two keys as above):

```php
// app/Providers/AppServiceProvider.php, in boot()
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use ThrottledRequests\ThrottledRequests;

RateLimiter::for('payouts', fn (Request $request): array => [
    Limit::perDay(20)->by('day:' . ($request->user()?->id ?: $request->ip()))
        ->response(ThrottledRequests::lines('payouts.throttled.daily')),
    Limit::perMinute(5)->by('minute:' . ($request->user()?->id ?: $request->ip()))
        ->response(ThrottledRequests::lines('payouts.throttled.minute')),
]);
```

When several limits are spent at once, Laravel refuses with the first one listed, its words and its `Retry-After`:
list the longest window first, so a member out of the day's requests is never told to wait a minute.

The request is answered as any other (redirect, JSON, 429 page, `except`); the flash and JSON message use that
limit's words, while the 429 page keeps its `$retryLine`.

A limiter defined elsewhere, by another package or earlier in your app, is worded with one call: `word()` wraps it
as defined, so its numbers and keys stay where they are, and picks each limit's line by its window. Your
`AppServiceProvider` boots after the packages' providers, so their limiters are already defined:

```php
// app/Providers/AppServiceProvider.php, in boot()
use ThrottledRequests\ThrottledRequests;

ThrottledRequests::word('withdrawals.request', 'payouts.throttled');
```

```php
// lang/en/payouts.php, and the same keys in each locale
return [
    'throttled' => [
        'minute' => [
            'retry-in'   => 'You asked for a payout several times in a minute. Wait :time.',
            'retry-soon' => 'You asked for a payout several times in a minute. Wait a moment.',
        ],
        'day' => [
            'retry-in'   => "You've reached today's payout requests. Try again in :time.",
            'retry-soon' => "You've reached today's payout requests. Try again later.",
        ],
    ],
];
```

| A limit's window          | Its lines       |
|---------------------------|-----------------|
| under an hour             | `{group}.minute` |
| an hour, under a day      | `{group}.hour`   |
| a day or more             | `{group}.day`    |

A window your group doesn't word reads the package's line. A limit that already has its own `response()` keeps it
(so a second `word()` on the same limiter keeps the first group), and a limiter that answers `Limit::none()` or a response of its own passes through. `word()` takes the name as
`RateLimiter::for()` does, a string or an enum, and throws a `LogicException` when no limiter of that name is defined
yet.

## Showing the message yourself

The message is flashed under `error`, so your layout's flash partial shows it. To show it somewhere else on a page,
claim it in the controller; it leaves `error`, so it isn't shown twice:

```php
use ThrottledRequests\Refusal;

return view('payouts.create', ['throttled' => Refusal::throttled->claim()]); // the message, or null
```

`Refusal::flashed()` returns `Refusal::throttled` after a throttled form was sent back, else `null`. It is flashed
under `Refusal::KEY`.

## The 429 page

The package gives the 429 view a `$retryLine`: "You can try again in about 2 minutes." (or "You can try again
shortly." with no wait). Laravel's default page doesn't print it, so create `resources/views/errors/429.blade.php`:

```blade
@extends('errors::minimal')

@section('title', __('Too Many Requests'))
@section('code', '429')
@section('message', $retryLine)
```

## Translations

English, French, Spanish and Arabic ship in `throttled-requests::messages`:

| Key                    | English                                       | Used for                    |
|------------------------|-----------------------------------------------|-----------------------------|
| `throttled.retry-in`   | Too many attempts. Please try again in :time. | The flash and JSON message  |
| `throttled.retry-soon` | Too many attempts. Please try again shortly.  | The same, with no wait      |
| `page.retry-in`        | You can try again in about :time.             | The 429 page's `$retryLine` |
| `page.retry-soon`      | You can try again shortly.                    | The same, with no wait      |

To reword one, put only that key in `lang/vendor/throttled-requests/{locale}/messages.php`; the others stay the
package's:

```php
return [
    'throttled' => [
        'retry-in' => 'Slow down: try again in :time.',
    ],
];
```

For a new locale, `php artisan vendor:publish --tag=throttled-requests-lang` copies every file there to translate. In a
locale with no line, the message and its wait fall back to your `fallback_locale`.

## Testing your app

Nothing to set up: the package answers in your HTTP tests as in production. Rate-limiter hits live in the cache, so
with `CACHE_STORE=array` (Laravel's `phpunit.xml` default) each test starts fresh. Hit a route past its limit, then:

```php
use ThrottledRequests\Refusal;

$this->from('/payouts/create')->post('/payouts', $data)
    ->assertRedirect('/payouts/create')
    ->assertSessionHas('error')
    ->assertSessionHas(Refusal::KEY, 'throttled');

$this->postJson('/payouts', $data)->assertTooManyRequests()->assertJsonStructure(['message']);
```

## Development

`composer check` runs Pint (`--test`), PHPStan with Larastan, then PHPUnit on Orchestra Testbench. It needs no
database.

## Upgrading

### From 0.1

Require `^0.2`. Nothing an app wrote changes. `ThrottledRequests::word()` is new: a limiter you wrapped by hand to word
each limit by its window (0.1's README showed `RateLimiter::limiter()` and a `decaySeconds` check) can become one
`word()` call, its lang group split into `minute`, `hour` and `day`.

## Licence

MIT, see [LICENSE](LICENSE).
