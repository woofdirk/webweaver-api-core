<?php

namespace Webweaver\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Webweaver\Core\Libraries\Auth\Sessions;
use Webweaver\Core\Libraries\Http\ApiError;

/** `Authorization: Bearer <token>` → the caller in `service('currentUser')`, or `401 invalid_token`. */
class BearerAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $raw     = Sessions::bearer($request->getHeaderLine('Authorization'));
        $session = $raw !== null ? (new Sessions())->resolve($raw) : null;
        if ($session === null) {
            return ApiError::respond(service('response'), 401, 'invalid_token');
        }
        service('currentUser')->set($session['user'], $session['tokenId']);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
