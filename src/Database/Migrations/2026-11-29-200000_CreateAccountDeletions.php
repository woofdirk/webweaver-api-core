<?php

namespace Webweaver\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * One job per deleted account, worked off in batches (AccountDeletion). No foreign key on purpose: the `users` row
 * goes last, and the finished job stays, without the address or ids, for counts. From WoofPilot.
 */
class CreateAccountDeletions extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'        => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'user_public_id' => ['type' => 'CHAR', 'constraint' => 36, 'null' => true],
            // Only a confirmed address, for the "deleted" mail; emptied when the job finishes.
            'email'          => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'locale'         => ['type' => 'VARCHAR', 'constraint' => 8, 'null' => true],
            'source'         => ['type' => 'VARCHAR', 'constraint' => 12],
            'rows_deleted'   => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
            'requested_at'   => ['type' => 'DATETIME'],
            'slow_logged_at' => ['type' => 'DATETIME', 'null' => true],
            'finished_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['finished_at', 'id']);
        $this->forge->addKey('user_id');
        $this->forge->createTable('account_deletions', true, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('account_deletions', true);
    }
}
