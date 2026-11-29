<?php
/**
 * An account mail: the app's name (with its logo as `cid:logo` when there is one), one card headed by the subject,
 * the paragraphs with the code line as the code box, and a footer. Tables and inline styles, because that's what
 * mail clients render reliably.
 *
 * @var string                                         $locale
 * @var string                                         $subject
 * @var list<array{kind: 'text'|'code', text: string}> $blocks
 * @var string                                         $footer
 * @var string                                         $appName
 * @var string                                         $accent
 * @var string                                         $support
 * @var bool                                           $withLogo
 */
$font = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
$mono = "ui-monospace, 'SFMono-Regular', Menlo, Consolas, 'Courier New', monospace";
$ink  = '#1F1A17';
$link = static function (string $html) use ($support, $accent): string {
    if ($support === '') {
        return $html;
    }
    $quoted = preg_quote(esc($support), '/');

    return (string) preg_replace('/\b(' . $quoted . ')\b/', '<a href="mailto:$1" style="color:' . esc($accent, 'attr') . ';text-decoration:underline;">$1</a>', $html);
};
?>
<!doctype html>
<html lang="<?= esc($locale, 'attr') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title><?= esc($subject) ?></title>
<style>
  @media (prefers-color-scheme: dark) {
    .ww-page { background: #161311 !important; }
    .ww-card { background: #221E1B !important; border-color: #3D3631 !important; }
    .ww-text, .ww-heading, .ww-name { color: #EEE7E1 !important; }
    .ww-code { background: #3D3631 !important; color: #FFFFFF !important; }
    .ww-footer { color: #BDB3AA !important; }
  }
</style>
</head>
<body class="ww-page" style="margin:0;padding:0;background:#F7F3EF;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;"><?= esc($subject) ?><?= str_repeat('&#8199;&#847; ', 90) ?></div>
<table role="presentation" class="ww-page" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F7F3EF;">
  <tr>
    <td align="center" style="padding:24px 12px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">
        <tr>
          <td style="padding:0 8px 16px 8px;">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
              <tr>
<?php if ($withLogo): ?>
                <td style="vertical-align:middle;padding-right:12px;"><img src="cid:logo" width="44" height="44" alt="" style="display:block;border:0;width:44px;height:44px;"></td>
<?php endif ?>
                <td class="ww-name" style="vertical-align:middle;font-family:<?= $font ?>;font-size:24px;font-weight:800;color:<?= esc($accent, 'attr') ?>;"><?= esc($appName) ?></td>
              </tr>
            </table>
          </td>
        </tr>
        <tr>
          <td class="ww-card" style="background:#FFFFFF;border-radius:16px;padding:28px 28px 20px 28px;border:1px solid #E7DED6;">
            <h1 class="ww-heading" style="margin:0 0 16px 0;font-family:<?= $font ?>;font-size:21px;line-height:1.3;font-weight:700;color:<?= $ink ?>;"><?= esc($subject) ?></h1>
<?php foreach ($blocks as $block): ?>
<?php if ($block['kind'] === 'code'): ?>
            <div class="ww-code" style="margin:4px 0 20px 0;padding:16px 12px;background:#F1E6DA;border-radius:12px;text-align:center;font-family:<?= $mono ?>;font-size:30px;font-weight:700;letter-spacing:6px;color:<?= $ink ?>;"><?= esc($block['text']) ?></div>
<?php else: ?>
            <p class="ww-text" style="margin:0 0 16px 0;font-family:<?= $font ?>;font-size:16px;line-height:1.55;color:<?= $ink ?>;"><?= $link(nl2br(esc($block['text']), false)) ?></p>
<?php endif ?>
<?php endforeach ?>
          </td>
        </tr>
        <tr>
          <td class="ww-footer" style="padding:16px 8px 0 8px;font-family:<?= $font ?>;font-size:13px;line-height:1.5;color:#6B615A;"><?= $link(nl2br(esc($footer), false)) ?></td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
