<?php
return [
    'title' => 'LMC Advent of AI',
    'year' => 2026,
    'month' => 12,
    // Tage mit Türchen (Arbeitstage + Heiligabend)
    'days' => [1, 2, 3, 4, 7, 8, 9, 10, 11, 14, 15, 16, 17, 18, 21, 22, 23, 24],
    // Dieses Türchen wird groß dargestellt und bringt die Überraschung
    'bigDay' => 24,
    // Uhrzeit, ab der das Türchen des Tages offen ist
    'releaseHour' => 7,
    'timeZone' => 'Europe/Berlin',
    // Nur Adressen dieser Domains dürfen ein Konto anlegen
    'emailDomains' => ['siemens.com'],
    // Absender der Code-Mails (muss eine Adresse der Hosting-Domain sein)
    'mailFrom' => 'noreply@lmc-advent-of-ai.de',
    // Anmeldung: 'code' = eigenes Konto mit Code per Mail. 'entra' = Azure App Service meldet über Entra ID an;
    // dafür in Azure die App-Einstellung AOAI_LOGIN=entra setzen. Nur zusammen mit eingeschalteter
    // Azure-Authentifizierung verwenden – ohne sie könnte sich jeder als beliebige Person ausgeben.
    'login' => getenv('AOAI_LOGIN') === 'entra' ? 'entra' : 'code',
    // Ab diesem Tag wird die Datenbank mit allen Konten und Spielständen gelöscht (steht so im Datenschutzhinweis)
    'purgeDate' => '2027-02-01',
];
