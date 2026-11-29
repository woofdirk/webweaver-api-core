<?php

namespace Webweaver\Core\Libraries\Auth;

/**
 * Argon2id over an HMAC with a server-side pepper (AUTH_PASSWORD_PEPPER in .env, never in the database): a leaked
 * database alone gives no hashes that can be brute-forced offline. From WoofPilot's AuthService.
 */
final class PasswordHasher
{
    /**
     * A dummy hash to check against when the account doesn't exist, so "wrong password" and "no such account" take
     * the same time.
     */
    public const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$WmlwRXFhVXd5Tm90L0VFSw$9ESO4oygiFmjwzRUebfqTLkpdWgDdbaRbj7ue4yDfTA';

    public static function hash(string $password): string
    {
        return password_hash(self::pepper($password), PASSWORD_ARGON2ID, self::options());
    }

    public static function verify(string $password, ?string $hash): bool
    {
        return password_verify(self::pepper($password), $hash ?: self::DUMMY_HASH);
    }

    /** The server's pepper; refuses to work without one. */
    public static function key(): string
    {
        $pepper = (string) env('AUTH_PASSWORD_PEPPER');
        if ($pepper === '') {
            throw new \RuntimeException('AUTH_PASSWORD_PEPPER is not set in .env');
        }

        return $pepper;
    }

    private static function pepper(string $password): string
    {
        return hash_hmac('sha256', $password, self::key());
    }

    /**
     * PHP's defaults (64 MB, 4 passes) in production; the minimum in tests only. Verifying reads the cost from the
     * hash itself, so this changes nothing for existing passwords.
     */
    private static function options(): array
    {
        return ENVIRONMENT === 'testing' ? ['memory_cost' => 1024, 'time_cost' => 1, 'threads' => 1] : [];
    }
}
