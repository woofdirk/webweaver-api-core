<?php

namespace Webweaver\Core\Libraries\Mail;

/**
 * The mails an account gets, in the account's language: codes for verifying the address and resetting the password,
 * and security notices. HTML in the app's layout with the same words as plain text alongside. The code is in the
 * body, not the subject, and the HTML's preview line is the subject, so the code doesn't show on a locked screen.
 * Texts in `Language/<locale>/WebweaverMail.php`, with `{app}` as the app's name (WebweaverCore::$appName).
 */
class AccountMail
{
    public function verificationCode(string $to, string $locale, string $code): bool
    {
        return $this->send($to, $locale, 'verify', ['code' => $code]);
    }

    public function resetCode(string $to, string $locale, string $code): bool
    {
        return $this->send($to, $locale, 'reset', ['code' => $code]);
    }

    public function passwordChanged(string $to, string $locale): bool
    {
        return $this->send($to, $locale, 'changed', []);
    }

    public function signInLocked(string $to, string $locale, int $minutes): bool
    {
        return $this->send($to, $locale, 'locked', ['minutes' => $minutes]);
    }

    /** The background deletion finished. */
    public function accountDeleted(string $to, string $locale): bool
    {
        return $this->send($to, $locale, 'deleted', []);
    }

    private function send(string $to, string $locale, string $kind, array $params): bool
    {
        $config  = config('WebweaverCore');
        $params += ['app' => $config->appName, 'support' => $config->supportEmail];
        $subject = lang('WebweaverMail.' . $kind . 'Subject', $params, $locale);
        $message = lang('WebweaverMail.' . $kind . 'Body', $params, $locale) . "\n\n" . lang('WebweaverMail.signature', $params, $locale);
        $footer  = lang($config->supportEmail !== '' ? 'WebweaverMail.footerSupport' : 'WebweaverMail.footer', $params, $locale);
        $images  = $config->mailLogo !== null && is_file($config->mailLogo) ? ['logo' => $config->mailLogo] : [];

        return service('mailSender')->send($to, $subject, $message . "\n\n--\n" . $footer, self::html($locale, $subject, $message, $footer, $images !== []), $images);
    }

    /**
     * The plain text as HTML: one paragraph per blank-line-separated block; a block that is only the code
     * (XXXX-XXXX) becomes the code box.
     */
    public static function html(string $locale, string $subject, string $message, string $footer, bool $withLogo = false): string
    {
        $blocks = [];
        foreach (preg_split('/\n\s*\n/', trim($message)) as $paragraph) {
            $text     = trim($paragraph);
            $blocks[] = ['kind' => preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/', $text) === 1 ? 'code' : 'text', 'text' => $text];
        }
        $config = config('WebweaverCore');

        return view('Webweaver\Core\Views\mail\account', [
            'locale'   => $locale,
            'subject'  => $subject,
            'blocks'   => $blocks,
            'footer'   => $footer,
            'appName'  => $config->appName,
            'accent'   => $config->mailAccent,
            'support'  => $config->supportEmail,
            'withLogo' => $withLogo,
        ], ['saveData' => false]);
    }
}
