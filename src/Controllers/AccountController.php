<?php

namespace Webweaver\Core\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Webweaver\Core\Libraries\Account\AccountDeletion;
use Webweaver\Core\Libraries\Auth\AppleSignIn;
use Webweaver\Core\Libraries\Auth\GoogleSignIn;
use Webweaver\Core\Libraries\Auth\Identities;
use Webweaver\Core\Libraries\Auth\PasswordHasher;

/**
 * `DELETE /account` (Cask & Label spec 02 §3): proves it's the owner, then deletes the account in the background.
 *
 * Proof, whichever way the account signs in:
 * - email and password: `{password}`;
 * - Apple: `{identityToken, nonce, authorizationCode}` from a new Sign in with Apple. The code is swapped for a token
 *   at Apple and revoked, which Apple requires; a failure there is logged and doesn't stop the deletion;
 * - Google: `{idToken, nonce}` from a new Google sign-in.
 *
 * Answers `202 {deleted: true}`: the sessions have ended and the data is going (a short pass runs at once, the cron
 * does the rest). `403 reauth_failed` when the proof doesn't match this account.
 */
class AccountController extends ApiController
{
    public function delete(): ResponseInterface
    {
        $user  = service('currentUser')->get();
        $input = $this->input();
        $apple = null;

        if (isset($input['password'])) {
            $proved = ($user['password_hash'] ?? '') !== '' && PasswordHasher::verify((string) $input['password'], $user['password_hash']);
        } elseif (isset($input['identityToken'])) {
            $claims = AppleSignIn::verify((string) $input['identityToken'], (string) ($input['nonce'] ?? ''));
            $proved = $claims !== null && (new Identities())->belongsTo((int) $user['id'], Identities::APPLE, (string) $claims['sub']);
            $apple  = $proved ? (string) ($input['authorizationCode'] ?? '') : null;
        } elseif (isset($input['idToken'])) {
            $claims = GoogleSignIn::verify((string) $input['idToken'], (string) ($input['nonce'] ?? ''));
            $proved = $claims !== null && (new Identities())->belongsTo((int) $user['id'], Identities::GOOGLE, (string) $claims['sub']);
        } else {
            $proved = false;
        }
        if (! $proved) {
            return $this->fail(403, 'reauth_failed');
        }

        $deletion = new AccountDeletion();
        $job      = $deletion->start($user, AccountDeletion::APP, substr($this->locale(), 0, 2));
        if ($apple !== null) {
            service('appleRevoker')->revokeWithAuthorizationCode($apple);
        }
        $deletion->run((float) config('WebweaverCore')->deletionRequestSeconds, $job);

        return $this->json(['deleted' => true], 202);
    }
}
