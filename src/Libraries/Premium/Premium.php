<?php

namespace Webweaver\Core\Libraries\Premium;

use CodeIgniter\Database\BaseConnection;
use Webweaver\Core\Libraries\Sync\EditTime;

/**
 * An account's Premium on the server (Cask & Label `P-0`, `P-5`, spec 02 §8): an active App Store or Google Play
 * subscription, or a running trial month. The server decides; the apps only show it.
 *
 * - A subscription is bound to one account at a time. When the store says which account bought it (iOS
 *   `appAccountToken`, Android `obfuscatedExternalAccountId`, both the account's UUID), that account wins; a purchase
 *   made without an account goes to the first account that brings it.
 * - The trial month: once per account, started by the user; a start up to `trialDays` in the past is accepted (a
 *   trial begun on the phone before signing in keeps its end).
 */
class Premium
{
    public const APPLE  = 'apple';
    public const GOOGLE = 'google';

    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    /**
     * @return array{status: string, until: string|null, source: string|null, trialStartedAt: string|null, canStartTrial: bool}
     */
    public function status(int $userId, ?int $now = null): array
    {
        $now     = $now ?? time();
        $nowText = date('Y-m-d H:i:s', $now);
        $sub     = $this->db->table('subscriptions')->where('user_id', $userId)->where('revoked_at', null)
            ->where('expires_at >', $nowText)->orderBy('expires_at', 'DESC')->get()->getRowArray();
        $trial   = $this->db->table('premium_trials')->where('user_id', $userId)->get()->getRowArray();
        $trialEnd = $trial !== null ? strtotime($trial['started_at'] . ' UTC') + config('WebweaverCore')->trialDays * 86400 : null;

        if ($sub !== null) {
            [$status, $until, $source] = ['active', EditTime::iso($sub['expires_at'] . '.000'), $sub['platform']];
        } elseif ($trialEnd !== null && $trialEnd > $now) {
            [$status, $until, $source] = ['trial', gmdate('Y-m-d\TH:i:s.000\Z', $trialEnd), 'trial'];
        } else {
            [$status, $until, $source] = ['free', null, null];
        }

        return [
            'status'         => $status,
            'until'          => $until,
            'source'         => $source,
            'trialStartedAt' => $trial !== null ? EditTime::iso($trial['started_at'] . '.000') : null,
            'canStartTrial'  => $trial === null && $sub === null,
        ];
    }

    public function isPremium(int $userId, ?int $now = null): bool
    {
        return $this->status($userId, $now)['status'] !== 'free';
    }

    /**
     * Starts the trial month at [startedAt] (Unix time, default now). Returns null, or the error code:
     * `trial_used`, `already_premium`, `invalid_field` (in the future, or longer ago than the trial lasts).
     */
    public function startTrial(int $userId, ?int $startedAt = null, ?int $now = null): ?string
    {
        $now       = $now ?? time();
        $startedAt = $startedAt ?? $now;
        $status    = $this->status($userId, $now);
        if ($status['trialStartedAt'] !== null) {
            return 'trial_used';
        }
        if ($status['status'] === 'active') {
            return 'already_premium';
        }
        if ($startedAt > $now + 60 || $startedAt < $now - config('WebweaverCore')->trialDays * 86400) {
            return 'invalid_field';
        }
        $this->db->query('INSERT IGNORE INTO premium_trials (user_id, started_at) VALUES (?, ?)', [$userId, gmdate('Y-m-d H:i:s', $startedAt)]);

        return $this->db->affectedRows() === 1 ? null : 'trial_used';
    }

    /**
     * Stores what a store said about a subscription and binds it to [user]. Returns null, or `claimed_by_other_account`.
     *
     * @param array{externalId: string, productId: string, expiresAt: int, revokedAt: ?int, accountToken: ?string,
     *              environment: ?string, purchaseToken?: ?string} $purchase expiresAt and revokedAt as Unix time
     */
    public function record(array $user, string $platform, array $purchase): ?string
    {
        $userId = (int) $user['id'];
        // The store says which account bought it, and it's another one.
        if ($purchase['accountToken'] !== null && $purchase['accountToken'] !== '' && strtolower($purchase['accountToken']) !== $user['public_id']) {
            return 'claimed_by_other_account';
        }
        $existing = $this->db->table('subscriptions')->where('platform', $platform)->where('external_id', $purchase['externalId'])->get()->getRowArray();
        $boughtByThis = $purchase['accountToken'] !== null && strtolower($purchase['accountToken']) === $user['public_id'];
        if ($existing !== null && (int) $existing['user_id'] !== $userId && ! $boughtByThis) {
            return 'claimed_by_other_account';
        }

        $now = date('Y-m-d H:i:s');
        $row = [
            'user_id'        => $userId,
            'product_id'     => $purchase['productId'],
            // Never shortened by an older transaction sent late, unless it's revoked.
            'expires_at'     => gmdate('Y-m-d H:i:s', $existing !== null && $purchase['revokedAt'] === null
                ? max($purchase['expiresAt'], strtotime($existing['expires_at'] . ' UTC'))
                : $purchase['expiresAt']),
            'revoked_at'     => $purchase['revokedAt'] !== null ? gmdate('Y-m-d H:i:s', $purchase['revokedAt']) : null,
            'environment'    => $purchase['environment'],
            'purchase_token' => $purchase['purchaseToken'] ?? null,
            'checked_at'     => $now,
            'updated_at'     => $now,
        ];
        if ($existing === null) {
            $this->db->table('subscriptions')->insert($row + ['platform' => $platform, 'external_id' => $purchase['externalId'], 'created_at' => $now]);
        } else {
            $this->db->table('subscriptions')->where('id', $existing['id'])->update($row);
        }

        return null;
    }
}
