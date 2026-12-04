<?php
declare(strict_types=1);

return [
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
