<?php
declare(strict_types=1);
// LiteSpeed PHP-worker restart script.
// Slett etter at metoden er dokumentert i CLAUDE.md.

if (!file_exists(__DIR__ . '/config.php')) { die('Ikke installert.'); }
require_once __DIR__ . '/config.php';

$forventet = substr(hash('sha256', APP_SECRET . 'lsrestart'), 0, 20);
$token     = $_GET['t'] ?? '';
if (!$token || !hash_equals($forventet, $token)) {
    http_response_code(403); die('Ugyldig token.');
}

header('Content-Type: text/plain; charset=utf-8');
$resultater = [];

// Finn overordnet prosess (lsphp master/parent)
$eget_pid    = getmypid();
$parent_pid  = 0;
$status_data = @file_get_contents('/proc/self/status');
if ($status_data && preg_match('/PPid:\s+(\d+)/', $status_data, $m)) {
    $parent_pid = (int)$m[1];
}

$resultater[] = "Eget PID: $eget_pid | Foreldre-PID: $parent_pid";

// Finn alle lsphp-prosesser via /proc (uten shell_exec)
$lsphp_pids = [];
if (is_dir('/proc')) {
    foreach (glob('/proc/[0-9]*') as $proc_dir) {
        $cmdline = @file_get_contents($proc_dir . '/cmdline');
        if ($cmdline && stripos($cmdline, 'lsphp') !== false) {
            $lsphp_pids[] = (int)basename($proc_dir);
        }
    }
}
$resultater[] = "lsphp-prosesser funnet via /proc: " . count($lsphp_pids) . " – PIDs: " . implode(', ', array_slice($lsphp_pids, 0, 10));

// Send SIGUSR1 (graceful restart) til alle lsphp-prosesser unntatt oss selv
$sendt = [];
foreach ($lsphp_pids as $pid) {
    if ($pid !== $eget_pid && $pid > 1) {
        $ok = @posix_kill($pid, SIGUSR1);
        if ($ok) $sendt[] = $pid;
    }
}
$resultater[] = "SIGUSR1 sendt til " . count($sendt) . " prosesser: " . implode(', ', array_slice($sendt, 0, 10));

// SIGHUP til foreldre-prosess
if ($parent_pid > 1) {
    $ok = @posix_kill($parent_pid, SIGHUP);
    $resultater[] = "SIGHUP til parent PID $parent_pid: " . ($ok ? 'OK' : 'FEIL (' . posix_strerror(posix_get_last_error()) . ')');
}

// OPcache-status etter forsøk
if (function_exists('opcache_get_status')) {
    $s = opcache_get_status(false);
    $resultater[] = sprintf(
        "OPcache etter: filer=%d, hits=%d, misses=%d",
        $s['opcache_statistics']['num_cached_scripts'] ?? -1,
        $s['opcache_statistics']['hits'] ?? -1,
        $s['opcache_statistics']['misses'] ?? -1
    );
}

echo date('d.m.Y H:i:s') . " – LiteSpeed restart-forsøk\n\n";
foreach ($resultater as $r) echo $r . "\n";
echo "\nPHP: " . PHP_VERSION . "\n";
echo "Restart gjort – test om v1.0.0 er aktiv: https://lak.kvisle.no/hockey/\n";
