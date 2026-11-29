<?php

namespace Webweaver\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Delete markers of synced rows (SyncTable::delete), for the changes feed of the owner's other devices. */
class CreateSyncTombstones extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'CHAR', 'constraint' => 36],
            'type'       => ['type' => 'VARCHAR', 'constraint' => 32],
            'user_id'    => ['type' => 'INT', 'unsigned' => true],
            'deleted_at' => ['type' => 'DATETIME', 'constraint' => 6],
            'updated_at' => ['type' => 'DATETIME', 'constraint' => 6],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['user_id', 'updated_at', 'id']);
        $this->forge->addKey('updated_at');
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE');
        $this->forge->createTable('sync_tombstones', true, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('sync_tombstones', true);
    }
}
