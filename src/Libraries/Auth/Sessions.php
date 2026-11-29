<?php

namespace Webweaver\Core\Libraries\Auth;

use CodeIgniter\Database\BaseConnection;
use Webweaver\Core\Libraries\Uuid;

/**
 * Bearer tokens: opaque random strings, stored only as a SHA-256 hash, so a database leak gives no usable tokens.
 * A session stays valid while it's used: when a day or more of its idle time has passed, its end moves to
 * `sessionIdleDays` from now (at most one write per session per day). From WoofPilot's AuthService.
 */
final class Sessions
{
    private BaseConnection $db;
    private int $idleDays;

    public function __construct()
    {
        $this->db       = db_connect();
        $this->idleDays = config('WebweaverCore')->sessionIdleDays;
    }

    /** @return array{token: string, expiresAt: string} expiresAt in UTC ISO 8601 with milliseconds */
    public function issue(int $userId, ?string $deviceLabel = null): array
    {
        $raw     = bin2hex(random_bytes(32));
        $expires = time() + $this->idleDays * 86400;
        $this->db->table('auth_tokens')->insert([
            'public_id'    => Uuid::v4(),
            'user_id'      => $userId,
            'token_hash'   => hash('sha256', $raw),
            'device_label' => $deviceLabel,
            'created_at'   => date('Y-m-d H:i:s'),
            'expires_at'   => date('Y-m-d H:i:s', $expires),
        ]);

        return ['token' => $raw, 'expiresAt' => gmdate('Y-m-d\TH:i:s.000\Z', $expires)];
    }

    /**
     * The session's user and token row id, or null when the token is unknown, expired or revoked.
     *
     * @return array{user: array, tokenId: int}|null
     */
    public function resolve(string $raw): ?array
    {
        $row = $this->db->table('auth_tokens')
            ->where('token_hash', hash('sha256', $raw))
            ->where('revoked_at', null)
            ->where('expires_at >', date('Y-m-d H:i:s'))
            ->get()->getRowArray();
        if ($row === null) {
            return null;
        }
        $user = $this->db->table('users')->where('id', $row['user_id'])->get()->getRowArray();
        if ($user === null) {
            return null;
        }
        if (strtotime((string) $row['expires_at']) < time() + ($this->idleDays - 1) * 86400) {
            $this->db->table('auth_tokens')->where('id', $row['id'])
                ->update(['expires_at' => date('Y-m-d H:i:s', time() + $this->idleDays * 86400)]);
        }

        return ['user' => $user, 'tokenId' => (int) $row['id']];
    }

    public function revoke(string $raw): void
    {
        $this->db->table('auth_tokens')->where('token_hash', hash('sha256', $raw))->where('revoked_at', null)
            ->update(['revoked_at' => date('Y-m-d H:i:s')]);
    }

    /** After a password change or reset, or when the account is deleted: every session ends, except [keepRaw]'s. */
    public function revokeAll(int $userId, ?string $keepRaw = null): void
    {
        $query = $this->db->table('auth_tokens')->where('user_id', $userId)->where('revoked_at', null);
        if ($keepRaw !== null) {
            $query->where('token_hash !=', hash('sha256', $keepRaw));
        }
        $query->update(['revoked_at' => date('Y-m-d H:i:s')]);
    }

    /** The raw token in an `Authorization: Bearer …` header, or null. */
    public static function bearer(string $header): ?string
    {
        return preg_match('/^Bearer\s+(\S+)$/i', $header, $m) === 1 ? $m[1] : null;
    }
}
