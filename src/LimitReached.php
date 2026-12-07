<?php

declare(strict_types=1);

namespace ThrottledRequests;

use Illuminate\Http\Exceptions\ThrottleRequestsException;

/**
 * Thrown by ThrottledRequests::lines(), with the lang group that words the refusal.
 *
 * @internal
 */
final class LimitReached extends ThrottleRequestsException
{
    /** @param array<array-key, mixed> $headers */
    public function __construct(public readonly string $lines, array $headers)
    {
        parent::__construct('Too Many Attempts.', null, $headers);
    }
}
