<?php

declare(strict_types=1);

return [
    // Route-name patterns (`*` wildcards) left to Laravel's own 429: a session route, such as a webhook, whose caller
    // must see the 429 rather than a redirect back.
    'except' => [],

    // Route-name pattern => the name of your lang group (not the lines themselves) with `retry-in` (given :time) and
    // `retry-soon`. The first match wins; a ThrottledRequests::lines() limit keeps its own.
    'lines' => [],
];
