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

// Multilag: ekstraher lag-slug som første URL-segment
$rute_deler = explode('/', $rute, 2);
if ($rute_deler[0] !== '') {
    $lag_stmt = db()->prepare('SELECT * FROM lag WHERE slug = ? AND aktiv = 1 LIMIT 1');
    $lag_stmt->execute([$rute_deler[0]]);
    $lag_rad = $lag_stmt->fetch();
    if ($lag_rad) {
        sett_aktiv_lag($lag_rad);
        $rute = $rute_deler[1] ?? '';
    }
}

// Ingen lag-kontekst: sjekk globale ruter før redirect
if (!aktiv_lag()) {
    // API-ruter og superadmin-sider som ikke trenger lag-slug i URL
    $_globale_ruter = [
        'api/spond-cron'  => __DIR__ . '/views/admin/api-spond-cron-global.php',
        'api/rekker-cron' => __DIR__ . '/views/admin/api-rekker-cron-global.php',
        'api/backup-cron' => __DIR__ . '/views/admin/api-backup-cron-global.php',
        'admin/migrering' => __DIR__ . '/setup/migrering.php',
        'live'                => __DIR__ . '/views/live-global.php',
        'tavle'               => __DIR__ . '/views/tavle-global.php',
        'api/ks-pub-global'   => __DIR__ . '/views/api-ks-pub-global.php',
    ];
    if (isset($_globale_ruter[$rute]) && file_exists($_globale_ruter[$rute])) {
        require $_globale_ruter[$rute];
        exit;
    }
    unset($_globale_ruter);

    $foerste = db()->query('SELECT * FROM lag WHERE aktiv = 1 ORDER BY id LIMIT 1')->fetch();
    if ($foerste) {
        if ($rute !== '') {
            // Dyplenke uten lag-slug: videresend til riktig lag-URL
            header('Location: ' . rtrim(APP_URL, '/') . '/' . $foerste['slug'] . '/' . $rute);
            exit;
        }
        // Rotadressen /hockey/: vis landingssiden med første lags kontekst (ingen omdiriging)
        sett_aktiv_lag($foerste);
    } else {
        http_response_code(503);
        die('Ingen lag registrert. <a href="/hockey/setup/">Kjør installasjonsveilederen</a>.');
    }
}

// Vedlikeholdsmodus: blokkerer ikke-admins med 503
if (file_exists(__DIR__ . '/data/.maintenance') && !har_rolle(2)) {
    $tillatt = in_array($rute, ['logg-inn', 'logg-ut', 'glemt-passord', 'nytt-passord', 'engangskode', 'totp-oppsett', 'bekreft-totp', 'registrer', 'velg-lag', 'api/spond-cron', 'api/rekker-cron', 'api/ks-live', 'api/ks-pub', 'api/backup-cron', 'kampsekretariat/live-pub', 'kampsekretariat/scoreboard', 'live', 'tavle']);
    if (!$tillatt) {
        http_response_code(503);
        require __DIR__ . '/views/vedlikehold.php';
        exit;
    }
}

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
    'totp-oppsett'    => __DIR__ . '/views/totp-oppsett.php',
    'bekreft-totp'    => __DIR__ . '/views/bekreft-totp.php',
    'registrer'       => __DIR__ . '/views/registrer.php',
    'velg-lag'        => __DIR__ . '/views/velg-lag.php',
    'admin'           => __DIR__ . '/views/admin/index.php',
    'admin/brukere'         => __DIR__ . '/views/admin/brukere.php',
    'admin/brukere/rediger' => __DIR__ . '/views/admin/rediger-bruker.php',
    'admin/lag'             => __DIR__ . '/views/admin/lag.php',
    'admin/lag/rediger'     => __DIR__ . '/views/admin/rediger-lag.php',
    'admin/spillere'             => __DIR__ . '/views/admin/spillere.php',
    'admin/spillere/rediger'     => __DIR__ . '/views/admin/rediger-spiller.php',
    'admin/spillere/hurtig'      => __DIR__ . '/views/admin/hurtig-spiller.php',
    'admin/spillere/auto-passiv' => __DIR__ . '/views/admin/auto-passiv.php',
    'admin/spillere/bilde'       => __DIR__ . '/views/admin/api-spiller-bilde.php',
    'admin/spillere/duplikater'  => __DIR__ . '/views/admin/spiller-duplikater.php',
    'admin/del'              => __DIR__ . '/views/admin/del.php',
    'manifest.json'          => __DIR__ . '/views/manifest.php',
    'admin/import'    => __DIR__ . '/views/admin/import-spillere.php',
    'admin/spond'              => __DIR__ . '/views/admin/spond.php',
    'admin/spond-sync'         => __DIR__ . '/views/admin/spond-sync.php',
    'admin/spond-aktiviteter'  => __DIR__ . '/views/admin/spond-aktiviteter.php',
    'admin/steder'    => __DIR__ . '/views/admin/steder.php',
    'admin/innstillinger' => __DIR__ . '/views/admin/innstillinger.php',
    'admin/moduler'    => __DIR__ . '/views/admin/moduler.php',
    'admin/logo'       => __DIR__ . '/views/admin/logo.php',
    'admin/migrering'  => __DIR__ . '/setup/migrering.php',
    'admin/bruksstatistikk' => __DIR__ . '/views/admin/bruksstatistikk.php',
    'admin/backup'      => __DIR__ . '/views/admin/backup.php',
    'admin/hjelp'       => __DIR__ . '/views/admin/hjelp.php',
    'api/spond-cron'    => __DIR__ . '/views/admin/api-spond-cron.php',
    'admin/rekker-test' => __DIR__ . '/views/admin/rekker-test.php',
    'admin/onboarding'  => __DIR__ . '/views/admin/onboarding.php',
    'admin/sesonger'    => __DIR__ . '/views/admin/sesonger.php',
    'min-profil'       => __DIR__ . '/views/min-profil.php',
    'min-profil/bilde' => __DIR__ . '/views/api-min-profil-bilde.php',
    'hjelp'            => __DIR__ . '/views/hjelp/index.php',
];

$alle_ruter = array_merge($kjernruter, $modulruter);

// Logg sidevisning for innloggede brukere (hopper over støyruter)
$_logg_skip = ['logg-inn', 'logg-ut', 'glemt-passord', 'nytt-passord', 'engangskode', 'totp-oppsett', 'bekreft-totp', 'registrer', 'velg-lag', 'manifest.json', 'api/spond-cron', 'api/rekker-cron', 'api/ks-live', 'api/ks-pub', 'api/backup-cron', 'kampsekretariat/live-pub', 'kampsekretariat/scoreboard', 'admin/spillere/bilde', 'admin/spillere/hurtig', 'min-profil/bilde'];
if (er_innlogget() && !in_array($rute, $_logg_skip, true) && isset($alle_ruter[$rute])) {
    try {
        db()->prepare('INSERT INTO sidevisninger (lag_id, bruker_id, rute) VALUES (?, ?, ?)')
            ->execute([aktiv_lag_id() ?: null, ($_SESSION['bruker_id'] ?? null), $rute]);
    } catch (Exception $_e) {}
}

if (isset($alle_ruter[$rute]) && file_exists($alle_ruter[$rute])) {
    require $alle_ruter[$rute];
} else {
    http_response_code(404);
    require __DIR__ . '/views/404.php';
}
