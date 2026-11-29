<?php

namespace Tests\Support;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use Webweaver\Core\Libraries\Auth\CurrentUser;
use Webweaver\Core\Libraries\Mail\MemoryMailSender;
use Webweaver\Core\Routes;

/**
 * Feature tests against MySQL: the core's migrations run once per test run, and each test starts from empty tables
 * (as WoofPilot: deleting rows is milliseconds, migrating again is seconds). The core's routes sit under /v1, as in an
 * app, with English and Dutch negotiated from Accept-Language.
 */
abstract class CoreTestCase extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'Webweaver\Core';

    protected function setUp(): void
    {
        parent::setUp();
        $this->emptyTables();
        MemoryMailSender::$sent = [];

        $app                   = config('App');
        $app->supportedLocales = ['en', 'nl'];
        $app->negotiateLocale  = true;
        $app->defaultLocale    = 'en';

        $routes = service('routes');
        $routes->resetRoutes();
        $routes->group('v1', static function ($routes): void {
            Routes::auth($routes);
            Routes::account($routes);
            Routes::files($routes);
            Routes::system($routes);
        });
        $this->routes = $routes;
    }

    /** One JSON request, as an app makes it; [token] for the bearer header. */
    protected function api(string $method, string $path, array $body = [], ?string $token = null, string $language = 'en'): TestResponse
    {
        // A fresh caller per request, as in a real one.
        Services::injectMock('currentUser', new CurrentUser());
        $headers = ['Accept-Language' => $language, 'Content-Type' => 'application/json'];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        return $this->withHeaders($headers)->withBodyFormat('json')->call($method, 'v1/' . $path, $body);
    }

    /** Asserts the status of [response] and returns its JSON body. */
    protected function expect(TestResponse $response, int $status): array
    {
        $response->assertStatus($status);

        return $this->body($response);
    }

    /** The JSON body of [response] as an array. */
    protected function body(TestResponse $response): array
    {
        return json_decode((string) $response->getJSON(), true) ?? [];
    }

    private function emptyTables(): void
    {
        $db = db_connect();
        $db->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($db->listTables() as $table) {
            if (! in_array($table, ['migrations'], true)) {
                $db->table($table)->emptyTable();
            }
        }
        $db->query('SET FOREIGN_KEY_CHECKS = 1');
    }
}
