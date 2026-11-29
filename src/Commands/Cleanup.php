<?php

namespace Webweaver\Core\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Webweaver\Core\Libraries\Auth\LoginGuard;

/**
 * `php spark webweaver:cleanup`, once a night from the host's crontab: delete markers older than `tombstoneDays`,
 * sign-in attempts older than `loginAttemptsKeepDays`, and sessions that ended more than a month ago.
 */
class Cleanup extends BaseCommand
{
    protected $group       = 'Webweaver';
    protected $name        = 'webweaver:cleanup';
    protected $description = 'Removes old delete markers, sign-in attempts and ended sessions.';

    public function run(array $params)
    {
        $db     = db_connect();
        $config = config('WebweaverCore');

        $db->table('sync_tombstones')->where('updated_at <', date('Y-m-d H:i:s', time() - $config->tombstoneDays * 86400))->delete();
        $markers = $db->affectedRows();
        (new LoginGuard())->prune();
        $monthAgo = date('Y-m-d H:i:s', time() - 30 * 86400);
        $db->table('auth_tokens')->groupStart()->where('expires_at <', $monthAgo)->orWhere('revoked_at <', $monthAgo)->groupEnd()->delete();
        $sessions = $db->affectedRows();

        CLI::write(sprintf('delete markers: %d, ended sessions: %d', $markers, $sessions));
    }
}
