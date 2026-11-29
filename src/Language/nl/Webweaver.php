<?php

// Teksten bij de foutcodes van de kern (`{"error": "<code>", "message": …}`). Een app voegt eigen codes toe in haar
// eigen Language/<locale>/Webweaver.php; CodeIgniter voegt de bestanden samen.
return [
    'invalid_token'         => 'Je bent afgemeld. Meld je opnieuw aan.',
    'rate_limited'          => 'Te veel verzoeken. Probeer het straks opnieuw.',
    'invalid_field'         => 'Niet alle velden zijn juist ingevuld.',
    'invalid_json'          => 'Het verzoek kon niet gelezen worden.',
    'sign_in_failed'        => 'Aanmelden is niet gelukt. Probeer het opnieuw.',
    'reauth_failed'         => "Dat bevestigde niet dat jij het bent. Meld je opnieuw aan en probeer het nog eens.",
    'invalid_credentials'   => 'Onjuist e-mailadres of wachtwoord.',
    'login_locked'          => 'Te veel pogingen. Probeer het over {minutes} minuten opnieuw.',
    'login_address_limited' => 'Te veel mislukte aanmeldingen vanaf dit netwerk. Probeer het over een uur opnieuw.',
    'password_incorrect'    => 'Onjuist wachtwoord.',
    'password_too_short'    => 'Het wachtwoord moet minstens {min} tekens lang zijn.',
    'common_password'       => 'Dit wachtwoord komt te vaak voor en is makkelijk te raden. Kies een ander.',
    'invalid_email'         => 'Dit is geen geldig e-mailadres.',
    'email_taken'           => 'Er bestaat al een account met dit e-mailadres.',
    'code_invalid'          => 'Deze code is fout of verlopen. Kijk de e-mail na, of vraag een nieuwe code.',
    'code_send_limit'       => 'Je vroeg al meerdere codes. Wacht een uur en vraag het dan opnieuw.',
    'reset_sent'            => 'Als er een account bestaat voor dit adres, hebben we een code gestuurd.',
    'verify_required'       => 'Bevestig eerst je e-mailadres: vul de code in die we je mailden.',
    'no_password'           => 'Dit account meldt aan met Apple of Google en heeft geen wachtwoord.',
    'not_found'             => 'Niet gevonden.',
    'not_allowed'           => 'Dit mag je niet doen.',
    'server_error'          => 'Er ging iets mis op de server ({id}). Probeer het later opnieuw.',
    'migrate_not_configured' => 'SYSTEM_MIGRATE_TOKEN is niet ingesteld op deze server.',
    'migrate_secret_invalid' => 'Migratiegeheim ontbreekt of is ongeldig.',
    'migrate_failed'        => 'De migraties zijn mislukt. Kijk de serverlogs na.',
];
