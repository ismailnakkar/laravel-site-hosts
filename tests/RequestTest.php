<?php

declare(strict_types=1);

namespace SiteHosts\Tests;

use Illuminate\Http\Request;
use SiteHosts\Host;
use SiteHosts\SiteHosts;
use SiteHosts\Tests\Fixtures\AppHost;

/** is() agrees with Route::domain(): the exact host, any port, nothing folded. */
final class RequestTest extends TestCase
{
    public function test_the_exact_host_on_any_port_and_scheme_is_the_host(): void
    {
        $this->assertTrue(SiteHosts::is(Request::create('https://short.test/abc'), Host::short));
        $this->assertTrue(SiteHosts::is(Request::create('http://short.test:9000/abc'), Host::short));
        $this->assertTrue(SiteHosts::is(Request::create('https://main.test/abc'), Host::main));
        $this->assertFalse(SiteHosts::is(Request::create('https://main.test/abc'), Host::short));
    }

    public function test_the_host_header_is_read_in_any_case(): void
    {
        $request = Request::create('https://short.test/abc', server: ['HTTP_HOST' => 'SHORT.Test']);

        $this->assertTrue(SiteHosts::is($request, Host::short));
    }

    public function test_www_and_a_trailing_dot_are_other_hosts(): void
    {
        $this->assertFalse(SiteHosts::is(Request::create('https://www.short.test/abc'), Host::short));
        $this->assertFalse(SiteHosts::is(Request::create('https://short.test./abc'), Host::short));
        $this->assertFalse(SiteHosts::is(Request::create('https://www.main.test/abc'), Host::main));
    }

    public function test_an_unset_host_is_no_request_s_host(): void
    {
        config(['site-hosts.short' => null]);

        $this->assertFalse(SiteHosts::is(Request::create('https://short.test/abc'), Host::short));
        $this->assertFalse(SiteHosts::is(Request::create('http://localhost/abc'), AppHost::download));
    }

    public function test_a_registered_role_is_checked_like_host_s(): void
    {
        $this->assertTrue(SiteHosts::is(Request::create('https://api.test/v1/ping'), AppHost::api));
        $this->assertFalse(SiteHosts::is(Request::create('https://short.test/v1/ping'), AppHost::api));
    }

    public function test_a_route_domain_from_host_matches_its_host_on_the_configured_port_and_no_other(): void
    {
        $this->get('https://api.test:8443/v1/ping')->assertOk()->assertContent('pong');
        $this->get('https://api.test/v1/ping')->assertOk()->assertContent('pong');
        $this->get('https://main.test/v1/ping')->assertNotFound();
        $this->get('https://www.api.test:8443/v1/ping')->assertNotFound();
    }
}
