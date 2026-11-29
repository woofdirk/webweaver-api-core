<?php

namespace Webweaver\Core\Libraries\Mail;

/** The test environment's mailbox: keeps what would have been sent, sends nothing. */
class MemoryMailSender implements MailSender
{
    /** @var list<array{to: string, subject: string, body: string, html: ?string, images: array<string, string>}> */
    public static array $sent = [];

    public function send(string $to, string $subject, string $body, ?string $html = null, array $images = []): bool
    {
        self::$sent[] = ['to' => $to, 'subject' => $subject, 'body' => $body, 'html' => $html, 'images' => $images];

        return true;
    }

    /** The XXXX-XXXX code in the last mail to [to], or null. */
    public static function lastCodeFor(string $to): ?string
    {
        foreach (array_reverse(self::$sent) as $mail) {
            if ($mail['to'] === $to && preg_match('/\b([A-Z0-9]{4}-[A-Z0-9]{4})\b/', $mail['body'], $m)) {
                return $m[1];
            }
        }

        return null;
    }
}
