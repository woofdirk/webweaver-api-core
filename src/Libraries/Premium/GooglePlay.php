<?php

namespace Webweaver\Core\Libraries\Premium;

use Webweaver\Core\Libraries\Auth\Jwt;

/**
 * The Google Play Developer API, for subscriptions bought in the Android app: `purchases.subscriptionsv2.get` to check
 * a purchase token, and `acknowledge` (Google refunds a purchase that isn't acknowledged within 3 days). Signs in as
 * the app's service account (its JSON key file: `GOOGLE_PLAY_SERVICE_ACCOUNT_FILE` in .env, never in git), with an
 * access token kept in the cache for its hour. HTTP is replaceable, so tests never call Google: `service('googlePlay')`.
 */
class GooglePlay
{
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    public const API       = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/';
    public const SCOPE     = 'https://www.googleapis.com/auth/androidpublisher';

    /** @var callable(string, string, array<string, string>, ?string): array{status: int, body: string} */
    private $http;

    /**
     * @param (callable(string $method, string $url, array $headers, ?string $body): array{status: int, body: string})|null $http
     */
    public function __construct(?callable $http = null)
    {
        $this->http = $http ?? static function (string $method, string $url, array $headers, ?string $body): array {
            try {
                $options = ['timeout' => 10, 'http_errors' => false, 'headers' => $headers];
                if ($body !== null) {
                    $options['body'] = $body;
                }
                $response = service('curlrequest', [], null, false)->request($method, $url, $options);

                return ['status' => $response->getStatusCode(), 'body' => $response->getBody()];
            } catch (\Throwable $e) {
                return ['status' => 0, 'body' => $e->getMessage()];
            }
        };
    }

    /**
     * The subscription purchase for [purchaseToken], or null with a reason: `not_found` (unknown or expired token),
     * `unavailable` (Google or the service account didn't answer).
     *
     * @return array{purchase: array|null, reason: string|null}
     */
    public function subscription(string $purchaseToken): array
    {
        $access = $this->accessToken();
        if ($access === null) {
            return ['purchase' => null, 'reason' => 'unavailable'];
        }
        $url      = self::API . rawurlencode(config('WebweaverCore')->googlePackageName) . '/purchases/subscriptionsv2/tokens/' . rawurlencode($purchaseToken);
        $response = ($this->http)('GET', $url, ['Authorization' => 'Bearer ' . $access], null);
        if (in_array($response['status'], [400, 404, 410], true)) {
            return ['purchase' => null, 'reason' => 'not_found'];
        }
        $purchase = json_decode($response['body'], true);
        if ($response['status'] !== 200 || ! is_array($purchase)) {
            log_message('error', 'google-play-failed: HTTP {status}', ['status' => $response['status']]);

            return ['purchase' => null, 'reason' => 'unavailable'];
        }

        return ['purchase' => $purchase, 'reason' => null];
    }

    /** Acknowledges the purchase of [productId] with [purchaseToken]; true when Google accepted it. */
    public function acknowledge(string $productId, string $purchaseToken): bool
    {
        $access = $this->accessToken();
        if ($access === null) {
            return false;
        }
        $url = self::API . rawurlencode(config('WebweaverCore')->googlePackageName) . '/purchases/subscriptions/'
            . rawurlencode($productId) . '/tokens/' . rawurlencode($purchaseToken) . ':acknowledge';
        $response = ($this->http)('POST', $url, ['Authorization' => 'Bearer ' . $access, 'Content-Type' => 'application/json'], '{}');
        if ($response['status'] !== 200 && $response['status'] !== 204) {
            log_message('error', 'google-play-acknowledge-failed: HTTP {status}', ['status' => $response['status']]);

            return false;
        }

        return true;
    }

    /** An OAuth access token for the service account, from the cache or freshly made. */
    private function accessToken(): ?string
    {
        $cached = cache('google_play_access_token');
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $file = (string) env('GOOGLE_PLAY_SERVICE_ACCOUNT_FILE');
        $key  = $file !== '' && is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($key) || ! isset($key['client_email'], $key['private_key'])) {
            log_message('error', 'google-play-not-configured');

            return null;
        }
        $now       = time();
        $assertion = Jwt::signRs256([], [
            'iss' => $key['client_email'], 'scope' => self::SCOPE, 'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3600,
        ], (string) $key['private_key']);
        $response = ($this->http)('POST', self::TOKEN_URL, ['Content-Type' => 'application/x-www-form-urlencoded'],
            http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion]));
        $token = json_decode($response['body'], true);
        if ($response['status'] !== 200 || ! is_string($token['access_token'] ?? null)) {
            log_message('error', 'google-play-token-failed: HTTP {status}', ['status' => $response['status']]);

            return null;
        }
        cache()->save('google_play_access_token', $token['access_token'], max(60, (int) ($token['expires_in'] ?? 3600) - 120));

        return $token['access_token'];
    }
}
