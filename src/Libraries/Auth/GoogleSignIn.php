<?php

namespace Webweaver\Core\Libraries\Auth;

/**
 * Sign in with Google, on the server: the app sends the ID token it got from Google (Android: Credential Manager with
 * `GetGoogleIdOption`/`GetSignInWithGoogleOption`) and the nonce it gave Google. With Credential Manager the token's
 * audience is the **web** client id the app passes as `serverClientId`, so that's what `googleAudiences` holds. The
 * account is found by Google's user id (`sub`).
 */
final class GoogleSignIn
{
    public const JWKS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    /** Google uses both forms. */
    public const ISSUERS = ['https://accounts.google.com', 'accounts.google.com'];

    /** The token's claims when it's valid for this app and [nonce]; otherwise null (the reason is logged). */
    public static function verify(string $idToken, string $nonce, ?int $now = null): ?array
    {
        $result = IdTokenVerifier::verify($idToken, self::JWKS_URL, self::ISSUERS, config('WebweaverCore')->googleAudiences, $now);
        $claims = $result['claims'];
        // Unlike Apple, Google puts the nonce in the token as the app gave it, not hashed.
        if ($claims !== null && ($nonce === '' || ! hash_equals($nonce, (string) ($claims['nonce'] ?? '')))) {
            $result = ['claims' => null, 'reason' => 'wrong_nonce'];
        }
        if ($result['claims'] === null) {
            log_message('notice', 'google-sign-in-refused: {reason}', ['reason' => $result['reason']]);
        }

        return $result['claims'];
    }
}
