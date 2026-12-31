<?php

namespace AtomFramework\Services;

// Loaded explicitly: some callers include this file directly, and a classmap built before #294 does not list it.
require_once __DIR__ . '/OutboundPolicy.php';

/**
 * HTTP Client Service - safe outbound HTTP with SSRF protection.
 *
 * All outbound HTTP requests from the framework SHOULD use this service
 * to benefit from private IP blocking, DNS rebinding protection,
 * SSL verification, response size limits, and timeout enforcement.
 */
class HttpClientService
{
    /** Default timeout in seconds */
    private const DEFAULT_TIMEOUT = 15;

    /** Default connect timeout in seconds */
    private const DEFAULT_CONNECT_TIMEOUT = 10;

    /** Maximum response body size (10 MB) */
    private const MAX_RESPONSE_SIZE = 10 * 1024 * 1024;

    /** Maximum number of redirects */
    private const MAX_REDIRECTS = 5;

    /** Allowed URL schemes */
    private const ALLOWED_SCHEMES = ['http', 'https'];

    /** User agent string */
    private const USER_AGENT = 'AtoM-Heratio/2.8 (Archive Management System)';

    /**
     * Perform a GET request.
     *
     * @param string $url     The URL to fetch
     * @param array  $headers Additional headers
     * @param array  $options Override options (timeout, maxSize, verifySsl)
     * @return array{status: int, body: string, headers: array, error: ?string}
     */
    public static function get(string $url, array $headers = [], array $options = []): array
    {
        return self::request('GET', $url, null, $headers, $options);
    }

    /**
     * Perform a POST request.
     *
     * @param string      $url     The URL to post to
     * @param string|null $body    Request body
     * @param array       $headers Additional headers
     * @param array       $options Override options
     * @return array{status: int, body: string, headers: array, error: ?string}
     */
    public static function post(string $url, ?string $body = null, array $headers = [], array $options = []): array
    {
        return self::request('POST', $url, $body, $headers, $options);
    }

