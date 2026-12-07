<?php

declare(strict_types=1);

// throttled: the `error` flash and the JSON `message`. page: the 429 view's $retryLine. :time is the wait in words.
return [
    'throttled' => [
        'retry-in'   => 'Too many attempts. Please try again in :time.',
        'retry-soon' => 'Too many attempts. Please try again shortly.',
    ],
    'page' => [
        'retry-in'   => 'You can try again in about :time.',
        'retry-soon' => 'You can try again shortly.',
    ],
];
