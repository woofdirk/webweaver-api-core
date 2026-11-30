<?php

namespace Webweaver\Core\Libraries\Files;

use CodeIgniter\Database\BaseConnection;
use Webweaver\Core\Libraries\Uuid;

/**
 * Private files of an app (Cask & Label: label, back-label and box photos), stored outside the web folder under names
 * the server picks: `<filesPath>/<first 2 characters of the id>/<id>`. One row per file in `files` (owner, type, size,
 * SHA-256). Who may upload or see a file is the app's rule (Cask & Label `R-FIL-1`, `R-FIL-2`): the app checks it, then
 * calls [put] or hands out a [signedUrl]. Nobody reaches a file without a signed link (FileController).
 */
class FileStore
{
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    /**
     * Stores [bytes] as file [fileId] of account [userId], replacing that account's earlier version. The bytes must
     * already have passed [FileUpload::check]. Returns null, or `id_taken` when the id belongs to another account's file.
     *
     * @return array{error: string|null, sha256: string|null}
     */
    public function put(string $fileId, int $userId, string $bytes, string $contentType): array
    {
        if (! Uuid::isValid($fileId)) {
            return ['error' => 'invalid_field', 'sha256' => null];
        }
        $existing = $this->find($fileId);
        if ($existing !== null && ($existing['user_id'] === null || (int) $existing['user_id'] !== $userId)) {
            return ['error' => 'id_taken', 'sha256' => null];
        }

        $path = $this->path($fileId);
        if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0750, true) && ! is_dir(dirname($path))) {
            throw new \RuntimeException('Could not make the folder for ' . $fileId);
        }
        // Atomic: a reader never sees half a file, and a failed write leaves the old one.
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, $bytes, LOCK_EX) !== strlen($bytes) || ! rename($tmp, $path)) {
            @unlink($tmp);

            throw new \RuntimeException('Could not write ' . $fileId);
        }
        @chmod($path, 0640);

        $sha = hash('sha256', $bytes);
        $now = date('Y-m-d H:i:s');
        $row = ['content_type' => $contentType, 'size' => strlen($bytes), 'sha256' => $sha, 'updated_at' => $now];
        if ($existing === null) {
            $this->db->table('files')->insert($row + ['public_id' => $fileId, 'user_id' => $userId, 'created_at' => $now]);
        } else {
            $this->db->table('files')->where('id', $existing['id'])->update($row);
        }

        return ['error' => null, 'sha256' => $sha];
    }

    /** The file's row (`public_id`, `user_id`, `content_type`, `size`, `sha256`, …), or null. */
    public function find(string $fileId): ?array
    {
        return Uuid::isValid($fileId) ? $this->db->table('files')->where('public_id', $fileId)->get()->getRowArray() : null;
    }

    /** The file's bytes on disk, or null when they're missing. */
    public function read(string $fileId): ?string
    {
        $path = $this->path($fileId);
        $data = is_file($path) ? file_get_contents($path) : false;

        return $data === false ? null : $data;
    }

    /** Deletes the file and its row; true when there was one. */
    public function delete(string $fileId): bool
    {
        $row = $this->find($fileId);
        if ($row === null) {
            return false;
        }
        @unlink($this->path($fileId));
        $this->db->table('files')->where('id', $row['id'])->delete();

        return true;
    }

    /**
     * The file stays when its owner's account is deleted: the app keeps it for others and deletes it itself once nobody
     * needs it. A released file has no owner, so nobody can replace it with `put`. True when there was one.
     */
    public function release(string $fileId): bool
    {
        $row = $this->find($fileId);
        if ($row === null) {
            return false;
        }
        $this->db->table('files')->where('id', $row['id'])->update(['user_id' => null]);

        return true;
    }

    /** For account deletion: up to [limit] files of [userId] (disk and rows); released files aren't theirs any more. */
    public function deleteUserBatch(int $userId, int $limit): int
    {
        $rows = $this->db->table('files')->select('id, public_id')->where('user_id', $userId)->limit($limit)->get()->getResultArray();
        foreach ($rows as $row) {
            @unlink($this->path($row['public_id']));
            $this->db->table('files')->where('id', $row['id'])->delete();
        }

        return count($rows);
    }

    /**
     * A link to the file that works without a bearer token (image loaders can use it as is) until it expires:
     * `<baseURL><filesRoute>/<id>?exp=<unix time>&sig=<HMAC>`.
     *
     * @return array{url: string, expiresAt: string}
     */
    public function signedUrl(string $fileId, ?int $now = null): array
    {
        $config  = config('WebweaverCore');
        $expires = ($now ?? time()) + $config->fileLinkSeconds;
        $base    = rtrim(config('App')->baseURL, '/') . '/' . trim($config->filesRoute, '/');

        return [
            'url'       => $base . '/' . $fileId . '?exp=' . $expires . '&sig=' . self::signature($fileId, $expires),
            'expiresAt' => gmdate('Y-m-d\TH:i:s.000\Z', $expires),
        ];
    }

    /** Whether [sig] is the signature of [fileId] until [expires] (not whether it has expired). */
    public static function validSignature(string $fileId, int $expires, string $sig): bool
    {
        return hash_equals(self::signature($fileId, $expires), $sig);
    }

    private static function signature(string $fileId, int $expires): string
    {
        $key = (string) env('FILES_SIGNING_KEY');
        if ($key === '') {
            throw new \RuntimeException('FILES_SIGNING_KEY is not set in .env');
        }

        return rtrim(strtr(base64_encode(hash_hmac('sha256', $fileId . '|' . $expires, $key, true)), '+/', '-_'), '=');
    }

    private function path(string $fileId): string
    {
        $root = config('WebweaverCore')->filesPath ?: WRITEPATH . 'files';

        return rtrim($root, '/') . '/' . substr($fileId, 0, 2) . '/' . $fileId;
    }
}
