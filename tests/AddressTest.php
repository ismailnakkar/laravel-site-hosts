<?php

declare(strict_types=1);

namespace SiteHosts\Tests;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use SiteHosts\Host;
use SiteHosts\SiteHosts;
use SiteHosts\Tests\Fixtures\AppHost;

/** The one form a configured host takes, and every other refused rather than cleaned. */
final class AddressTest extends TestCase
{
    /** @return array<string, array{string, string, string, bool}> value, host(), origin(), isSecure() */
    public static function accepted(): array
    {
        return [
            'https'                 => ['https://short.test', 'short.test', 'https://short.test', true],
            'http'                  => ['http://short.test', 'short.test', 'http://short.test', false],
            'a port kept'           => ['http://short.test:8080', 'short.test', 'http://short.test:8080', false],
            'a default port, https' => ['https://short.test:443', 'short.test', 'https://short.test', true],
            'a default port, http'  => ['http://short.test:80', 'short.test', 'http://short.test', false],
            'https on port 80'      => ['https://short.test:80', 'short.test', 'https://short.test:80', true],
            'localhost'             => ['http://localhost', 'localhost', 'http://localhost', false],
            'localhost with a port' => ['http://localhost:8000', 'localhost', 'http://localhost:8000', false],
            '127.0.0.1'             => ['https://127.0.0.1', '127.0.0.1', 'https://127.0.0.1', true],
            'an IPv6 literal'       => ['http://[::1]:8080', '[::1]', 'http://[::1]:8080', false],
            'an IPv4-mapped IPv6'   => ['http://[::ffff:7f00:1]', '[::ffff:7f00:1]', 'http://[::ffff:7f00:1]', false],
            'an IDN in punycode'    => ['https://xn--bcher-kva.example', 'xn--bcher-kva.example', 'https://xn--bcher-kva.example', true],
            'a www. host'           => ['https://www.short.test', 'www.short.test', 'https://www.short.test', true],
            'hyphens 3rd and 4th'   => ['https://ab--cd.test', 'ab--cd.test', 'https://ab--cd.test', true],
            'three hyphens'         => ['https://r3---sn.test', 'r3---sn.test', 'https://r3---sn.test', true],
        ];
    }

    #[DataProvider('accepted')]
    public function test_a_canonical_value_is_read_as_it_is(string $value, string $host, string $origin, bool $secure): void
    {
        config(['site-hosts.short' => $value]);
        $address = SiteHosts::get(Host::short);

        $this->assertSame($host, $address->host());
        $this->assertSame($origin, $address->origin());
        $this->assertSame($secure, $address->isSecure());
    }

    /** @return array<string, array{mixed}> */
    public static function refused(): array
    {
        return [
            'an uppercase host'     => ['https://Short.test'],
            'an uppercase scheme'   => ['HTTPS://short.test'],
            'a trailing slash'      => ['https://short.test/'],
            'a path'                => ['https://short.test/app'],
            'a query'               => ['https://short.test?a=1'],
            'a fragment'            => ['https://short.test#a'],
            'a trailing dot'        => ['https://short.test.'],
            'a raw IDN host'        => ['https://bücher.example'],
            'a full-width host'     => ['https://ｓｈｏｒｔ.test'],
            'bad punycode'          => ['https://xn--zz.test'],
            'an uppercase hyphened' => ['https://AB--cd.test'],
            'a leading hyphen'      => ['https://-short.test'],
            'a bare host'           => ['short.test'],
            'a bare host and port'  => ['short.test:8080'],
            'a scheme-relative URL' => ['//short.test'],
            'another scheme'        => ['ftp://short.test'],
            'user info'             => ['https://user@short.test'],
            'an underscore'         => ['https://short_links.test'],
            'an empty port'         => ['https://short.test:'],
            'port zero'             => ['https://short.test:0'],
            'a leading-zero port'   => ['https://short.test:080'],
            'a port past 65535'     => ['https://short.test:65536'],
            'an uppercase IPv6'     => ['http://[::ABCD]'],
            'not an IPv6 literal'   => ['http://[short.test]'],
            'a short IPv4'          => ['http://127.1'],
            'an IPv4 as one number' => ['http://2130706433'],
            'a hex IPv4 part'       => ['http://0x7f.0.0.1'],
            'an IPv4 part past 255' => ['http://999.1.1.1'],
            'an uncompressed IPv6'  => ['http://[0:0:0:0:0:0:0:1]'],
            'a dotted IPv4 in IPv6' => ['http://[::ffff:127.0.0.1]'],
            'a trailing newline'    => ["https://short.test\n"],
            'surrounding space'     => [' https://short.test'],
            'not a string'          => [['https://short.test']],
        ];
    }

    #[DataProvider('refused')]
    public function test_any_other_value_throws_naming_the_key(mixed $value): void
    {
        config(['site-hosts.short' => $value]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/^site-hosts\.short must be exactly scheme:\/\/host\[:port\]/');

        SiteHosts::find(Host::short);
    }

    public function test_app_url_follows_the_same_form(): void
    {
        config(['app.url' => 'https://main.test/']);

        $this->expectExceptionObject(new LogicException(
            'app.url must be exactly scheme://host[:port]: http or https, a lowercase host (an IDN host in punycode), and no '
            . 'path, trailing slash or trailing dot; got "https://main.test/".',
        ));

        SiteHosts::get(Host::main);
    }

    public function test_an_unset_host_is_null_and_get_names_its_key(): void
    {
        config(['site-hosts.short' => null]);
        $this->assertNull(SiteHosts::find(Host::short));

        config(['site-hosts.short' => '']);
        $this->assertNull(SiteHosts::find(Host::short));

        $this->expectExceptionObject(new LogicException('site-hosts.short is not set: give it the short URL, scheme://host[:port].'));

        SiteHosts::get(Host::short);
    }

    public function test_a_url_is_the_path_from_the_root_on_the_configured_origin(): void
    {
        config(['site-hosts.short' => 'http://short.test:8080']);

        $this->assertSame('http://short.test:8080/', SiteHosts::url(Host::short));
        $this->assertSame('http://short.test:8080/abc', SiteHosts::url(Host::short, 'abc'));
        $this->assertSame('http://short.test:8080/abc?x=1#y', SiteHosts::url(Host::short, '//abc?x=1#y'));
        $this->assertSame('https://main.test/fr/terms', SiteHosts::get(Host::main)->url('/fr/terms'));
    }

    public function test_a_host_is_the_configured_host_alone(): void
    {
        $this->assertSame('main.test', SiteHosts::host(Host::main));
        $this->assertSame('short.test', SiteHosts::host(Host::short));
    }

    public function test_an_app_role_s_host_drops_its_port(): void
    {
        $this->assertSame('api.test', SiteHosts::host(AppHost::api)); // configured as https://api.test:8443
    }

    public function test_an_unset_host_has_no_host_and_names_its_key(): void
    {
        $this->expectExceptionObject(new LogicException('app.download_url is not set: give it the download URL, scheme://host[:port].'));

        SiteHosts::host(AppHost::download);
    }

    public function test_a_non_canonical_host_throws_naming_its_key(): void
    {
        config(['site-hosts.short' => 'https://Short.test']);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/^site-hosts\.short must be exactly scheme:\/\/host\[:port\]/');

        SiteHosts::host(Host::short);
    }

    public function test_an_unset_host_has_no_url(): void
    {
        config(['site-hosts.short' => null]);

        $this->expectException(LogicException::class);

        SiteHosts::url(Host::short, 'abc');
    }
}
