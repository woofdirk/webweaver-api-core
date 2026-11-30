<?php

namespace Tests\feature;

use Tests\Support\CoreTestCase;

final class SystemTest extends CoreTestCase
{
    public function testVersionIsPublic(): void
    {
        $body = $this->expect($this->api('GET', 'version'), 200);
        $this->assertSame(['server' => '0.1', 'build' => 'dev', 'deployedAt' => null, 'api' => 'v1'], $body);
    }

    public function testMigrateNeedsTheSecret(): void
    {
        $this->assertSame('migrate_secret_invalid', $this->expect($this->api('POST', 'system/migrate'), 401)['error']);
        $response = $this->withHeaders(['X-Migrate-Secret' => 'test-migrate-secret'])->call('POST', 'v1/system/migrate');
        $response->assertStatus(200);
        $this->assertSame([], $this->body($response)['ran']);
    }

    /** The answer lists what ran, also on the `tests` database group (the history used to be read for `default` only). */
    public function testMigrateListsWhatRan(): void
    {
        // Undo the newest core migration by hand, as on a host that doesn't have it yet (migrations aren't autoloaded).
        require_once __DIR__ . '/../../src/Database/Migrations/2026-11-30-400000_FilesKeptWithoutOwner.php';
        (new \Webweaver\Core\Database\Migrations\FilesKeptWithoutOwner(\Config\Database::forge('tests')))->down();
        db_connect()->table('migrations')->where('version', '2026-11-30-400000')->delete();

        $response = $this->withHeaders(['X-Migrate-Secret' => 'test-migrate-secret'])->call('POST', 'v1/system/migrate');
        $response->assertStatus(200);
        $this->assertSame(['2026-11-30-400000'], $this->body($response)['ran']);
    }

    public function testThrottleLimitsPerRouteWithRetryAfter(): void
    {
        config('WebweaverCore')->throttleInTests = true;
        cache()->clean();
        try {
            // "Forgot password" allows 5 per minute: the bucket refills one request every 12 s, so the 6th is
            // refused however slow the run. (With 60 per minute, one refill a second made this test flaky.)
            for ($i = 0; $i < 5; $i++) {
                $this->api('POST', 'auth/password/forgot', ['email' => 'nobody@example.com'])->assertStatus(202);
            }
            $limited = $this->api('POST', 'auth/password/forgot', ['email' => 'nobody@example.com']);
            $limited->assertStatus(429);
            $this->assertSame('rate_limited', $this->body($limited)['error']);
            $this->assertGreaterThan(0, (int) $limited->response()->getHeaderLine('Retry-After'));

            // Another route has its own bucket.
            $this->api('GET', 'version')->assertStatus(200);
        } finally {
            config('WebweaverCore')->throttleInTests = false;
            cache()->clean();
        }
    }
}
