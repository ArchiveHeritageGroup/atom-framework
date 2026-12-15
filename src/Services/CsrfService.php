<?php

namespace AtomFramework\Services;

/**
 * CSRF Protection Service.
 *
 * Provides per-session CSRF token generation and validation.
 * Tokens rotate after 1 hour. Validation uses constant-time comparison.
 *
 * Enforcement modes (configurable via ahg_settings key 'csrf_enforcement'):
 *   - 'enforce' : Block requests with invalid/missing tokens (403) [default]
 *   - 'log'     : Log violations but allow request (for debugging)
 *   - 'off'     : Disable CSRF checking entirely
 */
class CsrfService
{
    /** Session key for the CSRF token */
    private const SESSION_KEY = '_csrf_token';

    /** Session key for token creation timestamp */
    private const TIMESTAMP_KEY = '_csrf_token_ts';

    /** Token lifetime in seconds (1 hour) */
    private const TOKEN_LIFETIME = 3600;

    /** POST parameter name - deliberately NOT '_csrf_token' so it does not collide
     *  with base AtoM's own sfForm CSRF token (also named '_csrf_token', validated
     *  separately by Symfony with csrf_secret). The M12 shim injects THIS field;
     *  base forms keep their own token untouched. */
    public const FIELD_NAME = '_ahg_csrf_token';

    /** HTTP header name (for AJAX requests) */
    public const HEADER_NAME = 'X-CSRF-TOKEN';

    /**
     * Generate or retrieve the current CSRF token.
     *
     * Creates a new token if none exists or if the current one has expired.
     * Tokens are stored in the PHP session.
     *
     * @return string 64-character hex token
     */
    public static function generateToken(): string
    {
        self::ensureSession();

        $token = $_SESSION[self::SESSION_KEY] ?? null;
        $timestamp = $_SESSION[self::TIMESTAMP_KEY] ?? 0;

        // Rotate if missing or expired
        if ($token === null || (time() - $timestamp) > self::TOKEN_LIFETIME) {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::SESSION_KEY] = $token;
            $_SESSION[self::TIMESTAMP_KEY] = time();
        }

