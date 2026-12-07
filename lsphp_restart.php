<?php
declare(strict_types=1);
// Forsøker å restarte LiteSpeed PHP-workers via alle tilgjengelige metoder.
// Slett etter at metoden er dokumentert.

if (!file_exists(__DIR__ . '/config.php')) { die('Ikke installert.'); }
require_once __DIR__ . '/config.php';

$forventet = substr(hash('sha256', APP_SECRET . 'lsphp_restart'), 0, 20);
if (!hash_equals($forventet, $_GET['t'] ?? '')) {
    http_response_code(403); die('Ugyldig token.');
}

header('Content-Type: text/plain; charset=utf-8');

$resultater = [];
$r = function(string $tittel, string $res) use (&$resultater) {
    $resultater[] = "[$tittel] $res";
};

// Metode 1: LiteSpeed admin API – graceful restart
$r('LS admin: restart', (function() {
    // Prøv standard admin-port 7080
    $opts = ['http' => [
        'method'  => 'GET',
        'timeout' => 3,
        'header'  => "Authorization: Basic " . base64_encode('admin:123456') . "\r\n",
        'ignore_errors' => true,
    ], 'ssl' => ['verify_peer' => false]];
    $ctx = stream_context_create($opts);
    $res = @file_get_contents('http://localhost:7080/view/confMgr?action=restart', false, $ctx);
    if ($res !== false) return 'HTTP OK: ' . substr($res, 0, 100);
    // Prøv med LiteSpeed Web Server Action API
    $res2 = @file_get_contents('http://localhost:7080/view/confMgr?action=graceful', false, $ctx);
    if ($res2 !== false) return 'Graceful OK: ' . substr($res2, 0, 100);
    return 'Ikke tilgjengelig (feil: ' . error_get_last()['message'] . ')';
})());

// Metode 2: posix_kill SIGUSR1 til parent-prosessen
$r('SIGUSR1 parent', (function() {
    $ppid_data = @file_get_contents('/proc/self/status');
    if (!$ppid_data || !preg_match('/PPid:\s+(\d+)/', $ppid_data, $m)) return 'Fant ikke PPid';
    $ppid = (int)$m[1];
    if ($ppid < 2) return "PPid=$ppid for lav";
    // Les parent-prosessens cmdline
    $cmd = @file_get_contents("/proc/$ppid/cmdline");
    $ok  = @posix_kill($ppid, SIGUSR1);
    return sprintf('PPid=%d (cmd=%s): %s', $ppid, substr(str_replace("\0", ' ', $cmd ?? ''), 0, 30), $ok ? 'SIGUSR1 sendt' : 'FEIL: ' . posix_strerror(posix_get_last_error()));
})());

// Metode 3: pcntl_signal + pcntl_fork for å sende signal uten å dø
$r('pcntl_fork+SIGUSR1', (function() {
    if (!function_exists('pcntl_fork')) return 'pcntl_fork ikke tilgjengelig';
    $ppid_data = @file_get_contents('/proc/self/status');
    if (!$ppid_data || !preg_match('/PPid:\s+(\d+)/', $ppid_data, $m)) return 'PPid ikke funnet';
    $ppid = (int)$m[1];
    $pid  = pcntl_fork();
    if ($pid === -1) return 'fork feilet';
    if ($pid === 0) {
        // Barn: send signal og avslutt
        posix_kill($ppid, SIGUSR1);
        exit(0);
    }
    return "Fork OK – barn sendte SIGUSR1 til $ppid";
})());

// Metode 4: Finn lsws PID fra kjørende prosesser via /proc
$r('lsws PID via /proc', (function() {
    $pids_funnet = [];
    if (!is_dir('/proc')) return '/proc ikke tilgjengelig';
    $dirs = glob('/proc/[0-9]*') ?: [];
    foreach ($dirs as $d) {
        $cmd = @file_get_contents($d . '/cmdline');
        if ($cmd && (stripos($cmd, 'litespeed') !== false || stripos($cmd, 'lshttpd') !== false)) {
            $pids_funnet[] = basename($d) . ':' . substr(str_replace("\0", ' ', $cmd), 0, 20);
        }
    }
    if (empty($pids_funnet)) return 'Ingen litespeed/lshttpd prosesser i /proc';
    // Send SIGUSR1 til første PID funnet
    $first_pid = (int)explode(':', $pids_funnet[0])[0];
    $ok = @posix_kill($first_pid, SIGUSR1);
    return 'PIDs: ' . implode(', ', $pids_funnet) . " → SIGUSR1 til $first_pid: " . ($ok ? 'OK' : 'FEIL');
})());

// Metode 5: Spesifikke PID-filer for LiteSpeed
$r('PID-filer', (function() {
    $pids = [
        '/tmp/lshttpd.pid' => 'lshttpd',
        '/usr/local/lsws/logs/lshttpd.pid' => 'lsws',
        '/var/run/lsws.pid' => 'lsws',
        '/run/lsws.pid' => 'lsws',
        '/usr/local/lsws/admin/tmp/admin.pid' => 'admin',
    ];
    $funnet = [];
    foreach ($pids as $f => $navn) {
        if (file_exists($f)) {
            $pid = (int)trim(@file_get_contents($f));
            $ok  = $pid > 0 ? @posix_kill($pid, SIGUSR1) : false;
            $funnet[] = "$navn=$pid:" . ($ok ? 'SIGUSR1-OK' : 'feil');
        }
    }
    return $funnet ? implode(', ', $funnet) : 'Ingen PID-filer funnet';
})());

echo date('d.m.Y H:i:s') . " – LiteSpeed PHP restart-forsøk\n";
echo "PHP-PID: " . getmypid() . " | PHP-versjon: " . PHP_VERSION . "\n\n";
foreach ($resultater as $linje) echo $linje . "\n";
echo "\n--- Test: https://lak.kvisle.no/hockey/ ---\n";
