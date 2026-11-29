<?php

namespace Webweaver\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Webweaver\Core\Libraries\Http\ApiError;

/**
 * `X-Migrate-Secret` must match SYSTEM_MIGRATE_TOKEN from .env, for POST /system/migrate (the deploy script runs the
 * migrations over HTTP, as on WoofPilot's FTP host). Fails closed: no secret configured means nobody gets in.
 */
class MigrateAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $configured = (string) env('SYSTEM_MIGRATE_TOKEN');
        if ($configured === '') {
            return ApiError::respond(service('response'), 503, 'migrate_not_configured');
        }
        $provided = $request->getHeaderLine('X-Migrate-Secret');
        if ($provided === '' || ! hash_equals($configured, $provided)) {
            return ApiError::respond(service('response'), 401, 'migrate_secret_invalid');
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
