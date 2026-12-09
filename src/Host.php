<?php

declare(strict_types=1);

namespace SiteHosts;

/** The two hosts every app and sibling package may name. */
enum Host implements Role
{
    /** The site itself: Laravel's own APP_URL. */
    case main;

    /** Where shared links open. */
    case short;

    public function configKey(): string
    {
        return match ($this) {
            self::main  => 'app.url',
            self::short => 'site-hosts.short',
        };
    }
}
