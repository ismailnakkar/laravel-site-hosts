<?php

declare(strict_types=1);

namespace SiteHosts;

use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use LogicException;

/** The app's hosts, read from config on every call so a change applies at once. */
final class SiteHosts
{
    /** Folded in own-host matching only: a link on www. is still the app's, a request there is another host. */
    private const string WWW = 'www.';

    /** What a browser's URL parser strips from both ends of a URL: C0 controls and the space. */
    private const string URL_PADDING = "\x00..\x20";

    /** What a browser's URL parser drops wherever it sits in a URL. */
    private const array URL_DROPPED = ["\t", "\n", "\r"];

    /** A host, then a port or a bare colon, the host bracketed when an IPv6 literal. */
    private const string HOST_AND_PORT = '~\A(?<host>\[[^\]]*\]|[^:\[\]]*)(?::[0-9]*)?\z~';

    /** Its address, null when unset; throws a LogicException naming the key when set but not canonical. */
    public static function find(Role $role): ?Address
    {
        return Address::parse($role->configKey(), config($role->configKey()));
    }

    /** Its address; throws a LogicException naming the key when unset or not canonical. */
    public static function get(Role $role): Address
    {
        return self::find($role) ?? throw new LogicException(sprintf(
            '%s is not set: give it the %s URL, scheme://host[:port].',
            $role->configKey(),
            $role->name,
        ));
    }

    /** Whether the request came in on this host: its exact host, any port; www. or a trailing dot is another host. */
    public static function is(Request $request, Role $role): bool
    {
        // The address first: getHost() throws on an untrusted Host, and an unset host leaves the request alone.
        $address = self::find($role);

        return $address !== null && $request->getHost() === $address->host();
    }

    /**
     * The host alone, lowercase with no scheme or port: what Route::domain() takes. Throws a LogicException naming the
     * key when unset or not canonical, as get() does.
     */
    public static function host(Role $role): string
    {
        return self::get($role)->host();
    }

    /** $path from this host's root, on its configured scheme and port. */
    public static function url(Role $role, string $path = ''): string
    {
        return self::get($role)->url($path);
    }

    /**
     * The named route on this host, on its configured scheme and port, from any request, job or command. Under an HTTP
     * request it keeps that request's base path (an app served from a subdirectory); a job or command has none.
     *
     * @param  array<array-key, mixed>  $parameters  as route() takes them
     *
     * @throws LogicException when the route is bound to another host's domain
     */
    public static function route(Role $role, BackedEnum|string $name, array $parameters = []): string
    {
        $address = self::get($role);
        $key = $name instanceof BackedEnum ? (string)$name->value : $name;
        $domain = Route::getRoutes()->getByName($key)?->getDomain();

        if ($domain !== null && $domain !== $address->host()) {
            throw new LogicException(sprintf('Route [%s] is bound to %s, not to the %s host %s.', $key, $domain, $role->name, $address->host()));
        }

        // route(absolute: false) drops the base path of an app served from a subdirectory: put the same one back.
        return $address->origin() . URL::getRequest()->getBaseUrl() . URL::route($name, $parameters, false);
    }

    /**
     * Every set host (Host's and each registered role's) and each extra one, lowercase, without a leading www., once.
     *
     * @return list<string>
     */
    public static function own(): array
    {
        $hosts = array_map(static fn (Role $role): ?string => self::find($role)?->host(), self::roles());

        return array_values(array_unique(array_map(
            static fn (string $host): string => Str::chopStart($host, self::WWW),
            [...array_filter($hosts), ...self::extra()],
        )));
    }

    /**
     * Whether an absolute URL, one with a scheme and a host, is on one of own(), its host read as a browser reads an
     * http(s) URL's: padding, tabs and newlines dropped, a backslash a slash, the host percent-decoded. A URL with no
     * host (magnet:) is not.
     */
    public static function owns(string $url): bool
    {
        $parts = parse_url(self::asBrowserReads($url));

        return is_array($parts) && isset($parts['scheme'], $parts['host']) && self::ownsHost(rawurldecode($parts['host']));
    }