        return $token;
    }

    /**
     * Validate a CSRF token against the session token.
     *
     * Uses hash_equals() for constant-time comparison to prevent timing attacks.
     *
     * @param string $token The token to validate
     * @return bool True if the token is valid
     */
    public static function validateToken(string $token): bool
    {
        self::ensureSession();

        $sessionToken = $_SESSION[self::SESSION_KEY] ?? null;

        if ($sessionToken === null || $token === '') {
            return false;
        }

        return hash_equals($sessionToken, $token);
    }

    /**
     * Extract CSRF token from the current request.
     *
     * Checks in order:
     *   1. POST body parameter (_csrf_token)
     *   2. HTTP header (X-CSRF-TOKEN)
     *
     * @return string|null The token, or null if not found
     */
    public static function getTokenFromRequest(): ?string
    {
        // Check the HTTP header first (AJAX/fetch, set by the M12 shim) so our token
        // is preferred and never confused with base AtoM's separate '_csrf_token'.
        $headerKey = 'HTTP_' . str_replace('-', '_', strtoupper(self::HEADER_NAME));
        if (isset($_SERVER[$headerKey]) && is_string($_SERVER[$headerKey])) {
            return $_SERVER[$headerKey];
        }

        // Then our own POST body field (FIELD_NAME = '_ahg_csrf_token', not base's).
        if (isset($_POST[self::FIELD_NAME]) && is_string($_POST[self::FIELD_NAME])) {
            return $_POST[self::FIELD_NAME];
        }

        return null;
    }

    /**
     * Check if the current request is exempt from CSRF validation.
     *
     * Exemptions:
     *   - Requests with Bearer token (API authentication)
     *   - Requests with X-API-Key header
     *   - XMLHttpRequest with custom header (handled by csrf.js)
     *   - Non-mutating methods (GET, HEAD, OPTIONS)
     *
     * @return bool True if the request is exempt
     */
    public static function isExempt(): bool
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        // Safe methods don't need CSRF protection
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return true;
        }

        // Bearer token auth (API clients)
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (stripos($authHeader, 'Bearer ') === 0) {
            return true;
        }

        // API key auth
        if (!empty($_SERVER['HTTP_X_API_KEY'])) {
            return true;
        }

        // SAML sign-in reply (#200): the identity provider posts it from its own
        // site, so it cannot carry our token. php-saml instead requires it to be
        // signed by the configured provider and to answer the request id held in
        // this user's session, which is what the token would have proved.
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
        if ('POST' === $method && !empty($_POST['SAMLResponse'])
            && in_array($path, ['/sso/saml/acs', '/index.php/sso/saml/acs'], true)) {
            return true;
        }

        // Base AtoM forms carry their own CSRF token ('_csrf_token'), validated by
        // AtoM's own sfForm CSRF filter. They are already protected and must NOT
        // also carry the M12 token - the extra field breaks strict sfForm
        // validation (see the ahgThemeB5 CSRF JS, which likewise skips any form
        // that already has _csrf_token). Exempt them here rather than log a
        // spurious "token missing" for every base-form POST (e.g.
        // object/addDigitalObject).
        //
        // But only from our own pages: the field's mere presence was trusted, so a
        // cross-site POST carrying _csrf_token=x passed every AhgController action
        // that never binds an sfForm (security review, 3 Dec 2026). A browser
        // always names the posting page in Origin (or at least Referer).
        if (!empty($_POST['_csrf_token']) && self::isSameOrigin()) {
            return true;
        }

        return false;
    }

    /**
     * Whether the request names this site as the page it was sent from: Origin,
     * or Referer when a browser leaves Origin out. No header at all is not
     * same-origin.
     */
    public static function isSameOrigin(): bool
    {
        $source = self::sourceHost();

        return null !== $source && $source === self::ownHost();
    }

    /**
     * Whether a browser says the request was sent from another site. A request
     * with neither header (API clients, scripts) is not called cross-site here:
     * the token check decides for those.
     */
    public static function isCrossSite(): bool
    {
        $source = self::sourceHost();

        return null !== $source && $source !== self::ownHost();
    }

    private static function sourceHost(): ?string
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $url = '' !== $origin ? $origin : ($_SERVER['HTTP_REFERER'] ?? '');
        if ('' === $url) {
            return null;
        }
        if ('null' === $url) {
            return '';
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || '' === $host) {
            return '';
        }
        $port = parse_url($url, PHP_URL_PORT);

        return strtolower($host).($port ? ':'.$port : '');
    }

    private static function ownHost(): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));

        // Default ports are left out of Origin, so drop them here too.
        return preg_replace('/:(80|443)$/', '', $host);
    }

    /**
     * Render a hidden input field containing the CSRF token.
     *
     * @return string HTML hidden input element
     */
    public static function renderHiddenField(): string
    {
        $token = self::generateToken();

        return '<input type="hidden" name="' . self::FIELD_NAME . '" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '" />';
    }

    /**
     * Render a meta tag containing the CSRF token (for JS access).
     *
     * @return string HTML meta element
     */
    public static function getMetaTag(): string
    {
        $token = self::generateToken();

        return '<meta name="csrf-token" content="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '" />';
    }

    /**
     * Get the current enforcement mode.
     *
     * @return string 'log', 'enforce', or 'off'
     */
    public static function getEnforcementMode(): string
    {
        // Try AhgSettingsService if available. NB: it lives in the
        // AtomExtensions\Services namespace, not this one - reference it fully
        // qualified so class_exists() actually resolves (otherwise this always
        // fell through to the 'enforce' default and the setting was ignored).
        if (class_exists(\AtomExtensions\Services\AhgSettingsService::class)) {
            try {
                $mode = \AtomExtensions\Services\AhgSettingsService::get('csrf_enforcement', 'enforce');
                if (in_array($mode, ['log', 'enforce', 'off'], true)) {
                    return $mode;
                }
            } catch (\Throwable $e) {
                // Fall through to default
            }
        }

        return 'enforce';
    }

    /**
     * Enforce CSRF protection on the current request.
     *
     * Call this in controller boot() or middleware. Behavior depends on
     * enforcement mode: log only, enforce (403), or off.
     *
     * @return bool True if the request is allowed to proceed
     */
    public static function enforce(): bool
    {
        $mode = self::getEnforcementMode();

        if ($mode === 'off') {
            return true;
        }

        if (self::isExempt()) {
            return true;
        }

        $token = self::getTokenFromRequest();

        if ($token === null || !self::validateToken($token)) {
            $requestUri = $_SERVER['REQUEST_URI'] ?? 'unknown';
            $requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'unknown';
            $reason = $token === null ? 'missing' : 'invalid';

            error_log(sprintf(
                'CSRF violation: %s %s (token %s, mode: %s)',
                $requestMethod,
                $requestUri,
                $reason,
                $mode
            ));

            // Also record to ahg_error_log so violations are harvestable from the
            // admin error-log UI during the log-mode observation window (the PSIS
            // php-fpm pool discards raw error_log() output). Must never throw.
            //
            // Not when enforcing and the request carries no cookies at all: that
            // is no one's form (a signed-in user always sends a session cookie),
            // it is a scanner, and the admin banner filled with them ("N open
            // system errors" every night). The error_log() line above stays.
            //
            // Nor when the request does not name this site as the page it came from:
            // every real form sends Origin or Referer with our host, so a POST
            // without one is a probe (PSIS, Dec 2026: bots fetch a page for a
            // cookie, then POST /heritage with neither header). A broken form of
            // ours still sends the header and so is still listed.
            $scanner = 'enforce' === $mode && (empty($_COOKIE) || !self::isSameOrigin());
            try {
                $scanner || \AtomFramework\Services\ErrorLogWriter::record([
                    'level' => 'warning',
                    'status_code' => 'enforce' === $mode ? 403 : null,
                    'message' => sprintf('CSRF token %s (mode: %s)', $reason, $mode),
                    'file' => 'CsrfService::enforce',
                    'exception_class' => 'CsrfViolation',
                    'url' => mb_substr((string) $requestUri, 0, 2000),
                    'http_method' => mb_substr((string) $requestMethod, 0, 10),
                    'client_ip' => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
                    'user_agent' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
                    'hostname' => mb_substr((string) ($_SERVER['HTTP_HOST'] ?? gethostname()), 0, 255),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            } catch (\Throwable $e) {
                // logging must never break request handling
            }

            if ($mode === 'enforce') {
                return false;
            }
        }

        return true;
    }

    /**
     * Ensure the PHP session is active.
     */
    private static function ensureSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            // Don't start a new session if headers already sent
            if (!headers_sent()) {
                session_start();
            }
        }
    }
}
