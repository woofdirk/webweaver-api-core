<?php

namespace Webweaver\Core\Controllers;

use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\HTTP\ResponseInterface;
use Webweaver\Core\Libraries\Auth\AuthCodes;
use Webweaver\Core\Libraries\Auth\CommonPasswords;
use Webweaver\Core\Libraries\Auth\Identities;
use Webweaver\Core\Libraries\Auth\LoginGuard;
use Webweaver\Core\Libraries\Auth\PasswordHasher;
use Webweaver\Core\Libraries\Auth\Sessions;
use Webweaver\Core\Libraries\Auth\Users;
use Webweaver\Core\Libraries\Mail\AccountMail;

/**
 * Email and password: register, sign in and out, confirm the address, forgot and change the password. From
 * WoofPilot's AuthController, with the core's error shape. Sign in with Apple and Google: AppleController and
 * GoogleController, through signInWithIdentity().
 */
class AuthController extends ApiController
{
    public function register(): ResponseInterface
    {
        $input    = $this->input();
        $email    = Users::normaliseEmail((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $users    = new Users();

        $errors = [];
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            $errors['email'] = 'invalid_email';
        } elseif ($users->findByEmail($email) !== null) {
            $errors['email'] = 'email_taken';
        }
        if ($problem = CommonPasswords::problem($password)) {
            $errors['password'] = [$problem, ['min' => config('WebweaverCore')->passwordMinLength]];
        }
        if ($errors !== []) {
            return $this->invalid($errors);
        }

        $user = $users->create($email, PasswordHasher::hash($password), $this->locale(), false);
        // The code goes out at once; the app shows "check your email" next.
        $code = (new AuthCodes())->issue((int) $user['id'], AuthCodes::VERIFY);
        if ($code !== null) {
            (new AccountMail())->verificationCode($email, $user['locale'], $code);
        }

        return $this->signedIn($user, 201);
    }

    public function login(): ResponseInterface
    {
        $input    = $this->input();
        $email    = Users::normaliseEmail((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        // A locked email or a too busy address is refused before the password is looked at, also when it's right.
        $guard   = new LoginGuard();
        $ip      = $this->request->getIPAddress();
        $blocked = $guard->blocked($email, $ip);
        if ($blocked !== null) {
            return $this->locked($blocked['reason'] === 'account' ? 'login_locked' : 'login_address_limited', $blocked['minutes']);
        }

        $users = new Users();
        $user  = $users->findByEmail($email);
        // Always one Argon2 check, also for an unknown email, so the timing doesn't tell which it was.
        $ok = PasswordHasher::verify($password, $user['password_hash'] ?? null) && ($user['password_hash'] ?? '') !== '';
        if (! $ok) {
            $lockedFor = $guard->recordFailure($email, $ip);
            if ($lockedFor !== null && $user !== null && $guard->claimLockNotice($email)) {
                (new AccountMail())->signInLocked($user['email'], $user['locale'], $lockedFor);
            }

            return $lockedFor !== null ? $this->locked('login_locked', $lockedFor) : $this->fail(401, 'invalid_credentials');
        }
        $guard->recordSuccess($email, $ip);
        // The language of the account's mails follows the device it signs in from.
        $users->update((int) $user['id'], ['locale' => Users::shortLocale($this->locale())]);

        return $this->signedIn($users->find((int) $user['id']));
    }

    public function logout(): ResponseInterface
    {
        $raw = Sessions::bearer($this->request->getHeaderLine('Authorization'));
        if ($raw !== null) {
            (new Sessions())->revoke($raw);
        }

        return $this->response->setStatusCode(204);
    }

    /** A (new) code to confirm the account's email address. */
    public function sendVerification(): ResponseInterface
    {
        $user = service('currentUser')->get();
        if ($user['email_verified_at'] !== null || $user['email'] === null) {
            return $this->json(['verified' => $user['email_verified_at'] !== null]);
        }
        $code = (new AuthCodes())->issue((int) $user['id'], AuthCodes::VERIFY);
        if ($code === null) {
            return $this->fail(429, 'code_send_limit');
        }
        (new AccountMail())->verificationCode($user['email'], Users::shortLocale($this->locale()), $code);

        return $this->json(['sent' => true], 202);
    }

    public function verify(): ResponseInterface
    {
        $user = service('currentUser')->get();
        if ($user['email_verified_at'] !== null) {
            return $this->json(['verified' => true]);
        }
        if (! (new AuthCodes())->consume((int) $user['id'], AuthCodes::VERIFY, (string) ($this->input()['code'] ?? ''))) {
            return $this->invalid(['code' => 'code_invalid']);
        }
        (new Users())->update((int) $user['id'], ['email_verified_at' => date('Y-m-d H:i:s')]);

        return $this->json(['verified' => true]);
    }

    /** Always the same answer, so it never tells whether an account exists; a code goes out only when it does. */
    public function forgotPassword(): ResponseInterface
    {
        $user = (new Users())->findByEmail((string) ($this->input()['email'] ?? ''));
        if ($user !== null && ($user['password_hash'] ?? '') !== '') {
            $code = (new AuthCodes())->issue((int) $user['id'], AuthCodes::RESET);
            if ($code !== null) {
                (new AccountMail())->resetCode($user['email'], Users::shortLocale($this->locale()), $code);
            }
        }

        return $this->json(['message' => lang('Webweaver.reset_sent')], 202);
    }

    /** A new password with the mailed code: other sessions end, a sign-in lock is lifted, a notice is mailed. */
    public function resetPassword(): ResponseInterface
    {
        $input    = $this->input();
        $email    = Users::normaliseEmail((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        $users    = new Users();
        $user     = $users->findByEmail($email);

        // The new password first, so a refused one doesn't use up the code (WoofPilot checks the code first).
        if ($problem = CommonPasswords::problem($password)) {
            return $this->invalid(['password' => [$problem, ['min' => config('WebweaverCore')->passwordMinLength]]]);
        }
        if ($user === null || ! (new AuthCodes())->consume((int) $user['id'], AuthCodes::RESET, (string) ($input['code'] ?? ''))) {
            return $this->invalid(['code' => 'code_invalid']);
        }
        // A code from the mail also proves the address.
        $users->update((int) $user['id'], [
            'password_hash'     => PasswordHasher::hash($password),
            'email_verified_at' => $user['email_verified_at'] ?? date('Y-m-d H:i:s'),
        ]);
        (new Sessions())->revokeAll((int) $user['id']);
        (new LoginGuard())->clear($email);
        (new AccountMail())->passwordChanged($user['email'], $user['locale']);

        return $this->signedIn($users->find((int) $user['id']));
    }

    /** The current password first; other sessions end. */
    public function changePassword(): ResponseInterface
    {
        $user     = service('currentUser')->get();
        $input    = $this->input();
        $password = (string) ($input['password'] ?? '');
        if (($user['password_hash'] ?? '') === '') {
            return $this->fail(403, 'no_password');
        }
        if (! PasswordHasher::verify((string) ($input['currentPassword'] ?? ''), $user['password_hash'])) {
            return $this->fail(403, 'password_incorrect');
        }
        if ($problem = CommonPasswords::problem($password)) {
            return $this->invalid(['password' => [$problem, ['min' => config('WebweaverCore')->passwordMinLength]]]);
        }
        (new Users())->update((int) $user['id'], ['password_hash' => PasswordHasher::hash($password)]);
        (new Sessions())->revokeAll((int) $user['id'], Sessions::bearer($this->request->getHeaderLine('Authorization')));
        if ($user['email'] !== null) {
            (new AccountMail())->passwordChanged($user['email'], $user['locale']);
        }

        return $this->json(['changed' => true]);
    }

    /**
     * Signs in with an identity from Apple or Google whose token was already checked: finds the account by the
     * provider's user id (`sub`), or makes one without email or password that counts as confirmed. Never links to an
     * existing account by email address: a matching address must not take over an account. `isNew` tells the app to
     * make its profile.
     */
    protected function signInWithIdentity(string $provider, array $claims): ResponseInterface
    {
        $identities = new Identities();
        $subject    = (string) $claims['sub'];
        $user       = $identities->findUser($provider, $subject);
        $isNew      = $user === null;
        if ($isNew) {
            $db = db_connect();
            try {
                $db->transException(true)->transStart();
                $user = (new Users())->create(null, null, $this->locale(), true);
                $identities->link((int) $user['id'], $provider, $subject, isset($claims['email']) ? (string) $claims['email'] : null);
                $db->transComplete();
            } catch (DatabaseException) {
                // Two sign-ins at once for the same new identity: the other one made the account.
                $user  = $identities->findUser($provider, $subject);
                $isNew = false;
                if ($user === null) {
                    return $this->fail(500, 'server_error', null, ['id' => $provider . '-link']);
                }
            } finally {
                $db->transException(false);
            }
        }

        return $this->signedIn($user, 200, ['isNew' => $isNew]);
    }

    /** `{user, token, expiresAt}` for a new session of [user]. */
    protected function signedIn(array $user, int $status = 200, array $extra = []): ResponseInterface
    {
        $issued = (new Sessions())->issue((int) $user['id'], $this->deviceLabel());

        return $this->json(['user' => (new Users())->json($user), 'token' => $issued['token'], 'expiresAt' => $issued['expiresAt']] + $extra, $status);
    }

    private function locked(string $code, int $minutes): ResponseInterface
    {
        return $this->fail(429, $code, null, ['minutes' => $minutes], ['retryAfterMinutes' => $minutes])
            ->setHeader('Retry-After', (string) ($minutes * 60));
    }

    /** The device's own name ("Galaxy A55 5G"), sent with each sign-in, so its owner recognises the session. */
    private function deviceLabel(): ?string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($this->input()['deviceName'] ?? '')));

        return $name !== '' ? mb_substr($name, 0, 60) : null;
    }
}
