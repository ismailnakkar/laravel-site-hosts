<?php

declare(strict_types=1);

namespace SiteHosts;

use Illuminate\Support\ServiceProvider;

final class SiteHostsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/site-hosts.php', 'site-hosts');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/site-hosts.php' => config_path('site-hosts.php')], 'site-hosts-config');
        }
    }
}
