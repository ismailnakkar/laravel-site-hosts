<?php

declare(strict_types=1);

return [

    // Where shared links open, exactly scheme://host[:port] like APP_URL: http or https, a lowercase host (an IDN host
    // in punycode), no path, trailing slash or trailing dot. Null: this app has none.
    'short' => env('APP_SHORT_URL'),

    // This app's own enums of its other hosts (an API host, a download host), each implementing SiteHosts\Role.
    'roles' => [],

    // Other hosts that are this app's (a former domain still pointed here, a Horizon domain of its own), comma-separated
    // bare hosts in the canonical form above. Own and trusted, never built on.
    'extra' => array_values(array_filter(
        array_map(trim(...), explode(',', (string)env('APP_EXTRA_HOSTS', ''))),
        static fn (string $host): bool => $host !== '',
    )),

];
