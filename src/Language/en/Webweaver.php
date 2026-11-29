<?php

// Messages for the error codes of the core (`{"error": "<code>", "message": …}`). An app adds its own codes in its own
// Language/<locale>/Webweaver.php; CodeIgniter merges the files.
return [
    'invalid_token'         => 'You are signed out. Sign in again.',
    'rate_limited'          => 'Too many requests. Please try again shortly.',
    'invalid_field'         => 'Some fields are not filled in correctly.',
    'invalid_json'          => 'The request could not be read.',
    'sign_in_failed'        => "Signing in didn't work. Please try again.",
    'reauth_failed'         => "That didn't confirm it's you. Sign in again, then try once more.",
    'invalid_credentials'   => 'Invalid email or password.',
    'login_locked'          => 'Too many attempts. Try again in {minutes} minutes.',
    'login_address_limited' => 'Too many failed sign-ins from this network. Try again in an hour.',
    'password_incorrect'    => 'Incorrect password.',
    'password_too_short'    => 'The password must be at least {min} characters long.',
    'common_password'       => 'This password is too common and easy to guess. Choose another one.',
    'invalid_email'         => 'This is not a valid email address.',
    'email_taken'           => 'An account with this email address already exists.',
    'code_invalid'          => 'This code is wrong or has expired. Check the email, or ask for a new code.',
    'code_send_limit'       => 'You asked for several codes already. Wait an hour, then ask again.',
    'reset_sent'            => "If an account exists for this address, we've sent a code.",
    'verify_required'       => 'Confirm your email address first: enter the code we emailed you.',
    'no_password'           => 'This account signs in with Apple or Google and has no password.',
    'not_found'             => 'Not found.',
    'not_allowed'           => 'You are not allowed to do this.',
    'server_error'          => 'Something went wrong on the server ({id}). Please try again later.',
    'migrate_not_configured' => 'SYSTEM_MIGRATE_TOKEN is not configured on this server.',
    'migrate_secret_invalid' => 'Missing or invalid migrate secret.',
    'migrate_failed'        => 'Migration run failed. Check the server logs.',
];
