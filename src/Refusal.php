<?php

declare(strict_types=1);

namespace ThrottledRequests;

use FlashOutcome\FlashedOutcome;
use FlashOutcome\LineKey;

/** Flashed under KEY beside the `error` line when a throttled form is sent back. */
enum Refusal: string
{
    use FlashedOutcome;

    public const string KEY = 'throttled-requests.refusal';

    case throttled = 'throttled';

    /** The package's lang group for this refusal's line: `retry-in` and `retry-soon`. */
    public function lines(): string
    {
        return 'throttled-requests::messages.' . $this->value;
    }

    /** A refusal's line is always under `error`. */
    private function lineKey(): LineKey
    {
        return LineKey::error;
    }
}
