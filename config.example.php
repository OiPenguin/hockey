<?php
// Kopier denne filen til config.php og fyll inn verdiene.
// config.php skal ALDRI committes til git.

// Database (SQLite — absolutt sti til .sqlite-filen)
define('DB_PATH', __DIR__ . '/data/hockey.sqlite');

// Applikasjon
define('APP_URL',    'https://lak.kvisle.no/hockey');  // Ingen trailing slash
define('APP_BASE',   '/hockey');                        // Sti fra domenerot
define('APP_SECRET', 'bytt_til_lang_tilfeldig_streng'); // Brukes til CSRF og tokens

// Sesjonsnavn (unikt per app på delt hosting)
define('SESJON_NAVN', 'HOCKEY_SID');

// Feilhåndtering: sett til true under utvikling
define('DEBUG_MODUS', false);

// Tidssone
date_default_timezone_set('Europe/Oslo');

// E-post via Brevo SMTP (valgfritt — faller tilbake til PHP mail() hvis SMTP_HOST er tom)
define('SMTP_HOST', 'smtp-relay.brevo.com');
define('SMTP_PORT', 587);
define('SMTP_USER', '');  // Brevo SMTP-brukernavn
define('SMTP_PASS', '');  // Brevo SMTP-nøkkel
define('MAIL_FROM', 'lars@kvisle.no');
