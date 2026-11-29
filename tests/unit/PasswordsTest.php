<?php

namespace Tests\unit;

use CodeIgniter\Test\CIUnitTestCase;
use Webweaver\Core\Libraries\Auth\AuthCodes;
use Webweaver\Core\Libraries\Auth\CommonPasswords;
use Webweaver\Core\Libraries\Auth\PasswordHasher;

final class PasswordsTest extends CIUnitTestCase
{
    public function testCommonPasswordsAreFoundInAnyCase(): void
    {
        $this->assertTrue(CommonPasswords::contains('password12'));
        $this->assertTrue(CommonPasswords::contains('PassWord12'));
        $this->assertFalse(CommonPasswords::contains('cask and label 2026 lasanta'));
    }

    public function testPasswordProblems(): void
    {
        $this->assertSame('password_too_short', CommonPasswords::problem('short'));
        $this->assertSame('common_password', CommonPasswords::problem('password12'));
        $this->assertNull(CommonPasswords::problem('cask and label 2026 lasanta'));
    }

    public function testHashIsArgon2idAndPeppered(): void
    {
        $hash = PasswordHasher::hash('a long enough password');
        $this->assertStringStartsWith('$argon2id$', $hash);
        $this->assertTrue(PasswordHasher::verify('a long enough password', $hash));
        $this->assertFalse(PasswordHasher::verify('another password', $hash));
        // Without the pepper the plain password doesn't match.
        $this->assertFalse(password_verify('a long enough password', $hash));
        $this->assertFalse(PasswordHasher::verify('anything', null));
    }

    public function testCodesAreNormalisedAndFormatted(): void
    {
        $this->assertSame('K7PM3QXD', AuthCodes::normalise(' k7pm-3qxd '));
        $this->assertSame('K7PM-3QXD', AuthCodes::format('K7PM3QXD'));
    }
}
