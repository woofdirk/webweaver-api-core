<?php

namespace Webweaver\Core\Libraries\Mail;

/**
 * Sends one email: plain text, optionally with an HTML version of the same text.
 * Swapped for a fake in tests (Services::injectMock('mailSender', …)).
 */
interface MailSender
{
    /**
     * True when the mail server accepted it (not a guarantee it arrives).
     *
     * @param array<string, string> $images Inline images by name: the HTML refers to them as
     *                                      `cid:<name>`, and they travel inside the mail.
     */
    public function send(string $to, string $subject, string $body, ?string $html = null, array $images = []): bool;
}
