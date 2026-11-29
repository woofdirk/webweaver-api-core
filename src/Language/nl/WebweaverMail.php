<?php

// E-mails voor het account (AccountMail). Platte tekst, ook omgezet naar de HTML-versie: lege regels scheiden
// alinea's, en een regel met alleen {code} (XXXX-XXXX) wordt het codevak. {app} is de naam van de app, {support} het
// supportadres.
return [
    'verifySubject'  => 'Bevestig je e-mailadres voor {app}',
    'verifyBody'     => "Je code om dit e-mailadres te bevestigen in de {app}-app:\n\n    {code}\n\nDe code is 30 minuten geldig. Heb je geen {app}-account aangemaakt? Dan kun je deze e-mail negeren.",
    'resetSubject'   => 'Stel je {app}-wachtwoord opnieuw in',
    'resetBody'      => "Je code om een nieuw {app}-wachtwoord in te stellen:\n\n    {code}\n\nDe code is 30 minuten geldig en werkt één keer. Heb je dit niet gevraagd? Dan kun je deze e-mail negeren: je wachtwoord blijft zoals het is.",
    'changedSubject' => 'Je {app}-wachtwoord is gewijzigd',
    'changedBody'    => "Het wachtwoord van je {app}-account is net gewijzigd, en je andere toestellen zijn afgemeld.\n\nWas jij dit niet? Stel je wachtwoord dan nu opnieuw in in de app (\"Wachtwoord vergeten?\").",
    'lockedSubject'  => 'Iemand probeerde aan te melden op je {app}-account',
    'lockedBody'     => "Iemand probeerde meermaals aan te melden op je {app}-account met een verkeerd wachtwoord. Aanmelden met een wachtwoord is daarom {minutes} minuten gepauzeerd. Je toestellen die al aangemeld zijn, blijven werken.\n\nWas jij dit? Wacht dan even of stel je wachtwoord opnieuw in in de app. Was jij het niet? Dan hoef je niets te doen: het wachtwoord werd niet aanvaard.",
    'deletedSubject' => 'Je {app}-account is verwijderd',
    'deletedBody'    => "Je {app}-account is verwijderd, met alles wat onze server ervoor bewaarde.\n\nGegevens op je telefoons blijven daar tot je de app verwijdert. Dit adres kan op elk moment voor een nieuw account gebruikt worden.",
    'signature'      => '— {app}',
    'footer'         => 'Je krijgt deze e-mail omdat dit adres gebruikt wordt voor een {app}-account.',
    'footerSupport'  => 'Je krijgt deze e-mail omdat dit adres gebruikt wordt voor een {app}-account. Vragen? {support}',
];
