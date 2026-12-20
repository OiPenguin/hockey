<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$token    = trim($_GET['token'] ?? '');
$expected = innstilling('cron_token', '');

if (!$expected || !$token || !hash_equals($expected, $token)) {
    http_response_code(403);
    echo json_encode(['feil' => 'Ugyldig token', 'importert' => 0]);
    exit;
}

require_once __DIR__ . '/../../includes/spond.php';

$pdo       = db();
$lag_id    = aktiv_lag_id();
$gruppe_id = innstilling('spond_gruppe_id', '');

if (!$gruppe_id) {
    echo json_encode(['feil' => 'Ingen Spond-gruppe konfigurert', 'importert' => 0]);
    exit;
}

$klient = spond_klient_innlogget();
if (!$klient) {
    echo json_encode(['feil' => 'Spond-innlogging feilet: ' . $klient->sisteFeil, 'importert' => 0]);
    exit;
}

$tz   = new DateTimeZone('Europe/Oslo');
$fra  = new DateTimeImmutable('yesterday', $tz);
$til  = new DateTimeImmutable('+30 days', $tz);

$hendelser = $klient->hentHendelserMellom($gruppe_id, $fra, $til, 100);
if ($klient->sisteFeil) {
    echo json_encode(['feil' => 'API-feil: ' . $klient->sisteFeil, 'importert' => 0]);
    exit;
}

$importert  = 0;
$feil_liste = [];

foreach ($hendelser as $h) {
    if (!empty($h['_avlyst'])) continue;

    $hendelse_id = $h['id'] ?? '';
    if (!$hendelse_id) continue;

    // Allerede importert?
    $eks = $pdo->prepare('SELECT id FROM treninger WHERE lag_id = ? AND spond_event_id = ?');
    $eks->execute([$lag_id, $hendelse_id]);
    if ($eks->fetchColumn()) continue;

    $start = spond_tid($h['startTimestamp'] ?? null);
    if (!$start) continue;

    // Hent full hendelse for deltakerliste
    $full = $klient->hentHendelse($hendelse_id);
    if (!$full) {
        $feil_liste[] = "Kunne ikke hente hendelse {$hendelse_id}: " . $klient->sisteFeil;
        continue;
    }

    $pameldte = spond_finn_pameldte($klient, $full, $gruppe_id, $lag_id);
    if ($pameldte === null) {
        $feil_liste[] = "Deltakerliste feilet for {$hendelse_id}: " . $klient->sisteFeil;
        continue;
    }

    $dato     = $start->format('Y-m-d');
    $starttid = $start->format('H:i');
    $sluttid  = spond_tid($h['endTimestamp'] ?? null)?->format('H:i');

    $spond_sted_navn = trim($h['location']['feature'] ?? '');
    $sted_id = null;
    if ($spond_sted_navn) {
        $st = $pdo->prepare('SELECT id FROM steder WHERE aktiv = 1 AND (lag_id IS NULL OR lag_id = ?) AND LOWER(navn) = LOWER(?) LIMIT 1');
        $st->execute([$lag_id, $spond_sted_navn]);
        $sted_id = $st->fetchColumn() ?: null;
        if (!$sted_id) {
            $pdo->prepare('INSERT INTO steder (lag_id, navn) VALUES (?, ?)')->execute([$lag_id, $spond_sted_navn]);
            $sted_id = (int)$pdo->lastInsertId();
        }
    }

    try {
        $pdo->prepare(
            'INSERT INTO treninger (lag_id, dato, starttid, sluttid, sted_id, spond_event_id, type, opprettet_av)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL)'
        )->execute([$lag_id, $dato, $starttid, $sluttid, $sted_id, $hendelse_id, 'trening']);
        $trening_id = (int)$pdo->lastInsertId();

        $ins_d = $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)');
        foreach (array_keys($pameldte['spillere']) as $sid) {
            $ins_d->execute([$trening_id, $sid]);
        }
        $importert++;
    } catch (Exception $e) {
        $feil_liste[] = "DB-feil for {$hendelse_id}: " . $e->getMessage();
    }
}

echo json_encode([
    'importert' => $importert,
    'feil'      => $feil_liste ?: null,
    'tidspunkt' => date('Y-m-d H:i:s'),
]);
