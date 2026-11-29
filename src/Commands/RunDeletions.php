<?php

namespace Webweaver\Core\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Webweaver\Core\Libraries\Account\AccountDeletion;

/**
 * `php spark webweaver:deletions`: works off the queued account deletions for `deletionPassSeconds`, from the
 * host's crontab (for example every 5 minutes), and logs an alert for a job that's late.
 */
class RunDeletions extends BaseCommand
{
    protected $group       = 'Webweaver';
    protected $name        = 'webweaver:deletions';
    protected $description = 'Deletes queued accounts in batches, within the time budget.';

    public function run(array $params)
    {
        $deletion = new AccountDeletion();
        $finished = $deletion->run((float) config('WebweaverCore')->deletionPassSeconds);
        CLI::write(sprintf('finished: %d, still pending: %d', $finished, $deletion->pending()));
    }
}
