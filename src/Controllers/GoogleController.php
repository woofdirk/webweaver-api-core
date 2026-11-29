<?php

namespace Webweaver\Core\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Webweaver\Core\Libraries\Auth\GoogleSignIn;
use Webweaver\Core\Libraries\Auth\Identities;

/**
 * `POST /auth/google {idToken, nonce, deviceName?}` → `{user, token, expiresAt, isNew}`. Google's email is kept with
 * the identity only; the account itself gets no email and no password, as with Apple.
 */
class GoogleController extends AuthController
{
    public function signIn(): ResponseInterface
    {
        $input  = $this->input();
        $claims = GoogleSignIn::verify((string) ($input['idToken'] ?? ''), (string) ($input['nonce'] ?? ''));

        return $claims === null ? $this->fail(401, 'sign_in_failed') : $this->signInWithIdentity(Identities::GOOGLE, $claims);
    }
}
