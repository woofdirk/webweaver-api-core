<?php

namespace Webweaver\Core\Config;

use CodeIgniter\Config\BaseService;
use Webweaver\Core\Libraries\Auth\AppleRevoker;
use Webweaver\Core\Libraries\Auth\Jwks;
use Webweaver\Core\Libraries\Auth\CurrentUser;
use Webweaver\Core\Libraries\Mail\MailSender;
use Webweaver\Core\Libraries\Mail\MemoryMailSender;
use Webweaver\Core\Libraries\Mail\SmtpMailSender;
use Webweaver\Core\Libraries\Premium\GooglePlay;

/** The core's services, found by CodeIgniter's module discovery: `service('currentUser')`, `service('mailSender')`. */
class Services extends BaseService
{
    /** Who is calling, for the length of one request (set by the bearerAuth filter). */
    public static function currentUser(bool $getShared = true): CurrentUser
    {
        if ($getShared) {
            return static::getSharedInstance('currentUser');
        }

        return new CurrentUser();
    }

    /** SMTP from `.env` (`email.*`); in tests a mailbox in memory that sends nothing. */
    public static function mailSender(bool $getShared = true): MailSender
    {
        if ($getShared) {
            return static::getSharedInstance('mailSender');
        }

        return ENVIRONMENT === 'testing' ? new MemoryMailSender() : new SmtpMailSender();
    }

    /** Public keys of the sign-in providers (Apple, Google); tests inject one with their own keys. */
    public static function jwks(bool $getShared = true): Jwks
    {
        if ($getShared) {
            return static::getSharedInstance('jwks');
        }

        return new Jwks();
    }

    /** Revokes Sign in with Apple at account deletion; tests inject one with a fake HTTP POST. */
    public static function appleRevoker(bool $getShared = true): AppleRevoker
    {
        if ($getShared) {
            return static::getSharedInstance('appleRevoker');
        }

        return new AppleRevoker();
    }

    /** The Google Play Developer API; tests inject one with a fake HTTP client. */
    public static function googlePlay(bool $getShared = true): GooglePlay
    {
        if ($getShared) {
            return static::getSharedInstance('googlePlay');
        }

        return new GooglePlay();
    }
}
