<?php
declare(strict_types=1);
header('Content-Type: application/json');

if (!file_exists(dirname(__DIR__, 2) . '/config.php')) {
    echo json_encode(['feil' => 'Ikke installert']);
    exit;
}
require_once dirname(__DIR__, 2) . '/config.php';
require_once dirname(__DIR__, 2) . '/version.php';
require_once dirname(__DIR__, 2) . '/includes/funksjoner.php';

$token    = trim($_GET['token'] ?? '');
$expected = innstilling_global('cron_token', '');

if (!$expected || !$token || !hash_equals($expected, $token)) {
    http_response_code(403);
    echo json_encode(['feil' => 'Ugyldig token']);
    exit;
}

try {
    $filnavn = backup_lag();
    echo json_encode(['ok' => true, 'filnavn' => $filnavn]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['feil' => $e->getMessage()]);
}
