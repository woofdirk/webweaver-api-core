<?php

namespace Tests\feature;

use CodeIgniter\Test\StreamFilterTrait;
use Config\Services;
use Tests\Support\CoreTestCase;
use Tests\Support\FakeAppleRevoker;
use Tests\Support\FakeEraser;
use Tests\Support\TestKeys;
use Webweaver\Core\Libraries\Account\AccountDeletion;
use Webweaver\Core\Libraries\Auth\AppleSignIn;
use Webweaver\Core\Libraries\Auth\Jwks;
use Webweaver\Core\Libraries\Mail\MemoryMailSender;
use Webweaver\Core\Routes;

final class AccountDeletionTest extends CoreTestCase
{
    use StreamFilterTrait;

    private const PASSWORD = 'cask and label 2026 lasanta';
    private const BUNDLE   = 'be.webweaver.apps.caskandlabel.ios';
    private const WEB      = '123-web.apps.googleusercontent.com';
    private const NONCE    = 'a-nonce';

    private FakeAppleRevoker $revoker;

    protected function setUp(): void
    {
        parent::setUp();
        service('routes')->group('v1', static function ($routes): void {
            Routes::apple($routes);
            Routes::google($routes);
        });
        cache()->clean();
        $config                     = config('WebweaverCore');
        $config->appleAudiences     = [self::BUNDLE];
        $config->googleAudiences    = [self::WEB];
        $config->accountDataErasers = [FakeEraser::class];
        FakeEraser::$left           = 0;
        FakeEraser::$calls          = [];
        Services::injectMock('jwks', new Jwks(static fn (): string => json_encode(['keys' => [TestKeys::rsa()[1]]])));
        $this->revoker = new FakeAppleRevoker();
        Services::injectMock('appleRevoker', $this->revoker);
    }

    protected function tearDown(): void
    {
        $config                         = config('WebweaverCore');
        $config->appleAudiences         = [];
        $config->googleAudiences        = [];
        $config->accountDataErasers     = [];
        $config->deletionRequestSeconds = 2;
        cache()->clean();
        parent::tearDown();
    }

    private function emailAccount(bool $confirmed = true): array
    {
        $body = $this->expect($this->api('POST', 'auth/register', ['email' => 'erik@example.com', 'password' => self::PASSWORD]), 201);
        if ($confirmed) {
            $this->api('POST', 'auth/verify', ['code' => MemoryMailSender::lastCodeFor('erik@example.com')], $body['token']);
        }
        MemoryMailSender::$sent = [];

        return $body;
    }

    private function appleToken(string $sub = 'apple-sub-1'): string
    {
        return TestKeys::rs256([
            'iss' => AppleSignIn::ISSUER, 'aud' => self::BUNDLE, 'exp' => time() + 600, 'iat' => time(),
            'sub' => $sub, 'nonce' => hash('sha256', self::NONCE),
        ]);
    }

    private function googleToken(string $sub = 'google-sub-1'): string
    {
        return TestKeys::rs256([
            'iss' => 'https://accounts.google.com', 'aud' => self::WEB, 'exp' => time() + 600, 'iat' => time(),
            'sub' => $sub, 'nonce' => self::NONCE,
        ]);
    }

    public function testAWrongPasswordDeletesNothing(): void
    {
        $token = $this->emailAccount()['token'];
        $this->assertSame('reauth_failed', $this->expect($this->api('DELETE', 'account', ['password' => 'not it at all'], $token), 403)['error']);
        $this->api('DELETE', 'account', [], $token)->assertStatus(403);
        $this->api('POST', 'auth/verify/send', [], $token)->assertStatus(200);
    }

    public function testDeletingAnEmailAccount(): void
    {
        $account = $this->emailAccount();
        FakeEraser::$left = 3;
        $this->assertTrue($this->expect($this->api('DELETE', 'account', ['password' => self::PASSWORD], $account['token']), 202)['deleted']);

        // Signed out everywhere at once, and the address is free again.
        $this->api('POST', 'auth/verify/send', [], $account['token'])->assertStatus(401);
        $this->api('POST', 'auth/login', ['email' => 'erik@example.com', 'password' => self::PASSWORD])->assertStatus(401);

        // The small account was deleted within the request: the app's data first, then the account.
        $this->assertSame(0, FakeEraser::$left);
        $this->assertSame($account['user']['id'], FakeEraser::$calls[0][1]);
        $db = db_connect();
        $this->assertSame(0, $db->table('users')->countAllResults());
        $this->assertSame(0, $db->table('auth_tokens')->countAllResults());
        $job = $db->table('account_deletions')->get()->getRowArray();
        $this->assertNotNull($job['finished_at']);
        $this->assertNull($job['user_id']);
        $this->assertNull($job['user_public_id']);
        $this->assertNull($job['email']);
        $this->assertGreaterThan(3, (int) $job['rows_deleted']);

        // The owner hears it's done; the address can make a new account.
        $this->assertSame('Your Webweaver account has been deleted', MemoryMailSender::$sent[0]['subject']);
        $this->api('POST', 'auth/register', ['email' => 'erik@example.com', 'password' => self::PASSWORD])->assertStatus(201);
    }

