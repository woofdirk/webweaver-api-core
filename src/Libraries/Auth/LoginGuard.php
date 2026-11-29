<?php

namespace Webweaver\Core\Libraries\Auth;

use CodeIgniter\Database\BaseConnection;
use Webweaver\Core\Config\WebweaverCore;

/**
 * Protection against password guessing (WoofPilot spec 12 §2), from WoofPilot.
 *
 * - Per account: the email being attacked is locked after a few wrong passwords, whatever address
 *   the guesses come from — the layer that also holds against a botnet. Unknown emails are treated
 *   exactly the same, so the answer never reveals whether an account exists.
 * - Per client address: one machine trying a few passwords against many accounts.
 * - Overall: a sudden rise in failures across all accounts is logged as an alert.
 *
 * Emails and addresses are stored as keyed hashes; the log gets a masked email and the address.
 */
final class LoginGuard
{
    private BaseConnection $db;
    private WebweaverCore $config;
    private string $key;

    public function __construct()
    {
        $this->db     = db_connect();
        $this->config = config('WebweaverCore');
        $this->key    = PasswordHasher::key();
    }

    /**
     * Null when a sign-in may be tried, else why not: ['reason' => 'account'|'address',
     * 'minutes' => how long still].
     */
    public function blocked(string $email, string $ip): ?array
    {
        $lock = $this->db->table('login_locks')->where('email_hash', $this->hash($email))->get()->getRowArray();
        if ($lock !== null && strtotime($lock['locked_until']) > time()) {
            return ['reason' => 'account', 'minutes' => (int) ceil((strtotime($lock['locked_until']) - time()) / 60)];
        }
        $recent = $this->db->table('login_attempts')
            ->where('ip_hash', $this->hash($ip))
            ->where('success', 0)
            ->where('created_at >', $this->ago(3600))
            ->countAllResults();
        if ($recent >= $this->config->ipFailuresPerHour) {
            return ['reason' => 'address', 'minutes' => 60];
        }

        return null;
    }

    public function recordSuccess(string $email, string $ip): void
    {
        $this->insert($email, $ip, true);
    }

    /** A wrong password (or unknown email). Returns the lock's minutes when this one locked it. */
    public function recordFailure(string $email, string $ip): ?int
    {
        $this->insert($email, $ip, false);
        $emailHash = $this->hash($email);

        // Count only within the window, after the last success (by order — several attempts can
        // fall in the same second) and after the last lock began.
        $since = $this->ago($this->config->failureWindowMinutes * 60);
        $lock  = $this->db->table('login_locks')->where('email_hash', $emailHash)->get()->getRowArray();
        if ($lock !== null && $lock['locked_at'] > $since) {
            $since = $lock['locked_at'];
        }
        $afterId = (int) ($this->db->table('login_attempts')->selectMax('id')
            ->where('email_hash', $emailHash)->where('success', 1)->get()->getRowArray()['id'] ?? 0);
        $failures = $this->db->table('login_attempts')
            ->where('email_hash', $emailHash)->where('success', 0)
            ->where('created_at >=', $since)->where('id >', $afterId)
            ->countAllResults();

        log_message('notice', 'login-failed {email} from {ip} ({n} in a row)', ['email' => self::mask($email), 'ip' => $ip, 'n' => $failures]);
        $this->alertWhenUnusual();

        if ($failures < $this->config->lockAfterFailures) {
            return null;
        }

        // Each further lock within 24 hours doubles: 15 → 30 → 60 … minutes.
        $level   = ($lock !== null && strtotime($lock['locked_at']) > time() - 86400) ? (int) $lock['level'] + 1 : 1;
        $minutes = (int) min($this->config->firstLockMinutes * (2 ** ($level - 1)), $this->config->maxLockMinutes);
        $row     = [
            'email_hash'   => $emailHash,
            'locked_until' => date('Y-m-d H:i:s', time() + $minutes * 60),
            'level'        => min($level, 255),
            'locked_at'    => date('Y-m-d H:i:s'),
        ];
        if ($lock === null) {
            $this->db->table('login_locks')->insert($row);
        } else {
            $this->db->table('login_locks')->where('email_hash', $emailHash)->update($row);
        }
        log_message('warning', 'login-locked {email} for {minutes} min (lock {level} in 24 h), last try from {ip}', [
            'email' => self::mask($email), 'minutes' => $minutes, 'level' => $level, 'ip' => $ip,
        ]);

        return $minutes;
    }

    /**
     * The owner hears about a lock at most once a day (spec 12 §2.3): true the first time after
     * a lock, and then not again for 24 hours.
     */
    public function claimLockNotice(string $email): bool
    {
        $emailHash = $this->hash($email);
        $lock      = $this->db->table('login_locks')->where('email_hash', $emailHash)->get()->getRowArray();
        if ($lock === null || ($lock['notified_at'] !== null && strtotime($lock['notified_at']) > time() - 86400)) {
            return false;
        }
        $this->db->table('login_locks')->where('email_hash', $emailHash)->update(['notified_at' => date('Y-m-d H:i:s')]);

        return true;
    }

    /** A password reset lifts the lock (spec 12 §3). */
    public function clear(string $email): void
    {
        $this->db->table('login_locks')->where('email_hash', $this->hash($email))->delete();
    }

    /** For the scheduled stale check: the last 24 hours at a glance. */
    public function summary(): array
    {
        return [
            'loginFailures24h' => $this->db->table('login_attempts')->where('success', 0)->where('created_at >', $this->ago(86400))->countAllResults(),
            'lockouts24h'      => $this->db->table('login_locks')->where('locked_at >', $this->ago(86400))->countAllResults(),
        ];
    }

    /** Old attempts and long-expired locks go (called by the scheduled stale check). */
    public function prune(): void
    {
        $this->db->table('login_attempts')->where('created_at <', $this->ago($this->config->loginAttemptsKeepDays * 86400))->delete();
        $this->db->table('login_locks')->where('locked_until <', $this->ago(86400))->delete();
    }

    /** "d***@w***.com": enough to recognise a pattern in the log, not the address. */
    public static function mask(string $email): string
    {
        $at = strrpos($email, '@');
        if ($at === false) {
            return '***';
        }
        $local  = substr($email, 0, $at);
        $domain = substr($email, $at + 1);
        $dot    = strrpos($domain, '.');
        $name   = $dot === false ? $domain : substr($domain, 0, $dot);
        $tld    = $dot === false ? '' : substr($domain, $dot);

        return mb_substr($local, 0, 1) . '***@' . mb_substr($name, 0, 1) . '***' . $tld;
    }

    private function alertWhenUnusual(): void
    {
        $lastHour = $this->db->table('login_attempts')->where('success', 0)->where('created_at >', $this->ago(3600))->countAllResults();
        // Once, when the hour's count reaches the threshold.
        if ($lastHour === $this->config->globalAlertPerHour) {
            log_message('alert', 'login-failures-high: {n} failed sign-ins in the last hour across all accounts', ['n' => $lastHour]);
        }
    }

    private function insert(string $email, string $ip, bool $success): void
    {
        $this->db->table('login_attempts')->insert([
            'email_hash' => $this->hash($email),
            'ip_hash'    => $this->hash($ip),
            'success'    => $success ? 1 : 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', strtolower(trim($value)), $this->key);
    }

    private function ago(int $seconds): string
    {
        return date('Y-m-d H:i:s', time() - $seconds);
    }
}
