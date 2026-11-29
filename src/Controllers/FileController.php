<?php

namespace Webweaver\Core\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use Webweaver\Core\Libraries\Files\FileStore;

/**
 * `GET /files/{id}?exp=…&sig=…`: a file through its signed link, without a bearer token. A wrong signature or a missing
 * file answers `404 not_found` (it must look like a missing file); a right but expired link `403 link_expired`, so the
 * app asks for fresh links. `ETag` = the file's SHA-256, so an unchanged file answers `304`.
 */
class FileController extends ApiController
{
    public function show(string $fileId): ResponseInterface
    {
        $expires = (int) $this->request->getGet('exp');
        $sig     = (string) $this->request->getGet('sig');
        $store   = new FileStore();
        if ($sig === '' || ! FileStore::validSignature($fileId, $expires, $sig)) {
            return $this->fail(404, 'not_found');
        }
        if ($expires < time()) {
            return $this->fail(403, 'link_expired');
        }
        $row = $store->find($fileId);
        if ($row === null) {
            return $this->fail(404, 'not_found');
        }

        $etag = '"' . $row['sha256'] . '"';
        // CodeIgniter starts every response with "no-store, no-cache"; a photo may be kept until its link expires.
        $this->response->removeHeader('Cache-Control');
        $this->response->setHeader('ETag', $etag)
            ->setHeader('Cache-Control', 'private, max-age=' . max(0, $expires - time()))
            ->setHeader('X-Content-Type-Options', 'nosniff');
        if (trim($this->request->getHeaderLine('If-None-Match')) === $etag) {
            return $this->response->setStatusCode(304);
        }
        $bytes = $store->read($fileId);
        if ($bytes === null) {
            log_message('error', 'file-missing-on-disk: {id}', ['id' => $fileId]);

            return $this->fail(404, 'not_found');
        }

        return $this->response->setStatusCode(200)->setContentType($row['content_type'])->setBody($bytes);
    }
}
