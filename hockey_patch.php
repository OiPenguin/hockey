<?php
declare(strict_types=1);
// OPcache-patch for v1.0.0 — invaliderer alle PHP-filer med force=true.
// opcache_invalidate() med force=true modifiserer delt minne og treffer alle workers.
// Slett denne filen etter at appen kjører korrekt.

if (!file_exists(__DIR__ . '/config.php')) { die('Ikke installert.'); }
require_once __DIR__ . '/config.php';

$forventet = substr(hash('sha256', APP_SECRET . 'patch100'), 0, 20);
$token     = $_GET['t'] ?? '';
if (!$token || !hash_equals($forventet, $token)) {
    http_response_code(403); die('Ugyldig token.');
}

header('Content-Type: text/plain; charset=utf-8');

if (!function_exists('opcache_invalidate')) {
    die('opcache_invalidate ikke tilgjengelig.');
}

$rot   = __DIR__;
$count = 0;
$iter  = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rot, FilesystemIterator::SKIP_DOTS)
);
foreach ($iter as $fil) {
    if ($fil->getExtension() === 'php') {
        opcache_invalidate($fil->getPathname(), true);
        $count++;
    }
}

echo date('d.m.Y H:i:s') . " – OPcache invalidert: {$count} PHP-filer med force=true\n";
echo "Neste request til alle workers laster fersk kode fra disk.\n";
echo "Slett hockey_patch.php etter verifisering.\n";
