<?php

declare(strict_types=1);

namespace SiteHosts\Tests;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Http\Middleware\TrustHosts;
use PHPUnit\Framework\Attributes\DataProvider;
use SiteHosts\SiteHosts;

/** trustedHosts() through Laravel's own TrustHosts, as `$middleware->trustHosts(at:, subdomains: false)` wires it. */
final class TrustHostsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.asset_url' => 'https://CDN.main.test/assets', 'site-hosts.extra' => ['old.test']]);

        TrustHosts::at(SiteHosts::trustedHosts(...), subdomains: false);
        $kernel = $this->app->make(Kernel::class);
        assert($kernel instanceof HttpKernel);
        $kernel->prependMiddleware(TrustHosts::class);
        // TrustHosts sets nothing in local or testing runs.
        $this->app['env'] = 'production';
    }

    public function test_the_patterns_are_each_own_host_and_the_asset_host(): void
    {
        $this->assertSame([
            '^(www\.)?main\.test\.?$',
            '^(www\.)?short\.test\.?$',
            '^(www\.)?api\.test\.?$',
            '^(www\.)?old\.test\.?$',
            '^(www\.)?cdn\.main\.test\.?$',
        ], SiteHosts::trustedHosts());
    }

    /** @return array<string, array{string}> */
    public static function trusted(): array
    {
        return [
            'main'              => ['https://main.test/_host'],
            'main, uppercase'   => ['https://MAIN.test/_host'],
            'www. main'         => ['https://www.main.test/_host'],
            'main with a dot'   => ['https://main.test./_host'],
            'short on a port'   => ['http://short.test:8080/_host'],
            'a registered role' => ['https://api.test:8443/_host'],
            'an extra host'     => ['https://old.test/_host'],
            'the asset host'    => ['https://cdn.main.test/_host'],
        ];
    }

    #[DataProvider('trusted')]
    public function test_an_own_host_reaches_the_app(string $url): void
    {
        $this->get($url)->assertOk();
    }

    /** @return array<string, array{string}> */
    public static function strangers(): array
    {
        return [
            'another host' => ['https://stranger.test/_host'],
            'a subdomain'  => ['https://evil.main.test/_host'],
            'a suffix'     => ['https://main.test.evil/_host'],
            'a prefix'     => ['https://xmain.test/_host'],
            'two www.'     => ['https://www.www.main.test/_host'],
            'localhost'    => ['http://localhost/_host'],
        ];
    }

    #[DataProvider('strangers')]
    public function test_a_stranger_gets_a_400_in_production(string $url): void
    {
        $this->get($url)->assertBadRequest();
    }

    /** @return array<string, array{string}> */
    public static function horizonDomains(): array
    {
        return [
            'a bare host'       => ['horizon.test'],
            'a URL, as APP_URL' => ['https://Horizon.test'],
        ];
    }

    #[DataProvider('horizonDomains')]
    public function test_horizon_s_domain_is_trusted_where_set(string $domain): void
    {
        config(['horizon.domain' => $domain]);

        $this->assertContains('^(www\.)?horizon\.test\.?$', SiteHosts::trustedHosts());
        $this->assertFalse(SiteHosts::ownsHost('horizon.test'));
        $this->get('https://horizon.test/_host')->assertOk();
    }

    public function test_horizon_on_an_own_host_adds_no_pattern(): void
    {
        config(['horizon.domain' => 'https://main.test']);

        $this->assertCount(5, SiteHosts::trustedHosts());
    }

    public function test_an_unset_horizon_domain_adds_nothing(): void
    {
        config(['horizon.domain' => null]);

        $this->get('https://horizon.test/_host')->assertBadRequest();
    }

    public function test_an_unset_asset_url_adds_nothing(): void
    {
        config(['app.asset_url' => null]);

        $this->assertNotContains('^(www\.)?cdn\.main\.test\.?$', SiteHosts::trustedHosts());
        $this->get('https://cdn.main.test/_host')->assertBadRequest();
    }

    public function test_a_path_only_asset_url_adds_nothing(): void
    {
        config(['app.asset_url' => '/static']);

        $this->assertNotContains('^(www\.)?static\.?$', SiteHosts::trustedHosts());
        $this->get('https://static/_host')->assertBadRequest();
    }

    public function test_a_scheme_relative_asset_url_s_host_is_trusted(): void
    {
        config(['app.asset_url' => '//cdn.main.test']);

        $this->assertContains('^(www\.)?cdn\.main\.test\.?$', SiteHosts::trustedHosts());
        $this->get('https://cdn.main.test/_host')->assertOk();
    }
}
