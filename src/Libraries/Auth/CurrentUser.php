<?php

namespace Webweaver\Core\Libraries\Auth;

/**
 * The signed-in account for the length of one request. Set once by the bearerAuth filter, read by controllers, so
 * the token isn't looked up again.
 */
class CurrentUser
{
    private ?array $user   = null;
    private ?int $tokenId  = null;

    public function set(array $user, ?int $tokenId = null): void
    {
        $this->user    = $user;
        $this->tokenId = $tokenId;
    }

    public function get(): ?array
    {
        return $this->user;
    }

    /** The internal number; never leaves the server. */
    public function id(): ?int
    {
        return $this->user !== null ? (int) $this->user['id'] : null;
    }

    /** The account's UUID: the id that may leave the server. */
    public function publicId(): ?string
    {
        return $this->user['public_id'] ?? null;
    }

    /** The session (auth_tokens row) of this request. */
    public function tokenId(): ?int
    {
        return $this->tokenId;
    }
}
