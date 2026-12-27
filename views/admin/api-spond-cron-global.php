<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$token    = trim($_GET['token'] ?? '');
$expected = innstilling_global('cron_token', '');

if (!$expected || !$token || !hash_equals($expected, $token)) {
    http_response_code(403);
    echo json_encode(['feil' => 'Ugyldig token', 'importert' => 0]);
    exit;
}

require_once __DIR__ . '/../../includes/spond.php';

$pdo = db();
$lag_liste = $pdo->query('SELECT * FROM lag WHERE aktiv = 1 ORDER BY id')->fetchAll();

$total_importert    = 0;
$total_synkronisert = 0;
$alle_feil          = [];
$lag_resultat       = [];

foreach ($lag_liste as $lag_rad) {
    sett_aktiv_lag($lag_rad);
    $lag_id    = (int)$lag_rad['id'];
    $gruppe_id = innstilling('spond_gruppe_id', '');

    if (!$gruppe_id) {
        $lag_resultat[] = ['lag' => $lag_rad['navn'], 'importert' => 0, 'info' => 'Spond ikke konfigurert'];
        continue;
    }

    $klient = spond_klient_innlogget();
    if (!$klient) {
        $lag_resultat[] = ['lag' => $lag_rad['navn'], 'importert' => 0, 'feil' => 'Spond-innlogging feilet'];
        continue;
    }

    $tz        = new DateTimeZone('Europe/Oslo');
    $fra       = new DateTimeImmutable('yesterday', $tz);
    $til       = new DateTimeImmutable('+30 days', $tz);
    $hendelser = $klient->hentHendelserMellom($gruppe_id, $fra, $til, 100);

    if ($klient->sisteFeil) {
        $lag_resultat[] = ['lag' => $lag_rad['navn'], 'importert' => 0, 'feil' => 'API-feil: ' . $klient->sisteFeil];
        continue;
    }

    $importert  = 0;
    $feil_liste = [];

    foreach ($hendelser as $h) {
        if (!empty($h['_avlyst'])) continue;
        $hendelse_id = $h['id'] ?? '';
        if (!$hendelse_id) continue;

        $eks = $pdo->prepare('SELECT id FROM treninger WHERE lag_id = ? AND spond_event_id = ?');
        $eks->execute([$lag_id, $hendelse_id]);
        if ($eks->fetchColumn()) continue;

        $start = spond_tid($h['startTimestamp'] ?? null);
        if (!$start) continue;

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

        $dato            = $start->format('Y-m-d');
        $starttid        = $start->format('H:i');
        $sluttid         = spond_tid($h['endTimestamp'] ?? null)?->format('H:i');
        $spond_sted_navn = trim($h['location']['feature'] ?? '');
        $sted_id         = null;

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
            $total_importert++;
        } catch (Exception $e) {
            $feil_liste[] = "DB-feil for {$hendelse_id}: " . $e->getMessage();
        }
    }

    // Synkroniser deltakerlister for kommende treninger (neste 7 dager)
    $synkronisert = 0;
    $sync_stmt = $pdo->prepare(
        'SELECT id, spond_event_id FROM treninger
         WHERE lag_id = ? AND spond_event_id IS NOT NULL AND dato >= ? AND dato <= ?
         ORDER BY dato ASC'
    );
    $sync_stmt->execute([$lag_id, date('Y-m-d'), date('Y-m-d', strtotime('+30 days'))]);
    foreach ($sync_stmt->fetchAll() as $tr) {
        $full = $klient->hentHendelse($tr['spond_event_id']);
        if (!$full) continue;
        $pameldte = spond_finn_pameldte($klient, $full, $gruppe_id, $lag_id);
        if ($pameldte === null) continue;

        $pameldte_ids = array_map('intval', array_keys($pameldte['spillere']));

        $gjeld_stmt = $pdo->prepare('SELECT spiller_id FROM deltakelse WHERE trening_id = ?');
        $gjeld_stmt->execute([$tr['id']]);
        $gjeld_ids = array_map('intval', array_column($gjeld_stmt->fetchAll(), 'spiller_id'));

        $ins_d = $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)');
        foreach ($pameldte_ids as $sid) {
            $ins_d->execute([$tr['id'], $sid]);
            if ($ins_d->rowCount() > 0) $synkronisert++;
        }

        $fjern_ids = array_values(array_diff($gjeld_ids, $pameldte_ids));
        if ($fjern_ids) {
            $pdo->prepare('DELETE FROM deltakelse WHERE trening_id = ? AND spiller_id IN (' . implode(',', array_fill(0, count($fjern_ids), '?')) . ')')
                ->execute(array_merge([$tr['id']], $fjern_ids));
            $synkronisert += count($fjern_ids);
        }
    }
    $total_synkronisert += $synkronisert;

    $lag_resultat[] = array_filter([
        'lag'          => $lag_rad['navn'],
        'importert'    => $importert,
        'synkronisert' => $synkronisert ?: null,
        'feil'         => $feil_liste ?: null,
    ]);
    $alle_feil = array_merge($alle_feil, $feil_liste);
}

sett_aktiv_lag(null);

echo json_encode([
    'importert'    => $total_importert,
    'synkronisert' => $total_synkronisert,
    'lag'          => $lag_resultat,
    'feil'         => $alle_feil ?: null,
    'tidspunkt'    => date('Y-m-d H:i:s'),
]);
