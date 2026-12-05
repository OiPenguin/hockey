<?php
// ENGANGSSCRIPT: diagnostikk + oppsett i web-PHP-kontekst.
// Kjør én gang via nettleser, slett etter bruk.
// Tilgang: ?nokkel=HOCKEY_SETUP_2026

declare(strict_types=1);

$NOKKEL = 'HOCKEY_SETUP_2026';
if (($_GET['nokkel'] ?? '') !== $NOKKEL) {
    header('Content-Type: text/plain; charset=utf-8');
    echo "Tilgang nektet. Bruk ?nokkel=HOCKEY_SETUP_2026\n";
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
$rot = dirname(__DIR__);

echo "=== HOCKEY DIAGNOSTIKK " . date('d.m.Y H:i:s') . " ===\n\n";

// ─── PHP-MILJØ ──────────────────────────────────────────────────────────────
echo "=== PHP-MILJØ ===\n";
echo "PHP-versjon:        " . PHP_VERSION . "\n";
echo "get_current_user(): " . get_current_user() . "\n";
if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
    $pw = @posix_getpwuid(posix_geteuid());
    echo "POSIX effektiv:     " . ($pw['name'] ?? 'n/a') . "\n";
}
echo "__FILE__:           " . __FILE__ . "\n";
echo "__DIR__:            " . __DIR__ . "\n";
echo "getcwd():           " . getcwd() . "\n";
echo "realpath('.'):      " . realpath('.') . "\n";
echo "DOCUMENT_ROOT:      " . ($_SERVER['DOCUMENT_ROOT'] ?? 'n/a') . "\n";
echo "SCRIPT_FILENAME:    " . ($_SERVER['SCRIPT_FILENAME'] ?? 'n/a') . "\n";
echo "SERVER_SOFTWARE:    " . ($_SERVER['SERVER_SOFTWARE'] ?? 'n/a') . "\n";
echo "PHP SAPI:           " . PHP_SAPI . "\n";
echo "open_basedir:       " . (ini_get('open_basedir') ?: '(ikke satt)') . "\n";
echo "\n";

// ─── OPCACHE ────────────────────────────────────────────────────────────────
echo "=== OPCACHE ===\n";
if (function_exists('opcache_get_status')) {
    $oc_status = @opcache_get_status(false);
    $oc_cfg    = @opcache_get_configuration();
    echo "Aktivert:                " . ($oc_status !== false ? 'JA' : 'NEI') . "\n";
    if ($oc_status !== false) {
        echo "Cached scripts:          " . ($oc_status['opcache_statistics']['num_cached_scripts'] ?? 'n/a') . "\n";
        echo "Hits:                    " . ($oc_status['opcache_statistics']['hits'] ?? 'n/a') . "\n";
        echo "Misses:                  " . ($oc_status['opcache_statistics']['misses'] ?? 'n/a') . "\n";
    }
    if ($oc_cfg) {
        $dir = $oc_cfg['directives'] ?? [];
        echo "validate_timestamps:     " . ($dir['opcache.validate_timestamps'] ? 'JA' : 'NEI (DETTE ER PROBLEMET!)') . "\n";
        echo "revalidate_freq:         " . ($dir['opcache.revalidate_freq'] ?? 'n/a') . " sek\n";
        echo "enable_file_override:    " . (($dir['opcache.enable_file_override'] ?? false) ? 'JA' : 'NEI') . "\n";
        echo "max_accelerated_files:   " . ($dir['opcache.max_accelerated_files'] ?? 'n/a') . "\n";
    }
    // Nå resett OPcache slik at setup/index.php og andre filer leses på nytt
    $ok = @opcache_reset();
    echo "opcache_reset():         " . ($ok ? 'SUKSESS — cache tømt' : 'FEILET (kanskje CLI-PHP?)') . "\n";
} else {
    echo "opcache_get_status: ikke tilgjengelig\n";
}
echo "\n";

// ─── REALPATH-CACHE ─────────────────────────────────────────────────────────
echo "=== REALPATH CACHE ===\n";
if (function_exists('realpath_cache_size')) {
    echo "Størrelse: " . realpath_cache_size() . " bytes\n";
    $ok = @clearstatcache(true);
    echo "clearstatcache(true): OK\n";
} else {
    echo "Ikke tilgjengelig\n";
}
echo "\n";

// ─── FILER I ROTMAPPEN ──────────────────────────────────────────────────────
echo "=== FILER I ROTMAPPEN ($rot) ===\n";
$filer = @scandir($rot) ?: [];
foreach ($filer as $f) {
    if ($f === '.' || $f === '..') continue;
    $full = $rot . '/' . $f;
    if (is_dir($full)) {
        echo "  $f/\n";
    } else {
        $mtime = filemtime($full);
        echo "  $f — " . filesize($full) . " B, mtime: " . date('d.m.Y H:i:s', $mtime) . "\n";
    }
}
echo "\n";

echo "=== FILER I setup/ ===\n";
$setup_filer = @scandir(__DIR__) ?: [];
foreach ($setup_filer as $f) {
    if ($f === '.' || $f === '..') continue;
    $full = __DIR__ . '/' . $f;
    $mtime = filemtime($full);
    echo "  $f — " . filesize($full) . " B, mtime: " . date('d.m.Y H:i:s', $mtime) . "\n";
}
echo "\n";

