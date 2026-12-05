<?php
// ENGANGSSCRIPT: kjøres automatisk av PHP-FPM via .user.ini auto_prepend_file.
// Skriver config.php og oppretter SQLite-database i CageFS-kontekst.
// Slett .user.ini (og gjerne denne filen) etter at appen fungerer.
//
// Legg til på serveren:
//   .user.ini innhold:  auto_prepend_file = /absolutt/sti/til/hockey/bootstrap.php

$rot         = __DIR__;
$config_sti  = $rot . '/config.php';
$lock_sti    = $rot . '/setup/setup.lock';
$db_sti      = $rot . '/data/hockey.sqlite';
$install_sql = $rot . '/setup/install.sql';

// Ferdig installert – ikke gjør noe
if (file_exists($config_sti) && file_exists($lock_sti)) {
    // Reset OPcache én siste gang for å hente eventuelle nye filer
    if (function_exists('opcache_reset')) @opcache_reset();
    if (!isset($_GET['_bdiag'])) return;
}

// Opprett data/-mappen om nødvendig
if (!is_dir($rot . '/data')) {
    @mkdir($rot . '/data', 0755, true);
}

// Opprett SQLite-databasen og kjør install.sql hvis den ikke finnes
if (!file_exists($db_sti) && file_exists($install_sql)) {
    try {
        $pdo = new PDO('sqlite:' . $db_sti, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');

        $sql = file_get_contents($install_sql);
        if ($sql) {
            $linjer = explode("\n", $sql);
            $ren    = '';
            foreach ($linjer as $linje) {
                if (str_starts_with(ltrim($linje), '--')) continue;
                $ren .= $linje . "\n";
            }
            foreach (preg_split('/;\s*(?:\r?\n|$)/m', $ren) as $s) {
                $s = trim($s);
                if ($s !== '') @$pdo->exec($s);
            }
        }
        unset($pdo);
    } catch (Exception $e) {
        @error_log('bootstrap.php SQLite-feil: ' . $e->getMessage());
    }
}

// Skriv config.php om den mangler (installasjonsveiviseren vil overskrive den)
if (!file_exists($config_sti)) {
    $config_innhold = "<?php\n"
        . "define('DB_PATH',    __DIR__ . '/data/hockey.sqlite');\n"
        . "define('APP_URL',    'https://lak.kvisle.no/hockey');\n"
        . "define('APP_BASE',   '/hockey');\n"
        . "define('APP_SECRET', '" . bin2hex(random_bytes(32)) . "');\n"
        . "define('SESJON_NAVN', 'HOCKEY_SID');\n"
        . "define('DEBUG_MODUS', false);\n"
        . "date_default_timezone_set('Europe/Oslo');\n";
    @file_put_contents($config_sti, $config_innhold);
}

// Reset OPcache slik at nye filer (v0.3.x) lastes på neste request
if (function_exists('opcache_reset')) @opcache_reset();

// Diagnostikk: besøk en hvilken som helst side med ?_bdiag=1
if (isset($_GET['_bdiag'])) {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/plain; charset=utf-8');
    echo "bootstrap.php kjørte " . date('d.m.Y H:i:s') . "\n";
    echo "__DIR__:              " . $rot . "\n";
    echo "PHP-versjon:          " . PHP_VERSION . "\n";
    echo "PHP-bruker:           " . get_current_user() . "\n";
    echo "DOCUMENT_ROOT:        " . ($_SERVER['DOCUMENT_ROOT'] ?? 'n/a') . "\n\n";
    echo "config.php:           " . (file_exists($config_sti) ? 'FINNES' : 'MANGLER') . "\n";
    echo "setup/setup.lock:     " . (file_exists($lock_sti)   ? 'FINNES' : 'MANGLER') . "\n";
    echo "data/hockey.sqlite:   " . (file_exists($db_sti)     ? 'FINNES (' . filesize($db_sti) . ' bytes)' : 'MANGLER') . "\n";
    echo "config.php skrivbar:  " . (is_writable($rot)        ? 'JA' : 'NEI') . "\n";
    echo "data/ skrivbar:       " . (is_dir($rot . '/data') && is_writable($rot . '/data') ? 'JA' : (is_writable($rot) ? 'JA (via rot)' : 'NEI')) . "\n";
    echo "PDO SQLite:           " . (extension_loaded('pdo_sqlite') ? 'JA' : 'NEI') . "\n";
    echo "OPcache:              " . (function_exists('opcache_reset') ? 'kalt' : 'ikke tilgjengelig') . "\n";
    echo "\nFiler i rot:\n";
    foreach (@scandir($rot) ?: [] as $f) {
        if ($f === '.' || $f === '..') continue;
        $fp = $rot . '/' . $f;
        echo "  $f" . (is_dir($fp) ? '/' : '') . "\n";
    }
    exit;
}
