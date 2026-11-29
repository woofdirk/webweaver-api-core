<?php

namespace Tests\feature;

use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CoreTestCase;
use Tests\Support\TestKeys;
use Webweaver\Core\Libraries\Auth\AppleRevoker;
use Webweaver\Core\Libraries\Auth\AppleSignIn;
use Webweaver\Core\Libraries\Auth\Jwks;
use Webweaver\Core\Libraries\Auth\Jwt;
use Webweaver\Core\Routes;

/** Sign in with Apple against test keys: Apple's key set is served by a fake fetcher. */
final class AppleSignInTest extends CoreTestCase
{
    private const BUNDLE = 'be.webweaver.apps.caskandlabel.ios';
    private const NONCE  = 'raw-nonce-from-the-app';

    private int $fetches = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $routes = service('routes');
        $routes->group('v1', static function ($routes): void {
            Routes::apple($routes);
        });
        cache()->clean();
        config('WebweaverCore')->appleAudiences = [self::BUNDLE];
        $this->serveKeys([TestKeys::rsa()[1]]);
    }

    protected function tearDown(): void
    {
        config('WebweaverCore')->appleAudiences = [];
        config('WebweaverCore')->appleTeamId    = '';
        config('WebweaverCore')->appleKeyId     = '';
        putenv('APPLE_SIGNIN_KEY_FILE');
        unset($_ENV['APPLE_SIGNIN_KEY_FILE'], $_SERVER['APPLE_SIGNIN_KEY_FILE']);
        cache()->clean();
        parent::tearDown();
    }

    /** @param list<array> $keys */
    private function serveKeys(array $keys): void
    {
        $this->fetches = 0;
        Services::injectMock('jwks', new Jwks(function (string $url) use ($keys): string {
            $this->assertSame(AppleSignIn::JWKS_URL, $url);
            $this->fetches++;

            return json_encode(['keys' => $keys]);
        }));
    }

    private function token(array $claims = [], string $kid = 'test-key-1', ?string $headerKid = null): string
    {
        return TestKeys::rs256($claims + [
            'iss'   => AppleSignIn::ISSUER,
            'aud'   => self::BUNDLE,
            'exp'   => time() + 600,
            'iat'   => time(),
            'sub'   => '001234.abcdef.0987',
            'nonce' => hash('sha256', self::NONCE),
        ], $kid, $headerKid);
    }

    private function signIn(string $token, string $nonce = self::NONCE, string $language = 'en'): \CodeIgniter\Test\TestResponse
    {
        return $this->api('POST', 'auth/apple', ['identityToken' => $token, 'nonce' => $nonce, 'deviceName' => 'iPhone 11'], null, $language);
    }

    public function testFirstSignInMakesAConfirmedAccountWithoutEmailOrPassword(): void
    {
        $body = $this->expect($this->signIn($this->token(['email' => 'abc@privaterelay.appleid.com'])), 200);
        $this->assertTrue($body['isNew']);
        $this->assertNull($body['user']['email']);
        $this->assertTrue($body['user']['verified']);
        $this->assertSame(['apple'], $body['user']['providers']);
        $this->assertSame(64, strlen($body['token']));
    }

    public function testTheSameAppleIdFindsTheSameAccount(): void
    {
        $first  = $this->expect($this->signIn($this->token()), 200);
        $second = $this->expect($this->signIn($this->token()), 200);
        $this->assertFalse($second['isNew']);
        $this->assertSame($first['user']['id'], $second['user']['id']);
        $this->assertNotSame($first['token'], $second['token']);
        // Apple's keys were fetched once and then came from the cache.
        $this->assertSame(1, $this->fetches);
    }

    public function testTheTokenWorksOnBearerRoutes(): void
    {
        $token = $this->expect($this->signIn($this->token()), 200)['token'];
        $this->assertTrue($this->expect($this->api('POST', 'auth/verify/send', [], $token), 200)['verified']);
    }

    public function testAnAppleEmailIsNeverLinkedToAnExistingEmailAccount(): void
    {
        $email = $this->expect($this->api('POST', 'auth/register', ['email' => 'erik@example.com', 'password' => 'cask and label 2026 lasanta']), 201);
        $apple = $this->expect($this->signIn($this->token(['email' => 'erik@example.com'])), 200);
        $this->assertTrue($apple['isNew']);
        $this->assertNotSame($email['user']['id'], $apple['user']['id']);
    }

    /** @return iterable<string, array{0: array, 1?: string}> */
    public static function refusedTokens(): iterable
    {
        yield 'wrong audience' => [['aud' => 'com.someone.else']];
        yield 'wrong issuer'   => [['iss' => 'https://accounts.google.com']];
        yield 'expired'        => [['exp' => time() - 3600]];
        yield 'from the future' => [['iat' => time() + 3600]];
        yield 'no subject'     => [['sub' => '']];
        yield 'wrong nonce'    => [['nonce' => hash('sha256', 'another nonce')]];
    }

    #[DataProvider('refusedTokens')]
    public function testRefusedTokens(array $claims): void
    {
        $body = $this->expect($this->signIn($this->token($claims)), 401);
        $this->assertSame('sign_in_failed', $body['error']);
        $this->assertSame(0, db_connect()->table('users')->countAllResults());
    }

    public function testRefusedWithoutTheRawNonceOrWithGarbage(): void
    {
        $this->signIn($this->token(), '')->assertStatus(401);
        $this->signIn('not a token')->assertStatus(401);
        $this->assertSame('Aanmelden is niet gelukt. Probeer het opnieuw.', $this->expect($this->signIn('x.y.z', self::NONCE, 'nl'), 401)['message']);
    }

    public function testASignatureByAnotherKeyIsRefused(): void
    {
        // Signed with another key, but claiming Apple's key id.
        $this->signIn($this->token([], 'attacker-key', 'test-key-1'))->assertStatus(401);
    }

    public function testAnUnknownKeyIdFetchesTheKeysAgainOnce(): void
    {
        $this->expect($this->signIn($this->token()), 200);
        // Apple rotated its keys: the new one is served now.
        $this->serveKeys([TestKeys::rsa()[1], TestKeys::rsa('rotated-key')[1]]);
        cache()->delete('jwks_' . md5(AppleSignIn::JWKS_URL) . '_fetched');
        $this->expect($this->signIn($this->token([], 'rotated-key')), 200);
        $this->assertSame(1, $this->fetches);

        // An unknown key within 5 minutes of the last fetch doesn't hammer Apple.
        $this->signIn($this->token([], 'unknown-key'))->assertStatus(401);
        $this->assertSame(1, $this->fetches);
    }

    public function testTheRevokerSwapsTheCodeAndRevokesTheToken(): void
    {
        [$private, $public] = TestKeys::ec();
        $file               = tempnam(sys_get_temp_dir(), 'p8');
        file_put_contents($file, $private);
        putenv('APPLE_SIGNIN_KEY_FILE=' . $file);
        $config              = config('WebweaverCore');
        $config->appleTeamId = 'TEAM123456';
        $config->appleKeyId  = 'KEY1234567';

        $calls   = [];
        $revoker = new AppleRevoker(static function (string $url, array $form) use (&$calls): array {
            $calls[] = [$url, $form];

            return $url === AppleRevoker::TOKEN_URL
                ? ['status' => 200, 'body' => json_encode(['access_token' => 'a', 'refresh_token' => 'r-token'])]
                : ['status' => 200, 'body' => ''];
        });

        try {
            $this->assertTrue($revoker->revokeWithAuthorizationCode('auth-code'));
        } finally {
            unlink($file);
        }
        $this->assertSame([AppleRevoker::TOKEN_URL, AppleRevoker::REVOKE_URL], array_column($calls, 0));
        $this->assertSame(['client_id' => self::BUNDLE, 'code' => 'auth-code', 'grant_type' => 'authorization_code'],
            array_intersect_key($calls[0][1], ['client_id' => 1, 'code' => 1, 'grant_type' => 1]));
        $this->assertSame('r-token', $calls[1][1]['token']);
        $this->assertSame('refresh_token', $calls[1][1]['token_type_hint']);

        // The client secret: ES256 by the team's key, for this app, valid 5 minutes.
        $secret = Jwt::decode($calls[0][1]['client_secret']);
        $this->assertSame(['kid' => 'KEY1234567', 'alg' => 'ES256'], $secret['header']);
        $this->assertSame('TEAM123456', $secret['claims']['iss']);
        $this->assertSame(self::BUNDLE, $secret['claims']['sub']);
        $this->assertSame(AppleSignIn::ISSUER, $secret['claims']['aud']);
        $this->assertSame(300, $secret['claims']['exp'] - $secret['claims']['iat']);
        $this->assertSame(1, openssl_verify($secret['signingInput'], TestKeys::rawToDer($secret['signature']), $public, OPENSSL_ALGO_SHA256));
    }

    public function testTheRevokerReportsFailureAndNeedsAKey(): void
    {
        $this->assertFalse((new AppleRevoker(static fn () => ['status' => 200, 'body' => '']))->revokeWithAuthorizationCode('code'));

        [$private] = TestKeys::ec();
        $file      = tempnam(sys_get_temp_dir(), 'p8');
        file_put_contents($file, $private);
        putenv('APPLE_SIGNIN_KEY_FILE=' . $file);
        config('WebweaverCore')->appleTeamId = 'TEAM123456';
        config('WebweaverCore')->appleKeyId  = 'KEY1234567';
        try {
            $refused = new AppleRevoker(static fn () => ['status' => 400, 'body' => '{"error":"invalid_grant"}']);
            $this->assertFalse($refused->revokeWithAuthorizationCode('old-code'));
        } finally {
            unlink($file);
        }
    }
}
