<?php

namespace Tests\unit;

use CodeIgniter\Test\CIUnitTestCase;
use Webweaver\Core\Libraries\Uuid;

final class UuidTest extends CIUnitTestCase
{
    public function testV4IsRandomVersion4AndLowerCase(): void
    {
        $id = Uuid::v4();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id);
        $this->assertNotSame($id, Uuid::v4());
    }

    public function testIsValidAcceptsOnlyTheCanonicalLowerCaseForm(): void
    {
        $this->assertTrue(Uuid::isValid('aaaaaaaa-0000-0000-0000-000000000000'));
        $this->assertFalse(Uuid::isValid('AAAAAAAA-0000-0000-0000-000000000000'));
        $this->assertFalse(Uuid::isValid('aaaaaaaa0000-0000-0000-000000000000'));
        $this->assertFalse(Uuid::isValid("aaaaaaaa-0000-0000-0000-000000000000\n"));
    }
}
