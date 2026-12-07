<?php
declare(strict_types=1);
// LiteSpeed PHP-worker restart script.
// Prøver alle kjente mekanismer for å tvinge PHP-workers til å reloade.
// Slett etter bruk. Beskyttes av APP_SECRET.

if (!file_exists(__DIR__ . '/config.php')) { die('Ikke installert.'); }
require_once __DIR__ . '/config.php';

$forventet = substr(hash('sha256', APP_SECRET . 'lsrestart'), 0, 20);
$token     = $_GET['t'] ?? '';
if (!$token || !hash_equals($forventet, $token)) {
    http_response_code(403); die('Ugyldig token.');
}

header('Content-Type: text/plain; charset=utf-8');
$resultater = [];

$sjekkFunksjon = function(string $navn, callable $kall) use (&$resultater): void {
    try {
        $res = $kall();
        $resultater[] = "[$navn] " . ($res ?: '(tomt svar)');
    } catch (Throwable $e) {
        $resultater[] = "[$navn] FEIL: " . $e->getMessage();
    }
};

// 1. lswsctrl graceful – LiteSpeedets egen reload-kommando
$sjekkFunksjon('lswsctrl graceful', fn() =>
    shell_exec('/usr/local/lsws/bin/lswsctrl graceful 2>&1') ?? 'Ikke tilgjengelig'
);

// 2. SIGUSR1 til lsws-master (graceful restart)
$sjekkFunksjon('SIGUSR1 lsws', function() {
    $pid_filer = ['/tmp/lshttpd.pid', '/usr/local/lsws/logs/lshttpd.pid',
                  '/var/run/lsws.pid', '/var/run/lsws/lsws.pid'];
    foreach ($pid_filer as $pf) {
        if (file_exists($pf)) {
            $pid = (int)trim(file_get_contents($pf));
            if ($pid > 0) {
                posix_kill($pid, SIGUSR1);
                return "SIGUSR1 sendt til PID $pid (fra $pf)";
            }
        }
    }
    return 'PID-fil ikke funnet';
});

// 3. SIGHUP til lsphp-workers (graceful worker restart)
$sjekkFunksjon('SIGHUP lsphp', function() {
    $output = shell_exec("pgrep -f 'lsphp' 2>/dev/null") ?? '';
    $pids   = array_filter(array_map('intval', explode("\n", trim($output))));
    if (empty($pids)) return 'Ingen lsphp-prosesser funnet';
    $eget = getmypid();
    $sendt = 0;
    foreach ($pids as $pid) {
        if ($pid !== $eget && $pid > 1) {
            posix_kill($pid, SIGHUP);
            $sendt++;
        }
    }
    return "SIGHUP sendt til $sendt lsphp-prosesser";
});

// 4. Touch .user.ini for å trigge re-les (endre mtime)
$sjekkFunksjon('touch .user.ini', function() {
    $f = __DIR__ . '/.user.ini';
    if (file_exists($f)) { touch($f); return 'touch OK: ' . date('H:i:s'); }
    return '.user.ini ikke funnet';
});

// 5. PHP FPM reload via socket (fallback)
$sjekkFunksjon('fpm reload', function() {
    $output = shell_exec('kill -USR2 $(cat /var/run/php-fpm.pid 2>/dev/null) 2>&1') ?? '';
    return $output ?: 'Ikke tilgjengelig';
});

// 6. Rapporter OPcache-status etter forsøk
$sjekkFunksjon('opcache_status', function() {
    if (!function_exists('opcache_get_status')) return 'opcache_get_status ikke tilgjengelig';
    $s = opcache_get_status(false);
    return sprintf('filer=%d, hits=%d, misses=%d',
        $s['opcache_statistics']['num_cached_scripts'] ?? -1,
        $s['opcache_statistics']['hits'] ?? -1,
        $s['opcache_statistics']['misses'] ?? -1
    );
});

echo date('d.m.Y H:i:s') . " – LiteSpeed restart-forsøk\n\n";
foreach ($resultater as $r) echo $r . "\n";
echo "\nPHP: " . PHP_VERSION . " | PID: " . getmypid() . "\n";
