<?php

namespace Webweaver\Core\Libraries\Auth;

/**
 * Refuses passwords from a list of 142 528 common ones of 10 characters or more (`src/Data/README.md`). Binary search
 * over the sorted file; only read at registration and password changes.
 */
final class CommonPasswords
{
    public const FILE = __DIR__ . '/../../Data/common-passwords.txt';

    public static function contains(string $password): bool
    {
        $needle = strtolower($password);
        $lines  = @file(self::FILE, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return false;
        }
        $lo = 0;
        $hi = count($lines) - 1;
        while ($lo <= $hi) {
            $mid = intdiv($lo + $hi, 2);
            $cmp = strcmp($lines[$mid], $needle);
            if ($cmp === 0) {
                return true;
            }
            if ($cmp < 0) {
                $lo = $mid + 1;
            } else {
                $hi = $mid - 1;
            }
        }

        return false;
    }

    /** Null when [password] is acceptable, else the error code. */
    public static function problem(string $password): ?string
    {
        if (mb_strlen($password) < config('WebweaverCore')->passwordMinLength) {
            return 'password_too_short';
        }

        return self::contains($password) ? 'common_password' : null;
    }
}
