<?php

declare(strict_types=1);

namespace ThrottledRequests\Tests\Fixtures;

/** A limiter named by an enum, as RateLimiter::for() allows: registered under each case's value. */
enum Limiter: string
{
    case said = 'said';
    case undefined = 'not-defined';
}
