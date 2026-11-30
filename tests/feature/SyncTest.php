<?php

namespace Tests\feature;

use Tests\Support\CoreTestCase;
use Webweaver\Core\Libraries\Sync\ChangeFeed;
use Webweaver\Core\Libraries\Sync\EditTime;
use Webweaver\Core\Libraries\Sync\SyncColumns;
use Webweaver\Core\Libraries\Sync\SyncTable;
use Webweaver\Core\Libraries\Uuid;

/** Synced writes and the changes feed, on a table made as an app's migration would make it. */
final class SyncTest extends CoreTestCase
{
    private SyncTable $notes;
    private int $erik;
    private int $dirk;

    protected function setUp(): void
    {
        parent::setUp();
        $db = db_connect();
        if (! $db->tableExists('test_notes')) {
            $forge = \Config\Database::forge();
            $forge->addField([
                'id'      => ['type' => 'CHAR', 'constraint' => 36],
                'user_id' => ['type' => 'INT', 'unsigned' => true],
                'text'    => ['type' => 'VARCHAR', 'constraint' => 100],
            ] + SyncColumns::fields());
            $forge->addKey('id', true);
            $forge->addKey(SyncColumns::changesIndex('user_id'));
            $forge->createTable('test_notes', true, ['ENGINE' => 'InnoDB']);
        }
        $this->notes = new SyncTable('test_notes', 'note');
        $this->erik  = $this->user('erik@example.com');
        $this->dirk  = $this->user('dirk@example.com');
    }

    private function user(string $email): int
    {
        $body = $this->expect($this->api('POST', 'auth/register', ['email' => $email, 'password' => 'cask and label 2026 lasanta']), 201);

        return (int) db_connect()->table('users')->where('public_id', $body['user']['id'])->get()->getRowArray()['id'];
    }

    private function feed(): ChangeFeed
    {
        return (new ChangeFeed())->source($this->notes, static fn (array $row): array => [
            'id' => $row['id'], 'text' => $row['text'], 'editedAt' => EditTime::iso($row['edited_at']),
        ]);
    }

    /** The feed as it will be once everything written now has settled. */
    private function since(int $user, ?string $cursor, int $limit = 500): ?array
    {
        return $this->feed()->since($user, $cursor, $limit, microtime(true) + 10);
    }

    public function testCreateResendNewerAndOlderEdits(): void
    {
        $id = Uuid::v4();
        $this->assertSame(SyncTable::CREATED, $this->notes->put($id, $this->erik, '2026-11-29 18:00:00.000', ['text' => 'Lasanta 12'])['result']);
        // Sent again after a lost answer: the same result.
        $again = $this->notes->put($id, $this->erik, '2026-11-29 18:00:00.000', ['text' => 'Lasanta 12']);
        $this->assertSame(SyncTable::UPDATED, $again['result']);
        $this->assertSame('Lasanta 12', $again['row']['text']);
        $this->assertSame(1, db_connect()->table('test_notes')->countAllResults());

        // A newer edit wins.
        $this->assertSame('Lasanta 12 jaar', $this->notes->put($id, $this->erik, '2026-11-29 18:05:00.000', ['text' => 'Lasanta 12 jaar'])['row']['text']);

        // An older offline edit arriving late changes nothing and gets the current row.
        $stale = $this->notes->put($id, $this->erik, '2026-11-29 18:01:00.000', ['text' => 'old offline edit']);
        $this->assertSame(SyncTable::STALE, $stale['result']);
        $this->assertSame('Lasanta 12 jaar', $stale['row']['text']);
    }

    public function testTheOwnerComesFromTheCallerNotTheFields(): void
    {
        $id = Uuid::v4();
        $this->notes->put($id, $this->erik, '2026-11-29 18:00:00.000', ['text' => 'mine', 'user_id' => $this->dirk, 'updated_at' => '2000-01-01']);
        $row = db_connect()->table('test_notes')->where('id', $id)->get()->getRowArray();
        $this->assertSame($this->erik, (int) $row['user_id']);
        $this->assertStringStartsNotWith('2000', $row['updated_at']);
    }

    public function testAnotherAccountCantWriteOrDeleteTheRow(): void
    {
        $id = Uuid::v4();
        $this->notes->put($id, $this->erik, '2026-11-29 18:00:00.000', ['text' => 'Erik']);
        $this->assertSame(['result' => SyncTable::ID_TAKEN, 'row' => null], $this->notes->put($id, $this->dirk, '2026-11-29 19:00:00.000', ['text' => 'Dirk']));
        $this->assertSame(SyncTable::NOT_OWNER, $this->notes->delete($id, $this->dirk));
        $this->assertSame('Erik', db_connect()->table('test_notes')->where('id', $id)->get()->getRowArray()['text']);
    }

    public function testDeleteLeavesAMarkerAndIsFinal(): void
    {
        $id     = Uuid::v4();
        $before = [];
        $this->notes->put($id, $this->erik, '2026-11-29 18:00:00.000', ['text' => 'to go']);
        $this->assertSame(SyncTable::DELETED, $this->notes->delete($id, $this->erik, static function (array $row) use (&$before): void {
            $before[] = $row['text'];
        }));
        $this->assertSame(['to go'], $before);
        $this->assertSame(0, db_connect()->table('test_notes')->countAllResults());
        $this->assertTrue($this->notes->isDeleted($id));

        // Deleting again, or deleting what never existed: nothing to do.
        $this->assertSame(SyncTable::MISSING, $this->notes->delete($id, $this->erik));
        $this->assertSame(SyncTable::MISSING, $this->notes->delete(Uuid::v4(), $this->erik));
        $this->assertSame(SyncTable::MISSING, $this->notes->delete('not-a-uuid', $this->erik));

        // A save that waited in a queue never brings it back.
        $this->assertSame(['result' => SyncTable::GONE, 'row' => null], $this->notes->put($id, $this->erik, '2026-11-29 19:00:00.000', ['text' => 'back?']));
    }

