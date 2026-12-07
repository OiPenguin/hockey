<?php
declare(strict_types=1);

// Sett opp feilhåndtering tidlig
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/data/php-errors.log');

// Installer-sjekk: config.php finnes ikke → vis installasjonsveileder
if (!file_exists(__DIR__ . '/config.php')) {
    header('Location: /hockey/setup/');
    exit;
}

// Installer-sjekk: setup.lock ikke satt → vis installasjonsveileder
if (!file_exists(__DIR__ . '/setup/setup.lock')) {
    header('Location: /hockey/setup/');
    exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/includes/funksjoner.php';

// Aktiver feilvisning i debug-modus
if (defined('DEBUG_MODUS') && DEBUG_MODUS) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

// Start sikker sesjon
sesjon_start_sikker();

// Sjekk husket innlogging (cookie-token) før ruting
husket_innlogging_sjekk();

// Ruting
$rute = trim($_GET['rute'] ?? '', '/');

// Last inn aktive moduler og registrer ruter
$modulruter = last_modulruter();

// Kjernruter
$kjernruter = [
    ''                => __DIR__ . '/views/hjem.php',
    'logg-inn'        => __DIR__ . '/views/logg-inn.php',
    'logg-ut'         => __DIR__ . '/views/logg-ut.php',
    'glemt-passord'   => __DIR__ . '/views/glemt-passord.php',
    'nytt-passord'    => __DIR__ . '/views/nytt-passord.php',
    'engangskode'     => __DIR__ . '/views/engangskode.php',
    'admin'           => __DIR__ . '/views/admin/index.php',
    'admin/brukere'   => __DIR__ . '/views/admin/brukere.php',
    'admin/brukere/rediger' => __DIR__ . '/views/admin/rediger-bruker.php',
    'admin/spillere'  => __DIR__ . '/views/admin/spillere.php',
    'admin/spillere/rediger' => __DIR__ . '/views/admin/rediger-spiller.php',
    'admin/spillere/hurtig'  => __DIR__ . '/views/admin/hurtig-spiller.php',
    'admin/del'              => __DIR__ . '/views/admin/del.php',
    'manifest.json'          => __DIR__ . '/views/manifest.php',
    'admin/import'    => __DIR__ . '/views/admin/import-spillere.php',
    'admin/innstillinger' => __DIR__ . '/views/admin/innstillinger.php',
    'admin/moduler'    => __DIR__ . '/views/admin/moduler.php',
    'admin/logo'       => __DIR__ . '/views/admin/logo.php',
    'admin/migrering'  => __DIR__ . '/setup/migrering.php',
    'admin/hjelp'      => __DIR__ . '/views/admin/hjelp.php',
    'min-profil'       => __DIR__ . '/views/min-profil.php',
    'hjelp'            => __DIR__ . '/views/hjelp/index.php',
];

$alle_ruter = array_merge($kjernruter, $modulruter);

if (isset($alle_ruter[$rute]) && file_exists($alle_ruter[$rute])) {
    require $alle_ruter[$rute];
} else {
    http_response_code(404);
    require __DIR__ . '/views/404.php';
}
