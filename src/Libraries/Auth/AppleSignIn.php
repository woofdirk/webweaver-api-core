<?php

namespace Webweaver\Core\Libraries\Auth;

/**
 * Sign in with Apple, on the server: the app sends Apple's identity token and the raw nonce whose SHA-256 it gave
 * Apple (iOS `Account.signInWithApple`). The account is found by Apple's user id (`sub`), which stays the same for
 * the app's Apple team, also after the move from Supabase.
 */
final class AppleSignIn
{
    public const ISSUER   = 'https://appleid.apple.com';
    public const JWKS_URL = 'https://appleid.apple.com/auth/keys';

    /**
     * The token's claims when it's valid for this app and [rawNonce]; otherwise null (the reason is logged).
     */
    public static function verify(string $identityToken, string $rawNonce, ?int $now = null): ?array
    {
        $result = IdTokenVerifier::verify($identityToken, self::JWKS_URL, [self::ISSUER], config('WebweaverCore')->appleAudiences, $now);
        $claims = $result['claims'];
        // Apple puts the SHA-256 (hex) of the nonce the app chose in the token; the app sends the raw value.
        if ($claims !== null && ($rawNonce === '' || ! hash_equals(hash('sha256', $rawNonce), (string) ($claims['nonce'] ?? '')))) {
            $result = ['claims' => null, 'reason' => 'wrong_nonce'];
        }
        if ($result['claims'] === null) {
            log_message('notice', 'apple-sign-in-refused: {reason}', ['reason' => $result['reason']]);
        }

        return $result['claims'];
    }
}
