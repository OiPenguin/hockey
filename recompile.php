<?php
declare(strict_types=1);
// Invaliderer og rekompilerer alle PHP-filer inn i delt OPcache.
// opcache_compile_file() etter invalidate() oppdaterer shared bytecode for alle workers.
// Slett etter at metoden er dokumentert.

if (!file_exists(__DIR__ . '/config.php')) { die('Ikke installert.'); }
require_once __DIR__ . '/config.php';

$forventet = substr(hash('sha256', APP_SECRET . 'recompile'), 0, 20);
if (!hash_equals($forventet, $_GET['t'] ?? '')) {
    http_response_code(403); die('Ugyldig token.');
}

header('Content-Type: text/plain; charset=utf-8');

$dir   = __DIR__;
$total = 0;
$ok    = 0;
$feil  = [];

$iter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
);

foreach ($iter as $fil) {
    if ($fil->getExtension() !== 'php') continue;
    $path = $fil->getPathname();
    // Ikke rekompiler konfig-filer med secrets under kompilering
    if (str_contains($path, 'config.php')) { $total++; continue; }
    opcache_invalidate($path, true);
    if (@opcache_compile_file($path)) {
        $ok++;
    } else {
        $feil[] = basename($path);
    }
    $total++;
}

$s = function_exists('opcache_get_status') ? opcache_get_status(false) : null;

echo date('d.m.Y H:i:s') . " – OPcache rekompilering\n";
echo "Totalt: $total filer | Rekompilert: $ok | Feil: " . count($feil) . "\n";
if ($feil) echo "Feilet: " . implode(', ', $feil) . "\n";
if ($s) {
    echo sprintf(
        "Delt OPcache: %d filer, hits=%d, misses=%d\n",
        $s['opcache_statistics']['num_cached_scripts'] ?? -1,
        $s['opcache_statistics']['hits'] ?? -1,
        $s['opcache_statistics']['misses'] ?? -1
    );
}
echo "\nTest ny versjon: https://lak.kvisle.no/hockey/\n";
