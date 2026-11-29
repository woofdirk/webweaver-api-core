<?php

namespace Webweaver\Core\Libraries\Files;

/**
 * Checks an uploaded file before it's stored: the type by its content (not the header the phone sends), the size,
 * and the SHA-256 the phone announced (`X-Content-SHA256`, Cask & Label spec 03 §3). For an app's upload route:
 *
 * ```php
 * $check = FileUpload::check($this->request->getBody() ?? '', $this->request->getHeaderLine('X-Content-SHA256'));
 * if ($check['error'] !== null) return $this->fail($check['status'], $check['error']);
 * ```
 */
final class FileUpload
{
    /**
     * @return array{error: string|null, status: int, contentType: string|null}
     */
    public static function check(string $bytes, string $announcedSha256 = ''): array
    {
        $config = config('WebweaverCore');
        if ($bytes === '') {
            return self::refused(422, 'invalid_file');
        }
        if (strlen($bytes) > $config->fileMaxBytes) {
            return self::refused(413, 'file_too_large');
        }
        $type = self::contentType($bytes);
        if ($type === null || ! in_array($type, $config->fileTypes, true)) {
            return self::refused(422, 'invalid_file');
        }
        if ($announcedSha256 !== '' && ! hash_equals(strtolower($announcedSha256), hash('sha256', $bytes))) {
            return self::refused(422, 'hash_mismatch');
        }

        return ['error' => null, 'status' => 200, 'contentType' => $type];
    }

    /**
     * The image type of [bytes] by their header, or null when it isn't an image PHP can read. Only the header is read,
     * so this tells the type, not that the whole file is a sound image; files are always served with their stored
     * type and `nosniff`, never run or included.
     */
    public static function contentType(string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) {
            return null;
        }

        return $info['mime'] ?? null;
    }

    private static function refused(int $status, string $code): array
    {
        return ['error' => $code, 'status' => $status, 'contentType' => null];
    }
}
