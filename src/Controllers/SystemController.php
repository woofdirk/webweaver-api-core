<?php

namespace Webweaver\Core\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

/** Which server answers, and running the migrations from the deploy script (the host has no SSH for deploys). */
class SystemController extends ApiController
{
    public function version(): ResponseInterface
    {
        $config = config('WebweaverCore');
        $stamp  = $config->buildStamp();

        return $this->json([
            'server'     => $config->serverVersion,
            'build'      => $stamp['build'] ?? 'dev',
            'deployedAt' => $stamp['deployedAt'] ?? null,
            'api'        => 'v1',
        ]);
    }

    /** All pending migrations of all namespaces: the core's and the app's. */
    public function migrate(): ResponseInterface
    {
        $runner = service('migrations');
        $runner->setNamespace(null);
        // All groups: one database per app, and tests run on the `tests` group rather than `default`.
        $before = array_map(static fn ($row) => $row->version, $runner->getHistory(''));
        try {
            $runner->latest();
        } catch (\Throwable $e) {
            log_message('critical', 'migration-failed: {message}', ['message' => $e->getMessage()]);

            return $this->fail(500, 'migrate_failed');
        }
        $ran = array_values(array_diff(array_map(static fn ($row) => $row->version, $runner->getHistory('')), $before));

        return $this->json(['ran' => $ran]);
    }
}
