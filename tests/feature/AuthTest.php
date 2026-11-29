<?php

namespace Tests\feature;

use Tests\Support\CoreTestCase;
use Webweaver\Core\Libraries\Mail\MemoryMailSender;

/** Email and password, end to end over HTTP. */
final class AuthTest extends CoreTestCase
{
    private const PASSWORD = 'cask and label 2026 lasanta';

    private function register(string $email = 'erik@example.com', string $language = 'en'): array
    {
        $response = $this->api('POST', 'auth/register', ['email' => $email, 'password' => self::PASSWORD, 'deviceName' => 'iPhone 11'], null, $language);
        $response->assertStatus(201);

        return $this->body($response);
    }

    public function testRegisterGivesASessionAndMailsACode(): void
    {
        $body = $this->register('Erik@Example.com ');
        $this->assertSame('erik@example.com', $body['user']['email']);
        $this->assertFalse($body['user']['verified']);
        $this->assertSame(['password'], $body['user']['providers']);
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $body['user']['id']);
        $this->assertSame(64, strlen($body['token']));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.000Z$/', $body['expiresAt']);
        $this->assertNotNull(MemoryMailSender::lastCodeFor('erik@example.com'));
        // No database number leaves the server.
        $this->assertStringNotContainsString('"id":1', json_encode($body));
    }

    public function testRegisterRefusesTakenEmailCommonAndShortPasswords(): void
    {
        $this->register();
        $body = $this->expect($this->api('POST', 'auth/register', ['email' => 'erik@example.com', 'password' => 'password12']), 422);
        $this->assertSame('invalid_field', $body['error']);
        $this->assertArrayHasKey('email', $body['fields']);
        $this->assertArrayHasKey('password', $body['fields']);

        $body = $this->expect($this->api('POST', 'auth/register', ['email' => 'not-an-email', 'password' => 'short']), 422);
        $this->assertSame(['email', 'password'], array_keys($body['fields']));
        $this->assertStringContainsString('10', $body['fields']['password']);
    }

    public function testErrorsComeInTheAskedLanguage(): void
    {
        $en = $this->expect($this->api('POST', 'auth/login', ['email' => 'nobody@example.com', 'password' => 'whatever123']), 401);
        $nl = $this->expect($this->api('POST', 'auth/login', ['email' => 'nobody@example.com', 'password' => 'whatever123'], null, 'nl-BE'), 401);
        $this->assertSame('invalid_credentials', $en['error']);
        $this->assertSame('invalid_credentials', $nl['error']);
        $this->assertSame('Invalid email or password.', $en['message']);
        $this->assertSame('Onjuist e-mailadres of wachtwoord.', $nl['message']);
    }

    public function testLoginWithTheRightPassword(): void
    {
        $this->register();
        $body = $this->expect($this->api('POST', 'auth/login', ['email' => 'ERIK@example.com', 'password' => self::PASSWORD]), 200);
        $this->assertSame('erik@example.com', $body['user']['email']);
        $this->assertSame(64, strlen($body['token']));
    }

    public function testFiveWrongPasswordsLockTheAccountAndMailTheOwnerOnce(): void
    {
        $this->register();
        MemoryMailSender::$sent = [];
        for ($i = 1; $i <= 4; $i++) {
            $this->api('POST', 'auth/login', ['email' => 'erik@example.com', 'password' => 'wrong password ' . $i])->assertStatus(401);
        }
        $locked = $this->api('POST', 'auth/login', ['email' => 'erik@example.com', 'password' => 'wrong password 5']);
        $locked->assertStatus(429);
        $this->assertSame('login_locked', $this->body($locked)['error']);
        $this->assertSame(15, $this->body($locked)['retryAfterMinutes']);
        $this->assertSame('900', $locked->response()->getHeaderLine('Retry-After'));
        $this->assertCount(1, MemoryMailSender::$sent);

        // Locked: also the right password is refused.
        $this->api('POST', 'auth/login', ['email' => 'erik@example.com', 'password' => self::PASSWORD])->assertStatus(429);
    }

    public function testVerifyTheAddressWithTheMailedCode(): void
    {
        $token = $this->register()['token'];
        $this->api('POST', 'auth/verify', ['code' => 'AAAA-AAAA'], $token)->assertStatus(422);
        $code = MemoryMailSender::lastCodeFor('erik@example.com');
        $this->assertTrue($this->expect($this->api('POST', 'auth/verify', ['code' => strtolower($code)], $token), 200)['verified']);
        $this->assertTrue($this->expect($this->api('POST', 'auth/verify/send', [], $token), 200)['verified']);
    }

    public function testRoutesWithBearerAuthRefuseMissingAndWrongTokens(): void
    {
        $this->assertSame('invalid_token', $this->expect($this->api('POST', 'auth/verify/send'), 401)['error']);
        $this->api('POST', 'auth/verify/send', [], str_repeat('a', 64))->assertStatus(401);
    }

    public function testLogoutEndsTheSession(): void
    {
        $token = $this->register()['token'];
        $this->api('POST', 'auth/verify/send', [], $token)->assertStatus(202);
        $this->api('POST', 'auth/logout', [], $token)->assertStatus(204);
        $this->api('POST', 'auth/verify/send', [], $token)->assertStatus(401);
    }

    public function testForgotPasswordAnswersTheSameForUnknownAddresses(): void
    {
        $this->register();
        MemoryMailSender::$sent = [];
        $known   = $this->api('POST', 'auth/password/forgot', ['email' => 'erik@example.com']);
        $known->assertStatus(202);
        $unknown = $this->api('POST', 'auth/password/forgot', ['email' => 'nobody@example.com']);
        $unknown->assertStatus(202);
        $this->assertSame($this->body($known), $this->body($unknown));
        $this->assertCount(1, MemoryMailSender::$sent);
    }

    public function testResetPasswordSignsOtherSessionsOutAndThisOneIn(): void
    {
        $old = $this->register()['token'];
        $this->api('POST', 'auth/password/forgot', ['email' => 'erik@example.com']);
        $code = MemoryMailSender::lastCodeFor('erik@example.com');

        $this->api('POST', 'auth/password/reset', ['email' => 'erik@example.com', 'code' => $code, 'password' => 'password12'])->assertStatus(422);
        // A refused password doesn't use up the code: the same code still works.
        $body = $this->expect($this->api('POST', 'auth/password/reset', ['email' => 'erik@example.com', 'code' => $code, 'password' => 'a brand new long password']), 200);

        $this->assertTrue($body['user']['verified']);
        $this->api('POST', 'auth/verify/send', [], $old)->assertStatus(401);
        $this->api('POST', 'auth/login', ['email' => 'erik@example.com', 'password' => 'a brand new long password'])->assertStatus(200);
    }

    public function testChangePasswordKeepsThisSessionAndEndsTheOthers(): void
    {
        $first  = $this->register()['token'];
        $second = $this->body($this->api('POST', 'auth/login', ['email' => 'erik@example.com', 'password' => self::PASSWORD]))['token'];

        $this->api('PUT', 'auth/password', ['currentPassword' => 'wrong', 'password' => 'another long password'], $first)->assertStatus(403);
        $this->api('PUT', 'auth/password', ['currentPassword' => self::PASSWORD, 'password' => 'another long password'], $first)->assertStatus(200);
        $this->api('POST', 'auth/verify/send', [], $first)->assertStatus(202);
        $this->api('POST', 'auth/verify/send', [], $second)->assertStatus(401);
    }

    public function testMailsUseTheAppNameAndTheAccountsLanguage(): void
    {
        config('WebweaverCore')->appName = 'Cask & Label';
        $this->register('erik@example.com', 'nl-BE');
        $mail = MemoryMailSender::$sent[0];
        $this->assertSame('Bevestig je e-mailadres voor Cask & Label', $mail['subject']);
        $this->assertStringContainsString('Cask &amp; Label', (string) $mail['html']);
        $this->assertStringNotContainsString('WoofPilot', $mail['body'] . $mail['html']);
    }
}
