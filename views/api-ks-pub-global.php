<?php
declare(strict_types=1);
// Global API for public scoreboard/live – no lag-slug needed. Auth via deling_token.
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store');

// Rate limiting: 60 requests per minute per IP
$_ga_ip_hash = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
$_ga_rl_dir  = __DIR__ . '/../data/ratelimit';
$_ga_rl_file = $_ga_rl_dir . '/' . $_ga_ip_hash . '.json';
if (!is_dir($_ga_rl_dir)) @mkdir($_ga_rl_dir, 0750, true);
$_ga_now  = time();
$_ga_hits = file_exists($_ga_rl_file) ? (json_decode(file_get_contents($_ga_rl_file), true) ?? []) : [];
$_ga_hits = array_values(array_filter($_ga_hits, fn($t) => $t > $_ga_now - 60));
if (count($_ga_hits) >= 60) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'feil' => 'For mange forespørsler.']);
    exit;
}
$_ga_hits[] = $_ga_now;
file_put_contents($_ga_rl_file, json_encode($_ga_hits), LOCK_EX);
// Rydd opp gamle filer (1 % sjanse per request for å unngå overhead)
if (random_int(1, 100) === 1) {
    foreach (glob($_ga_rl_dir . '/*.json') ?: [] as $_ga_f) {
        if (filemtime($_ga_f) < $_ga_now - 86400) @unlink($_ga_f);
    }
}
unset($_ga_ip_hash, $_ga_rl_dir, $_ga_rl_file, $_ga_now, $_ga_hits, $_ga_f);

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
