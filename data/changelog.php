<?php
declare(strict_types=1);

return [
    '0.2.0' => [
        'dato'    => '2026-12-05',
        'tittel'  => 'Auth-forbedringer, bruker-rollen og treningsstatistikk',
        'endringer' => [
            ['tekst' => 'Vis/skjul passord-knapp på innlogging og setup', 'type' => 'nytt'],
            ['tekst' => 'Husk meg i 90 dager (token-basert, fungerer på tvers av enheter)', 'type' => 'nytt'],
            ['tekst' => 'Glemt passord: tilbakestillingslenke sendt på e-post (gyldig 30 min)', 'type' => 'nytt'],
            ['tekst' => 'Engangskode-innlogging: 6-sifret kode via e-post (gyldig 10 min)', 'type' => 'nytt'],
            ['tekst' => 'Bruker-rollen (rolle=1) aktivert: kan se treningsliste og rekker (lesevisning)', 'type' => 'nytt'],
            ['tekst' => 'Treningsstatistikk: nøkkeltall, treninger per måned, topp-deltakere, posisjonsoversikt', 'type' => 'nytt'],
            ['tekst' => 'Les-bare rekke-visning (rekker/vis) for rolle=1 og utskrift', 'type' => 'nytt'],
            ['tekst' => 'Skriv ut-knapp i rekke-editoren', 'type' => 'nytt'],
            ['tekst' => 'Databasemigrasjon 0.2.0: innlogging_tokens + passord_tokens', 'type' => 'nytt'],
        ],
    ],
    '0.1.2' => [
        'dato'    => '2026-12-05',
        'tittel'  => 'Fiks: CageFS-kompatibel databasetilkobling i installer',
        'endringer' => [
            ['tekst' => 'Installer prøver automatisk 127.0.0.1 (TCP) hvis localhost (Unix socket) feiler under CageFS', 'type' => 'fikset'],
            ['tekst' => 'Faktisk PDO-feilmelding vises i installeren ved tilkoblingsfeil', 'type' => 'fikset'],
        ],
    ],
    '0.1.1' => [
        'dato'    => '2026-12-04',
        'tittel'  => 'Fiks: .htaccess-kompatibilitet',
        'endringer' => [
            ['tekst' => 'Fjernet php_flag-direktiver (ikke støttet av LSPHP FastCGI)', 'type' => 'fikset'],
            ['tekst' => 'Byttet Require all denied → Order allow,deny/Deny from all (Apache 2.2-kompatibel syntax)', 'type' => 'fikset'],
            ['tekst' => 'La til IfModule-wrapper rundt RewriteEngine', 'type' => 'fikset'],
        ],
    ],
    '0.1.0' => [
        'dato'    => '2026-12-03',
        'tittel'  => 'Første versjon',
        'endringer' => [
            'Grunnstruktur: auth, roller, adminpanel',
            'Installasjonsveileder (5 steg)',
            'Spillerdatabase med import fra CSV/JSON/tekstliste',
            'Rekke-modul: automatisk generering fra deltakerliste',
            'Dra/slipp-editor med touch-støtte',
            'Kopier rekker til utklippstavle (Spond-format)',
            'Konfigurerbare lagnavn, sitenavn, slogan og farger',
            'Modulbasert arkitektur',
        ],
    ],
];
