<?php

declare(strict_types=1);

namespace SiteHosts\Tests;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use SiteHosts\Host;
use SiteHosts\SiteHosts;

/** Whether something typed in is on one of the app's hosts: folded, unlike a request check. */
final class OwnTest extends TestCase
{
    public function test_own_lists_every_set_host_and_extra_once_without_www(): void
    {
        config([
            'app.url'          => 'https://www.main.test',
            'site-hosts.extra' => ['old.test', 'www.old.test', 'short.test'],
        ]);

        $this->assertSame(['main.test', 'short.test', 'api.test', 'old.test'], SiteHosts::own());
    }

    public function test_an_unset_or_unregistered_host_is_not_own(): void
    {
        config(['site-hosts.short' => null, 'site-hosts.roles' => []]);

        $this->assertSame(['main.test'], SiteHosts::own());
        $this->assertFalse(SiteHosts::ownsHost('short.test'));
        $this->assertFalse(SiteHosts::ownsHost('api.test'));
    }

    /** @return array<string, array{string}> */
    public static function ownHosts(): array
    {
        return [
            'as configured'       => ['short.test'],
            'uppercase'           => ['SHORT.Test'],
            'www.'                => ['www.short.test'],
            'uppercase www.'      => ['WWW.SHORT.TEST'],
            'a trailing dot'      => ['short.test.'],
            'www. and a dot'      => ['www.short.test.'],
            'a port'              => ['short.test:8080'],
            'a bare colon'        => ['short.test:'],
            'full-width'          => ['ｓｈｏｒｔ．ｔｅｓｔ'],
            'a full-width dot'    => ['short.test．'],
            'a registered role'   => ['api.test'],
            'an extra host'       => ['old.test'],
            'an IDN host'         => ['bücher.example'],
            'an IDN host, upper'  => ['BÜCHER.example'],
            'its punycode'        => ['xn--bcher-kva.example'],
            'hyphens 3rd and 4th' => ['AB--cd.test'],
        ];
    }

    #[DataProvider('ownHosts')]
    public function test_a_host_is_own_in_any_form(string $host): void
    {
        config(['site-hosts.extra' => ['old.test', 'xn--bcher-kva.example', 'ab--cd.test']]);

        $this->assertTrue(SiteHosts::ownsHost($host));
    }

    /** @return array<string, array{string}> */
    public static function strangers(): array
    {
        return [
            'another host'   => ['example.com'],
            'a subdomain'    => ['cdn.short.test'],
            'two www.'       => ['www.www.short.test'],
            'a suffix'       => ['short.test.evil'],
            'a prefix'       => ['evilshort.test'],
            'empty'          => [''],
            'a dot'          => ['.'],
            'a bare alias'   => ['aB3dE'],
            'bad punycode'   => ['xn--zz'],
            'the asset host' => ['cdn.main.test'],
        ];
    }

    #[DataProvider('strangers')]
    public function test_any_other_host_is_not(string $host): void
    {
        config(['app.asset_url' => 'https://cdn.main.test']);

        $this->assertFalse(SiteHosts::ownsHost($host));
    }

