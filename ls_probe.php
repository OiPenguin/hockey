<?php
declare(strict_types=1);
if (!file_exists(__DIR__ . '/config.php')) { die('Ikke installert.'); }
require_once __DIR__ . '/config.php';

$forventet = substr(hash('sha256', APP_SECRET . 'ls_probe'), 0, 20);
if (!hash_equals($forventet, $_GET['t'] ?? '')) {
    http_response_code(403); die('Ugyldig token.');
}
header('Content-Type: text/plain; charset=utf-8');

$opts = ['http' => ['timeout' => 3, 'ignore_errors' => true], 'ssl' => ['verify_peer' => false]];
$ctx  = stream_context_create($opts);

$stier = [
    'http://localhost:7080/',
    'http://localhost:7080/login',
    'http://localhost:7080/view/',
    'http://localhost:7080/view/index.php',
    'http://localhost:7080/view/confMgr',
    'http://localhost:7080/view/confMgr?action=graceful',
    'http://localhost:7080/api/',
    'http://localhost:7080/ws/',
    'http://localhost:7080/AdminControlPanel',
];

foreach ($stier as $url) {
    $res  = @file_get_contents($url, false, $ctx);
    $hdr  = isset($http_response_header) ? ($http_response_header[0] ?? 'N/A') : 'N/A';
    $body = $res !== false ? substr(strip_tags($res), 0, 120) : '(ingen respons)';
    echo "$url\n  Status: $hdr\n  Body: " . trim($body) . "\n\n";
}

// Admin-autentisering: prøv login-POST
echo "--- Login POST-forsøk ---\n";
$login_opts = ['http' => [
    'method'  => 'POST',
    'timeout' => 3,
    'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
    'content' => http_build_query(['adminUser' => 'admin', 'adminPass' => '123456']),
    'ignore_errors' => true,
], 'ssl' => ['verify_peer' => false]];
$login_ctx = stream_context_create($login_opts);
$res = @file_get_contents('http://localhost:7080/login', false, $login_ctx);
$hdr = isset($http_response_header) ? implode(' | ', array_slice($http_response_header, 0, 3)) : 'N/A';
echo "POST /login: $hdr\n" . ($res !== false ? substr($res, 0, 200) : '(ingen respons)') . "\n";
