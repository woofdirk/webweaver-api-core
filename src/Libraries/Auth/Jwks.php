<?php

namespace Webweaver\Core\Libraries\Auth;

/**
 * Public keys of a sign-in provider (Apple, Google), by key id, from its JWKS address. Kept in the cache for a day;
 * a token with an unknown key id fetches the set again, at most once per 5 minutes (providers rotate their keys).
 * The fetcher is replaceable, so tests never call the providers: `service('jwks')`.
 */
class Jwks
{
    /** @var callable(string): ?string */
    private $fetch;

    /** @param (callable(string): ?string)|null $fetch the JWKS JSON for a URL, or null when it can't be had */
    public function __construct(?callable $fetch = null)
    {
        $this->fetch = $fetch ?? static function (string $url): ?string {
            try {
                $response = service('curlrequest', ['timeout' => 5, 'http_errors' => false])->get($url);
            } catch (\Throwable $e) {
                log_message('error', 'jwks-fetch-failed: {url}: {message}', ['url' => $url, 'message' => $e->getMessage()]);

                return null;
            }

            return $response->getStatusCode() === 200 ? $response->getBody() : null;
        };
    }

    /** The JWK with id [kid] from [url], or null. */
    public function key(string $url, string $kid): ?array
    {
        $cacheKey = 'jwks_' . md5($url);
        $keys     = cache($cacheKey);
        if (! is_array($keys) || ! isset($keys[$kid])) {
            $freshKey = $cacheKey . '_fetched';
            if (is_array($keys) && cache($freshKey)) {
                return null;
            }
            $keys = $this->fetchKeys($url);
            if ($keys === null) {
                return null;
            }
            cache()->save($cacheKey, $keys, 86400);
            cache()->save($freshKey, true, 300);
        }

        return $keys[$kid] ?? null;
    }

    /** @return array<string, array>|null */
    private function fetchKeys(string $url): ?array
    {
        $json = json_decode((string) ($this->fetch)($url), true);
        if (! is_array($json) || ! isset($json['keys']) || ! is_array($json['keys'])) {
            return null;
        }
        $keys = [];
        foreach ($json['keys'] as $key) {
            if (is_array($key) && isset($key['kid'])) {
                $keys[(string) $key['kid']] = $key;
            }
        }

        return $keys;
    }
}