    /** Whether a host (a port allowed) is one of own(), folding an IDN or full-width form, case, a trailing dot and one www. */
    public static function ownsHost(string $host): bool
    {
        $folded = self::fold($host);

        return $folded !== null && in_array($folded, self::own(), true);
    }

    /**
     * Patterns for Laravel's TrustHosts: each own() host, the asset host (app.asset_url, ASSET_URL) and Horizon's
     * (horizon.domain, HORIZON_DOMAIN), each with or without www. and a trailing dot, so a request there reaches the
     * app's own redirect instead of a 400.
     *
     * @return list<string>
     */
    public static function trustedHosts(): array
    {
        $served = [self::looseHost(config('app.asset_url')), self::looseHost(config('horizon.domain'))];

        return array_values(array_map(
            self::pattern(...),
            array_unique([...self::own(), ...array_filter($served)]),
        ));
    }

    /** A TrustHosts pattern: the host, with or without one leading www. and a trailing dot. */
    private static function pattern(string $host): string
    {
        return '^(' . preg_quote(self::WWW) . ')?' . preg_quote($host) . '\.?$';
    }

    /**
     * The host of a value read as Laravel reads it: a URL (ASSET_URL may carry a path) or a bare host (a route domain),
     * folded; null when unset or hostless.
     */
    private static function looseHost(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $host = str_contains($value, '://') ? parse_url($value, PHP_URL_HOST) : strtok($value, '/');

        return is_string($host) ? self::fold($host) : null;
    }

    /** The URL as a browser's parser takes it in, so parse_url() finds the host the browser would open. */
    private static function asBrowserReads(string $url): string
    {
        return str_replace('\\', '/', str_replace(self::URL_DROPPED, '', trim($url, self::URL_PADDING)));
    }

    /** @return list<Role> Host's cases, then each registered enum's */
    private static function roles(): array
    {
        $roles = Host::cases();

        foreach ((array)config('site-hosts.roles', []) as $enum) {
            if (! is_string($enum) || ! enum_exists($enum) || ! is_subclass_of($enum, Role::class)) {
                throw new LogicException('site-hosts.roles must list enums implementing ' . Role::class . '; got ' . get_debug_type($enum) . '.');
            }

            array_push($roles, ...$enum::cases());
        }

        return $roles;
    }

    /** @return list<string> */
    private static function extra(): array
    {
        $extra = config('site-hosts.extra') ?? [];

        if (! is_array($extra) || ! array_is_list($extra)) {
            throw self::refusedExtra($extra);
        }

        $refused = array_find_key($extra, static fn (mixed $host): bool => ! is_string($host) || ! Address::isCanonicalHost($host));

        if ($refused !== null) {
            throw self::refusedExtra($extra[$refused]);
        }

        /** @var list<string> $extra */
        return $extra;
    }

    private static function refusedExtra(mixed $value): LogicException
    {
        return new LogicException(sprintf(
            'site-hosts.extra must list bare hosts: lowercase (an IDN host in punycode), with no scheme, port or trailing dot; got %s.',
            is_string($value) ? '"' . $value . '"' : get_debug_type($value),
        ));
    }

    /** Lowercase ASCII, without a port, a trailing dot or one leading www.; null when nothing is left of it. */
    private static function fold(string $host): ?string
    {
        if (preg_match(self::HOST_AND_PORT, $host, $parts) !== 1 || ($host = rtrim($parts['host'], '.')) === '') {
            return null;
        }

        // UTS46 maps a full-width form and lowercases; a full-width trailing dot is a dot only after it.
        $ascii = Address::toAscii($host);

        return $ascii === null ? null : Str::chopStart(rtrim($ascii, '.'), self::WWW);
    }
}
