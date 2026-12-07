<?php
// Engangsscript. Slett etter bruk.
$secret = getenv('HOCKEY_DEPLOY_SECRET') ?: '';
$token  = $_GET['t'] ?? '';

if (!$secret || !$token || !hash_equals(hash('sha256', $secret), hash('sha256', $token))) {
    http_response_code(403);
    die('Ugyldig token.');
}

if (function_exists('opcache_reset')) {
    opcache_reset();
    echo '<p style="font-family:sans-serif;padding:2rem;color:green">✓ OPcache tømt. <a href="/hockey/">Tilbake til appen</a></p>';
} else {
    echo '<p style="font-family:sans-serif;padding:2rem;color:red">opcache_reset() er ikke tilgjengelig. Restart LiteSpeed i Plesk manuelt.</p>';
}
