<?php

namespace Webweaver\Core\Config;

use CodeIgniter\Config\BaseService;
use Webweaver\Core\Libraries\Auth\CurrentUser;
use Webweaver\Core\Libraries\Mail\MailSender;
use Webweaver\Core\Libraries\Mail\MemoryMailSender;
use Webweaver\Core\Libraries\Mail\SmtpMailSender;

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
}
