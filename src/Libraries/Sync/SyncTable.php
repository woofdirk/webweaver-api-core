<?php

namespace Webweaver\Core\Libraries\Sync;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use Webweaver\Core\Libraries\Uuid;

/**
 * Writes from the phone's queue to one synced table of an app, safe to send again (Cask & Label spec 03 §3–4):
 *
 * - `put`: creates the row or replaces it with the full new state. The newest edit by `editedAt` wins; an older one
 *   changes nothing and is answered with the current row (`stale`). An id deleted before answers `gone`. An id of
 *   another account's row answers `id_taken`.
 * - `delete`: removes the row and leaves a delete marker in `sync_tombstones` (type, id, owner, time), so the owner's
 *   other devices learn about it through the changes feed. Content goes at once; markers go after
 *   `tombstoneDays` (`php spark webweaver:cleanup`).
 *
 * Rights beyond "the owner writes their own row" (groups, readable bottles, …) are the app's to check before calling.
 * The table needs `SyncColumns::fields()`.
 */
class SyncTable
{
    public const CREATED  = 'created';
    public const UPDATED  = 'updated';
    public const STALE    = 'stale';
    public const GONE     = 'gone';
    public const ID_TAKEN = 'id_taken';

    public const DELETED   = 'deleted';
    public const MISSING   = 'missing';
    public const NOT_OWNER = 'not_owner';

    private BaseConnection $db;

    /**
     * @param string $type        the kind of row in the changes feed and in delete markers (`bottle`, `tasting`)
     * @param string $ownerColumn the column with the owner's user number
     */
    public function __construct(public readonly string $table, public readonly string $type, public readonly string $ownerColumn = 'user_id')
    {
        $this->db = db_connect();
    }

    /**
     * @param array<string, mixed> $fields the row's own columns, already checked and cleaned by the app
     *
     * @return array{result: string, row: array|null}
     */
    public function put(string $id, int $userId, string $editedAt, array $fields): array
    {
        if (! Uuid::isValid($id)) {
            throw new \InvalidArgumentException('Not a UUID: ' . $id);
        }
        foreach (['id', $this->ownerColumn, 'created_at', 'edited_at', 'updated_at'] as $column) {
            unset($fields[$column]);
        }

        for ($attempt = 1; ; $attempt++) {
            $this->db->transException(true)->transStart();

            try {
                $result = $this->putLocked($id, $userId, $editedAt, $fields);
                $this->db->transComplete();

                return $result;
            } catch (DatabaseException $e) {
                // The failed statement leaves the connection's transactions marked failed (strict mode): without this
                // reset the next try, and any later write on this connection, would roll back without a word.
                $this->db->resetTransStatus();
                // Two first writes of the same new id at once: the second one finds the row on its next try.
                if ($attempt >= 2) {
                    throw $e;
                }
            } finally {
                $this->db->transException(false);
            }
        }
    }

    /**
     * @param (callable(array): void)|null $beforeDelete runs inside the transaction with the row, for the app's own
     *                                                   dependent rows and files
     *
     * @return string DELETED, MISSING (also when it was deleted before) or NOT_OWNER
     */
    public function delete(string $id, int $userId, ?callable $beforeDelete = null): string
    {
        if (! Uuid::isValid($id)) {
            return self::MISSING;
        }
        $this->db->transException(true)->transStart();

        try {
            $row = $this->lockRow($id);
            if ($row === null) {
                $this->db->transComplete();

                return self::MISSING;
            }
            if ((int) $row[$this->ownerColumn] !== $userId) {
                $this->db->transComplete();

                return self::NOT_OWNER;
            }
            if ($beforeDelete !== null) {
                $beforeDelete($row);
            }
            $this->db->table($this->table)->where('id', $id)->delete();
            $now = EditTime::serverNow();
            $this->db->table('sync_tombstones')->insert([
                'id' => $id, 'type' => $this->type, 'user_id' => $userId, 'deleted_at' => $now, 'updated_at' => $now,
            ]);
            $this->db->transComplete();

            return self::DELETED;
        } finally {
            $this->db->transException(false);
        }
    }

    /** Whether [id] was deleted (a marker exists). */
    public function isDeleted(string $id): bool
    {
        return $this->db->table('sync_tombstones')->where('id', $id)->countAllResults() > 0;
    }

    private function putLocked(string $id, int $userId, string $editedAt, array $fields): array
    {
        if ($this->isDeleted($id)) {
            return ['result' => self::GONE, 'row' => null];
        }
        $now = EditTime::serverNow();
        $row = $this->lockRow($id);
        if ($row === null) {
            $this->db->table($this->table)->insert($fields + [
                'id'               => $id,
                $this->ownerColumn => $userId,
                'created_at'       => $now,
                'edited_at'        => $editedAt,
                'updated_at'       => $now,
            ]);

            return ['result' => self::CREATED, 'row' => $this->lockRow($id)];
        }
        if ((int) $row[$this->ownerColumn] !== $userId) {
            return ['result' => self::ID_TAKEN, 'row' => null];
        }
        // An older edit than the stored one changes nothing (an offline edit arriving late). The same time again is
        // a resend: written again, which changes nothing either. Both are `Y-m-d H:i:s.v`, so text order is time order.
        if (strcmp((string) $row['edited_at'], $editedAt) > 0) {
            return ['result' => self::STALE, 'row' => $row];
        }
        $this->db->table($this->table)->where('id', $id)->update($fields + ['edited_at' => $editedAt, 'updated_at' => $now]);

        return ['result' => self::UPDATED, 'row' => $this->lockRow($id)];
    }

    private function lockRow(string $id): ?array
    {
        return $this->db->query('SELECT * FROM ' . $this->db->protectIdentifiers($this->table, true) . ' WHERE id = ? FOR UPDATE', [$id])->getRowArray();
    }
}
