<?php

namespace Tests\Support;

use Webweaver\Core\Libraries\Auth\Jwt;

/** Keys made for the tests, so nothing ever calls Apple or Google. */
final class TestKeys
{
    private static array $rsa = [];

    /** An RSA key pair as [private PEM, public JWK] for key id [kid]. */
    public static function rsa(string $kid = 'test-key-1'): array
    {
        if (! isset(self::$rsa[$kid])) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $pem);
            $details          = openssl_pkey_get_details($key)['rsa'];
            self::$rsa[$kid] = [$pem, [
                'kty' => 'RSA', 'kid' => $kid, 'use' => 'sig', 'alg' => 'RS256',
                'n'   => Jwt::base64UrlEncode($details['n']), 'e' => Jwt::base64UrlEncode($details['e']),
            ]];
        }

        return self::$rsa[$kid];
    }

    /** A compact RS256 token with [claims], signed by [kid]'s private key. */
    public static function rs256(array $claims, string $kid = 'test-key-1', ?string $headerKid = null): string
    {
        [$pem] = self::rsa($kid);
        $input = Jwt::base64UrlEncode(json_encode(['alg' => 'RS256', 'kid' => $headerKid ?? $kid]))
            . '.' . Jwt::base64UrlEncode(json_encode($claims));
        openssl_sign($input, $signature, $pem, OPENSSL_ALGO_SHA256);

        return $input . '.' . Jwt::base64UrlEncode($signature);
    }

    /** A P-256 key pair as [private PEM, public PEM], like Apple's .p8 file. */
    public static function ec(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($key, $pem);

        return [$pem, openssl_pkey_get_details($key)['key']];
    }

    /** JWT's r ‖ s back to openssl's DER, to check an ES256 signature. */
    public static function rawToDer(string $raw): string
    {
        $parts = '';
        foreach (str_split($raw, 32) as $int) {
            $int = ltrim($int, "\x00");
            if (ord($int[0]) & 0x80) {
                $int = "\x00" . $int;
            }
            $parts .= "\x02" . chr(strlen($int)) . $int;
        }

        return "\x30" . chr(strlen($parts)) . $parts;
    }
}
