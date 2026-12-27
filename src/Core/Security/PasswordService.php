<?php

namespace AtomFramework\Core\Security;

/**
 * PasswordService - single source of truth for password hashing + verification
 * (security audit 2026-06-15, migration plan).
 *
 * Target scheme: Argon2id over the plaintext, with NO inner sha1 layer and NO
 * application-managed salt (Argon2 carries its own per-hash random salt). New
 * and rehashed hashes store an EMPTY `user.salt`.
 *
 * Legacy scheme (pre-migration): password_hash(sha1(salt . plaintext)) with a
 * non-empty `user.salt`. Both are supported transparently so existing users keep
 * logging in; verify() picks the scheme from whether `salt` is empty.
 *
 * The `user.salt` column doubles as the scheme discriminator (the core `user`
 * table cannot take a new flag column):
 *   - salt empty/NULL  -> new scheme  -> password_verify(plaintext, hash)
 *   - salt non-empty   -> legacy      -> password_verify(sha1(salt.plaintext), hash)
 *
 * Callers verify with verify(), and on a SUCCESSFUL login should rehash when
 * needsUpgrade() is true (writes hash() back to the user row) - a transparent
 * verify-on-login upgrade that needs no mass reset and no schema change.
 */
class PasswordService
{
    /** Preferred algorithm: Argon2id > Argon2i > bcrypt default. */
    public static function algo(): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return PASSWORD_ARGON2ID;
        }
        if (defined('PASSWORD_ARGON2I')) {
            return PASSWORD_ARGON2I;
        }

        return PASSWORD_DEFAULT;
    }

    /**
     * Hash a plaintext password with the target scheme.
     *
     * @return array{password_hash: string, salt: string} ready to store on the user row
     */
    public static function hash(string $plaintext): array
    {
        return [
            'password_hash' => password_hash($plaintext, self::algo()),
            'salt' => '', // new scheme carries no application salt (discriminator)
        ];
    }

    /**
     * Hash a plaintext password in the format this site's base AtoM can verify.
     * Every writer of user.password_hash / user.salt should call this, not hash().
     *
     * Where base QubitUser::checkCredentials verifies through this class (PSIS),
     * this is hash(). Stock base only checks password_verify(sha1(salt.plaintext)),
     * so there an empty-salt Argon2id hash signs in by form but fails base HTTP
     * basic auth (SWORD, REST API) with 401 (27 Dec 2026). Stock sites get the
     * legacy shape instead: a random salt and algo() over sha1(salt.plaintext),
     * at least as strong as base's own setPassword() (Argon2i by default). A
     * non-empty salt is verify()'s legacy branch, so form sign-in reads it too.
     *
     * @return array{password_hash: string, salt: string} ready to store on the user row
     */
    public static function hashForSite(string $plaintext): array
    {
        if (self::baseVerifiesNewScheme()) {
            return self::hash($plaintext);
        }
        $salt = bin2hex(random_bytes(16));

        return ['password_hash' => password_hash(sha1($salt . $plaintext), self::algo()), 'salt' => $salt];
    }

    /**
     * Whether a sign-in should rewrite the stored hash: needsUpgrade(), and only
     * where base can verify the result. On stock base a legacy hash is left
     * alone, so base basic auth keeps working.
     */
    public static function shouldRehashOnLogin(string $hash, ?string $salt): bool
    {
        return self::baseVerifiesNewScheme() && self::needsUpgrade($hash, $salt);
    }

    /**
     * Whether base QubitUser::checkCredentials verifies through this class, as
     * the PSIS base patch does; stock AtoM does not. Same test as ahgCorePlugin's
     * loginAction. ponytail: reads the method's source; if base ever moves the
     * check elsewhere this says no and hashes stay in the legacy shape, which
     * both form sign-in and base still verify.
     */
    public static function baseVerifiesNewScheme(): bool
    {
        static $result = null;
        if (null !== $result) {
            return $result;
        }

        try {
            if (class_exists('QubitUser')) {
                $file = (string) (new \ReflectionMethod('QubitUser', 'checkCredentials'))->getFileName();
            } else {
                $file = \AtomFramework\Helpers\PathResolver::getRootDir() . '/lib/model/QubitUser.php';
            }
            $source = is_file($file) ? (string) file_get_contents($file) : '';
            // The checkCredentials body: up to the next method declaration.
            $result = (bool) preg_match('/function\s+checkCredentials\b(?:(?!\n\s*(?:public|protected|private)\s).)*PasswordService::verify/s', $source);
        } catch (\Throwable $e) {
            $result = false;
        }

        return $result;
    }

    /**
     * Verify a plaintext password against a stored hash, supporting BOTH schemes.
     * The scheme is chosen by whether the stored salt is empty (new) or not (legacy).
     */
    public static function verify(string $plaintext, string $hash, ?string $salt): bool
    {
        if ('' === $hash) {
            return false;
        }
        if (self::isLegacy($salt)) {
            return password_verify(sha1($salt . $plaintext), $hash);
        }

        return password_verify($plaintext, $hash);
    }

    /**
     * Whether a stored credential should be upgraded on next successful login:
     * legacy (non-empty salt) always, or a new-scheme hash whose cost/algo is
     * now out of date.
     */
    public static function needsUpgrade(string $hash, ?string $salt): bool
    {
        if (self::isLegacy($salt)) {
            return true;
        }

        return '' !== $hash && password_needs_rehash($hash, self::algo());
    }

    /** A non-empty salt marks the legacy sha1(salt.plaintext) scheme. */
    private static function isLegacy(?string $salt): bool
    {
        return null !== $salt && '' !== $salt;
    }
}
