<?php

namespace Tests\Support;

use Webweaver\Core\Libraries\Auth\Jwt;
use Webweaver\Core\Libraries\Premium\AppleTransaction;

/**
 * A certificate chain shaped like Apple's for StoreKit (root → intermediate with Apple's WWDR marker → leaf with
 * Apple's receipt marker), made for the tests, and transactions signed with it.
 */
final class AppleChain
{
    private static ?self $chain = null;

    /** @param list<string> $x5c */
    private function __construct(public readonly array $x5c, public readonly string $rootFingerprint, private readonly string $leafKey)
    {
    }

    public static function get(): self
    {
        return self::$chain ??= self::make(true);
    }

    /** A chain whose leaf lacks Apple's marker. */
    public static function withoutMarkers(): self
    {
        return self::make(false);
    }

    /** A StoreKit 2 transaction (JWS) with [claims], signed by this chain's leaf. */
    public function transaction(array $claims): string
    {
        $input = Jwt::base64UrlEncode(json_encode(['alg' => 'ES256', 'x5c' => $this->x5c]))
            . '.' . Jwt::base64UrlEncode(json_encode($claims));
        openssl_sign($input, $der, $this->leafKey, OPENSSL_ALGO_SHA256);

        return $input . '.' . Jwt::base64UrlEncode(Jwt::derToRaw($der, 32));
    }

    private static function make(bool $markers): self
    {
        $config = tempnam(sys_get_temp_dir(), 'ossl');
        file_put_contents($config, implode("\n", [
            '[ req ]', 'distinguished_name = dn', '[ dn ]',
            '[ v3_ca ]', 'basicConstraints = critical,CA:TRUE', 'keyUsage = critical,keyCertSign,cRLSign',
            '[ v3_intermediate ]', 'basicConstraints = critical,CA:TRUE,pathlen:0', 'keyUsage = critical,keyCertSign,cRLSign',
            AppleTransaction::INTERMEDIATE_OID . ' = ASN1:NULL',
            '[ v3_leaf ]', 'basicConstraints = critical,CA:FALSE',
            $markers ? AppleTransaction::LEAF_OID . ' = ASN1:NULL' : '',
            '',
        ]));
        $ec = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
        $sign = static function (array $dn, $key, $issuerCert, $issuerKey, string $section) use ($config) {
            $csr = openssl_csr_new($dn, $key, ['config' => $config, 'digest_alg' => 'sha256']);

            return openssl_csr_sign($csr, $issuerCert, $issuerKey ?? $key, 365, ['config' => $config, 'x509_extensions' => $section, 'digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX));
        };

        $rootKey  = openssl_pkey_new($ec);
        $root     = $sign(['commonName' => 'Test Root CA'], $rootKey, null, null, 'v3_ca');
        $interKey = openssl_pkey_new($ec);
        $inter    = $sign(['commonName' => 'Test WWDR'], $interKey, $root, $rootKey, 'v3_intermediate');
        $leafKey  = openssl_pkey_new($ec);
        $leaf     = $sign(['commonName' => 'Test StoreKit'], $leafKey, $inter, $interKey, 'v3_leaf');
        unlink($config);

        $der = static function ($cert): string {
            openssl_x509_export($cert, $pem);

            return preg_replace('/-----[A-Z ]+-----|\s/', '', $pem);
        };
        openssl_pkey_export($leafKey, $leafPem);

        return new self([$der($leaf), $der($inter), $der($root)], openssl_x509_fingerprint($root, 'sha256'), $leafPem);
    }
}
