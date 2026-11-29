<?php

namespace Webweaver\Core\Libraries\Auth;

/**
 * Revokes an account's Sign in with Apple when the account is deleted, which Apple requires (guideline 5.1.1(v)).
 * The app signs in with Apple once more at that moment and sends the fresh `authorizationCode`; it's swapped for a
 * token at Apple (`/auth/token`) and that token is revoked (`/auth/revoke`). So the server never has to keep Apple
 * tokens. Both calls carry a client secret: a short ES256 token signed with the Sign in with Apple key (.p8) of the
 * app's team.
 *
 * Config: `appleTeamId`, `appleKeyId`, `appleAudiences[0]` (the bundle id); the key file's path in .env as
 * `APPLE_SIGNIN_KEY_FILE` (outside the web folder, never in git).
 */
class AppleRevoker
{
    public const TOKEN_URL  = 'https://appleid.apple.com/auth/token';
    public const REVOKE_URL = 'https://appleid.apple.com/auth/revoke';

    /** @var callable(string, array<string, string>): array{status: int, body: string} */
    private $post;

    /** @param (callable(string, array<string, string>): array{status: int, body: string})|null $post a form POST */
    public function __construct(?callable $post = null)
    {
        $this->post = $post ?? static function (string $url, array $form): array {
            try {
                $response = service('curlrequest', ['timeout' => 10, 'http_errors' => false])->post($url, ['form_params' => $form]);

                return ['status' => $response->getStatusCode(), 'body' => $response->getBody()];
            } catch (\Throwable $e) {
                return ['status' => 0, 'body' => $e->getMessage()];
            }
        };
    }

    /** True when Apple confirmed the revocation. A failure is logged; the account is deleted anyway. */
    public function revokeWithAuthorizationCode(string $authorizationCode): bool
    {
        $clientId = config('WebweaverCore')->appleAudiences[0] ?? '';
        $secret   = $this->clientSecret($clientId);
        if ($secret === null || $authorizationCode === '') {
            log_message('error', 'apple-revoke-not-configured');

            return false;
        }
        $token = ($this->post)(self::TOKEN_URL, [
            'client_id'     => $clientId,
            'client_secret' => $secret,
            'code'          => $authorizationCode,
            'grant_type'    => 'authorization_code',
        ]);
        $tokens = json_decode($token['body'], true);
        $refresh = is_array($tokens) ? ($tokens['refresh_token'] ?? $tokens['access_token'] ?? null) : null;
        if ($token['status'] !== 200 || ! is_string($refresh)) {
            log_message('error', 'apple-revoke-token-failed: HTTP {status}', ['status' => $token['status']]);

            return false;
        }
        $revoke = ($this->post)(self::REVOKE_URL, [
            'client_id'       => $clientId,
            'client_secret'   => $secret,
            'token'           => $refresh,
            'token_type_hint' => isset($tokens['refresh_token']) ? 'refresh_token' : 'access_token',
        ]);
        if ($revoke['status'] !== 200) {
            log_message('error', 'apple-revoke-failed: HTTP {status}', ['status' => $revoke['status']]);

            return false;
        }

        return true;
    }

    /** The client secret for Apple's endpoints: valid 5 minutes, signed with the team's key. Null without a key. */
    public function clientSecret(string $clientId, ?int $now = null): ?string
    {
        $config = config('WebweaverCore');
        $file   = (string) env('APPLE_SIGNIN_KEY_FILE');
        if ($clientId === '' || $config->appleTeamId === '' || $config->appleKeyId === '' || $file === '' || ! is_file($file)) {
            return null;
        }
        $now = $now ?? time();

        return Jwt::signEs256(
            ['kid' => $config->appleKeyId],
            ['iss' => $config->appleTeamId, 'iat' => $now, 'exp' => $now + 300, 'aud' => AppleSignIn::ISSUER, 'sub' => $clientId],
            (string) file_get_contents($file),
        );
    }
}
