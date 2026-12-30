<?php
declare(strict_types=1);
header('Content-Type: application/json');
header('Cache-Control: no-cache, no-store');

$pdo    = db();
$lag_id = aktiv_lag_id();
$token  = trim($_GET['t'] ?? '');

if (!$token) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    exit;
}

$s = $pdo->prepare('SELECT * FROM kampsekretariat_kamper WHERE deling_token = ? AND lag_id = ?');
$s->execute([$token, $lag_id]);
$kamp = $s->fetch();
if (!$kamp) {
    http_response_code(404);
    echo json_encode(['ok' => false]);
    exit;
}

$kamp_id = (int)$kamp['id'];

// Spillere skjult fra statistikk — anonymiser i public visning
$skjulte_ids = [];
try {
    $skj = $pdo->prepare('SELECT spiller_id FROM lag_spillere WHERE lag_id = ? AND skjul_statistikk = 1');
    $skj->execute([$lag_id]);
    $skjulte_ids = array_map(fn($r) => (int)$r['spiller_id'], $skj->fetchAll());
} catch (\Exception $e) {}

$maal_stmt = $pdo->prepare(
    'SELECT m.*,
            s.visningsnavn AS scorer_naam, s.fornavn AS scorer_fn, s.etternavn AS scorer_en,
            a1.visningsnavn AS assist1_naam,
            a2.visningsnavn AS assist2_naam
     FROM kampsekretariat_maal m
     LEFT JOIN spillere s  ON s.id = m.scorer_id
     LEFT JOIN spillere a1 ON a1.id = m.assist1_id
     LEFT JOIN spillere a2 ON a2.id = m.assist2_id
     WHERE m.kamp_id = ?
     ORDER BY m.periode, m.tid_sek, m.id'
);
$maal_stmt->execute([$kamp_id]);
$alle_maal   = $maal_stmt->fetchAll();
$maal_hjemme = count(array_filter($alle_maal, fn($m) => $m['lag'] === 'hjemme'));
$maal_borte  = count(array_filter($alle_maal, fn($m) => $m['lag'] === 'borte'));

$per = $pdo->prepare('SELECT * FROM kampsekretariat_perioder WHERE kamp_id = ? ORDER BY periode DESC LIMIT 1');
$per->execute([$kamp_id]);
$periode           = $per->fetch();
$periode_nr        = (int)($periode['periode'] ?? 0);
$periode_startet   = $periode['startet'] ?? null;
$periode_avsluttet = $periode['avsluttet'] ?? null;
$periode_aktiv     = $periode_startet && !$periode_avsluttet;

$server_tid_ms = (int)(microtime(true) * 1000);
$start_tid_ms  = $periode_aktiv ? (int)(strtotime($periode_startet) * 1000) : 0;

$lag_obj     = aktiv_lag();
$lag_navn    = $lag_obj['navn'] ?? innstilling('sitenavn', 'Hjemmelaget');
$motstander  = $kamp['motstander'] ?: 'Intern';
$hjemme_navn = $kamp['hjemme'] ? $lag_navn : $motstander;
$borte_navn  = $kamp['hjemme'] ? $motstander : $lag_navn;

$er_intern = empty($kamp['motstander']) || $kamp['motstander'] === 'Intern';
if ($er_intern) {
    $hjemme_navn = innstilling('lag_a_navn', 'Lag A');
    $borte_navn  = innstilling('lag_b_navn', 'Lag B');
    if ($kamp['trening_id']) {
        $rr = $pdo->prepare('SELECT lag_id, lag_navn FROM rekker WHERE trening_id = ? AND lag_navn IS NOT NULL AND lag_navn != "" GROUP BY lag_id');
        $rr->execute([$kamp['trening_id']]);
        foreach ($rr->fetchAll() as $r) {
            if ((int)$r['lag_id'] === 1) $hjemme_navn = $r['lag_navn'];
            if ((int)$r['lag_id'] === 2) $borte_navn  = $r['lag_navn'];
        }
    }
}

$utv_stmt = $pdo->prepare(
    "SELECT u.*, s.visningsnavn AS spiller_navn
     FROM kampsekretariat_utvisninger u
     LEFT JOIN spillere s ON s.id = u.spiller_id
     WHERE u.kamp_id = ?
     ORDER BY u.periode, u.tid_sek, u.id"
);
try { $utv_stmt->execute([$kamp_id]); $alle_utvisninger = $utv_stmt->fetchAll(); }
catch (\Exception $e) { $alle_utvisninger = []; }

$siste_maal = null;
if ($alle_maal) {
    $m    = end($alle_maal);
    $scorer_id  = $m['scorer_id'] ? (int)$m['scorer_id'] : null;
    $navn = $scorer_id && !in_array($scorer_id, $skjulte_ids)
        ? trim($m['scorer_naam'] ?: (($m['scorer_fn'] ?? '') . ' ' . ($m['scorer_en'] ?? '')))
        : null;
    $siste_maal = [
        'lag'     => $m['lag'],
        'scorer'  => $navn ?: null,
        'periode' => (int)$m['periode'],
        'tid_sek' => (int)$m['tid_sek'],
    ];
}

echo json_encode([
    'ok'            => true,
    'maal_hjemme'   => $maal_hjemme,
    'maal_borte'    => $maal_borte,
    'periode_nr'    => $periode_nr,
    'periode_ant'   => (int)$kamp['periode_ant'],
    'periode_min'   => (int)$kamp['periode_min'],
    'periode_aktiv' => $periode_aktiv,
    'start_tid_ms'  => $start_tid_ms,
    'server_tid_ms' => $server_tid_ms,
    'status'        => $kamp['status'],
    'hjemme_navn'   => $hjemme_navn,
    'borte_navn'    => $borte_navn,
    'siste_maal'    => $siste_maal,
    'maal'          => array_values(array_map(function($m) use ($skjulte_ids) {
        $sc_id  = $m['scorer_id']  ? (int)$m['scorer_id']  : null;
        $a1_id  = $m['assist1_id'] ? (int)$m['assist1_id'] : null;
        $a2_id  = $m['assist2_id'] ? (int)$m['assist2_id'] : null;
        return [
            'lag'     => $m['lag'],
            'periode' => (int)$m['periode'],
            'tid_sek' => (int)$m['tid_sek'],
            'scorer'  => ($sc_id && !in_array($sc_id, $skjulte_ids))
                ? (trim($m['scorer_naam'] ?: (($m['scorer_fn'] ?? '') . ' ' . ($m['scorer_en'] ?? ''))) ?: null)
                : null,
            'assist1' => ($a1_id && !in_array($a1_id, $skjulte_ids)) ? ($m['assist1_naam'] ?: null) : null,
            'assist2' => ($a2_id && !in_array($a2_id, $skjulte_ids)) ? ($m['assist2_naam'] ?: null) : null,
        ];
    }, $alle_maal)),
    'utvisninger'   => array_values(array_map(function($u) use ($skjulte_ids) {
        $sp_id = $u['spiller_id'] ? (int)$u['spiller_id'] : null;
        return [
            'id'           => (int)$u['id'],
            'lag'          => $u['lag'],
            'periode'      => (int)$u['periode'],
            'tid_sek'      => (int)$u['tid_sek'],
            'varighet_type'=> $u['varighet_type'],
            'varighet_min' => (int)$u['varighet_min'],
            'spiller_navn' => ($sp_id && !in_array($sp_id, $skjulte_ids)) ? ($u['spiller_navn'] ?? null) : null,
            'grunn'        => $u['grunn'] ?? '',
            'opphevet'     => !empty($u['opphevet']),
        ];
    }, $alle_utvisninger)),
]);
