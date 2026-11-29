<?php

namespace Webweaver\Core\Libraries\Sync;

use CodeIgniter\Database\BaseConnection;

/**
 * "What changed for me since …" (Cask & Label `GET /me/changes`, spec 03 §6): the owner's own rows of the app's
 * synced tables, and the owner's delete markers, in the order the server stored them.
 *
 * - The cursor is exact: the (updated_at, id) of the last item handed out, so nothing comes twice and pages always
 *   move on.
 * - Only changes at least `settleSeconds` old are handed out. A write that commits a moment after a later one can
 *   then never be skipped. (This replaces the spec's "2 seconds overlap": with pages, an overlap could hand out the
 *   same page forever when many rows were stored within those seconds.)
 * - A cursor older than the markers are kept answers `reset_required`: the device restores instead.
 */
class ChangeFeed
{
    private BaseConnection $db;

    /** @var list<array{table: SyncTable, map: callable(array): array}> */
    private array $sources = [];

    public function __construct()
    {
        $this->db = db_connect();
    }

    /** Adds a synced table; [map] turns one of its rows into the API's item (without `type`, which is added). */
    public function source(SyncTable $table, callable $map): self
    {
        $this->sources[] = ['table' => $table, 'map' => $map];

        return $this;
    }

    /**
     * @return array{items: list<array>, cursor: string, more: bool}|null null = reset required
     */
    public function since(int $userId, ?string $cursor, int $limit = 500, ?float $now = null): ?array
    {
        $config = config('WebweaverCore');
        $now    = $now ?? microtime(true);
        $after  = $cursor !== null && $cursor !== '' ? self::decode($cursor) : ['', ''];
        if ($after === null) {
            return null;
        }
        if ($after[0] !== '' && strcmp($after[0], EditTime::serverNow($now - $config->tombstoneDays * 86400)) < 0) {
            return null;
        }
        $settled = EditTime::serverNow($now - $config->settleSeconds);

        $candidates = [];
        foreach ($this->sources as $source) {
            $table = $source['table'];
            foreach ($this->page($table->table, $table->ownerColumn, $userId, $after, $settled, $limit + 1) as $row) {
                $candidates[] = [$row['updated_at'], $row['id'], ['type' => $table->type] + ($source['map'])($row)];
            }
        }
        foreach ($this->page('sync_tombstones', 'user_id', $userId, $after, $settled, $limit + 1) as $row) {
            $candidates[] = [$row['updated_at'], $row['id'], ['type' => $row['type'], 'id' => $row['id'], 'deleted' => true]];
        }
        usort($candidates, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $more  = count($candidates) > $limit;
        $page  = array_slice($candidates, 0, $limit);
        $last  = $page === [] ? $after : [end($page)[0], end($page)[1]];

        return ['items' => array_column($page, 2), 'cursor' => self::encode($last[0], $last[1]), 'more' => $more];
    }

    private function page(string $table, string $owner, int $userId, array $after, string $settled, int $limit): array
    {
        $query = $this->db->table($table)->where($owner, $userId)->where('updated_at <=', $settled);
        if ($after[0] !== '') {
            $query->groupStart()
                ->where('updated_at >', $after[0])
                ->orGroupStart()->where('updated_at', $after[0])->where('id >', $after[1])->groupEnd()
                ->groupEnd();
        }

        return $query->orderBy('updated_at', 'ASC')->orderBy('id', 'ASC')->limit($limit)->get()->getResultArray();
    }

    /** Opaque to the apps. An empty position means "from the start". */
    public static function encode(string $updatedAt, string $id): string
    {
        return rtrim(strtr(base64_encode($updatedAt . '|' . $id), '+/', '-_'), '=');
    }

    /** @return array{string, string}|null */
    public static function decode(string $cursor): ?array
    {
        $raw = base64_decode(strtr($cursor, '-_', '+/'), true);
        if ($raw === false || preg_match('/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\.\d{6})?\|([0-9a-f-]{36})?$/', $raw, $m) !== 1) {
            return null;
        }

        return [$m[1] ?? '', $m[2] ?? ''];
    }
}
