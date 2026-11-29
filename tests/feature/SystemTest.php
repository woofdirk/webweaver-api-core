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

    public function testThrottleLimitsPerRouteWithRetryAfter(): void
    {
        config('WebweaverCore')->throttleInTests = true;
        cache()->clean();
        try {
            for ($i = 0; $i < 60; $i++) {
                $this->api('GET', 'version')->assertStatus(200);
            }
            $limited = $this->api('GET', 'version');
        $limited->assertStatus(429);
            $this->assertSame('rate_limited', $this->body($limited)['error']);
            $this->assertGreaterThan(0, (int) $limited->response()->getHeaderLine('Retry-After'));
        } finally {
            config('WebweaverCore')->throttleInTests = false;
            cache()->clean();
        }
    }
}
