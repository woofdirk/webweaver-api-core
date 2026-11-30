<?php

namespace Webweaver\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * A file can outlive its owner's account when the app keeps it for others (Cask & Label: the photos of a bottle that
 * others tasted in a group). `FileStore::release()` empties `user_id`; account deletion then leaves the file alone, and
 * the app deletes it when nobody needs it any more.
 */
class FilesKeptWithoutOwner extends Migration
{
    public function up()
    {
        $this->forge->modifyColumn('files', ['user_id' => ['name' => 'user_id', 'type' => 'INT', 'unsigned' => true, 'null' => true]]);
    }

    public function down()
    {
        // Released files have no owner to go back to: they go (their bytes stay on disk until the folder is cleaned).
        $this->db->table('files')->where('user_id', null)->delete();
        $this->forge->modifyColumn('files', ['user_id' => ['name' => 'user_id', 'type' => 'INT', 'unsigned' => true, 'null' => false]]);
    }
}
