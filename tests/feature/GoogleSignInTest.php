<?php

namespace Tests\feature;

use CodeIgniter\Test\TestResponse;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CoreTestCase;
use Tests\Support\TestKeys;
use Webweaver\Core\Libraries\Auth\AppleSignIn;
use Webweaver\Core\Libraries\Auth\Jwks;
use Webweaver\Core\Routes;

/** Sign in with Google against test keys: Google's (and Apple's) key sets are served by a fake fetcher. */
final class GoogleSignInTest extends CoreTestCase
{
    private const WEB_CLIENT = '123456789-web.apps.googleusercontent.com';
    private const NONCE      = 'nonce-the-android-app-gave-google';

    protected function setUp(): void
    {
        parent::setUp();
        service('routes')->group('v1', static function ($routes): void {
            Routes::apple($routes);
            Routes::google($routes);
        });
        cache()->clean();
        config('WebweaverCore')->googleAudiences = [self::WEB_CLIENT];
        config('WebweaverCore')->appleAudiences  = ['be.webweaver.apps.caskandlabel.ios'];
        // The same test key serves both providers' URLs, so only the claims decide.
        Services::injectMock('jwks', new Jwks(static fn (string $url): string => json_encode(['keys' => [TestKeys::rsa()[1]]])));
    }

    protected function tearDown(): void
    {
        config('WebweaverCore')->googleAudiences = [];
        config('WebweaverCore')->appleAudiences  = [];
        cache()->clean();
        parent::tearDown();
    }

    private function token(array $claims = []): string
    {
        return TestKeys::rs256($claims + [
            'iss'            => 'https://accounts.google.com',
            'aud'            => self::WEB_CLIENT,
            'azp'            => '123456789-android.apps.googleusercontent.com',
            'exp'            => time() + 600,
            'iat'            => time(),
            'sub'            => '110169484474386276334',
            'email'          => 'dirk@example.com',
            'email_verified' => true,
            'nonce'          => self::NONCE,
        ]);
    }

    private function signIn(string $token, string $nonce = self::NONCE): TestResponse
    {
        return $this->api('POST', 'auth/google', ['idToken' => $token, 'nonce' => $nonce, 'deviceName' => 'Pixel 8']);
    }

    public function testFirstSignInMakesAConfirmedAccountAndTheSecondFindsIt(): void
    {
        $first = $this->expect($this->signIn($this->token()), 200);
        $this->assertTrue($first['isNew']);
        $this->assertNull($first['user']['email']);
        $this->assertTrue($first['user']['verified']);
        $this->assertSame(['google'], $first['user']['providers']);

        $second = $this->expect($this->signIn($this->token(['iss' => 'accounts.google.com'])), 200);
        $this->assertFalse($second['isNew']);
        $this->assertSame($first['user']['id'], $second['user']['id']);
        // Google's email is kept with the identity, not on the account.
        $this->assertSame('dirk@example.com', db_connect()->table('user_identities')->get()->getRowArray()['email']);
    }

    public function testGoogleNeverLinksToAnEmailOrAppleAccountByAddress(): void
    {
        $email = $this->expect($this->api('POST', 'auth/register', ['email' => 'dirk@example.com', 'password' => 'cask and label 2026 lasanta']), 201);
        $google = $this->expect($this->signIn($this->token()), 200);
        $this->assertTrue($google['isNew']);
        $this->assertNotSame($email['user']['id'], $google['user']['id']);
    }

    /** @return iterable<string, array{array}> */
    public static function refusedTokens(): iterable
    {
        yield 'Android client id as audience' => [['aud' => '123456789-android.apps.googleusercontent.com']];
        yield 'Apple as issuer'               => [['iss' => AppleSignIn::ISSUER]];
        yield 'expired'                       => [['exp' => time() - 3600]];
        yield 'wrong nonce'                   => [['nonce' => 'another nonce']];
        yield 'hashed nonce (Apple style)'    => [['nonce' => hash('sha256', self::NONCE)]];
    }

    #[DataProvider('refusedTokens')]
    public function testRefusedTokens(array $claims): void
    {
        $this->assertSame('sign_in_failed', $this->expect($this->signIn($this->token($claims)), 401)['error']);
        $this->assertSame(0, db_connect()->table('users')->countAllResults());
    }

    public function testRefusedWithoutTheNonce(): void
    {
        $this->signIn($this->token(), '')->assertStatus(401);
    }

    public function testATokenForOneProviderIsRefusedByTheOther(): void
    {
        // A valid Google token sent to the Apple route, and the other way round.
        $this->api('POST', 'auth/apple', ['identityToken' => $this->token(), 'nonce' => self::NONCE])->assertStatus(401);
        $apple = TestKeys::rs256([
            'iss' => AppleSignIn::ISSUER, 'aud' => 'be.webweaver.apps.caskandlabel.ios', 'exp' => time() + 600,
            'sub' => '001234.abcdef.0987', 'nonce' => self::NONCE,
        ]);
        $this->signIn($apple)->assertStatus(401);
    }

    public function testTheSamePersonWithAppleAndGoogleGetsTwoAccounts(): void
    {
        $google = $this->expect($this->signIn($this->token(['sub' => 'same-person'])), 200);
        $apple  = $this->expect($this->api('POST', 'auth/apple', [
            'identityToken' => TestKeys::rs256([
                'iss' => AppleSignIn::ISSUER, 'aud' => 'be.webweaver.apps.caskandlabel.ios', 'exp' => time() + 600,
                'sub' => 'same-person', 'nonce' => hash('sha256', self::NONCE),
            ]),
            'nonce' => self::NONCE,
        ]), 200);
        $this->assertNotSame($google['user']['id'], $apple['user']['id']);
    }
}
