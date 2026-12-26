<?php
declare(strict_types=1);
// Global API for public scoreboard/live – no lag-slug needed. Auth via deling_token.
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store');

$_ga_pdo   = db();
$_ga_token = trim($_GET['t'] ?? '');
if (!$_ga_token) { http_response_code(401); echo json_encode(['ok' => false]); exit; }

$_ga_stmt = $_ga_pdo->prepare('SELECT lag_id FROM kampsekretariat_kamper WHERE deling_token = ? LIMIT 1');
$_ga_stmt->execute([$_ga_token]);
$_ga_lag_id = $_ga_stmt->fetchColumn();
if (!$_ga_lag_id) { http_response_code(404); echo json_encode(['ok' => false]); exit; }

$_ga_lag_stmt = $_ga_pdo->prepare('SELECT * FROM lag WHERE id = ? LIMIT 1');
$_ga_lag_stmt->execute([$_ga_lag_id]);
$_ga_lag = $_ga_lag_stmt->fetch();
if (!$_ga_lag) { http_response_code(500); echo json_encode(['ok' => false]); exit; }

sett_aktiv_lag($_ga_lag);
unset($_ga_pdo, $_ga_stmt, $_ga_lag_id, $_ga_lag_stmt, $_ga_lag);
require __DIR__ . '/../modules/kampsekretariat/views/api-pub.php';
