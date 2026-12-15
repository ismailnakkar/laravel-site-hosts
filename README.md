# laravel-site-hosts

The hosts one Laravel app serves (its main host, a short-link host, and any others it names), read from config in one
canonical form. It answers three questions the same way everywhere:

- **Which host did this request come in on?** `SiteHosts::is()`, in step with `Route::domain()`.
- **What is this route's or path's URL on that host?** `SiteHosts::route()` and `SiteHosts::url()`, on the host's
  configured scheme and port, whichever host, job or command builds it.
- **Is this URL on one of our hosts?** `SiteHosts::owns()` and `SiteHosts::ownsHost()`, folding case, `www.`, a
  trailing dot, a port and IDN or full-width forms.

It also gives the patterns for Laravel's `TrustHosts`.

## Requirements

PHP 8.5+ with `intl`, and Laravel 13.10+. Your app must also:

- **Set every host a route names**, wherever artisan boots. Routes load on every boot, `composer install`'s
  `package:discover` and CI's `key:generate` included, and `SiteHosts::get()` throws on an unset host. Give CI the same
  host values as `phpunit.xml`, for the composer step too.
- **Write each host URL in the canonical form**, `APP_URL` included (see [Configuration](#configuration)). An app served
  from a subdirectory keeps the path out of `APP_URL`: `route()` takes the base path from the HTTP request it serves, so
  a job or command builds without one (see [URLs](#urls)).

## Install

```bash
composer require ismailnakkar/laravel-site-hosts:^1.2
```

The provider only merges the config. To change it (to register your own hosts' enum, say), publish it:

```bash
php artisan vendor:publish --tag=site-hosts-config
```

## Configuration

| Host | Config key | Env |
|---|---|---|
| `Host::main` | `app.url` (Laravel's own) | `APP_URL` |
| `Host::short` | `site-hosts.short` | `APP_SHORT_URL` |
| your own (see [Roles](#roles)) | the key your enum names | yours, `APP_{ROLE}_URL` by convention (`APP_API_URL`) |

| Key | Default | Meaning |
|---|---|---|
| `short` | `env('APP_SHORT_URL')` | Where shared links open; null when the app has none. |
| `roles` | `[]` | Your enums of other hosts, each implementing `SiteHosts\Role`. |
| `extra` | `APP_EXTRA_HOSTS`, split on commas, each entry trimmed, empty ones dropped | Other hosts that are yours (a former domain still pointed here): bare hosts, own and trusted, never built on. |

**The canonical form** of a host URL is exactly `scheme://host[:port]`:

- `http` or `https`, lowercase;
- a lowercase host: a hostname (`localhost` included), an IPv4 address (`127.0.0.1`) or a bracketed IPv6 one; an IDN
  host in punycode (`xn--bcher-kva.example`);
- a port when it is not the default one (a default port is accepted and left out of built URLs).

Anything else throws a `LogicException` naming the key, never cleaned silently: an uppercase scheme or host, a path or
a trailing slash (`https://example.com/`), a query or fragment, a trailing dot, a raw IDN or full-width host, user info,
an underscore, an IP address in a form a browser rewrites (`127.1`, `[0:0:0:0:0:0:0:1]`), a port outside 1–65535 or
with a leading zero, and a bare host (`example.com`, `example.com:8000`, `//example.com`). One form means every reader
of the same env value (a CORS key, a package's route domain) sees the same string. An unset host is `null` or `''`.

`extra` takes bare hosts in the same form: no scheme, port or trailing dot.

## Usage

### Roles

`Host` names the two hosts every app and sibling package may need: `main` and `short`. Name your others in your own enum
implementing `SiteHosts\Role`, which says where each one's URL is configured:

```php
use SiteHosts\Role;

enum AppHost implements Role
{
    case api;
    case download;

    public function configKey(): string
    {
        return match ($this) {
            self::api      => 'app.api_url',      // 'api_url' => env('APP_API_URL') in config/app.php
            self::download => 'app.download_url', // 'download_url' => env('APP_DOWNLOAD_URL')
        };
    }
}
```

Register it once, in the published `config/site-hosts.php`, so `own()`, `owns()` and `trustedHosts()` see its hosts:

```php
'roles' => [App\Enums\AppHost::class],
```

Every method below takes a `Host` or one of your roles. A new role is a case in your enum: no release of this package.

### Request checks

```php
use SiteHosts\Host;
use SiteHosts\SiteHosts;

SiteHosts::is($request, Host::short); // the request's exact host, any port or scheme
```

`is()` folds nothing but case: `www.example.com` and `example.com.` are other hosts, as they are to `Route::domain()`,
so a request there falls to your own redirect rather than to a page. An unset host is no request's host.

### URLs

```php
SiteHosts::url(Host::main, $request->getRequestUri()); // 'https://example.com/fr/terms?x=1'
SiteHosts::url(Host::main);                             // 'https://example.com/'
SiteHosts::route(Host::short, 'links.show', ['alias' => $alias]);
SiteHosts::get(AppHost::api)->origin();                 // 'https://api.example.com'
```

- Both use the host's **configured** scheme and port (a default port dropped), never `URL::forceScheme()` or the
  current request's.
- `url()` takes a path from the host's root, always (a request's `getRequestUri()` already holds its base path), and
  keeps the rest of it (a query, a fragment) as given.
- `route()` is the route's path (`route(..., absolute: false)`). It works from any request, a job or a command, and
  changes no global URL origin. While an HTTP request is served it goes under that request's base path, so an app
  served from a subdirectory keeps it there; a job or command has no base path (Laravel takes it from `APP_URL`, which
  carries none here), so such an app builds those URLs another way.
- `route()` throws a `LogicException` when the route is bound to another host's domain.
- `get()` throws when the host is unset; `find()` returns null instead.

### Own hosts

```php
SiteHosts::owns('https://WWW.Example.com./abc'); // true
SiteHosts::ownsHost('ｅｘａｍｐｌｅ．ｃｏｍ');     // true: full-width, mapped by UTS46
SiteHosts::owns('example.com/abc');               // false: not an absolute URL
SiteHosts::owns('magnet:?xt=urn:btih:abc');       // false: no host
```

- `own()` lists every set host (`Host`'s and each registered role's) and each `extra` one, lowercase, without a leading
  `www.`, once.
- `ownsHost()` folds the host it is given: an IDN or full-width form (UTS46, nontransitional), case, a port, a trailing
  dot and one leading `www.`.
- `owns()` takes an absolute URL, one with a scheme and a host, and finds its host as a browser does, with PHP's
  WHATWG URL parser (`Uri\WhatWg\Url`): padding, tabs and newlines dropped, a backslash read as a slash, the host
  percent-decoded and an IPv4 address in any form a browser opens (`https://example.com\@other.com/` is on
  `example.com`, `https:example.com/` too, `http://2130706433/` on `127.0.0.1`). Parse anything looser (a URL typed
  without its scheme, a bare alias) yourself and pass the host to `ownsHost()`: the package never guesses whether `abc`
  is a host.

### TrustHosts

In `bootstrap/app.php`:

```php
use SiteHosts\SiteHosts;

->withMiddleware(function (Middleware $middleware): void {
    $middleware->trustHosts(at: SiteHosts::trustedHosts(...), subdomains: false);
})
```

Each `own()` host, the asset host (`app.asset_url`, `ASSET_URL`) and Horizon's (`horizon.domain`, `HORIZON_DOMAIN`,
where set) is trusted with or without `www.` and a trailing dot, so a request there reaches the app's own redirect; a
request with any other Host header gets a 400. `ASSET_URL` is read as Laravel reads it, a URL or a path; the Horizon
domain as a URL or a bare host; only their host is used, and they are trusted, never own. The closure is read per
request, after config loads. `TrustHosts` does nothing in local and testing runs: before turning it on, list every
other host production answers on in `extra` (a former domain).

### Route::domain

`Route::domain()` takes the host alone; `SiteHosts::host()` gives it, scheme and port dropped, and throws as `get()`
does when the host is unset or not canonical:

```php
Route::domain(SiteHosts::host(AppHost::api))->group(base_path('routes/api.php'));
Route::domain(SiteHosts::host(Host::main))->group(/* … */);
```

A host left unset is a route group with no domain only if you write it so:
`Route::domain(SiteHosts::find(AppHost::download)?->host())`.

## API in brief

| | |
|---|---|
| `SiteHosts::find(Role $role): ?Address` | The host's address; null when unset |
| `SiteHosts::get(Role $role): Address` | The same; throws when unset |
| `SiteHosts::host(Role $role): string` | The host alone, for `Route::domain()`; throws when unset |
| `SiteHosts::is(Request $request, Role $role): bool` | The request came in on this host |
| `SiteHosts::url(Role $role, string $path = ''): string` | A path on this host |
| `SiteHosts::route(Role $role, BackedEnum\|string $name, array $parameters = []): string` | A named route on this host |
| `SiteHosts::own(): list<string>` | Every own host, canonical |
| `SiteHosts::owns(string $url): bool` | An absolute URL is on an own host |
| `SiteHosts::ownsHost(string $host): bool` | A host, folded, is an own host |
| `SiteHosts::trustedHosts(): list<string>` | Patterns for `trustHosts(at:)` |
| `Address::host()`, `origin()`, `isSecure()`, `url(string $path = '')` | `example.com`, `https://example.com:8443`, `true`, `https://example.com:8443/abc` |
| `Host::main`, `Host::short` | The package's hosts |
| `Role` | The interface your host enum implements: `configKey(): string` |

Every method reads config when called, so a test's `config([...])` applies at once. Any of them throws a
`LogicException` naming the key when a host value it reads (`app.url`, a role's key, `site-hosts.short`,
`site-hosts.extra`, `site-hosts.roles`) is not canonical. `app.asset_url` and `horizon.domain` are read as Laravel
takes them, and only their host is used.

## Testing

Set each host in `phpunit.xml` in the canonical form, as in production:

```xml
<server name="APP_URL" value="https://example.test"/>
<server name="APP_SHORT_URL" value="https://short.test"/>
```

To test `TrustHosts`, which skips testing runs, switch the environment and reset Symfony's static list afterwards:

```php
$this->app['env'] = 'production';
$this->get('https://stranger.test/')->assertBadRequest();

// tearDown()
\Illuminate\Http\Request::setTrustedHosts([]);
```

The package's own suite: `composer check` (Pint, PHPStan, PHPUnit; no database).

## Upgrading

### From 1.2

1.3 requires Laravel 13.10 or newer; nothing else changes.

### From 1.1

1.2 requires PHP 8.5, for its native URL parser.

- `owns()` reads the host as a browser does in more cases: `https:///example.com/` and `https:example.com/` are on
  `example.com`, an IPv4 address in a form a browser rewrites (`http://2130706433/`) on its dotted host, and a host
  with a percent-encoded character no host may hold (`%3A`) on none.
- A host value or `extra` entry that is an IP address in a form a browser rewrites (`127.1`, `[0:0:0:0:0:0:0:1]`) now
  throws: write it as the browser does (`127.0.0.1`, `[::1]`).
- `ASSET_URL` gives a trusted host only as a URL (`https://cdn.example.com`, `//cdn.example.com`): a path alone, or a
  bare host, which Laravel reads as a path, adds none.

Require `"ismailnakkar/laravel-site-hosts": "^1.2"`.

### From 1.0

Nothing to change. You may replace `SiteHosts::get($role)->host()` with `SiteHosts::host($role)`, which returns the
same string and throws the same `LogicException`.

Require `"ismailnakkar/laravel-site-hosts": "^1.1"`.

## License

MIT, see [LICENSE](LICENSE).
