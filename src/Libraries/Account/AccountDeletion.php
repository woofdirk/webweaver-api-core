<?php

namespace Webweaver\Core\Libraries\Account;

use CodeIgniter\Database\BaseConnection;
use Webweaver\Core\Config\WebweaverCore;
use Webweaver\Core\Libraries\Files\FileStore;
use Webweaver\Core\Libraries\Mail\AccountMail;

/**
 * Deleting an account in two steps, so it works however much data the account holds (from WoofPilot, spec 12 §8.1).
 *
 * [start] makes the account stop existing at once: its sessions and codes end, its email and Apple/Google links are
 * removed (so the address can register again and a new Apple or Google sign-in makes a new account), and a job is
 * queued. [run] then deletes the data in batches within a time budget: the app's erasers first, then the core's
 * tables, the `users` row last. It runs briefly in the request that started it and then from the cron
 * (`php spark webweaver:deletions`).
 */
class AccountDeletion
{
    public const APP = 'app';

    /** One pass at a time, across requests and the cron (MySQL named lock, per database). */
    private const LOCK = 'webweaver-account-deletion';

    /** The core's own tables with a `user_id`, deepest first; `users` goes last. */
    private const CORE_TABLES = ['usage_counters', 'premium_trials', 'subscriptions', 'sync_tombstones', 'auth_codes', 'user_identities', 'auth_tokens'];

    private BaseConnection $db;
    private WebweaverCore $config;

    public function __construct()
    {
        $this->db     = db_connect();
        $this->config = config('WebweaverCore');
    }

    /** Step 1: a handful of writes, whatever the account holds. Returns the job's id. */
    public function start(array $user, string $source, string $locale): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->transException(true)->transStart();
        try {
            $this->db->table('auth_tokens')->where('user_id', $user['id'])->where('revoked_at', null)->update(['revoked_at' => $now]);
            $this->db->table('auth_codes')->where('user_id', $user['id'])->delete();
            $this->db->table('user_identities')->where('user_id', $user['id'])->delete();
            $this->db->table('users')->where('id', $user['id'])->update(['email' => null, 'password_hash' => null, 'updated_at' => $now]);
            $this->db->table('account_deletions')->insert([
                'user_id'        => $user['id'],
                'user_public_id' => $user['public_id'],
                // Only to send the "deleted" mail at the end, and only to a confirmed address.
                'email'          => $user['email_verified_at'] !== null ? $user['email'] : null,
                'locale'         => $locale,
                'source'         => $source,
                'requested_at'   => $now,
            ]);
            $id = (int) $this->db->insertID();
            $this->db->transComplete();
        } finally {
            $this->db->transException(false);
        }

        return $id;
    }

    /**
     * Step 2: deletes in batches for about [seconds], oldest job first ([jobId]: that job only), and returns how many
     * jobs finished. Does nothing when another pass is running. At least one batch runs, however small the budget.
     */
    public function run(float $seconds, ?int $jobId = null): int
    {
        if ((int) $this->db->query('SELECT GET_LOCK(?, 0) AS got', [self::LOCK])->getRow()->got !== 1) {
            return 0;
        }
        try {
            $deadline = microtime(true) + $seconds;
            $finished = 0;
            $query    = $this->db->table('account_deletions')->where('finished_at', null)->orderBy('id', 'ASC');
            if ($jobId !== null) {
                $query->where('id', $jobId);
            }
            foreach ($query->get()->getResultArray() as $job) {
                if ($this->work($job, $deadline)) {
                    $finished++;
                }
                if (microtime(true) >= $deadline) {
                    break;
                }
            }

            return $finished;
        } finally {
            $this->db->query('SELECT RELEASE_LOCK(?)', [self::LOCK]);
        }
    }

    /** Jobs not finished yet; a job late for its promise is logged once as an alert. */
    public function pending(): int
    {
        $late = $this->db->table('account_deletions')->where('finished_at', null)->where('slow_logged_at', null)
            ->where('requested_at <', date('Y-m-d H:i:s', time() - $this->config->deletionSlowHours * 3600))->get()->getResultArray();
        foreach ($late as $job) {
            log_message('alert', 'account-deletion-slow: job {id} ({source}) requested {at} is not finished after {hours} hours', [
                'id' => $job['id'], 'source' => $job['source'], 'at' => $job['requested_at'], 'hours' => $this->config->deletionSlowHours,
            ]);
            $this->db->table('account_deletions')->where('id', $job['id'])->update(['slow_logged_at' => date('Y-m-d H:i:s')]);
        }

        return $this->db->table('account_deletions')->where('finished_at', null)->countAllResults();
    }

    /** One job's batches until it's done (true) or the time is up. */
    private function work(array $job, float $deadline): bool
    {
        $deleted = 0;
        try {
            while (($batch = $this->nextBatch((int) $job['user_id'], (string) $job['user_public_id'])) !== null) {
                $deleted += $batch;
                if (microtime(true) >= $deadline) {
                    return false;
                }
            }
        } finally {
            if ($deleted > 0) {
                $this->db->table('account_deletions')->where('id', $job['id'])->set('rows_deleted', 'rows_deleted + ' . $deleted, false)->update();
            }
        }
        $this->finish($job);

        return true;
    }

    /** One batch: the app's erasers in order, the account's files, the core's tables, the `users` row last; null when done. */
    private function nextBatch(int $userId, string $publicId): ?int
    {
        foreach ($this->config->accountDataErasers as $class) {
            $eraser = new $class();
            if (! $eraser instanceof AccountDataEraser) {
                throw new \LogicException($class . ' does not implement AccountDataEraser');
            }
            if (($rows = $eraser->eraseBatch($userId, $publicId, $this->config->deletionBatchRows)) > 0) {
                return $rows;
            }
        }
        // The account's files: from disk and their rows, before the account row (the `files` foreign key won't cascade).
        if (($files = (new FileStore())->deleteUserBatch($userId, $this->config->deletionBatchRows)) > 0) {
            return $files;
        }
        foreach (self::CORE_TABLES as $table) {
            $this->db->table($table)->delete(['user_id' => $userId], $this->config->deletionBatchRows);
            if (($rows = $this->db->affectedRows()) > 0) {
                return $rows;
            }
        }
        $this->db->table('users')->where('id', $userId)->delete();

        return $this->db->affectedRows() > 0 ? 1 : null;
    }

    /** Only what isn't personal stays (for counts); the owner hears it's done when there's a confirmed address. */
    private function finish(array $job): void
    {
        $this->db->table('account_deletions')->where('id', $job['id'])->update([
            'user_id'        => null,
            'user_public_id' => null,
            'email'          => null,
            'locale'         => null,
            'finished_at'    => date('Y-m-d H:i:s'),
        ]);
        if ($job['email'] !== null) {
            (new AccountMail())->accountDeleted($job['email'], $job['locale'] ?? 'en');
        }
    }
}