    /** @return array<string, array{string, bool}> */
    public static function urls(): array
    {
        return [
            'https'                 => ['https://short.test/abc', true],
            'another scheme'        => ['http://main.test/abc', true],
            'an uppercase stranger' => ['http://STRANGER.TEST/abc', false],
            'uppercase own'         => ['HTTP://SHORT.TEST/abc', true],
            'www.'                  => ['https://www.short.test/abc', true],
            'a trailing dot'        => ['https://short.test./abc', true],
            'a port'                => ['https://short.test:9/abc', true],
            'full-width'            => ['https://ｓｈｏｒｔ．ｔｅｓｔ/abc', true],
            'a registered role'     => ['https://api.test:8443/v1/ping', true],
            'user info'             => ['https://someone@short.test/abc', true],
            'a stranger'            => ['https://example.com/short.test', false],
            'a stranger with ours'  => ['https://short.test.example.com/abc', false],
            'magnet:'               => ['magnet:?xt=urn:btih:abc', false],
            'mailto:'               => ['mailto:me@short.test', false],
            'a bare alias'          => ['aB3dE', false],
            'a bare host and path'  => ['short.test/abc', false],
            'a scheme-relative URL' => ['//short.test/abc', false],
            'a path'                => ['/abc', false],
            'empty'                 => ['', false],
            'unparsable'            => ['https://[short.test]/abc', false],
            // Read as a browser reads it.
            'extra slashes'         => ['https:///short.test/abc', true],
            'no slashes'            => ['https:short.test/abc', true],
            'an IPv4 as one number' => ['http://2130706433/abc', true],
            'a hex IPv4 part'       => ['http://0x7f.1/abc', true],
            'a backslash path'      => ['https://short.test\\abc', true],
            'a backslash, then @'   => ['https://short.test\\@example.com/', true],
            'a stranger, backslash' => ['https://example.com\\@short.test/', false],
            'an encoded letter'     => ['https://sh%6Frt.test/abc', true],
            'an encoded dot'        => ['https://short%2etest/abc', true],
            'an encoded capital'    => ['https://sh%4Frt.test/abc', true],
            'an encoded colon'      => ['https://short.test%3A80/abc', false],
            'a tab in the host'     => ["https://short.test\t/abc", true],
            'a newline in the host' => ["https://sho\nrt.test/abc", true],
            'padded'                => [" \x00https://short.test/abc\n", true],
            'an encoded NUL'        => ['https://short.test%00/abc', false],
        ];
    }

    #[DataProvider('urls')]
    public function test_owns_takes_absolute_urls_only(string $url, bool $own): void
    {
        config(['site-hosts.extra' => ['127.0.0.1']]);

        $this->assertSame($own, SiteHosts::owns($url));
    }

    public function test_extra_must_be_canonical_bare_hosts(): void
    {
        config(['site-hosts.extra' => ['old.test', 'https://other.test']]);

        $this->expectExceptionObject(new LogicException(
            'site-hosts.extra must list bare hosts: lowercase (an IDN host in punycode), with no scheme, port or trailing dot; got "https://other.test".',
        ));

        SiteHosts::own();
    }

    /** @return array<string, array{mixed}> */
    public static function refusedExtra(): array
    {
        return [
            'uppercase'      => [['Old.test']],
            'a trailing dot' => [['old.test.']],
            'a port'         => [['old.test:80']],
            'a raw IDN'      => [['bücher.example']],
            'padded'         => [[' old.test']],
            'null'           => [[null]],
            'not a list'     => ['old.test'],
            'keyed'          => [['old' => 'old.test']],
        ];
    }

    #[DataProvider('refusedExtra')]
    public function test_any_other_extra_throws(mixed $extra): void
    {
        config(['site-hosts.extra' => $extra]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessageMatches('/^site-hosts\.extra must list bare hosts/');

        SiteHosts::ownsHost('main.test');
    }

    public function test_a_role_list_entry_must_be_an_enum_implementing_role(): void
    {
        config(['site-hosts.roles' => [Host::class, self::class]]);

        $this->expectExceptionObject(new LogicException('site-hosts.roles must list enums implementing SiteHosts\Role; got string.'));

        SiteHosts::own();
    }

    public function test_the_config_file_trims_each_extra_host_and_drops_empty_ones(): void
    {
        $_SERVER['APP_EXTRA_HOSTS'] = ' old.test, ,www.old.test ,';

        try {
            $config = require __DIR__ . '/../config/site-hosts.php';
        } finally {
            unset($_SERVER['APP_EXTRA_HOSTS']);
        }

        $this->assertSame(['old.test', 'www.old.test'], $config['extra']);
        $this->assertSame([], (require __DIR__ . '/../config/site-hosts.php')['extra']);
    }
}
