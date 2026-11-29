<?php

namespace Webweaver\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Webweaver\Core\Libraries\Http\ApiError;

/**
 * Rate limits with CodeIgniter's Throttler (token bucket in the cache): `throttle:<capacity>,<seconds>[,<bucket>]`,
 * default 10 per 60 s. Per account when it runs after bearerAuth, otherwise per client address. The bucket is the
 * route's path, or the name given as third argument, so that routes with an id in the path share one limit instead
 * of one per id (as WoofPilot since 3 Oct 2026). `429 rate_limited` with `Retry-After` in seconds.
 */
class ThrottleFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (ENVIRONMENT === 'testing' && ! config('WebweaverCore')->throttleInTests) {
            return null;
        }
        $capacity = isset($arguments[0]) ? (int) $arguments[0] : 10;
        $seconds  = isset($arguments[1]) ? (int) $arguments[1] : 60;
        $bucket   = isset($arguments[2]) ? 'bucket:' . $arguments[2] : $request->getMethod() . ' ' . $request->getUri()->getPath();
        $caller   = service('currentUser')->publicId() ?? 'ip:' . $request->getIPAddress();
        // Hashed: cache keys can't hold "/" or ":", which appear in paths and IPv6 addresses.
        $key = 'throttle_' . md5($caller . '|' . $bucket);

        $throttler = service('throttler');
        if ($throttler->check($key, $capacity, $seconds)) {
            return null;
        }

        return ApiError::respond(service('response'), 429, 'rate_limited')
            ->setHeader('Retry-After', (string) max(1, $throttler->getTokenTime()));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
