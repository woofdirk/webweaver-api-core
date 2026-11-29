<?php

namespace Webweaver\Core\Libraries\Auth;

use CodeIgniter\Database\BaseConnection;

/**
 * One-time codes by mail, for verifying an address and resetting a password: 8 symbols from 31 letters and digits
 * without look-alikes (≈ 8.5 × 10¹¹ combinations), shown as XXXX-XXXX, typed in any case, spaces and dashes ignored.
 * Stored only as a keyed hash; valid `codeValidMinutes`, `codeMaxAttempts` tries, at most `codeSendsPerHour` sends;
 * one live code per account and purpose. From WoofPilot.
 */
final class AuthCodes
{
    public const VERIFY = 'verify';
    public const RESET  = 'reset';
    public const DELETE = 'delete';

    /** No 0/O, 1/I/L: nothing that reads as something else. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    /** A new code for [userId] and [purpose], replacing the previous one; null when this hour's sends are used up. */
    public function issue(int $userId, string $purpose): ?string
    {
        $config   = config('WebweaverCore');
        $existing = $this->db->table('auth_codes')->where('user_id', $userId)->where('purpose', $purpose)->get()->getRowArray();
        $now      = time();
        $sends    = 1;
        $first    = date('Y-m-d H:i:s', $now);
        if ($existing !== null && strtotime($existing['first_sent_at']) > $now - 3600) {
            if ((int) $existing['sends'] >= $config->codeSendsPerHour) {
                return null;
            }
            $sends = (int) $existing['sends'] + 1;
            $first = $existing['first_sent_at'];
        }

        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        $row = [
            'user_id'       => $userId,
            'purpose'       => $purpose,
            'code_hash'     => self::hash($code),
            'expires_at'    => date('Y-m-d H:i:s', $now + $config->codeValidMinutes * 60),
            'attempts'      => 0,
            'sends'         => $sends,
            'first_sent_at' => $first,
            'created_at'    => date('Y-m-d H:i:s', $now),
        ];
        if ($existing === null) {
            $this->db->table('auth_codes')->insert($row);
        } else {
            $this->db->table('auth_codes')->where('id', $existing['id'])->update($row);
        }

        return self::format($code);
    }

    /** A right code is used up; a wrong one counts as a try, and after the last try the code stops working. */
    public function consume(int $userId, string $purpose, string $typed): bool
    {
        $row = $this->db->table('auth_codes')->where('user_id', $userId)->where('purpose', $purpose)->get()->getRowArray();
        if ($row === null || strtotime($row['expires_at']) < time()
            || (int) $row['attempts'] >= config('WebweaverCore')->codeMaxAttempts) {
            return false;
        }
        if (! hash_equals($row['code_hash'], self::hash($typed))) {
            $this->db->table('auth_codes')->where('id', $row['id'])->update(['attempts' => (int) $row['attempts'] + 1]);

            return false;
        }
        $this->db->table('auth_codes')->where('id', $row['id'])->delete();

        return true;
    }

    /** "k7pm 3qxd" and "K7PM-3QXD" are the same code. */
    public static function normalise(string $typed): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $typed));
    }

    public static function format(string $code): string
    {
        return substr($code, 0, 4) . '-' . substr($code, 4);
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', self::normalise($code), PasswordHasher::key());
    }
}
