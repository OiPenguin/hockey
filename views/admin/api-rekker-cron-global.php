<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

$token    = trim($_GET['token'] ?? '');
$expected = innstilling_global('cron_token', '');

if (!$expected || !$token || !hash_equals($expected, $token)) {
    http_response_code(403);
    echo json_encode(['feil' => 'Ugyldig token', 'generert' => 0]);
    exit;
}

require_once __DIR__ . '/../../modules/rekker/includes/algoritme.php';
require_once __DIR__ . '/../../includes/spond.php';

$pdo         = db();
$timer_forut = max(1, min(48, (int)($_GET['timer_forut'] ?? 1)));
$tz          = new DateTimeZone('Europe/Oslo');
$naa         = new DateTimeImmutable('now', $tz);
$grense      = $naa->modify("+{$timer_forut} hours");

$lag_liste = $pdo->query('SELECT * FROM lag WHERE aktiv = 1 ORDER BY id')->fetchAll();

$total_generert     = 0;
$total_synkronisert = 0;
$alle_feil          = [];
$lag_resultat       = [];

foreach ($lag_liste as $lag_rad) {
    sett_aktiv_lag($lag_rad);
    $lag_id    = (int)$lag_rad['id'];
    $gruppe_id = innstilling('spond_gruppe_id', '');

    // Synkroniser Spond-deltakerlister for treninger innen grensen
    $synkronisert = 0;
    if ($gruppe_id) {
        $klient = spond_klient_innlogget();
        if ($klient) {
            $sync_stmt = $pdo->prepare("
                SELECT id, spond_event_id FROM treninger
                WHERE lag_id = ?
                  AND spond_event_id IS NOT NULL
                  AND dato >= ?
                  AND datetime(dato || CASE WHEN starttid IS NOT NULL THEN ' ' || starttid ELSE ' 00:00' END) <= ?
                ORDER BY dato ASC
            ");
            $sync_stmt->execute([$lag_id, $naa->format('Y-m-d'), $grense->format('Y-m-d H:i:s')]);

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
        }
    }
    $total_synkronisert += $synkronisert;

    // Hent treninger som trenger rekker (etter sync for ferske deltakerlister)
    $stmt = $pdo->prepare("
        SELECT t.id, t.dato, t.starttid
        FROM treninger t
        WHERE t.lag_id = ?
          AND t.dato >= ?
          AND datetime(t.dato || CASE WHEN t.starttid IS NOT NULL THEN ' ' || t.starttid ELSE ' 00:00' END) <= ?
          AND NOT EXISTS (SELECT 1 FROM rekker r WHERE r.trening_id = t.id)
          AND EXISTS (SELECT 1 FROM deltakelse d WHERE d.trening_id = t.id)
        ORDER BY t.dato ASC, t.starttid ASC
    ");
    $stmt->execute([$lag_id, $naa->format('Y-m-d'), $grense->format('Y-m-d H:i:s')]);
    $treninger = $stmt->fetchAll();

    if (empty($treninger)) {
        $lag_resultat[] = array_filter([
            'lag'          => $lag_rad['navn'],
            'generert'     => 0,
            'synkronisert' => $synkronisert ?: null,
        ]);
        continue;
    }

    $lag_a_navn = innstilling('lag_a_navn', 'Lag A');
    $lag_b_navn = innstilling('lag_b_navn', 'Lag B');

    $historikk = [];
    try {
        $hist_stmt = $pdo->prepare("
            SELECT spiller_id,
                   SUM(CASE WHEN team_nr = 1 THEN 1 ELSE 0 END) AS t1,
                   SUM(CASE WHEN team_nr = 2 THEN 1 ELSE 0 END) AS t2
            FROM rekkers_historikk
            WHERE lag_id = ? AND trening_id IN (
                SELECT DISTINCT trening_id FROM rekkers_historikk WHERE lag_id = ?
                ORDER BY trening_id DESC LIMIT 15
            )
            GROUP BY spiller_id
        ");
        $hist_stmt->execute([$lag_id, $lag_id]);
        foreach ($hist_stmt->fetchAll() as $h) {
            $historikk[(int)$h['spiller_id']] = ['t1' => (int)$h['t1'], 't2' => (int)$h['t2']];
        }
    } catch (Exception $_e) {}

    $generert   = 0;
    $feil_liste = [];

    foreach ($treninger as $trening) {
        $trening_id = (int)$trening['id'];

        $deltakere = $pdo->prepare(
            'SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn,
                    ls.nivaa, ls.posisjon1, ls.posisjon2, ls.posisjon3,
                    ls.spillerstatus, ls.foretrukket_medspiller1, ls.foretrukket_medspiller2
             FROM spillere s
             JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
             JOIN deltakelse d ON d.spiller_id = s.id AND d.trening_id = ?
             WHERE s.aktiv = 1 AND ls.aktiv = 1'
        );
        $deltakere->execute([$lag_id, $trening_id]);
        $deltakere_arr = $deltakere->fetchAll();

        if (empty($deltakere_arr)) continue;

        $result = RekkeAlgoritme::generer($deltakere_arr, [
            'lag_a_navn' => $lag_a_navn,
            'lag_b_navn' => $lag_b_navn,
            'seed'       => 0,
            'historikk'  => $historikk,
        ]);

        try {
            $pdo->prepare('DELETE FROM rekker WHERE trening_id = ?')->execute([$trening_id]);

            $ins = $pdo->prepare(
                'INSERT INTO rekker (trening_id, lag_id, lag_navn, rekke_nr, keeper,
                 venstre_back, hoeyre_back, venstre_wing, senter, hoeyre_wing)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($result['lag'] as $lag_data) {
                $lagnr = $lag_data['lag_id'];
                foreach ($lag_data['rekker'] as $rnr => $rekke) {
                    $keeper_id = $rnr === 1 ? ($lag_data['keeper']['id'] ?? null) : null;
                    $ins->execute([
                        $trening_id, $lagnr, $lag_data['navn'], $rnr,
                        $keeper_id,
                        $rekke['venstre_back']['id'] ?? null,
                        $rekke['hoeyre_back']['id']  ?? null,
                        $rekke['venstre_wing']['id'] ?? null,
                        $rekke['senter']['id']        ?? null,
                        $rekke['hoeyre_wing']['id']  ?? null,
                    ]);
                }
            }

            $pdo->prepare('DELETE FROM rekkers_historikk WHERE lag_id = ? AND trening_id = ?')
                ->execute([$lag_id, $trening_id]);
            $hist_ins = $pdo->prepare(
                'INSERT OR IGNORE INTO rekkers_historikk (lag_id, trening_id, spiller_id, team_nr) VALUES (?, ?, ?, ?)'
            );
            foreach ($result['lag'] as $lag_data) {
                $lagnr       = $lag_data['lag_id'];
                $fordelt_ids = [];
                if ($lag_data['keeper']) $fordelt_ids[] = (int)$lag_data['keeper']['id'];
                foreach ($lag_data['rekker'] as $rekke) {
                    foreach (['venstre_back','hoeyre_back','venstre_wing','senter','hoeyre_wing'] as $pos) {
                        if (!empty($rekke[$pos]['id'])) $fordelt_ids[] = (int)$rekke[$pos]['id'];
                    }
                }
                foreach (array_unique($fordelt_ids) as $sp_id) {
                    $hist_ins->execute([$lag_id, $trening_id, $sp_id, $lagnr]);
                }
            }

            $generert++;
            $total_generert++;
        } catch (Exception $e) {
            $feil_liste[] = "Trening {$trening_id}: " . $e->getMessage();
        }
    }

    $lag_resultat[] = array_filter([
        'lag'          => $lag_rad['navn'],
        'synkronisert' => $synkronisert ?: null,
        'generert'     => $generert,
        'feil'         => $feil_liste ?: null,
    ]);
    $alle_feil = array_merge($alle_feil, $feil_liste);
}

sett_aktiv_lag(null);

echo json_encode([
    'generert'     => $total_generert,
    'synkronisert' => $total_synkronisert,
    'lag'          => $lag_resultat,
    'feil'         => $alle_feil ?: null,
    'tidspunkt'    => date('Y-m-d H:i:s'),
]);
