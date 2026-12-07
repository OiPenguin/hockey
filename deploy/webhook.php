<?php
declare(strict_types=1);

// GitHub webhook-mottaker for auto-deploy av hockey-appen.
// Konfigurer: sett DEPLOY_SECRET som miljøvariabel eller hardkod under (ikke i git).
// GitHub-innstilling: Content type = application/json, Branch = main

// Les secret fra miljøvariabel ELLER config.php
$secret = getenv('HOCKEY_DEPLOY_SECRET') ?: '';
if (!$secret && file_exists(dirname(__DIR__) . '/config.php')) {
    require_once dirname(__DIR__) . '/config.php';
    $secret = defined('HOCKEY_DEPLOY_SECRET') ? HOCKEY_DEPLOY_SECRET : '';
}

if (!$secret) {
    http_response_code(500);
    die('HOCKEY_DEPLOY_SECRET ikke satt.');
}

// Valider GitHub-signatur
$signatur    = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
$payload_raw = file_get_contents('php://input');
$forventet   = 'sha256=' . hash_hmac('sha256', $payload_raw, $secret);

if (!hash_equals($forventet, $signatur)) {
    http_response_code(403);
    die('Ugyldig signatur.');
}

$payload = json_decode($payload_raw, true);

// Bare deploy ved push til main
if (($payload['ref'] ?? '') !== 'refs/heads/main') {
    http_response_code(200);
    die('Ikke main-branch – ignorert.');
}

// Deploy
$app_rot  = dirname(__DIR__);
$logg_fil = $app_rot . '/data/deploy.log';
$ts       = date('d.m.Y H:i:s');

$kommando = "cd " . escapeshellarg($app_rot) . " && git pull origin main 2>&1";
$output   = shell_exec($kommando);

// Tøm OPcache etter deploy
$opcache_tømt = function_exists('opcache_reset') && opcache_reset();

$logg_linje = "[{$ts}] Deploy av {$payload['after']} | OPcache: " . ($opcache_tømt ? 'tømt' : 'ikke tilgjengelig') . "\n{$output}\n---\n";
file_put_contents($logg_fil, $logg_linje, FILE_APPEND);

http_response_code(200);
echo 'OK';
