<?php

namespace Webweaver\Core\Libraries\Auth;

use CodeIgniter\Database\BaseConnection;

/** An account's Apple or Google identity: the provider's stable user id (`sub`) in `user_identities`. */
final class Identities
{
    public const APPLE  = 'apple';
    public const GOOGLE = 'google';

    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    /** The account linked to [subject] at [provider], or null. */
    public function findUser(string $provider, string $subject): ?array
    {
        $row = $this->db->table('user_identities')->select('user_id')
            ->where('provider', $provider)->where('subject', $subject)->get()->getRowArray();

        return $row === null ? null : (new Users())->find((int) $row['user_id']);
    }

    public function link(int $userId, string $provider, string $subject, ?string $email): void
    {
        $this->db->table('user_identities')->insert([
            'user_id'    => $userId,
            'provider'   => $provider,
            'subject'    => $subject,
            'email'      => $email !== null ? Users::normaliseEmail($email) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Whether [userId] has an identity at [provider] with [subject] (re-sign-in before deleting the account). */
    public function belongsTo(int $userId, string $provider, string $subject): bool
    {
        return $this->db->table('user_identities')->where('user_id', $userId)
            ->where('provider', $provider)->where('subject', $subject)->countAllResults() > 0;
    }
}
