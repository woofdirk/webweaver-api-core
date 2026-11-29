<?php

namespace Webweaver\Core\Libraries\Account;

/**
 * An app's own data of an account being deleted, removed in batches before the core removes the account itself.
 * Listed by class name in `WebweaverCore::$accountDataErasers` and run in that order (deepest data first).
 *
 * Each call deletes at most about [limit] rows or files and returns how many it deleted; 0 means nothing of this
 * account is left for this eraser. Every batch must be final on its own (no transaction across calls), so a pass that
 * dies halfway loses nothing: the next one carries on. Rules of the app, such as Cask & Label's "a group without admin
 * gets a new one" (A-GRP-6), are applied by the eraser as it removes memberships.
 */
interface AccountDataEraser
{
    public function eraseBatch(int $userId, string $publicId, int $limit): int;
}
