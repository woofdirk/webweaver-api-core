<?php

namespace Webweaver\Core\Libraries\Sync;

/**
 * The columns every synced table of an app needs, for its migration:
 *
 * ```php
 * $this->forge->addField(['id' => ['type' => 'CHAR', 'constraint' => 36], 'user_id' => [...], ...] + SyncColumns::fields());
 * $this->forge->addKey('id', true);
 * $this->forge->addKey(SyncColumns::changesIndex('user_id'));
 * ```
 *
 * `id`: the UUID the phone made. `edited_at`: when it was changed on the phone (who wins). `updated_at`: when the
 * server stored it (the changes feed's order), in microseconds.
 */
final class SyncColumns
{
    public static function fields(): array
    {
        return [
            'created_at' => ['type' => 'DATETIME', 'constraint' => 6],
            'edited_at'  => ['type' => 'DATETIME', 'constraint' => 3],
            'updated_at' => ['type' => 'DATETIME', 'constraint' => 6],
        ];
    }

    /** The index the changes feed reads by: the owner, then (updated_at, id). */
    public static function changesIndex(string $ownerColumn): array
    {
        return [$ownerColumn, 'updated_at', 'id'];
    }
}
