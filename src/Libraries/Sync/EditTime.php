<?php

namespace Webweaver\Core\Libraries\Sync;

/**
 * Times for sync (Cask & Label spec 03 §4): `editedAt` is when a change was made on the phone, in ISO 8601 UTC with
 * milliseconds. The newest edit wins by it. The server doesn't trust a phone clock blindly: a time more than 5
 * minutes in the future becomes the server's time. Stored as MySQL `DATETIME(3)`.
 */
final class EditTime
{
    public const FUTURE_LEEWAY = 300;

    /** `2026-11-29T18:04:12.345Z` (or without milliseconds, or with an offset) → `2026-11-29 18:04:12.345` in UTC; null if unreadable. */
    public static function parse(string $iso, ?float $now = null): ?string
    {
        if (preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(\.\d{1,6})?(Z|[+-]\d\d:\d\d)$/', $iso) !== 1) {
            return null;
        }
        try {
            $time = new \DateTimeImmutable($iso);
        } catch (\Exception) {
            return null;
        }
        $now  = $now ?? microtime(true);
        $time = $time->setTimezone(new \DateTimeZone('UTC'));
        if ((float) $time->format('U.u') > $now + self::FUTURE_LEEWAY) {
            $time = \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $now))->setTimezone(new \DateTimeZone('UTC'));
        }

        return $time->format('Y-m-d H:i:s.v');
    }

    /** A stored `DATETIME(3)` or `(6)` → ISO 8601 UTC with milliseconds, as in the API. */
    public static function iso(?string $stored): ?string
    {
        if ($stored === null) {
            return null;
        }
        $time = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s.u', str_pad($stored, 26, '0'), new \DateTimeZone('UTC'))
            ?: new \DateTimeImmutable($stored, new \DateTimeZone('UTC'));

        return $time->format('Y-m-d\TH:i:s.v\Z');
    }

    /** The server's time now, with microseconds, for `updated_at` (`DATETIME(6)`). */
    public static function serverNow(?float $now = null): string
    {
        return \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $now ?? microtime(true)))
            ->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }
}
