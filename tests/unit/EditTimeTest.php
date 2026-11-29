<?php

namespace Tests\unit;

use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;
use Webweaver\Core\Libraries\Sync\ChangeFeed;
use Webweaver\Core\Libraries\Sync\EditTime;
use Webweaver\Core\Libraries\Sync\Etag;

final class EditTimeTest extends CIUnitTestCase
{
    public function testParseGivesUtcWithMilliseconds(): void
    {
        $now = (float) strtotime('2026-11-29 18:00:00 UTC');
        $this->assertSame('2026-11-29 18:04:12.345', EditTime::parse('2026-11-29T18:04:12.345Z', $now));
        $this->assertSame('2026-11-29 18:04:12.000', EditTime::parse('2026-11-29T18:04:12Z', $now));
        $this->assertSame('2026-11-29 17:04:12.300', EditTime::parse('2026-11-29T18:04:12.3+01:00', $now));
        $this->assertNull(EditTime::parse('2026-11-29 18:04:12', $now));
        $this->assertNull(EditTime::parse('yesterday', $now));
        $this->assertNull(EditTime::parse('2026-13-45T18:04:12Z', $now));
    }

    public function testAPhoneClockFarAheadBecomesTheServersTime(): void
    {
        $now = (float) strtotime('2026-11-29 18:00:00 UTC') + 0.25;
        // 4 minutes ahead is accepted as is; an hour ahead becomes now.
        $this->assertSame('2026-11-29 18:04:00.000', EditTime::parse('2026-11-29T18:04:00.000Z', $now));
        $this->assertSame('2026-11-29 18:00:00.250', EditTime::parse('2026-11-29T19:00:00.000Z', $now));
    }

    public function testIsoForTheApi(): void
    {
        $this->assertSame('2026-11-29T18:04:12.345Z', EditTime::iso('2026-11-29 18:04:12.345'));
        $this->assertSame('2026-11-29T18:04:12.345Z', EditTime::iso('2026-11-29 18:04:12.345678'));
        $this->assertNull(EditTime::iso(null));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\.\d{6}$/', EditTime::serverNow());
    }

    public function testCursorsRoundTripAndRefuseGarbage(): void
    {
        $cursor = ChangeFeed::encode('2026-11-29 18:04:12.345678', 'aaaaaaaa-0000-0000-0000-000000000000');
        $this->assertSame(['2026-11-29 18:04:12.345678', 'aaaaaaaa-0000-0000-0000-000000000000'], ChangeFeed::decode($cursor));
        $this->assertSame(['', ''], ChangeFeed::decode(ChangeFeed::encode('', '')));
        $this->assertNull(ChangeFeed::decode('not a cursor!'));
        $this->assertNull(ChangeFeed::decode(base64_encode("1' OR 1=1 --|x")));
    }

    public function testEtags(): void
    {
        $etag = Etag::of(['a' => 1]);
        $this->assertSame($etag, Etag::of(['a' => 1]));
        $this->assertNotSame($etag, Etag::of(['a' => 2]));

        $request = Services::incomingrequest(null, false)->setHeader('If-None-Match', 'W/' . $etag . ', "other"');
        $this->assertTrue(Etag::matches($request, $etag));
        $this->assertFalse(Etag::matches($request->setHeader('If-None-Match', '"other"'), $etag));
    }
}
