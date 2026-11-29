<?php

namespace Webweaver\Core\Libraries\Http;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * The error shape of every app on the core (Cask & Label spec 02 §1):
 * `{"error": "<fixed code>", "message": "<text in the asked language>", "fields"?: {...}}`.
 * The code is what an app acts on; the message comes from `Language/<locale>/Webweaver.php` (an app can add its own
 * codes in its own `Webweaver.php`), with the code itself as the last fallback.
 */
final class ApiError
{
    /**
     * @param array<string, string>|null $fields only with `invalid_field`
     * @param array<string, mixed>       $params placeholders in the message
     * @param array<string, mixed>       $extra  more keys in the body (e.g. `retryAfterMinutes`)
     */
    public static function respond(
        ResponseInterface $response,
        int $status,
        string $code,
        ?array $fields = null,
        array $params = [],
        array $extra = [],
    ): ResponseInterface {
        Locale::apply();
        $body = ['error' => $code, 'message' => self::message($code, $params)];
        if ($fields !== null) {
            $body['fields'] = $fields;
        }

        return $response->setStatusCode($status)->setJSON($body + $extra);
    }

    public static function message(string $code, array $params = []): string
    {
        $key  = 'Webweaver.' . $code;
        $text = lang($key, $params);

        return $text === $key ? $code : $text;
    }
}
