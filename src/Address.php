<?php

declare(strict_types=1);

namespace SiteHosts;

use LogicException;

/** One configured host: a scheme, a lowercase ASCII host and an optional port, nothing else. */
final readonly class Address
{
    /** scheme://host[:port] and nothing after it; the host is checked on its own. */
    private const string SHAPE = '~\A(?<scheme>[^:/?#]+)://(?<host>\[[^\]]*\]|[^/?#@:\[\]\\\\\s]*)(?::(?<port>[1-9][0-9]*))?\z~';

    private const int MAX_PORT = 65535;

    /** UTS46's CheckHyphens errors, which a browser's URL parser turns off: `r3---sn.test` is a host. */
    private const int HYPHEN_ERRORS = IDNA_ERROR_HYPHEN_3_4 | IDNA_ERROR_LEADING_HYPHEN | IDNA_ERROR_TRAILING_HYPHEN;

    private function __construct(
        private Scheme $scheme,
        private string $host,
        private ?int $port,
    ) {}

    /**
     * @internal The address at $key, null when unset (null or '').
     *
     * @throws LogicException naming $key when the value is set but not exactly scheme://host[:port]
     */
    public static function parse(string $key, mixed $value): ?self
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value) || preg_match(self::SHAPE, $value, $parts) !== 1) {
            throw self::refused($key, $value);
        }

        $scheme = Scheme::tryFrom($parts['scheme']);
        $port = ($parts['port'] ?? '') === '' ? null : (int)$parts['port'];

        if ($scheme === null || ! self::isCanonicalHost($parts['host']) || $port > self::MAX_PORT) {
            throw self::refused($key, $value);
        }

        return new self($scheme, $parts['host'], $port);
    }

    /**
     * @internal A hostname, an IPv4 address or a bracketed IPv6 one, lowercase ASCII (an IDN host in punycode), with no
     * trailing dot: the form Request::getHost() gives for it.
     */
    public static function isCanonicalHost(string $host): bool
    {
        if (str_starts_with($host, '[')) {
            return str_ends_with($host, ']')
                && $host === strtolower($host)
                && filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        }

        // FILTER_FLAG_HOSTNAME refuses an underscore and non-ASCII; UTS46 lowercases, maps and refuses bad punycode.
        return filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && ! str_ends_with($host, '.')
            && self::toAscii($host) === $host;
    }

    /**
     * @internal UTS46 ToASCII, nontransitional, as a browser runs it (CheckHyphens off): lowercase ASCII with a full-width
     * form mapped and an IDN in punycode; null when UTS46 refuses it. $host must not be empty.
     */
    public static function toAscii(string $host): ?string
    {
        idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46, $info);

        return is_array($info) && isset($info['errors'], $info['result']) && ($info['errors'] & ~self::HYPHEN_ERRORS) === 0
            ? $info['result']
            : null;
    }

    private static function refused(string $key, mixed $value): LogicException
    {
        return new LogicException(sprintf(
            '%s must be exactly scheme://host[:port]: http or https, a lowercase host (an IDN host in punycode), and no '
            . 'path, trailing slash or trailing dot; got %s.',
            $key,
            is_string($value) ? '"' . $value . '"' : get_debug_type($value),
        ));
    }

    /** The host alone, lowercase ASCII with no port: what Route::domain() takes and Request::getHost() returns. */
    public function host(): string
    {
        return $this->host;
    }

    /** scheme://host[:port] as configured, a default port dropped. */
    public function origin(): string
    {
        $port = $this->port === null || $this->port === $this->scheme->defaultPort() ? '' : ':' . $this->port;

        return $this->scheme->value . '://' . $this->host . $port;
    }

    public function isSecure(): bool
    {
        return $this->scheme === Scheme::https;
    }

    /** $path from the host's root, its leading slashes dropped and the rest (a query, a fragment) kept as given. */
    public function url(string $path = ''): string
    {
        return $this->origin() . '/' . ltrim($path, '/');
    }
}
