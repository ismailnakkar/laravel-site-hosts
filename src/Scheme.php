<?php

declare(strict_types=1);

namespace SiteHosts;

/** @internal The schemes a configured host may use. */
enum Scheme: string
{
    case http = 'http';
    case https = 'https';

    /** Dropped from a built URL. */
    public function defaultPort(): int
    {
        return match ($this) {
            self::http  => 80,
            self::https => 443,
        };
    }
}
