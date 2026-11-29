<?php

namespace Webweaver\Core\Libraries\Auth;

use CodeIgniter\Database\BaseConnection;
use Webweaver\Core\Libraries\Uuid;

/**
 * The `users` table of an app. Inside the server an account is its number (`id`); outside it, only its UUID
 * (`public_id`). An Apple or Google account may have no email and no password; it's found by its row in
 * `user_identities`.
 */
final class Users
{
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    public function find(int $id): ?array
    {
        return $this->db->table('users')->where('id', $id)->get()->getRowArray();
    }

    public function findByEmail(string $email): ?array
    {
        return $email === '' ? null : $this->db->table('users')->where('email', self::normaliseEmail($email))->get()->getRowArray();
    }

    /**
     * A new account; returns its row. [publicId] only when the id is given from elsewhere (an import keeps the
     * account's existing UUID).
     */
    public function create(?string $email, ?string $passwordHash, string $locale, bool $verified, ?string $publicId = null): array
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->insert([
            'public_id'         => $publicId ?? Uuid::v4(),
            'email'             => $email !== null ? self::normaliseEmail($email) : null,
            'password_hash'     => $passwordHash,
            'locale'            => self::shortLocale($locale),
            'email_verified_at' => $verified ? $now : null,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);

        return $this->find((int) $this->db->insertID());
    }

    public function update(int $id, array $fields): void
    {
        $this->db->table('users')->where('id', $id)->update($fields + ['updated_at' => date('Y-m-d H:i:s')]);
    }

    /** The account as the apps see it: `{id, email, verified, providers}`. */
    public function json(array $user): array
    {
        $providers = array_map(
            static fn (array $row): string => $row['provider'],
            $this->db->table('user_identities')->select('provider')->where('user_id', $user['id'])->orderBy('provider')->get()->getResultArray(),
        );
        if (($user['password_hash'] ?? '') !== '') {
            $providers[] = 'password';
        }

        return [
            'id'        => $user['public_id'],
            'email'     => $user['email'],
            'verified'  => $user['email_verified_at'] !== null,
            'providers' => $providers,
        ];
    }

    public static function normaliseEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    /** "nl-BE" → "nl": the language of the account's mails. */
    public static function shortLocale(string $locale): string
    {
        return substr(strtolower($locale), 0, 2) ?: 'en';
    }
}
