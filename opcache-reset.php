<?php
// Nødscript for OPcache-reset. Beskyttes av APP_SECRET fra config.php.
// Token: substr(hash('sha256', APP_SECRET . 'opcache'), 0, 20)
// Se CLAUDE.md for instruksjoner.
require_once __DIR__ . '/config.php';

$forventet = substr(hash('sha256', APP_SECRET . 'opcache'), 0, 20);
$token     = $_GET['t'] ?? '';

if (!$token || !hash_equals($forventet, $token)) {
    http_response_code(403);
    die('Ugyldig token.');
}

if (function_exists('opcache_reset')) {
    opcache_reset();
    echo '<p style="font-family:sans-serif;padding:2rem;color:green">✓ OPcache tømt. <a href="/hockey/">Tilbake til appen</a></p>';
} else {
    echo '<p style="font-family:sans-serif;padding:2rem;color:orange">opcache_reset() ikke tilgjengelig – kontakt hostingleverandøren for LiteSpeed-restart.</p>';
}