// ─── GIT ────────────────────────────────────────────────────────────────────
echo "=== GIT ===\n";
$git_head = $rot . '/.git/HEAD';
if (file_exists($git_head)) {
    echo "HEAD: " . trim(file_get_contents($git_head)) . "\n";
    $git_fetch_head = $rot . '/.git/FETCH_HEAD';
    if (file_exists($git_fetch_head)) {
        $fetch_linjer = file($git_fetch_head);
        echo "FETCH_HEAD: " . trim($fetch_linjer[0] ?? '') . "\n";
    }
} else {
    echo "Ingen .git-mappe funnet\n";
}
echo "\n";

// ─── KONFIG-STATUS ──────────────────────────────────────────────────────────
echo "=== KONFIG-STATUS ===\n";
$config_sti = $rot . '/config.php';
$lock_sti   = __DIR__ . '/setup.lock';
echo "config.php finnes:  " . (file_exists($config_sti) ? 'JA (mtime: ' . date('d.m.Y H:i:s', filemtime($config_sti)) . ')' : 'NEI') . "\n";
echo "setup.lock finnes:  " . (file_exists($lock_sti)   ? 'JA (innhold: ' . trim(file_get_contents($lock_sti)) . ')' : 'NEI') . "\n";
echo "\n";

// ─── MYSQL-TEST ─────────────────────────────────────────────────────────────
echo "=== MYSQL-TEST ===\n";
$db_tester = [
    ['127.0.0.1', 'hockey', 'kuffokex-hockey', 'UMU9EGl6'],
    ['localhost',  'hockey', 'kuffokex-hockey', 'UMU9EGl6'],
];
foreach ($db_tester as [$h, $db, $u, $pw]) {
    echo "host={$h} db={$db} user={$u}: ";
    try {
        $pdo = new PDO(
            "mysql:host={$h};port=3306;dbname={$db};charset=utf8mb4",
            $u, $pw,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]
        );
        // Sjekk tabeller
        $tabeller = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        echo "SUKSESS — " . count($tabeller) . " tabell(er): " . implode(', ', $tabeller) . "\n";
    } catch (PDOException $e) {
        echo "FEIL: " . $e->getMessage() . "\n";
    }
}
echo "\n";

// ─── SKRIVBARHET ────────────────────────────────────────────────────────────
echo "=== SKRIVBARHET ===\n";
echo "rot/ skrivbar:       " . (is_writable($rot) ? 'JA' : 'NEI') . "\n";
echo "setup/ skrivbar:     " . (is_writable(__DIR__) ? 'JA' : 'NEI') . "\n";
echo "data/ skrivbar:      " . (is_writable($rot . '/data') ? 'JA' : 'NEI') . "\n";
// Skrivetest
$test = $rot . '/data/.write_test_' . time();
$wr = @file_put_contents($test, '1');
echo "data/ skrivetest:    " . ($wr !== false ? 'OK' : 'FEIL') . "\n";
if ($wr !== false) @unlink($test);
echo "\n";

// ─── SKRIV CONFIG.PHP OG SETUP.LOCK ─────────────────────────────────────────
echo "=== SKRIV OPPSETT ===\n";
$config_innhold = <<<'PHP'
<?php
// Generert automatisk av setup/oppsett.php

define('DB_HOST',    '127.0.0.1');
define('DB_PORT',    '3306');
define('DB_NAME',    'hockey');
define('DB_USER',    'kuffokex-hockey');
define('DB_PASS',    'UMU9EGl6');

define('APP_URL',    'https://lak.kvisle.no/hockey');
define('APP_BASE',   '/hockey');
define('APP_SECRET', 'd8915ccc5c5d909183bc7df62611c26d6c239ed1c378d431e20d0b78f1557d58');
define('SESJON_NAVN', 'HOCKEY_SID');
define('DEBUG_MODUS', false);

date_default_timezone_set('Europe/Oslo');
PHP;

if (!file_exists($config_sti)) {
    $r = file_put_contents($config_sti, $config_innhold);
    echo "config.php skrevet:  " . ($r !== false ? "OK ($r bytes)" : 'FEIL — sjekk rettigheter') . "\n";
} else {
    echo "config.php:          Eksisterer allerede (hoppes over)\n";
}

if (!file_exists($lock_sti)) {
    $r = file_put_contents($lock_sti, date('Y-m-d H:i:s'));
    echo "setup.lock skrevet:  " . ($r !== false ? "OK" : 'FEIL') . "\n";
} else {
    echo "setup.lock:          Eksisterer allerede (hoppes over)\n";
}

// Invalider OPcache for index.php og setup/index.php slik at de leses på nytt
if (function_exists('opcache_invalidate')) {
    opcache_invalidate($rot . '/index.php', true);
    opcache_invalidate($rot . '/setup/index.php', true);
    opcache_invalidate($rot . '/includes/funksjoner.php', true);
    echo "opcache_invalidate:  Gjort for index.php, setup/index.php, funksjoner.php\n";
}

echo "\n=== FERDIG ===\n";
echo "Neste steg: besøk https://lak.kvisle.no/hockey/\n";
echo "Husk å slette denne filen (setup/oppsett.php) etter at appen fungerer.\n";
