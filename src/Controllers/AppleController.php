<?php

namespace Webweaver\Core\Controllers;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use Webweaver\Core\Libraries\Auth\AppleSignIn;
use Webweaver\Core\Libraries\Auth\Identities;
use Webweaver\Core\Libraries\Auth\Users;

/**
 * `POST /auth/apple {identityToken, nonce, deviceName?}` → `{user, token, expiresAt, isNew}`. A new account has no
 * email and no password (the iOS app asks Apple for no email) and counts as confirmed. An Apple identity is never
 * linked to an existing email account by its address: that would let a matching address take over an account.
 * The app makes its own profile (name, 18+) when `isNew` is true.
 */
class AppleController extends AuthController
{
    public function signIn(): ResponseInterface
    {
        $input  = $this->input();
        $claims = AppleSignIn::verify((string) ($input['identityToken'] ?? ''), (string) ($input['nonce'] ?? ''));
        if ($claims === null) {
            return $this->fail(401, 'sign_in_failed');
        }

        $identities = new Identities();
        $subject    = (string) $claims['sub'];
        $user       = $identities->findUser(Identities::APPLE, $subject);
        $isNew      = $user === null;
        if ($isNew) {
            $db = db_connect();
            try {
                $db->transException(true)->transStart();
                $user = (new Users())->create(null, null, $this->locale(), true);
                $identities->link((int) $user['id'], Identities::APPLE, $subject, isset($claims['email']) ? (string) $claims['email'] : null);
                $db->transComplete();
            } catch (DatabaseException) {
                // Two sign-ins at once for the same new Apple id: the other one made the account.
                $user  = $identities->findUser(Identities::APPLE, $subject);
                $isNew = false;
                if ($user === null) {
                    return $this->fail(500, 'server_error', null, ['id' => 'apple-link']);
                }
            } finally {
                $db->transException(false);
            }
        }

        return $this->signedIn($user, 200, ['isNew' => $isNew]);
    }
}
