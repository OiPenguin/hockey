<?php
declare(strict_types=1);
// Global live-rute: finn lag fra deling_token (uten lag-slug i URL), sett kontekst og vis live-pub.
$_g_token = trim($_GET['t'] ?? '');
if (!$_g_token) {
    http_response_code(404);
    die('<!DOCTYPE html><html lang="nb"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Ikke funnet</title><style>body{font-family:system-ui,sans-serif;text-align:center;padding:3rem;color:#555}</style></head><body><p>Lenken er ugyldig eller utløpt.</p></body></html>');
}
$_g_pdo  = db();
$_g_stmt = $_g_pdo->prepare('SELECT lag_id FROM kampsekretariat_kamper WHERE deling_token = ? LIMIT 1');
$_g_stmt->execute([$_g_token]);
$_g_lag_id = $_g_stmt->fetchColumn();
if (!$_g_lag_id) {
    http_response_code(404);
    die('<!DOCTYPE html><html lang="nb"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Ikke funnet</title><style>body{font-family:system-ui,sans-serif;text-align:center;padding:3rem;color:#555}</style></head><body><p>Lenken er ugyldig eller utløpt.</p></body></html>');
}
$_g_lag_stmt = $_g_pdo->prepare('SELECT * FROM lag WHERE id = ?');
$_g_lag_stmt->execute([$_g_lag_id]);
$_g_lag = $_g_lag_stmt->fetch();
if (!$_g_lag) {
    http_response_code(500);
    die('Feil: laget ble ikke funnet.');
}
sett_aktiv_lag($_g_lag);
unset($_g_token, $_g_pdo, $_g_stmt, $_g_lag_id, $_g_lag_stmt, $_g_lag);
require __DIR__ . '/../modules/kampsekretariat/views/live-pub.php';
