<?php

declare(strict_types=1);

namespace ThrottledRequests;

/** Flashed under KEY beside the `error` line when a throttled form is sent back. */
enum Refusal: string
{
    public const string KEY = 'throttled-requests.refusal';

    case throttled = 'throttled';

    /** The package's lang group for this refusal's line: `retry-in` and `retry-soon`. */
    public function lines(): string
    {
        return 'throttled-requests::messages.' . $this->value;
    }

    public static function flashed(): ?self
    {
        $value = session(self::KEY);

        return is_string($value) ? self::tryFrom($value) : null;
    }

    /** Pulls the `error` line when this case was flashed, so the flash partial skips it; else null. */
    public function claim(): ?string
    {
        if (self::flashed() !== $this) {
            return null;
        }

        $line = session()->pull('error');

        return is_string($line) ? $line : null;
    }
}
