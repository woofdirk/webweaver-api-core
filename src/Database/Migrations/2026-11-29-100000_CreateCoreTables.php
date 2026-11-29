<?php

namespace Webweaver\Core\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * The core's tables, in each app's own database: accounts, their Apple/Google identities, sessions, sign-in
 * attempts and locks, one-time codes. Shapes as WoofPilot's (so WoofPilot can move onto the core later), with
 * email and password optional (Apple accounts often have neither) and `user_identities` new.
 */
class CreateCoreTables extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'public_id'         => ['type' => 'CHAR', 'constraint' => 36],
            'email'             => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'password_hash'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            // The language of the account's mails, from Accept-Language at sign-up and sign-in.
            'locale'            => ['type' => 'VARCHAR', 'constraint' => 8, 'default' => 'en'],
            'email_verified_at' => ['type' => 'DATETIME', 'null' => true],
            'created_at'        => ['type' => 'DATETIME'],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('public_id');
        $this->forge->addUniqueKey('email');
        $this->forge->createTable('users', true, ['ENGINE' => 'InnoDB']);

        // Sign in with Apple / Google: the provider's stable user id ("sub") per account.
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'    => ['type' => 'INT', 'unsigned' => true],
            'provider'   => ['type' => 'VARCHAR', 'constraint' => 16],
            'subject'    => ['type' => 'VARCHAR', 'constraint' => 255],
            'email'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['provider', 'subject']);
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE');
        $this->forge->createTable('user_identities', true, ['ENGINE' => 'InnoDB']);

        // Bearer tokens, stored only as SHA-256 hashes.
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'public_id'    => ['type' => 'CHAR', 'constraint' => 36],
            'user_id'      => ['type' => 'INT', 'unsigned' => true],
            'token_hash'   => ['type' => 'CHAR', 'constraint' => 64],
            'device_label' => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'created_at'   => ['type' => 'DATETIME'],
            'expires_at'   => ['type' => 'DATETIME'],
            'revoked_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('public_id');
        $this->forge->addUniqueKey('token_hash');
        $this->forge->addKey('user_id');
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE');
        $this->forge->createTable('auth_tokens', true, ['ENGINE' => 'InnoDB']);

        // Password guessing: every attempt by the hash of its email and client address, kept 30 days; one lock per email.
        $this->forge->addField([
            'id'         => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'email_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'ip_hash'    => ['type' => 'CHAR', 'constraint' => 64],
            'success'    => ['type' => 'TINYINT', 'constraint' => 1],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['email_hash', 'created_at']);
        $this->forge->addKey(['ip_hash', 'created_at']);
        $this->forge->addKey('created_at');
        $this->forge->createTable('login_attempts', true, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'email_hash'   => ['type' => 'CHAR', 'constraint' => 64],
            'locked_until' => ['type' => 'DATETIME'],
            // Locks in the last 24 h: each doubles the next one (15 → 30 → 60 min …).
            'level'        => ['type' => 'TINYINT', 'unsigned' => true],
            'locked_at'    => ['type' => 'DATETIME'],
            'notified_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('email_hash', true);
        $this->forge->createTable('login_locks', true, ['ENGINE' => 'InnoDB']);

        // One-time codes by mail, per account and purpose (verify / reset / delete).
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id'       => ['type' => 'INT', 'unsigned' => true],
            'purpose'       => ['type' => 'VARCHAR', 'constraint' => 8],
            'code_hash'     => ['type' => 'CHAR', 'constraint' => 64],
            'expires_at'    => ['type' => 'DATETIME'],
            'attempts'      => ['type' => 'TINYINT', 'unsigned' => true, 'default' => 0],
            'sends'         => ['type' => 'TINYINT', 'unsigned' => true, 'default' => 1],
            'first_sent_at' => ['type' => 'DATETIME'],
            'created_at'    => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'purpose']);
        $this->forge->addForeignKey('user_id', 'users', 'id', '', 'CASCADE');
        $this->forge->createTable('auth_codes', true, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        foreach (['auth_codes', 'login_locks', 'login_attempts', 'auth_tokens', 'user_identities', 'users'] as $table) {
            $this->forge->dropTable($table, true);
        }
    }
}
