<?php

namespace Webweaver\Core\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Webweaver\Core\Libraries\Auth\AppleSignIn;
use Webweaver\Core\Libraries\Auth\Identities;

/**
 * `POST /auth/apple {identityToken, nonce, deviceName?}` → `{user, token, expiresAt, isNew}`. The iOS app asks Apple
 * for no email, so a new account usually has none.
 */
class AppleController extends AuthController
{
    public function signIn(): ResponseInterface
    {
        $input  = $this->input();
        $claims = AppleSignIn::verify((string) ($input['identityToken'] ?? ''), (string) ($input['nonce'] ?? ''));

        return $claims === null ? $this->fail(401, 'sign_in_failed') : $this->signInWithIdentity(Identities::APPLE, $claims);
    }
}
