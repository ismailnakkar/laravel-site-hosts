<?php

declare(strict_types=1);

namespace SiteHosts\Tests;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Orchestra\Testbench\TestCase as Testbench;
use SiteHosts\Host;
use SiteHosts\SiteHosts;
use SiteHosts\SiteHostsServiceProvider;
use SiteHosts\Tests\Fixtures\AppHost;

/** One app on main.test, short.test and api.test:8443, with no download host. */
abstract class TestCase extends Testbench
{
    protected function tearDown(): void
    {
        // Laravel flushes TrustHosts, not the static list it fills: left set, it would refuse the next test's hosts.
        Request::setTrustedHosts([]);

        parent::tearDown();
    }

    protected function getPackageProviders($app): array
    {
        return [SiteHostsServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'app.url'          => 'https://main.test',
            'site-hosts.short' => 'https://short.test',
            'site-hosts.roles' => [AppHost::class],
            'app.api_url'      => 'https://api.test:8443',
            'app.download_url' => null,
        ]);
    }

    /** @param  Router  $router */
    protected function defineRoutes($router): void
    {
        $router->domain(SiteHosts::get(AppHost::api)->host())->get('v1/ping', fn () => 'pong')->name('api.ping');
        $router->get('_host', fn (Request $request) => $request->getHost());
        $router->get('_short/{alias}', fn (string $alias) => SiteHosts::route(Host::short, 'page', ['alias' => $alias]));
        $router->get('{alias}', fn () => 'page')->name('page');
    }
}
