<?php

namespace Webweaver\Core\Libraries\Sync;

use CodeIgniter\HTTP\RequestInterface;

/**
 * ETags for answers the phones refresh often (Cask & Label group snapshots, `GET /groups`, spec 03 §5): the SHA-256 of
 * the answer's JSON. The phone sends it back in `If-None-Match`; unchanged → `304`, no body.
 */
final class Etag
{
    public static function of(mixed $body): string
    {
        return '"' . hash('sha256', (string) json_encode($body)) . '"';
    }

    public static function matches(RequestInterface $request, string $etag): bool
    {
        foreach (explode(',', $request->getHeaderLine('If-None-Match')) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === $etag || $candidate === 'W/' . $etag || $candidate === '*') {
                return true;
            }
        }

        return false;
    }
}
