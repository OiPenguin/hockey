<?php
// ENGANGSSCRIPT: kjøres automatisk av PHP-FPM via .user.ini auto_prepend_file.
// Skriver config.php og setup.lock i web PHP sin CageFS-kontekst.
// Slett .user.ini og denne filen etter at appen fungerer.

$rot = __DIR__;

$config_sti = $rot . '/config.php';
$lock_sti   = $rot . '/setup/setup.lock';

$config_innhold = <<<'PHP'
<?php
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
    @file_put_contents($config_sti, $config_innhold);
}
if (!file_exists($lock_sti)) {
    @file_put_contents($lock_sti, date('Y-m-d H:i:s'));
}
if (function_exists('opcache_reset')) {
    @opcache_reset();
}

// Diagnostikk: besøk en hvilken som helst side med ?_bdiag=1
if (isset($_GET['_bdiag'])) {
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: text/plain; charset=utf-8');
    echo "bootstrap.php kjørte " . date('d.m.Y H:i:s') . "\n";
    echo "__DIR__:           " . $rot . "\n";
    echo "__FILE__:          " . __FILE__ . "\n";
    echo "PHP-versjon:       " . PHP_VERSION . "\n";
    echo "PHP-bruker:        " . get_current_user() . "\n";
    echo "DOCUMENT_ROOT:     " . ($_SERVER['DOCUMENT_ROOT'] ?? 'n/a') . "\n";
    echo "SCRIPT_FILENAME:   " . ($_SERVER['SCRIPT_FILENAME'] ?? 'n/a') . "\n\n";
    echo "config.php:        " . (file_exists($config_sti) ? 'FINNES (mtime: ' . date('d.m.Y H:i:s', filemtime($config_sti)) . ')' : 'MANGLER') . "\n";
    echo "setup.lock:        " . (file_exists($lock_sti)   ? 'FINNES (innhold: ' . trim(file_get_contents($lock_sti)) . ')' : 'MANGLER') . "\n";
    echo "config.php skrivbar: " . (is_writable(dirname($config_sti)) ? 'JA' : 'NEI') . "\n\n";
    echo "OPcache reset:     " . (function_exists('opcache_reset') ? 'kalt' : 'ikke tilgjengelig') . "\n";
    echo "\nFiler i rot:\n";
    foreach (@scandir($rot) ?: [] as $f) {
        if ($f === '.' || $f === '..') continue;
        $fp = $rot . '/' . $f;
        echo "  $f" . (is_dir($fp) ? '/' : '') . "\n";
    }
    exit;
}