    public function testAnUnconfirmedAccountCanBeDeletedAndGetsNoMail(): void
    {
        $token = $this->emailAccount(false)['token'];
        $this->api('DELETE', 'account', ['password' => self::PASSWORD], $token)->assertStatus(202);
        $this->assertSame([], MemoryMailSender::$sent);
        $this->assertSame(0, db_connect()->table('users')->countAllResults());
    }

    public function testDeletingAnAppleAccountRevokesAtApple(): void
    {
        $token = $this->expect($this->api('POST', 'auth/apple', ['identityToken' => $this->appleToken(), 'nonce' => self::NONCE]), 200)['token'];

        // A fresh sign-in of another Apple id doesn't prove anything for this account.
        $this->api('DELETE', 'account', ['identityToken' => $this->appleToken('someone-else'), 'nonce' => self::NONCE, 'authorizationCode' => 'c1'], $token)->assertStatus(403);
        $this->assertSame([], $this->revoker->codes);

        $this->api('DELETE', 'account', ['identityToken' => $this->appleToken(), 'nonce' => self::NONCE, 'authorizationCode' => 'fresh-code'], $token)->assertStatus(202);
        $this->assertSame(['fresh-code'], $this->revoker->codes);
        $this->assertSame(0, db_connect()->table('users')->countAllResults());

        // The same Apple id signing in again gets a new, empty account.
        $again = $this->expect($this->api('POST', 'auth/apple', ['identityToken' => $this->appleToken(), 'nonce' => self::NONCE]), 200);
        $this->assertTrue($again['isNew']);
    }

    public function testDeletingAGoogleAccount(): void
    {
        $token = $this->expect($this->api('POST', 'auth/google', ['idToken' => $this->googleToken(), 'nonce' => self::NONCE]), 200)['token'];
        $this->api('DELETE', 'account', ['idToken' => $this->googleToken(), 'nonce' => 'wrong'], $token)->assertStatus(403);
        $this->api('DELETE', 'account', ['password' => self::PASSWORD], $token)->assertStatus(403);
        $this->api('DELETE', 'account', ['idToken' => $this->googleToken(), 'nonce' => self::NONCE], $token)->assertStatus(202);
        $this->assertSame(0, db_connect()->table('users')->countAllResults());
        $this->assertSame([], $this->revoker->codes);
    }

    public function testABigAccountIsFinishedByTheCronWithinItsBudget(): void
    {
        $token = $this->emailAccount()['token'];
        // More data than a pass can do: each batch here is "1000 rows", and the request gets no time at all.
        config('WebweaverCore')->deletionRequestSeconds = 0;
        FakeEraser::$left = 5;
        $this->api('DELETE', 'account', ['password' => self::PASSWORD], $token)->assertStatus(202);

        // The request did one batch: the account no longer signs in, but its data is still going.
        $this->api('POST', 'auth/verify/send', [], $token)->assertStatus(401);
        $this->assertSame(4, FakeEraser::$left);
        $deletion = new AccountDeletion();
        $this->assertSame(1, $deletion->pending());
        $this->assertSame(1, db_connect()->table('users')->countAllResults());

        // The cron finishes it.
        $this->assertSame(1, $deletion->run(5.0));
        $this->assertSame(0, $deletion->pending());
        $this->assertSame(0, db_connect()->table('users')->countAllResults());
        // 5 batches of the app's data, the account's one session, and the account row.
        $this->assertSame(5000 + 1 + 1, (int) db_connect()->table('account_deletions')->get()->getRowArray()['rows_deleted']);
    }

    public function testALateJobIsLoggedOnce(): void
    {
        $token = $this->emailAccount()['token'];
        config('WebweaverCore')->deletionRequestSeconds = 0;
        FakeEraser::$left = 100;
        $this->api('DELETE', 'account', ['password' => self::PASSWORD], $token)->assertStatus(202);
        db_connect()->table('account_deletions')->update(['requested_at' => date('Y-m-d H:i:s', time() - 25 * 3600)]);

        $deletion = new AccountDeletion();
        $this->assertSame(1, $deletion->pending());
        $job = db_connect()->table('account_deletions')->get()->getRowArray();
        $this->assertNotNull($job['slow_logged_at']);
        $this->assertLogged('alert', 'account-deletion-slow: job ' . $job['id'] . ' (app) requested ' . $job['requested_at'] . ' is not finished after 24 hours');

        // Logged once: the next check stays quiet.
        $slowLoggedAt = $job['slow_logged_at'];
        $deletion->pending();
        $this->assertSame($slowLoggedAt, db_connect()->table('account_deletions')->get()->getRowArray()['slow_logged_at']);

        // The cron's command finishes it.
        FakeEraser::$left = 0;
        command('webweaver:deletions');
        $this->assertStringContainsString('finished: 1, still pending: 0', $this->getStreamFilterBuffer());
        $this->assertSame(0, db_connect()->table('users')->countAllResults());
    }
}
