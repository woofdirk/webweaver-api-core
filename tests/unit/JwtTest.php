<?php

namespace Tests\unit;

use CodeIgniter\Test\CIUnitTestCase;
use Tests\Support\TestKeys;
use Webweaver\Core\Libraries\Auth\Jwt;

final class JwtTest extends CIUnitTestCase
{
    public function testRs256SignatureIsCheckedAgainstTheJwk(): void
    {
        [, $jwk]  = TestKeys::rsa();
        $token    = TestKeys::rs256(['sub' => 'abc']);
        $jwt      = Jwt::decode($token);
        $this->assertSame('abc', $jwt['claims']['sub']);
        $this->assertTrue(Jwt::verifyRs256($jwt['signingInput'], $jwt['signature'], $jwk));

        // Another key's signature, or a changed payload, fails.
        [, $other] = TestKeys::rsa('other-key');
        $this->assertFalse(Jwt::verifyRs256($jwt['signingInput'], $jwt['signature'], $other));
        $this->assertFalse(Jwt::verifyRs256($jwt['signingInput'] . 'x', $jwt['signature'], $jwk));
        $this->assertFalse(Jwt::verifyRs256($jwt['signingInput'], $jwt['signature'], ['kty' => 'EC']));
    }

    public function testDecodeRefusesWhatIsNotACompactJwt(): void
    {
        $this->assertNull(Jwt::decode('abc'));
        $this->assertNull(Jwt::decode('a.b'));
        $this->assertNull(Jwt::decode('a+b.c.d'));
        $this->assertNull(Jwt::decode(Jwt::base64UrlEncode('{}') . '.' . Jwt::base64UrlEncode('not json') . '.sig'));
    }

    public function testEs256TokenHasARawSignatureThatVerifies(): void
    {
        [$private, $public] = TestKeys::ec();
        $token              = Jwt::signEs256(['kid' => 'ABC123'], ['iss' => 'TEAM', 'sub' => 'client'], $private);
        $jwt                = Jwt::decode($token);
        $this->assertSame(['kid' => 'ABC123', 'alg' => 'ES256'], $jwt['header']);
        $this->assertSame(64, strlen($jwt['signature']));
        $this->assertSame(1, openssl_verify($jwt['signingInput'], TestKeys::rawToDer($jwt['signature']), $public, OPENSSL_ALGO_SHA256));
    }

    public function testBase64UrlRoundTrip(): void
    {
        foreach (["\xff\xfe\xfd", 'a', 'ab', 'abc', ''] as $bytes) {
            $this->assertSame($bytes, Jwt::base64UrlDecode(Jwt::base64UrlEncode($bytes)));
        }
        $this->assertNull(Jwt::base64UrlDecode('a=b'));
    }
}
