<?php

declare(strict_types=1);

namespace SiteHosts\Tests\Fixtures;

use SiteHosts\Role;

/** An app's own hosts, registered in site-hosts.roles. */
enum AppHost implements Role
{
    case api;
    case download;

    public function configKey(): string
    {
        return match ($this) {
            self::api      => 'app.api_url',
            self::download => 'app.download_url',
        };
    }
}
