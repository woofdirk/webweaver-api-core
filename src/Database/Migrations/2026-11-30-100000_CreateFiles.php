<?php

namespace Webweaver\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Private files (FileStore): one row per file, the bytes on disk outside the web folder. */
class CreateFiles extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            // The file's UUID: its name on disk and in links. Made by the app (or the phone, offline-first).
            'public_id'    => ['type' => 'CHAR', 'constraint' => 36],
            'user_id'      => ['type' => 'INT', 'unsigned' => true],
            'content_type' => ['type' => 'VARCHAR', 'constraint' => 40],
            'size'         => ['type' => 'INT', 'unsigned' => true],
            'sha256'       => ['type' => 'CHAR', 'constraint' => 64],
            'created_at'   => ['type' => 'DATETIME'],
            'updated_at'   => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('public_id');
        $this->forge->addKey('user_id');
        // No cascade: the files on disk must go first (account deletion does), so the rows can't vanish without them.
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'RESTRICT');
        $this->forge->createTable('files', true, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('files', true);
    }
}
