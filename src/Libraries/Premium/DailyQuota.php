<?php

namespace Webweaver\Core\Libraries\Premium;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * Counters per account and day (Cask & Label: 30 AI scans a day, `P-4`), with the day in `premiumTimezone`
 * (Europe/Brussels). Race-safe: a use is taken with one conditional update, so two scans at once can't both take the
 * last one. A use that ended in a timeout can be given back.
 */
final class DailyQuota
{
    private BaseConnection $db;

    public function __construct(private readonly string $counter, private readonly int $limit)
    {
        $this->db = db_connect();
    }

    /** Takes one use for [userId] today; false when today's are used up. */
    public function take(int $userId, ?int $now = null): bool
    {
        $day = $this->day($now);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            // Today's row exists: take one if any are left, in one statement.
            $this->db->query(
                'UPDATE usage_counters SET used = used + 1 WHERE user_id = ? AND counter = ? AND day = ? AND used < ?',
                [$userId, $this->counter, $day, $this->limit],
            );
            if ($this->db->affectedRows() === 1) {
                return true;
            }
            if ($this->limit < 1 || $this->rowExists($userId, $day)) {
                return false;
            }
            // The first use today.
            try {
                $this->db->table('usage_counters')->insert(['user_id' => $userId, 'counter' => $this->counter, 'day' => $day, 'used' => 1]);

                return true;
            } catch (DatabaseException) {
                // Another request made today's row a moment ago: take from it on the next round.
            }
        }

        return false;
    }

    /** Gives back one use of today (the scan timed out, so it doesn't count). */
    public function giveBack(int $userId, ?int $now = null): void
    {
        $this->db->query('UPDATE usage_counters SET used = used - 1 WHERE user_id = ? AND counter = ? AND day = ? AND used > 0',
            [$userId, $this->counter, $this->day($now)]);
    }

    public function used(int $userId, ?int $now = null): int
    {
        $row = $this->db->table('usage_counters')->select('used')
            ->where(['user_id' => $userId, 'counter' => $this->counter, 'day' => $this->day($now)])->get()->getRowArray();

        return (int) ($row['used'] ?? 0);
    }

    public function left(int $userId, ?int $now = null): int
    {
        return max(0, $this->limit - $this->used($userId, $now));
    }

    /** Seconds until the next day starts in the quota's time zone (for `Retry-After`). */
    public function secondsUntilReset(?int $now = null): int
    {
        $zone     = new \DateTimeZone(config('WebweaverCore')->premiumTimezone);
        $current  = (new \DateTimeImmutable('@' . ($now ?? time())))->setTimezone($zone);

        return $current->modify('tomorrow')->getTimestamp() - $current->getTimestamp();
    }

    private function rowExists(int $userId, string $day): bool
    {
        return $this->db->table('usage_counters')->where(['user_id' => $userId, 'counter' => $this->counter, 'day' => $day])->countAllResults() > 0;
    }

    private function day(?int $now): string
    {
        return (new \DateTimeImmutable('@' . ($now ?? time())))->setTimezone(new \DateTimeZone(config('WebweaverCore')->premiumTimezone))->format('Y-m-d');
    }
}
