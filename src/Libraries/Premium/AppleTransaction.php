<?php

namespace Webweaver\Core\Libraries\Premium;

use Webweaver\Core\Libraries\Auth\Jwt;

/**
 * A StoreKit 2 transaction as the iOS app sends it (`VerificationResult.jwsRepresentation`), checked on the server
 * without asking Apple: the JWS is ES256, signed by the first certificate of its `x5c` chain; the chain runs up to
 * Apple Root CA - G3 (pinned by its SHA-256 fingerprint), each certificate signed by the next and valid at the time;
 * and the certificates carry Apple's markers for App Store receipts (leaf) and the WWDR intermediate.
 * Returns the transaction's claims (`bundleId`, `productId`, `originalTransactionId`, `expiresDate`, …) or null.
 */
final class AppleTransaction
{
    /** SHA-256 of Apple Root CA - G3 (https://www.apple.com/certificateauthority/), checked 30 Nov 2026. */
    public const ROOT_FINGERPRINT = '63343abfb89a6a03ebb57e9b3f5fa7be7c4f5c756f3017b3a8c488c3653e9179';

    /** Apple's marker on the certificate that signs App Store transactions, and on its intermediate. */
    public const LEAF_OID         = '1.2.840.113635.100.6.11.1';
    public const INTERMEDIATE_OID = '1.2.840.113635.100.6.2.1';

    /**
     * @param list<string>|null $rootFingerprints only for tests; production always uses Apple's root
     *
     * @return array{claims: array|null, reason: string|null}
     */
    public static function verify(string $jws, ?array $rootFingerprints = null, ?int $now = null): array
    {
        $now = $now ?? time();
        $jwt = Jwt::decode($jws);
        if ($jwt === null || ($jwt['header']['alg'] ?? '') !== 'ES256') {
            return self::refused('not_es256');
        }
        $chain = $jwt['header']['x5c'] ?? null;
        if (! is_array($chain) || count($chain) !== 3) {
            return self::refused('no_chain');
        }
        $certs = [];
        foreach ($chain as $der64) {
            $pem  = "-----BEGIN CERTIFICATE-----\n" . chunk_split((string) $der64, 64, "\n") . "-----END CERTIFICATE-----\n";
            $cert = @openssl_x509_read($pem);
            if ($cert === false) {
                return self::refused('bad_certificate');
            }
            $certs[] = $cert;
        }
        [$leaf, $intermediate, $root] = $certs;

        $pinned = $rootFingerprints ?? [self::ROOT_FINGERPRINT];
        if (! in_array(openssl_x509_fingerprint($root, 'sha256'), $pinned, true)) {
            return self::refused('unknown_root');
        }
        if (openssl_x509_verify($root, $root) !== 1 || openssl_x509_verify($intermediate, $root) !== 1 || openssl_x509_verify($leaf, $intermediate) !== 1) {
            return self::refused('broken_chain');
        }
        foreach ($certs as $cert) {
            $info = openssl_x509_parse($cert);
            if ($info === false || $info['validFrom_time_t'] > $now || $info['validTo_time_t'] < $now) {
                return self::refused('certificate_not_valid_now');
            }
        }
        if (! self::hasExtension($leaf, self::LEAF_OID) || ! self::hasExtension($intermediate, self::INTERMEDIATE_OID)) {
            return self::refused('not_apple_receipt_certificate');
        }
        $signature = strlen($jwt['signature']) === 64 ? Jwt::rawToDer($jwt['signature']) : '';
        if (openssl_verify($jwt['signingInput'], $signature, openssl_pkey_get_public($leaf), OPENSSL_ALGO_SHA256) !== 1) {
            return self::refused('bad_signature');
        }

        return ['claims' => $jwt['claims'], 'reason' => null];
    }

    /** Whether [cert] has an extension with [oid] (openssl shows unknown ones by their dotted number). */
    private static function hasExtension(\OpenSSLCertificate $cert, string $oid): bool
    {
        return array_key_exists($oid, openssl_x509_parse($cert, false)['extensions'] ?? []);
    }

    private static function refused(string $reason): array
    {
        return ['claims' => null, 'reason' => $reason];
    }
}
