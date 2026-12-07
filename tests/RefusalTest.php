<?php

declare(strict_types=1);

namespace ThrottledRequests\Tests;

use ThrottledRequests\Refusal;

final class RefusalTest extends TestCase
{
    public function test_a_page_claims_the_refusal_flashed_with_its_line(): void
    {
        $this->from('/form')->post('/throttled/30');

        $this->assertSame(Refusal::throttled, Refusal::flashed());
        $this->assertSame('Too many attempts. Please try again in 30 seconds.', Refusal::throttled->claim());
        $this->assertFalse(session()->has('error'));
        $this->assertSame(Refusal::throttled, Refusal::flashed());
    }

    public function test_nothing_is_claimed_when_no_refusal_was_flashed(): void
    {
        session()->put('error', 'Another refusal.');

        $this->assertNull(Refusal::flashed());
        $this->assertNull(Refusal::throttled->claim());
        $this->assertSame('Another refusal.', session('error'));
    }
}
