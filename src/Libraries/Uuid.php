<?php

namespace Webweaver\Core\Libraries;

/**
 * Random UUID v4: the id of anything that leaves the server. Not MySQL's UUID(), which is version 1 and reveals the
 * time and the server's network address. No database number ever leaves the server.
 */
final class Uuid
{
    public static function v4(): string
    {
        $bytes    = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /** A UUID in the canonical form (any version), lower case. Apps make their own ids, so check before use. */
    public static function isValid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $value) === 1;
    }
}
