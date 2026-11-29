<?php

namespace Webweaver\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Premium: subscriptions from the stores, the trial month per account, and daily counters (AI scans). */
class CreatePremium extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'        => ['type' => 'INT', 'unsigned' => true],
            'platform'       => ['type' => 'VARCHAR', 'constraint' => 8],
            // Apple: the original transaction id. Google: the SHA-256 of the purchase token (tokens are long).
            'external_id'    => ['type' => 'VARCHAR', 'constraint' => 64],
            'product_id'     => ['type' => 'VARCHAR', 'constraint' => 120],
            'expires_at'     => ['type' => 'DATETIME'],
            'revoked_at'     => ['type' => 'DATETIME', 'null' => true],
            'environment'    => ['type' => 'VARCHAR', 'constraint' => 16, 'null' => true],
            // Google only: to ask Google again later (renewals, 🔜).
            'purchase_token' => ['type' => 'TEXT', 'null' => true],
            'checked_at'     => ['type' => 'DATETIME'],
            'created_at'     => ['type' => 'DATETIME'],
            'updated_at'     => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['platform', 'external_id']);
        $this->forge->addKey(['user_id', 'expires_at']);
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE');
        $this->forge->createTable('subscriptions', true, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'user_id'    => ['type' => 'INT', 'unsigned' => true],
            'started_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('user_id', true);
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE');
        $this->forge->createTable('premium_trials', true, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'user_id' => ['type' => 'INT', 'unsigned' => true],
            'counter' => ['type' => 'VARCHAR', 'constraint' => 32],
            'day'     => ['type' => 'DATE'],
            'used'    => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
        ]);
        $this->forge->addKey(['user_id', 'counter', 'day'], true);
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE');
        $this->forge->createTable('usage_counters', true, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        foreach (['usage_counters', 'premium_trials', 'subscriptions'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
