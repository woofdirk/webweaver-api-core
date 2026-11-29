<?php

namespace Webweaver\Core\Libraries\Auth;

/**
 * Checks an OpenID Connect identity token (Apple, later Google): RS256 signature by a key of the provider's JWKS,
 * issuer, audience, expiry and issue time, and a subject. Returns the claims, or the reason it was refused (logged,
 * never shown to the user).
 */
final class IdTokenVerifier
{
    /** Clock difference accepted between the provider and this server. */
    private const LEEWAY = 60;

    /**
     * @param list<string> $issuers   accepted `iss` values
     * @param list<string> $audiences accepted `aud` values (the app's bundle or client ids)
     *
     * @return array{claims: array|null, reason: string|null}
     */
    public static function verify(string $token, string $jwksUrl, array $issuers, array $audiences, ?int $now = null): array
    {
        $now = $now ?? time();
        $jwt = Jwt::decode($token);
        if ($jwt === null) {
            return self::refused('not_a_jwt');
        }
        if (($jwt['header']['alg'] ?? '') !== 'RS256' || ! isset($jwt['header']['kid'])) {
            return self::refused('wrong_algorithm');
        }
        $key = service('jwks')->key($jwksUrl, (string) $jwt['header']['kid']);
        if ($key === null) {
            return self::refused('unknown_key');
        }
        if (! Jwt::verifyRs256($jwt['signingInput'], $jwt['signature'], $key)) {
            return self::refused('bad_signature');
        }
        $claims = $jwt['claims'];
        if (! in_array($claims['iss'] ?? null, $issuers, true)) {
            return self::refused('wrong_issuer');
        }
        $aud = (array) ($claims['aud'] ?? []);
        if ($audiences === [] || array_intersect($aud, $audiences) === []) {
            return self::refused('wrong_audience');
        }
        if (! is_numeric($claims['exp'] ?? null) || (int) $claims['exp'] < $now - self::LEEWAY) {
            return self::refused('expired');
        }
        if (is_numeric($claims['iat'] ?? null) && (int) $claims['iat'] > $now + self::LEEWAY) {
            return self::refused('issued_in_future');
        }
        if (! is_string($claims['sub'] ?? null) || $claims['sub'] === '') {
            return self::refused('no_subject');
        }

        return ['claims' => $claims, 'reason' => null];
    }

    private static function refused(string $reason): array
    {
        return ['claims' => null, 'reason' => $reason];
    }
}
