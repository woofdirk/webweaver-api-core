<?php

namespace Tests\Support;

use Webweaver\Core\Libraries\Auth\AppleRevoker;

/** Records the authorization codes it was asked to revoke; never calls Apple. */
final class FakeAppleRevoker extends AppleRevoker
{
    /** @var list<string> */
    public array $codes = [];

    public function revokeWithAuthorizationCode(string $authorizationCode): bool
    {
        $this->codes[] = $authorizationCode;

        return true;
    }
}
