<?php

// Account mails (AccountMail). Plain text, also turned into the HTML version: blank lines separate paragraphs, and a
// line with only {code} (XXXX-XXXX) becomes the code box. {app} is the app's name, {support} its support address.
return [
    'verifySubject'  => 'Confirm your email address for {app}',
    'verifyBody'     => "Your code to confirm this email address in the {app} app:\n\n    {code}\n\nIt's valid for 30 minutes. If you didn't create a {app} account, you can ignore this email.",
    'resetSubject'   => 'Reset your {app} password',
    'resetBody'      => "Your code to set a new {app} password:\n\n    {code}\n\nIt's valid for 30 minutes and can be used once. If you didn't ask for this, you can ignore this email: your password stays as it is.",
    'changedSubject' => 'Your {app} password was changed',
    'changedBody'    => "The password of your {app} account was just changed, and your other devices were signed out.\n\nIf that wasn't you, reset your password in the app now (\"Forgot password?\").",
    'lockedSubject'  => 'Someone tried to sign in to your {app} account',
    'lockedBody'     => "Someone tried to sign in to your {app} account with a wrong password several times, so signing in with a password is paused for {minutes} minutes. Your devices that are already signed in keep working.\n\nIf that was you, wait a moment or reset your password in the app. If it wasn't, nothing is needed: the password wasn't accepted.",
    'deletedSubject' => 'Your {app} account has been deleted',
    'deletedBody'    => "Your {app} account has been deleted, with everything our server held for it.\n\nData on your phones stays there until you remove the app. This address can be used for a new account at any time.",
    'signature'      => '— {app}',
    'footer'         => "You're getting this email because this address is used for a {app} account.",
    'footerSupport'  => "You're getting this email because this address is used for a {app} account. Questions? {support}",
];
