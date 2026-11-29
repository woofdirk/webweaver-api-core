<?php

namespace Webweaver\Core\Libraries\Auth;

/**
 * The little of JSON Web Tokens the core needs, on PHP's openssl, without a library: reading a token, checking an
 * RS256 signature against a public key from a JWKS (Apple, Google), and signing an ES256 token (Apple's client
 * secret). Claims are checked by the callers.
 */
final class Jwt
{
    /**
     * The parts of a compact JWT, or null when it isn't one.
     *
     * @return array{header: array, claims: array, signingInput: string, signature: string}|null
     */
    public static function decode(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }
        $header    = json_decode(self::base64UrlDecode($parts[0]) ?? '', true);
        $claims    = json_decode(self::base64UrlDecode($parts[1]) ?? '', true);
        $signature = self::base64UrlDecode($parts[2]);
        if (! is_array($header) || ! is_array($claims) || $signature === null) {
            return null;
        }

        return ['header' => $header, 'claims' => $claims, 'signingInput' => $parts[0] . '.' . $parts[1], 'signature' => $signature];
    }

    /** Whether [signature] over [signingInput] is valid for the RSA key [jwk] (`kty` RSA, `n`, `e`), with SHA-256. */
    public static function verifyRs256(string $signingInput, string $signature, array $jwk): bool
    {
        if (($jwk['kty'] ?? '') !== 'RSA' || ! isset($jwk['n'], $jwk['e'])) {
            return false;
        }
        $pem = self::rsaPublicKeyPem((string) $jwk['n'], (string) $jwk['e']);
        if ($pem === null) {
            return false;
        }

        return openssl_verify($signingInput, $signature, $pem, OPENSSL_ALGO_SHA256) === 1;
    }

    /** A compact ES256 token signed with the P-256 private key [pem] (Apple's .p8 file). */
    public static function signEs256(array $header, array $claims, string $pem): string
    {
        $input = self::base64UrlEncode((string) json_encode($header + ['alg' => 'ES256'], JSON_UNESCAPED_SLASHES))
            . '.' . self::base64UrlEncode((string) json_encode($claims, JSON_UNESCAPED_SLASHES));
        $key = openssl_pkey_get_private($pem);
        if ($key === false || ! openssl_sign($input, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Could not sign with the ES256 key.');
        }

        return $input . '.' . self::base64UrlEncode(self::derToRaw($der, 32));
    }

    /** A compact RS256 token signed with the RSA private key [pem] (a Google service account's key). */
    public static function signRs256(array $header, array $claims, string $pem): string
    {
        $input = self::base64UrlEncode((string) json_encode($header + ['alg' => 'RS256', 'typ' => 'JWT'], JSON_UNESCAPED_SLASHES))
            . '.' . self::base64UrlEncode((string) json_encode($claims, JSON_UNESCAPED_SLASHES));
        $key = openssl_pkey_get_private($pem);
        if ($key === false || ! openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Could not sign with the RS256 key.');
        }

        return $input . '.' . self::base64UrlEncode($signature);
    }

    /** JWT's fixed-length r ‖ s as openssl's DER signature (to check an ES256 signature). */
    public static function rawToDer(string $raw): string
    {
        $parts = '';
        foreach (str_split($raw, intdiv(strlen($raw), 2)) as $int) {
            $int = ltrim($int, "\x00");
            if ($int === '' || ord($int[0]) & 0x80) {
                $int = "\x00" . $int;
            }
            $parts .= "\x02" . chr(strlen($int)) . $int;
        }

        return "\x30" . chr(strlen($parts)) . $parts;
    }

    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $data): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]*$/', $data) !== 1) {
            return null;
        }
        $decoded = base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4), true);

        return $decoded === false ? null : $decoded;
    }

    /** openssl's DER signature (SEQUENCE of two INTEGERs) as JWT's fixed-length r ‖ s. */
    public static function derToRaw(string $der, int $partLength): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7F : 0);
        $raw    = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $int    = ltrim(substr($der, $offset + 2, $length), "\x00");
            $raw   .= str_pad($int, $partLength, "\x00", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $raw;
    }

    /** PEM of the RSA public key with modulus [n] and exponent [e] (base64url, as in a JWK). */
    private static function rsaPublicKeyPem(string $n, string $e): ?string
    {
        $modulus  = self::base64UrlDecode($n);
        $exponent = self::base64UrlDecode($e);
        if ($modulus === null || $exponent === null || $modulus === '' || $exponent === '') {
            return null;
        }
        $rsaKey = self::der(0x30, self::der(0x02, self::unsigned($modulus)) . self::der(0x02, self::unsigned($exponent)));
        // AlgorithmIdentifier: rsaEncryption (1.2.840.113549.1.1.1) with NULL parameters.
        $algorithm = self::der(0x30, "\x06\x09\x2A\x86\x48\x86\xF7\x0D\x01\x01\x01\x05\x00");
        $spki      = self::der(0x30, $algorithm . self::der(0x03, "\x00" . $rsaKey));

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /** A positive DER INTEGER needs a leading zero byte when its high bit is set. */
    private static function unsigned(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");

        return ord($bytes[0] ?? "\x00") & 0x80 ? "\x00" . $bytes : $bytes;
    }

    private static function der(int $tag, string $content): string
    {
        $length = strlen($content);
        if ($length < 0x80) {
            return chr($tag) . chr($length) . $content;
        }
        $lengthBytes = ltrim(pack('N', $length), "\x00");

        return chr($tag) . chr(0x80 | strlen($lengthBytes)) . $lengthBytes . $content;
    }
}