    public function testTheFeedGivesOwnChangesAndDeletesInOrder(): void
    {
        $a = Uuid::v4();
        $b = Uuid::v4();
        $this->notes->put($a, $this->erik, '2026-11-29 18:00:00.000', ['text' => 'A']);
        $this->notes->put($b, $this->erik, '2026-11-29 18:00:01.000', ['text' => 'B']);
        $this->notes->put(Uuid::v4(), $this->dirk, '2026-11-29 18:00:02.000', ['text' => 'Dirk only']);

        $first = $this->since($this->erik, null);
        $this->assertSame([['type' => 'note', 'id' => $a, 'text' => 'A', 'editedAt' => '2026-11-29T18:00:00.000Z'], ['type' => 'note', 'id' => $b, 'text' => 'B', 'editedAt' => '2026-11-29T18:00:01.000Z']], $first['items']);
        $this->assertFalse($first['more']);

        // Nothing new: nothing again, and the same cursor.
        $none = $this->since($this->erik, $first['cursor']);
        $this->assertSame([], $none['items']);
        $this->assertSame($first['cursor'], $none['cursor']);

        // A changed row and a deleted one come next, once each.
        $this->notes->put($a, $this->erik, '2026-11-29 18:10:00.000', ['text' => 'A2']);
        $this->notes->delete($b, $this->erik);
        $next = $this->since($this->erik, $first['cursor']);
        $this->assertSame([['type' => 'note', 'id' => $a, 'text' => 'A2', 'editedAt' => '2026-11-29T18:10:00.000Z'], ['type' => 'note', 'id' => $b, 'deleted' => true]], $next['items']);
        $this->assertSame([], $this->since($this->erik, $next['cursor'])['items']);
    }

    public function testFreshChangesWaitUntilTheyHaveSettled(): void
    {
        $this->notes->put(Uuid::v4(), $this->erik, '2026-11-29 18:00:00.000', ['text' => 'just now']);
        $now = $this->feed()->since($this->erik, null, 500, microtime(true));
        $this->assertSame([], $now['items']);
        // The cursor didn't move past it, so it comes on the next call.
        $this->assertCount(1, $this->since($this->erik, $now['cursor'])['items']);
    }

    public function testPagesNeverRepeatAndAlwaysMoveOn(): void
    {
        $ids = [];
        for ($i = 0; $i < 5; $i++) {
            $ids[] = $id = Uuid::v4();
            $this->notes->put($id, $this->erik, '2026-11-29 18:00:00.000', ['text' => 'note ' . $i]);
        }
        $seen   = [];
        $cursor = null;
        $pages  = 0;
        do {
            $page   = $this->since($this->erik, $cursor, 2);
            $seen   = array_merge($seen, array_column($page['items'], 'id'));
            $cursor = $page['cursor'];
            $pages++;
        } while ($page['more'] && $pages < 10);

        $this->assertSame(3, $pages);
        $this->assertCount(5, $seen);
        $this->assertEqualsCanonicalizing($ids, $seen);
    }

    public function testAnOldOrBrokenCursorAsksForARestore(): void
    {
        $old = ChangeFeed::encode(EditTime::serverNow(microtime(true) - 181 * 86400), Uuid::v4());
        $this->assertNull($this->since($this->erik, $old));
        $this->assertNull($this->since($this->erik, 'garbage!'));
        $this->assertNotNull($this->since($this->erik, ''));
    }

    public function testMarkersGoWithTheAccountAndAfterTheirTime(): void
    {
        $id = Uuid::v4();
        $this->notes->put($id, $this->erik, '2026-11-29 18:00:00.000', ['text' => 'x']);
        $this->notes->delete($id, $this->erik);
        db_connect()->table('sync_tombstones')->update(['updated_at' => EditTime::serverNow(microtime(true) - 181 * 86400)]);
        command('webweaver:cleanup');
        $this->assertSame(0, db_connect()->table('sync_tombstones')->countAllResults());

        $other = Uuid::v4();
        $this->notes->put($other, $this->dirk, '2026-11-29 18:00:00.000', ['text' => 'y']);
        $this->notes->delete($other, $this->dirk);
        $token = $this->expect($this->api('POST', 'auth/login', ['email' => 'dirk@example.com', 'password' => 'cask and label 2026 lasanta']), 200)['token'];
        $this->api('DELETE', 'account', ['password' => 'cask and label 2026 lasanta'], $token)->assertStatus(202);
        $this->assertSame(0, db_connect()->table('sync_tombstones')->countAllResults());
    }

    /** A write that failed (here: a column that doesn't exist) leaves the connection clean: the next write is stored. */
    public function testAFailedWriteDoesNotSwallowTheNext(): void
    {
        try {
            $this->notes->put(Uuid::v4(), $this->erik, '2026-11-30 10:00:00.000', ['text' => 'x', 'nope' => 1]);
            $this->fail('no exception');
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException) {
        }

        $id = Uuid::v4();
        $this->assertSame(SyncTable::CREATED, $this->notes->put($id, $this->erik, '2026-11-30 10:00:00.000', ['text' => 'kept'])['result']);
        $this->assertSame(1, db_connect()->table('test_notes')->where('id', $id)->countAllResults());
    }
}
