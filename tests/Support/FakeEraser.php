<?php

namespace Tests\Support;

use Webweaver\Core\Libraries\Account\AccountDataEraser;

/** An app's data in a test: [left] batches of rows, deleted one batch per call; records who it was called for. */
final class FakeEraser implements AccountDataEraser
{
    public static int $left = 0;

    /** @var list<array{int, string}> */
    public static array $calls = [];

    public function eraseBatch(int $userId, string $publicId, int $limit): int
    {
        self::$calls[] = [$userId, $publicId];
        if (self::$left === 0) {
            return 0;
        }
        self::$left--;

        return $limit;
    }
}
