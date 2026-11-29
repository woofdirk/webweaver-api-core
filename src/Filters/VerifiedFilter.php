<?php

namespace Webweaver\Core\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Webweaver\Core\Libraries\Http\ApiError;

/**
 * After bearerAuth on the app's data routes: an email account must have confirmed its address
 * (`403 verify_required`). Apple and Google accounts are confirmed when they're made.
 */
class VerifiedFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user = service('currentUser')->get();
        if ($user === null || $user['email_verified_at'] !== null) {
            return null;
        }

        return ApiError::respond(service('response'), 403, 'verify_required');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
