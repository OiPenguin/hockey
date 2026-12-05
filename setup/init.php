<?php
// ENGANGSSCRIPT: oppretter config.php og setup.lock i riktig CageFS-kontekst.
// SLETT DENNE FILEN ETTER BRUK.

$rot = dirname(__DIR__);

$config = <<<'PHP'
<?php
// Generert automatisk 05.12.2026
// Ikke commit denne filen til git!

define('DB_HOST',   '127.0.0.1');
define('DB_PORT',   '3306');
define('DB_NAME',   'hockey');
define('DB_USER',   'kuffokex-hockey');
define('DB_PASS',   'UMU9EGl6');

define('APP_URL',    'https://lak.kvisle.no/hockey');
define('APP_BASE',   '/hockey');
define('APP_SECRET', 'd8915ccc5c5d909183bc7df62611c26d6c239ed1c378d431e20d0b78f1557d58');
define('SESJON_NAVN', 'HOCKEY_SID');
define('DEBUG_MODUS', false);

date_default_timezone_set('Europe/Oslo');
PHP;

$r1 = file_put_contents($rot . '/config.php', $config);
$r2 = file_put_contents($rot . '/setup/setup.lock', date('Y-m-d H:i:s'));

echo '<pre>';
echo 'config.php: '   . ($r1 !== false ? "OK ($r1 bytes)" : 'FEIL') . "\n";
echo 'setup.lock: '   . ($r2 !== false ? "OK ($r2 bytes)" : 'FEIL') . "\n";
echo 'PHP bruker: '   . get_current_user() . "\n";
echo 'Rotmappe: '     . $rot . "\n";
echo 'Skrivbar: '     . (is_writable($rot) ? 'ja' : 'nei') . "\n";
if ($r1 !== false && $r2 !== false) {
    echo "\nFerdig! Slett denne filen og gå til https://lak.kvisle.no/hockey/\n";
} else {
    echo "\nFEIL – sjekk rettigheter.\n";
}
echo '</pre>';
