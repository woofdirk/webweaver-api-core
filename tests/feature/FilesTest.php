<?php

namespace Tests\feature;

use Config\Services;
use Tests\Support\CoreTestCase;
use Webweaver\Core\Libraries\Files\FileStore;
use Webweaver\Core\Libraries\Files\FileUpload;
use Webweaver\Core\Libraries\Uuid;

final class FilesTest extends CoreTestCase
{
    /** A real 1×1 JPEG. */
    private const JPEG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAMCAgICAgMCAgIDAwMDBAYEBAQEBAgGBgUGCQgKCgkICQkKDA8MCgsOCwkJDRENDg8QEBEQCgwSExIQEw8QEBD/yQALCAABAAEBAREA/8wABgAQEAX/2gAIAQEAAD8A0s8g/9k=';

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/ww-files-' . bin2hex(random_bytes(4));
        config('WebweaverCore')->filesPath = $this->root;
    }

    protected function tearDown(): void
    {
        config('WebweaverCore')->filesPath          = '';
        config('WebweaverCore')->accountDataErasers = [];
        exec('rm -rf ' . escapeshellarg($this->root));
        parent::tearDown();
    }

    private function jpeg(): string
    {
        return base64_decode(self::JPEG, true);
    }

    private function user(string $email = 'erik@example.com'): array
    {
        $body = $this->expect($this->api('POST', 'auth/register', ['email' => $email, 'password' => 'cask and label 2026 lasanta']), 201);
        $row  = db_connect()->table('users')->where('public_id', $body['user']['id'])->get()->getRowArray();

        return ['id' => (int) $row['id'], 'token' => $body['token']];
    }

    /** GET of a signed link, as an image loader does it (no bearer token). */
    private function fetch(string $url, array $headers = []): \CodeIgniter\Test\TestResponse
    {
        Services::injectMock('currentUser', new \Webweaver\Core\Libraries\Auth\CurrentUser());
        $parts = parse_url($url);
        parse_str($parts['query'] ?? '', $query);

        return $this->withHeaders($headers)->call('GET', ltrim($parts['path'], '/'), $query);
    }

    public function testUploadChecks(): void
    {
        $jpeg = $this->jpeg();
        $this->assertSame(['error' => null, 'status' => 200, 'contentType' => 'image/jpeg'], FileUpload::check($jpeg, hash('sha256', $jpeg)));
        $this->assertSame('image/jpeg', FileUpload::check($jpeg)['contentType']);
        $this->assertSame('hash_mismatch', FileUpload::check($jpeg, hash('sha256', 'other'))['error']);
        $this->assertSame('invalid_file', FileUpload::check('')['error']);
        $this->assertSame('invalid_file', FileUpload::check('<?php echo "hi";')['error']);
        // A PNG header is an image, but not an accepted type.
        $this->assertSame('invalid_file', FileUpload::check("\x89PNG\r\n\x1a\n" . str_repeat('x', 30))['error']);

        config('WebweaverCore')->fileMaxBytes = 100;
        try {
            $this->assertSame(['error' => 'file_too_large', 'status' => 413, 'contentType' => null], FileUpload::check(str_repeat($jpeg, 2)));
        } finally {
            config('WebweaverCore')->fileMaxBytes = 5_242_880;
        }
    }

    public function testStoreReplaceAndDelete(): void
    {
        $user  = $this->user();
        $store = new FileStore();
        $id    = Uuid::v4();

        $this->assertSame(['error' => null, 'sha256' => hash('sha256', $this->jpeg())], $store->put($id, $user['id'], $this->jpeg(), 'image/jpeg'));
        $this->assertFileExists($this->root . '/' . substr($id, 0, 2) . '/' . $id);
        $this->assertSame($this->jpeg(), $store->read($id));

        // The same owner replaces it; the row stays one.
        $store->put($id, $user['id'], $this->jpeg() . "\x00", 'image/jpeg');
        $this->assertSame(strlen($this->jpeg()) + 1, (int) $store->find($id)['size']);
        $this->assertSame(1, db_connect()->table('files')->countAllResults());

        $this->assertTrue($store->delete($id));
        $this->assertNull($store->find($id));
        $this->assertFileDoesNotExist($this->root . '/' . substr($id, 0, 2) . '/' . $id);
        $this->assertFalse($store->delete($id));
    }

    public function testAnotherAccountCantOverwriteAFileAndIdsMustBeUuids(): void
    {
        $erik  = $this->user();
        $dirk  = $this->user('dirk@example.com');
        $store = new FileStore();
        $id    = Uuid::v4();
        $store->put($id, $erik['id'], $this->jpeg(), 'image/jpeg');

        $this->assertSame('id_taken', $store->put($id, $dirk['id'], 'evil', 'image/jpeg')['error']);
        $this->assertSame($this->jpeg(), $store->read($id));
        $this->assertSame('invalid_field', $store->put('../../etc/passwd', $erik['id'], $this->jpeg(), 'image/jpeg')['error']);
        $this->assertNull($store->find('../' . $id));
    }

    public function testASignedLinkServesTheFileWithoutAToken(): void
    {
        $user  = $this->user();
        $store = new FileStore();
        $id    = Uuid::v4();
        $store->put($id, $user['id'], $this->jpeg(), 'image/jpeg');

        $link = $store->signedUrl($id);
        $this->assertStringStartsWith('http://localhost/v1/files/' . $id . '?exp=', $link['url']);
        $response = $this->fetch($link['url']);
        $response->assertStatus(200);
        $this->assertSame($this->jpeg(), $response->response()->getBody());
        $this->assertStringStartsWith('image/jpeg', $response->response()->getHeaderLine('Content-Type'));
        $this->assertSame('nosniff', $response->response()->getHeaderLine('X-Content-Type-Options'));
        $this->assertMatchesRegularExpression('/^private, max-age=(3599|3600)$/', $response->response()->getHeaderLine('Cache-Control'));

        // Unchanged: 304 without the bytes.
        $etag = $response->response()->getHeaderLine('ETag');
        $this->assertSame('"' . hash('sha256', $this->jpeg()) . '"', $etag);
        $this->fetch($link['url'], ['If-None-Match' => $etag])->assertStatus(304);
    }

    public function testWrongExpiredOrMissingLinks(): void
    {
        $user  = $this->user();
        $store = new FileStore();
        $id    = Uuid::v4();
        $store->put($id, $user['id'], $this->jpeg(), 'image/jpeg');
        $link = $store->signedUrl($id);

        // A changed signature, a longer expiry with the old signature, or another file's id: all look missing.
        $this->assertSame('not_found', $this->body($this->fetch(substr($link['url'], 0, -2) . 'xx'))['error']);
        $this->fetch(preg_replace('/exp=\d+/', 'exp=' . (time() + 999999), $link['url']))->assertStatus(404);
        $other = Uuid::v4();
        $this->fetch(str_replace($id, $other, $link['url']))->assertStatus(404);
        $this->fetch('http://localhost/v1/files/' . $id)->assertStatus(404);

        // Signed right, but expired: the app asks for fresh links.
        $old = $store->signedUrl($id, time() - 7200);
        $this->assertSame('link_expired', $this->body($this->fetch($old['url']))['error']);

        // Signed right for a file that was deleted since.
        $store->delete($id);
        $this->fetch($link['url'])->assertStatus(404);
    }

    public function testDeletingTheAccountDeletesItsFilesFromDisk(): void
    {
        $user  = $this->user();
        $store = new FileStore();
        $ids   = [Uuid::v4(), Uuid::v4()];
        foreach ($ids as $id) {
            $store->put($id, $user['id'], $this->jpeg(), 'image/jpeg');
        }
        $this->api('DELETE', 'account', ['password' => 'cask and label 2026 lasanta'], $user['token'])->assertStatus(202);

        $this->assertSame(0, db_connect()->table('files')->countAllResults());
        $this->assertSame(0, db_connect()->table('users')->countAllResults());
        foreach ($ids as $id) {
            $this->assertFileDoesNotExist($this->root . '/' . substr($id, 0, 2) . '/' . $id);
        }
    }

    /** A released file outlives its owner's account, stays readable by link, and can't be taken over; the app deletes it. */
    public function testAReleasedFileStaysAfterTheAccount(): void
    {
        $user  = $this->user();
        $store = new FileStore();
        [$kept, $gone] = [Uuid::v4(), Uuid::v4()];
        $store->put($kept, $user['id'], $this->jpeg(), 'image/jpeg');
        $store->put($gone, $user['id'], $this->jpeg(), 'image/jpeg');

        $this->assertTrue($store->release($kept));
        $this->assertFalse($store->release(Uuid::v4()));
        $this->api('DELETE', 'account', ['password' => 'cask and label 2026 lasanta'], $user['token'])->assertStatus(202);

        $this->assertSame(0, db_connect()->table('users')->countAllResults());
        $this->assertNull($store->find($gone));
        $this->assertNull($store->find($kept)['user_id']);
        $this->fetch($store->signedUrl($kept)['url'])->assertStatus(200);

        $other = $this->user('other@example.com');
        $this->assertSame('id_taken', $store->put($kept, $other['id'], $this->jpeg(), 'image/jpeg')['error']);

        $this->assertTrue($store->delete($kept));
        $this->assertFileDoesNotExist($this->root . '/' . substr($kept, 0, 2) . '/' . $kept);
    }
}
