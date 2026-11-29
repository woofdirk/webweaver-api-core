<?php

namespace Webweaver\Core\Libraries\Mail;

/**
 * Sends through the SMTP server configured in .env (`email.*`): the host's own mailbox in
 * production, Mailpit locally. A failure is logged and reported, never thrown —
 * the request that triggered the mail must still get an answer.
 */
class SmtpMailSender implements MailSender
{
    public function send(string $to, string $subject, string $body, ?string $html = null, array $images = []): bool
    {
        $email  = service('email', null, false);
        $config = config('Email');
        $email->setFrom($config->fromEmail, $config->fromName);
        $email->setTo($to);
        $email->setSubject($subject);
        if ($html === null) {
            $email->setMailType('text');
            $email->setMessage($body);
        } else {
            // multipart/alternative: clients that can't or won't show HTML get the same text.
            $email->setMailType('html');
            foreach ($images as $name => $path) {
                $email->attach($path, 'inline');
                $html = str_replace('cid:' . $name, 'cid:' . $email->setAttachmentCID($path), $html);
            }
            $email->setMessage($html);
            $email->setAltMessage($body);
        }

        try {
            $sent = $email->send(false);
        } catch (\Throwable $e) {
            $sent = false;
        }
        if (! $sent) {
            // The debugger output can hold the address; keep the log to the essentials.
            log_message('error', 'mail-failed: "{subject}" could not be sent', ['subject' => $subject]);
        }

        return $sent;
    }
}