    /**
     * Perform an HTTP request with SSRF protection.
     *
     * @param string      $method  HTTP method
     * @param string      $url     Target URL
     * @param string|null $body    Request body (for POST/PUT/PATCH)
     * @param array       $headers Additional headers
     * @param array       $options Override options
     * @return array{status: int, body: string, headers: array, error: ?string}
     */
    public static function request(
        string $method,
        string $url,
        ?string $body = null,
        array $headers = [],
        array $options = []
    ): array {
        $result = ['status' => 0, 'body' => '', 'headers' => [], 'error' => null];

        // Validate URL scheme
        $parsed = parse_url($url);
        if ($parsed === false || empty($parsed['host'])) {
            $result['error'] = 'Invalid URL';
            return $result;
        }

        $scheme = strtolower($parsed['scheme'] ?? '');
        if (!in_array($scheme, self::ALLOWED_SCHEMES, true)) {
            $result['error'] = 'URL scheme not allowed: ' . $scheme;
            return $result;
        }

        // Outbound policy (#294): metadata hosts, DNS, internal addresses, allow
        // list. Re-run on every redirect hop because redirects come back through
        // request(). The AI gateway passes trustedHost: /etc/hosts pins
        // ai.theahg.co.za to 127.0.0.1 so its traffic stays on the box, and only
        // that named host is exempt from the internal-address refusal.
        $host = $parsed['host'];
        $resolvedIps = OutboundPolicy::resolve($host);
        $decision = OutboundPolicy::check($host, $resolvedIps, $options);
        if ('refused' === $decision['decision']) {
            OutboundPolicy::log($method, $url, $decision, $options, $resolvedIps[0] ?? null, null, null, null);
            $result['error'] = 'Outbound call refused: ' . $decision['reason'];
            $result['refused'] = true;
            return $result;
        }
        $started = microtime(true);

        // Build curl request
        $timeout = (int) ($options['timeout'] ?? self::DEFAULT_TIMEOUT);
        $maxSize = (int) ($options['maxSize'] ?? self::MAX_RESPONSE_SIZE);
        $verifySsl = $options['verifySsl'] ?? true;
        $followRedirects = $options['followRedirects'] ?? true;

        $ch = curl_init();

        $curlHeaders = [];
        foreach ($headers as $key => $value) {
            if (is_int($key)) {
                $curlHeaders[] = $value; // Already formatted "Key: Value"
            } else {
                $curlHeaders[] = $key . ': ' . $value;
            }
        }

        // Track response size via progress callback
        $receivedSize = 0;

        $responseHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => (int) ($options['connectTimeout'] ?? self::DEFAULT_CONNECT_TIMEOUT),
            CURLOPT_SSL_VERIFYPEER => (bool) $verifySsl,
            CURLOPT_SSL_VERIFYHOST => $verifySsl ? 2 : 0,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_MAXREDIRS => self::MAX_REDIRECTS,
            CURLOPT_FOLLOWLOCATION => false, // Handle redirects manually for IP re-validation
            CURLOPT_HEADERFUNCTION => function ($ch, $headerLine) use (&$responseHeaders) {
                $len = strlen($headerLine);
                $header = explode(':', $headerLine, 2);
                if (count($header) === 2) {
                    $responseHeaders[trim($header[0])] = trim($header[1]);
                }
                return $len;
            },
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => function ($ch, $dlTotal, $dlNow) use ($maxSize, &$receivedSize) {
                $receivedSize = $dlNow;
                if ($dlNow > $maxSize) {
                    return 1; // Abort transfer
                }
                return 0;
            },
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
        } elseif ($method === 'HEAD') {
            curl_setopt($ch, CURLOPT_NOBODY, true);
        } elseif ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
        }

        // Use first resolved IP to prevent DNS rebinding on actual connection
        if (!empty($resolvedIps)) {
            $port = $parsed['port'] ?? ($scheme === 'https' ? 443 : 80);
            $pin = str_contains($resolvedIps[0], ':') ? '[' . $resolvedIps[0] . ']' : $resolvedIps[0];
            curl_setopt($ch, CURLOPT_RESOLVE, [trim($host, '[]') . ':' . $port . ':' . $pin]);
        }

        $responseBody = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        $errno = curl_errno($ch);
        curl_close($ch);
        OutboundPolicy::log($method, $url, $decision, $options, $resolvedIps[0], $httpCode, $errno ? ($error ?: 'curl error ' . $errno) : null, (int) round((microtime(true) - $started) * 1000));

        if ($responseBody === false || $errno !== 0) {
            $result['error'] = $error ?: 'curl error ' . $errno;
            $result['status'] = $httpCode;
            return $result;
        }

        // Handle redirects manually with IP re-validation
        if ($followRedirects && in_array($httpCode, [301, 302, 303, 307, 308], true)) {
            $location = $responseHeaders['Location'] ?? $responseHeaders['location'] ?? null;
            if ($location) {
                $redirectCount = (int) ($options['_redirectCount'] ?? 0);
                if ($redirectCount >= self::MAX_REDIRECTS) {
                    $result['error'] = 'Too many redirects';
                    $result['status'] = $httpCode;
                    return $result;
                }

                // Resolve relative URLs
                if (!preg_match('#^https?://#i', $location)) {
                    $base = $scheme . '://' . $host;
                    if (isset($parsed['port'])) {
                        $base .= ':' . $parsed['port'];
                    }
                    $location = $base . '/' . ltrim($location, '/');
                }

                $redirectOptions = $options;
                $redirectOptions['_redirectCount'] = $redirectCount + 1;

                // Credentials go only to the host they were meant for: a redirect to
                // another host, or from https to http, drops Authorization, cookies and
                // API keys, and the caller's trusted-host exemption (audit, Dec 2026).
                $next = parse_url($location) ?: [];
                if (strcasecmp((string) ($next['host'] ?? ''), (string) $host) !== 0
                    || ('https' === strtolower((string) $scheme) && 'https' !== strtolower((string) ($next['scheme'] ?? '')))) {
                    $headers = self::withoutCredentials($headers);
                    unset($redirectOptions['trustedHost'], $redirectOptions['configuredTarget']);
                }

                // Re-validate the redirect target (SSRF protection on redirects)
                return self::request($method === 'POST' && in_array($httpCode, [301, 302, 303]) ? 'GET' : $method, $location, $body, $headers, $redirectOptions);
            }
        }

        $result['status'] = $httpCode;
        $result['body'] = $responseBody;
        $result['headers'] = $responseHeaders;

        return $result;
    }

    /** Headers without credentials (Authorization, cookies, API keys, tokens). */
    private static function withoutCredentials(array $headers): array
    {
        $out = [];
        foreach ($headers as $key => $value) {
            $name = is_int($key) ? strtok((string) $value, ':') : (string) $key;
            if (preg_match('/^\s*(authorization|proxy-authorization|cookie|x-api-key|api-key|x-auth-token|x-csrf-token)\s*$/i', (string) $name)) {
                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    }

    /** Internal, reserved or metadata address (kept for callers; the rules live in OutboundPolicy). */
    public static function isPrivateIp(string $ip): bool
    {
        return OutboundPolicy::isInternalIp($ip) || OutboundPolicy::isMetadataAddress($ip);
    }

    /** Cloud metadata hostname or address. */
    public static function isBlockedHost(string $host): bool
    {
        return OutboundPolicy::isMetadataAddress($host);
    }
}
