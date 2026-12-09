<?php

declare(strict_types=1);

namespace SiteHosts;

use UnitEnum;

/**
 * One of the app's hosts: an enum case whose URL sits at a config key. Host names the main and short hosts; an app
 * names its others in its own enum, listed in `site-hosts.roles`.
 */
interface Role extends UnitEnum
{
    /** The config key holding this host's URL: exactly scheme://host[:port], or null when the app has none. */
    public function configKey(): string;
}
