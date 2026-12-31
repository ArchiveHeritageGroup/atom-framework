<?php

namespace AtomFramework\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Outbound HTTP policy (#294): the one place that decides which outside
 * addresses the application may call, and the record of every call.
 *
 * HttpClientService asks this class before each request and each redirect hop.
 *
 *  - Internal addresses (loopback, RFC 1918, link-local, CGNAT, multicast,
 *    reserved, IPv6 ULA and link-local, cloud metadata) are always refused,
 *    unless the host is named in the setting outbound_internal_hosts or is the
 *    caller's own trustedHost (the AI gateway, pinned to 127.0.0.1 on the box).
 *    Cloud metadata addresses are refused even then.
 *  - Hosts must be on the allow list: DEFAULT_HOSTS plus the setting
 *    outbound_allowed_hosts. A caller whose target an administrator set in that
 *    feature's own configuration (webhooks, OAI-PMH peers) passes
 *    configuredTarget => true; the allow list is then skipped for that host,
 *    the internal-address refusal is not.
 *  - Setting outbound_policy_mode: "monitor" (default) logs hosts that are not
 *    on the list and lets the call through; "enforce" refuses them. Internal
 *    addresses are refused in both modes.
 *  - Every call is written to outbound_http_log: time, caller, method, host,
 *    path (no query string, which can carry keys), decision, status.
 */
class OutboundPolicy
{
    public const TABLE = 'outbound_http_log';

    /** Hosts the shipped plugins and framework call. "*.x" matches subdomains of x (not x itself). */
    public const DEFAULT_HOSTS = [
        // AHG AI gateway
        'ai.theahg.co.za',
        // Authority lookups
        'www.wikidata.org', 'query.wikidata.org', 'viaf.org', 'id.loc.gov', 'isni.org', 'vocab.getty.edu',
        'secure.geonames.org', 'api.geonames.org',
        // DOI services
        'api.datacite.org', 'api.test.datacite.org', 'doi.org', 'api.crossref.org',
        // Library lookups and covers
        'openlibrary.org', 'covers.openlibrary.org', 'www.googleapis.com',
        // Microsoft Graph (email, SharePoint)
        'graph.microsoft.com', 'login.microsoftonline.com', '*.sharepoint.com',
    ];

    /** Never reachable, whatever the settings say. */
    private const METADATA_HOSTS = ['metadata.google.internal', 'metadata.internal', 'metadata'];
    private const METADATA_IPS = ['169.254.169.254', 'fd00:ec2::254', '100.100.100.200'];

    /** CIDR ranges treated as internal. */
    private const INTERNAL_RANGES = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '64:ff9b::/96', '100::/64', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    /** @var array<string,mixed>|null settings override for tests */
    private static ?array $settings = null;

    /** Tests only: supply settings instead of reading ahg_settings. */
    public static function useSettings(?array $settings): void
    {
        self::$settings = $settings;
    }

    /** True for an internal, reserved or metadata address. Unparseable input counts as internal. */
    public static function isInternalIp(string $ip): bool
    {
        $ip = trim($ip, '[] ');
        $bin = @inet_pton($ip);
        if (false === $bin) {
            return true;
        }
        // IPv4-mapped / compatible IPv6 (::ffff:a.b.c.d, ::a.b.c.d): judge the IPv4 inside.
        if (16 === strlen($bin) && str_starts_with($bin, str_repeat("\0", 10)) && in_array(substr($bin, 10, 2), ["\xff\xff", "\0\0"], true)
            && substr($bin, 12) !== "\0\0\0\0" && substr($bin, 12) !== "\0\0\0\1") {
            return self::isInternalIp(inet_ntop(substr($bin, 12)));
        }
        foreach (self::INTERNAL_RANGES as $cidr) {
            if (self::inCidr($bin, $cidr)) {
                return true;
            }
        }

        return false;
    }

    public static function isMetadataAddress(string $hostOrIp): bool
    {
        $h = strtolower(trim($hostOrIp, '[] .'));
        if (in_array($h, self::METADATA_HOSTS, true)) {
            return true;
        }
        $bin = @inet_pton($h);
        foreach (self::METADATA_IPS as $ip) {
            if (false !== $bin && $bin === inet_pton($ip)) {
                return true;
            }
        }

        return false;
    }

    /** Does $host match one of the patterns (exact, or "*.example.org" for its subdomains)? */
    public static function hostMatches(string $host, array $patterns): bool
    {
        $host = strtolower(rtrim(trim($host, '[] '), '.'));
        foreach ($patterns as $p) {
            $p = strtolower(trim((string) $p));
            if ('' === $p) {
                continue;
            }
            if (str_starts_with($p, '*.')) {
                if (str_ends_with($host, substr($p, 1))) {
                    return true;
                }
            } elseif ($host === $p) {
                return true;
            }
        }

        return false;
    }

    /** Default list plus the hosts in setting outbound_allowed_hosts (one per line, or comma separated). */
    public static function allowedHosts(): array
    {
        return array_values(array_unique(array_merge(self::DEFAULT_HOSTS, self::listSetting('outbound_allowed_hosts'))));
    }

    public static function mode(): string
    {
        return 'enforce' === strtolower(trim((string) self::setting('outbound_policy_mode', 'monitor'))) ? 'enforce' : 'monitor';
    }

    /** Addresses for a host: an IP literal as is, else A records, else AAAA records. */
    public static function resolve(string $host): array
    {
        $h = trim($host, '[]');
        if (false !== filter_var($h, FILTER_VALIDATE_IP)) {
            return [$h];
        }
        $ips = @gethostbynamel($h);
        if ($ips) {
            return $ips;
        }
        $aaaa = @dns_get_record($h, DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn ($r) => $r['ipv6'] ?? null, $aaaa)));
    }

    /**
     * Decide one request hop. Pure: no DNS, no database.
     *
     * @param string[] $ips      resolved addresses of $host
     * @param array    $options  HttpClientService options (trustedHost, configuredTarget)
     * @param string[] $allowed  allow list
     * @param string[] $internal hosts permitted to resolve to internal addresses
     *
     * @return array{decision:string, reason:?string} decision is allowed, unlisted (monitor mode, let through) or refused
     */
    public static function decide(string $host, array $ips, array $options, array $allowed, array $internal, string $mode = 'monitor'): array
    {
        $refuse = fn (string $why) => ['decision' => 'refused', 'reason' => $why];
        if ('' === $host || self::isMetadataAddress($host)) {
            return $refuse('metadata or empty host');
        }
        if (!$ips) {
            return $refuse('DNS resolution failed');
        }
        foreach ($ips as $ip) {
            if (self::isMetadataAddress($ip)) {
                return $refuse('resolves to a metadata address');
            }
        }

        $trusted = isset($options['trustedHost']) && self::hostMatches($host, [(string) $options['trustedHost']]);
        $internalOk = $trusted || self::hostMatches($host, $internal);
        if (!$internalOk) {
            foreach ($ips as $ip) {
                if (self::isInternalIp($ip)) {
                    return $refuse('resolves to an internal address: '.$ip);
                }
            }
        }

        if ($internalOk || !empty($options['configuredTarget']) || self::hostMatches($host, $allowed)) {
            return ['decision' => 'allowed', 'reason' => null];
        }
        if ('enforce' === $mode) {
            return $refuse('host is not on the outbound allow list');
        }

        return ['decision' => 'unlisted', 'reason' => 'host is not on the outbound allow list (monitor mode)'];
    }

    /** decide() with the live settings. */
    public static function check(string $host, array $ips, array $options = []): array
    {
        return self::decide($host, $ips, $options, self::allowedHosts(), self::listSetting('outbound_internal_hosts'), self::mode());
    }

    /** Record one hop. Never throws; a missing table or database just means no record. */
    public static function log(string $method, string $url, array $decision, array $options, ?string $ip, ?int $status, ?string $error, ?int $ms): void
    {
        if (null !== self::$settings) {
            return; // tests
        }
        try {
            $p = parse_url($url) ?: [];
            DB::table(self::TABLE)->insert([
                'created_at' => date('Y-m-d H:i:s'),
                'caller' => mb_substr((string) ($options['caller'] ?? self::caller()), 0, 255),
                'method' => strtoupper(substr($method, 0, 10)),
                'scheme' => substr((string) ($p['scheme'] ?? ''), 0, 10),
                'host' => mb_substr(strtolower((string) ($p['host'] ?? '')), 0, 255),
                'port' => isset($p['port']) ? (int) $p['port'] : null,
                'path' => mb_substr((string) ($p['path'] ?? '/'), 0, 500),
                'resolved_ip' => $ip ? substr($ip, 0, 45) : null,
                'decision' => $decision['decision'],
                'reason' => $decision['reason'] ? mb_substr($decision['reason'], 0, 255) : null,
                'status_code' => $status ?: null,
                'error' => $error ? mb_substr($error, 0, 255) : null,
                'duration_ms' => $ms,
            ]);
            // ponytail: opportunistic pruning (1 call in 500); a cron job is the upgrade if the table grows fast.
            if (1 === random_int(1, 500)) {
                $days = max(1, (int) self::setting('outbound_log_retention_days', 90));
                DB::table(self::TABLE)->where('created_at', '<', date('Y-m-d H:i:s', time() - $days * 86400))->delete();
            }
        } catch (\Throwable $e) {
            // No database (CLI tests) or table not installed yet.
        }
    }

    /** First frame outside the HTTP layer, as Class::method. */
    private static function caller(): string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12) as $f) {
            $c = $f['class'] ?? '';
            if ($c && !in_array($c, [self::class, HttpClientService::class], true)) {
                return $c.'::'.($f['function'] ?? '');
            }
        }

        return 'unknown';
    }

    private static function setting(string $key, $default = null)
    {
        if (null !== self::$settings) {
            return self::$settings[$key] ?? $default;
        }
        try {
            if (class_exists(\AtomExtensions\Services\AhgSettingsService::class)) {
                return \AtomExtensions\Services\AhgSettingsService::get($key, $default);
            }
        } catch (\Throwable $e) {
        }

        return $default;
    }

    private static function listSetting(string $key): array
    {
        $v = self::setting($key, '');

        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', is_array($v) ? implode("\n", $v) : (string) $v))));
    }

    private static function inCidr(string $bin, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $netBin = inet_pton($net);
        if (strlen($netBin) !== strlen($bin)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($bin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
            return false;
        }
        $rem = $bits % 8;
        if (0 === $rem) {
            return true;
        }
        $mask = chr((0xFF << (8 - $rem)) & 0xFF);

        return (ord($bin[$bytes]) & ord($mask)) === (ord($netBin[$bytes]) & ord($mask));
    }
}
