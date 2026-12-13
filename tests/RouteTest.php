<?php

declare(strict_types=1);

namespace SiteHosts\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\URL;
use LogicException;
use SiteHosts\Host;
use SiteHosts\SiteHosts;
use SiteHosts\Tests\Fixtures\AppHost;
use SiteHosts\Tests\Fixtures\RouteName;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/** A route built on a named host: its configured scheme and port, whichever host or context builds it. */
final class RouteTest extends TestCase
{
    public function test_a_route_is_built_on_its_host_from_a_request_on_another(): void
    {
        $this->get('https://main.test/_short/abc')->assertContent('https://short.test/abc');
        $this->get('http://api.test:8443/_short/abc')->assertContent('https://short.test/abc');
    }

    /** A command or job has no base path: Laravel takes one from APP_URL, which carries none. */
    public function test_a_route_is_built_on_its_host_s_root_from_a_command(): void
    {
        Artisan::command('probe', function (): void {
            $this->line(SiteHosts::route(Host::short, 'page', ['alias' => 'abc']));
        });

        $this->artisan('probe')->expectsOutput('https://short.test/abc')->assertSuccessful();
    }

    public function test_a_forced_scheme_never_changes_the_configured_one(): void
    {
        config(['site-hosts.short' => 'http://short.test:8080']);
        URL::forceScheme('https');

        $this->assertSame('http://short.test:8080/abc', SiteHosts::route(Host::short, 'page', ['alias' => 'abc']));
        $this->assertSame('http://short.test:8080/abc', SiteHosts::url(Host::short, 'abc'));
    }

    public function test_an_app_in_a_subdirectory_keeps_its_base_path(): void
    {
        URL::setRequest(Request::create('https://main.test/sub/terms', server: [
            'SCRIPT_FILENAME' => '/var/www/sub/index.php',
            'SCRIPT_NAME'     => '/sub/index.php',
        ]));

        $this->assertSame('https://short.test/sub/abc', SiteHosts::route(Host::short, 'page', ['alias' => 'abc']));
    }

    public function test_a_route_bound_to_its_own_host_keeps_the_configured_port(): void
    {
        $this->assertSame('https://api.test:8443/v1/ping', SiteHosts::route(AppHost::api, 'api.ping'));
    }

    public function test_a_route_bound_to_another_host_s_domain_throws(): void
    {
        $this->expectExceptionObject(new LogicException('Route [api.ping] is bound to api.test, not to the short host short.test.'));

        SiteHosts::route(Host::short, 'api.ping');
    }

    public function test_an_enum_route_name_builds_as_its_value_does(): void
    {
        $this->assertSame(
            SiteHosts::route(Host::short, 'page', ['alias' => 'abc']),
            SiteHosts::route(Host::short, RouteName::page, ['alias' => 'abc']),
        );
    }

    public function test_an_enum_route_name_bound_to_another_host_s_domain_throws(): void
    {
        $this->expectExceptionObject(new LogicException('Route [api.ping] is bound to api.test, not to the short host short.test.'));

        SiteHosts::route(Host::short, RouteName::ping);
    }

    public function test_an_unknown_route_throws_as_route_does(): void
    {
        $this->expectException(RouteNotFoundException::class);

        SiteHosts::route(Host::short, 'missing');
    }

    public function test_an_unset_host_has_no_route(): void
    {
        $this->expectExceptionObject(new LogicException('app.download_url is not set: give it the download URL, scheme://host[:port].'));

        SiteHosts::route(AppHost::download, 'page', ['alias' => 'abc']);
    }
}
