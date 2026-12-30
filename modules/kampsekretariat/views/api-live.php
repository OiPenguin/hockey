<?php
declare(strict_types=1);

header('Content-Type: application/json');

if (!har_rolle(2)) {
    echo json_encode(['ok' => false, 'feil' => 'Ingen tilgang.']);
    exit;
}
if (!csrf_valider()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'feil' => 'Ugyldig forespørsel.']);
    exit;
}

$pdo     = db();
$lag_id  = aktiv_lag_id();
$kamp_id = (int)($_POST['kamp_id'] ?? 0);
$handling = $_POST['handling'] ?? '';

function ks_feil(string $melding): never {
    echo json_encode(['ok' => false, 'feil' => $melding]);
    exit;
}

function ks_ok(array $ekstra = []): never {
    echo json_encode(['ok' => true, ...$ekstra]);
    exit;
}

function synk_treningsresultat(\PDO $pdo, int $kamp_id, array $kamp): void {
    if (!$kamp['trening_id']) return;
    $g_stmt = $pdo->prepare(
        "SELECT SUM(CASE WHEN lag='hjemme' THEN 1 ELSE 0 END) AS h,
                SUM(CASE WHEN lag='borte'  THEN 1 ELSE 0 END) AS b
         FROM kampsekretariat_maal WHERE kamp_id = ?"
    );
    $g_stmt->execute([$kamp_id]);
    $g = $g_stmt->fetch();
    $auto_h    = (int)($g['h'] ?? 0);
    $auto_b    = (int)($g['b'] ?? 0);
    $er_intern = empty($kamp['motstander']) || $kamp['motstander'] === 'Intern';
    if ($er_intern) {
        $lag_a_maal = $auto_h;
        $lag_b_maal = $auto_b;
    } else {
        $lag_a_maal = $kamp['hjemme'] ? $auto_h : $auto_b;
        $lag_b_maal = $kamp['hjemme'] ? $auto_b : $auto_h;
    }
    $pdo->prepare(
        'INSERT INTO treningsresultat (trening_id, lag_a_maal, lag_b_maal) VALUES (?, ?, ?)
         ON CONFLICT(trening_id) DO UPDATE SET lag_a_maal = excluded.lag_a_maal, lag_b_maal = excluded.lag_b_maal'
    )->execute([$kamp['trening_id'], $lag_a_maal, $lag_b_maal]);
}

// Hent og verifiser kamp
$ks = $pdo->prepare('SELECT * FROM kampsekretariat_kamper WHERE id = ? AND lag_id = ?');
$ks->execute([$kamp_id, $lag_id]);
$kamp = $ks->fetch();
if (!$kamp) ks_feil('Kamp ikke funnet.');

$aktiv_per_stmt = $pdo->prepare(
    'SELECT * FROM kampsekretariat_perioder WHERE kamp_id = ? ORDER BY periode DESC LIMIT 1'
);
$aktiv_per_stmt->execute([$kamp_id]);
$aktiv_periode = $aktiv_per_stmt->fetch();
$periode_nr    = (int)($aktiv_periode['periode'] ?? 0);
$periode_aktiv = $aktiv_periode && $aktiv_periode['startet'] && !$aktiv_periode['avsluttet'];

switch ($handling) {
    case 'status':
        $sm = $pdo->prepare('SELECT COALESCE(MAX(id),0) FROM kampsekretariat_maal WHERE kamp_id = ?');
        $sm->execute([$kamp_id]);
        $max_m = (int)$sm->fetchColumn();
        $max_u = 0;
        try {
            $su = $pdo->prepare('SELECT COALESCE(MAX(id),0) FROM kampsekretariat_utvisninger WHERE kamp_id = ?');
            $su->execute([$kamp_id]);
            $max_u = (int)$su->fetchColumn();
        } catch (\Exception $e) {}
        ks_ok([
            'siste_id'  => "{$max_m},{$max_u},{$periode_nr}," . ($kamp['status'] === 'avsluttet' ? '1' : '0'),
            'avsluttet' => $kamp['status'] === 'avsluttet',
        ]);

    case 'periode_start':
        if ($kamp['status'] === 'avsluttet') ks_feil('Kampen er avsluttet.');
        if ($periode_aktiv) ks_feil('Periode allerede aktiv.');
        if ($periode_nr >= (int)$kamp['periode_ant']) ks_feil('Alle perioder er spilt.');
        $ny_periode = $periode_nr + 1;
        $pdo->prepare(
            "INSERT INTO kampsekretariat_perioder (kamp_id, periode, startet) VALUES (?, ?, datetime('now', 'localtime'))"
        )->execute([$kamp_id, $ny_periode]);
        $pdo->prepare(
            "UPDATE kampsekretariat_kamper SET status = 'aktiv' WHERE id = ?"
        )->execute([$kamp_id]);
        // Spond-kommentar 2: "Kampen er i gang!" ved start av periode 1
        if ($ny_periode === 1 && $kamp['trening_id'] && $kamp['deling_token']) {
            try {
                $t = $pdo->prepare('SELECT spond_event_id, spond_start_message_id FROM treninger WHERE id = ?');
                $t->execute([$kamp['trening_id']]);
                $trening = $t->fetch();
                if ($trening && $trening['spond_event_id'] && !$trening['spond_start_message_id']) {
                    require_once __DIR__ . '/../../../includes/spond.php';
                    $klient = spond_klient_innlogget();
                    if ($klient) {
                        $live_url  = rtrim(APP_URL, '/') . '/live?t='  . urlencode($kamp['deling_token']);
                        $tavle_url = rtrim(APP_URL, '/') . '/tavle?t=' . urlencode($kamp['deling_token']);
                        $melding   = "Kampen er i gang!\n\nLive: {$live_url}\nResultattavle: {$tavle_url}";
                        $mid = $klient->postMelding($trening['spond_event_id'], $melding);
                        if ($mid) {
                            $pdo->prepare('UPDATE treninger SET spond_start_message_id = ? WHERE id = ?')
                                ->execute([$mid, $kamp['trening_id']]);
                        }
                    }
                }
            } catch (Exception $_e) {}
        }
        ks_ok();

    case 'periode_slutt':
        if (!$periode_aktiv) ks_feil('Ingen aktiv periode.');
        $pdo->prepare(
            "UPDATE kampsekretariat_perioder SET avsluttet = datetime('now', 'localtime')
             WHERE kamp_id = ? AND periode = ?"
        )->execute([$kamp_id, $periode_nr]);
        ks_ok();

    case 'kamp_slutt':
        if ($periode_aktiv) ks_feil('Avslutt perioden først.');
        if ($kamp['status'] === 'avsluttet') ks_feil('Kampen er allerede avsluttet.');
        $pdo->prepare(
            "UPDATE kampsekretariat_kamper SET status = 'avsluttet' WHERE id = ?"
        )->execute([$kamp_id]);

        // Auto-lagre resultat til treningsresultat
        synk_treningsresultat($pdo, $kamp_id, $kamp);

        // Spond-kommentar 3: kampoppsummering ved slutt
        if ($kamp['trening_id']) {
            try {
                $t = $pdo->prepare('SELECT spond_event_id, spond_slutt_message_id FROM treninger WHERE id = ?');
                $t->execute([$kamp['trening_id']]);
                $trening = $t->fetch();
                if ($trening && $trening['spond_event_id'] && !$trening['spond_slutt_message_id']) {
                    require_once __DIR__ . '/../../../includes/spond.php';
                    $klient = spond_klient_innlogget();
                    if ($klient) {
                        $maal_stmt = $pdo->prepare('
                            SELECT m.lag, m.periode, m.tid_sek,
                                   sc.visningsnavn AS sc_visn, sc.fornavn AS sc_fnavn, sc.etternavn AS sc_enavn,
                                   a1.visningsnavn AS a1_visn, a1.fornavn AS a1_fnavn, a1.etternavn AS a1_enavn,
                                   a2.visningsnavn AS a2_visn, a2.fornavn AS a2_fnavn, a2.etternavn AS a2_enavn
                            FROM kampsekretariat_maal m
                            LEFT JOIN spillere sc ON sc.id = m.scorer_id
                            LEFT JOIN spillere a1 ON a1.id = m.assist1_id
                            LEFT JOIN spillere a2 ON a2.id = m.assist2_id
                            WHERE m.kamp_id = ?
                            ORDER BY m.periode, m.tid_sek
                        ');
                        $maal_stmt->execute([$kamp_id]);
                        $alle_maal   = $maal_stmt->fetchAll();
                        $hjemme_maal = count(array_filter($alle_maal, fn($m) => $m['lag'] === 'hjemme'));
                        $borte_maal  = count(array_filter($alle_maal, fn($m) => $m['lag'] === 'borte'));
                        $er_intern_sp = empty($kamp['motstander']) || $kamp['motstander'] === 'Intern';
                        if ($er_intern_sp) {
                            $hjemme_lag = innstilling('lag_a_navn', 'Lag A');
                            $borte_lag  = innstilling('lag_b_navn', 'Lag B');
                            if ($kamp['trening_id']) {
                                $ln_stmt = $pdo->prepare(
                                    'SELECT lag_id, lag_navn FROM rekker
                                     WHERE trening_id = ? AND lag_navn IS NOT NULL AND lag_navn != ""
                                     GROUP BY lag_id ORDER BY lag_id LIMIT 2'
                                );
                                $ln_stmt->execute([$kamp['trening_id']]);
                                foreach ($ln_stmt->fetchAll() as $ln_rad) {
                                    if ((int)$ln_rad['lag_id'] === 1) $hjemme_lag = $ln_rad['lag_navn'];
                                    if ((int)$ln_rad['lag_id'] === 2) $borte_lag  = $ln_rad['lag_navn'];
                                }
                            }
                        } else {
                            $lag_obj    = aktiv_lag();
                            $lag_visn   = $lag_obj['navn'];
                            $mot_visn   = $kamp['motstander'] ?: 'Motstander';
                            $hjemme_lag = $kamp['hjemme'] ? $lag_visn : $mot_visn;
                            $borte_lag  = $kamp['hjemme'] ? $mot_visn : $lag_visn;
                        }
                        $utv_stmt = $pdo->prepare('
                            SELECT u.lag, u.periode, u.tid_sek, u.varighet_min, u.varighet_type,
                                   s.visningsnavn, s.fornavn, s.etternavn
                            FROM kampsekretariat_utvisninger u
                            LEFT JOIN spillere s ON s.id = u.spiller_id
                            WHERE u.kamp_id = ?
                            ORDER BY u.periode, u.tid_sek
                        ');
                        $utv_stmt->execute([$kamp_id]);
                        $alle_utv    = $utv_stmt->fetchAll();
                        $stat_url    = rtrim(APP_URL, '/') . '/' . aktiv_lag()['slug'] . '/rekker/statistikk';
                        $linjer      = [];
                        $linjer[]    = "Kampen er ferdig! {$hjemme_lag} {$hjemme_maal} – {$borte_maal} {$borte_lag}";
                        $linjer[]    = '';
                        foreach ($alle_maal as $m) {
                            $tid = sprintf('%02d:%02d', intdiv((int)$m['tid_sek'], 60), (int)$m['tid_sek'] % 60);
                            $lt  = $m['lag'] === 'hjemme' ? $hjemme_lag : $borte_lag;
                            $sc  = trim($m['sc_visn'] ?: ($m['sc_fnavn'] . ' ' . $m['sc_enavn']));
                            $ln  = "Mål P{$m['periode']} {$tid} · {$lt}";
                            if ($sc) $ln .= " · {$sc}";
                            $a1 = trim($m['a1_visn'] ?: ($m['a1_fnavn'] . ' ' . $m['a1_enavn']));
                            $a2 = trim($m['a2_visn'] ?: ($m['a2_fnavn'] . ' ' . $m['a2_enavn']));
                            $assist = array_filter([$a1, $a2]);
                            if ($assist) $ln .= ' (assist: ' . implode(', ', $assist) . ')';
                            $linjer[] = $ln;
                        }
                        if ($alle_utv) {
                            $linjer[] = '';
                            foreach ($alle_utv as $u) {
                                $tid = sprintf('%02d:%02d', intdiv((int)$u['tid_sek'], 60), (int)$u['tid_sek'] % 60);
                                $lt  = $u['lag'] === 'hjemme' ? $hjemme_lag : $borte_lag;
                                $sp  = trim($u['visningsnavn'] ?: ($u['fornavn'] . ' ' . $u['etternavn']));
                                $var = $u['varighet_type'] === 'match' ? 'matchstraff' : ($u['varighet_min'] . ' min');
                                $ln  = "Utvisning P{$u['periode']} {$tid} · {$lt}";
                                if ($sp) $ln .= " · {$sp}";
                                $ln .= " ({$var})";
                                $linjer[] = $ln;
                            }
                        }
                        $linjer[] = '';
                        $linjer[] = "Statistikk (krever innlogging): {$stat_url}";
                        $mid = $klient->postMelding($trening['spond_event_id'], implode("\n", $linjer));
                        if ($mid) {
                            $pdo->prepare('UPDATE treninger SET spond_slutt_message_id = ? WHERE id = ?')
                                ->execute([$mid, $kamp['trening_id']]);
                        }
                    }
                }
            } catch (Exception $_e) {}
        }
        ks_ok();

    case 'maal':
        $lag = ($_POST['lag'] ?? '') === 'borte' ? 'borte' : 'hjemme';
        $tid_sek    = max(0, (int)($_POST['tid_sek'] ?? 0));
        $scorer_id  = (int)($_POST['scorer_id']  ?? 0) ?: null;
        $assist1_id = (int)($_POST['assist1_id'] ?? 0) ?: null;
        $assist2_id = (int)($_POST['assist2_id'] ?? 0) ?: null;
        // Duplikatsjekk: avvis hvis samme lag+scorer ble registrert siste 4 sekunder
        try {
            $dup = $pdo->prepare(
                "SELECT COUNT(*) FROM kampsekretariat_maal
                 WHERE kamp_id = ? AND lag = ? AND scorer_id IS ?
                 AND opprettet > datetime('now','localtime','-4 seconds')"
            );
            $dup->execute([$kamp_id, $lag, $scorer_id]);
            if ((int)$dup->fetchColumn() > 0) ks_feil('duplikat');
        } catch (\Exception $e) {}
        $pdo->prepare(
            'INSERT INTO kampsekretariat_maal (kamp_id, lag, periode, tid_sek, scorer_id, assist1_id, assist2_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$kamp_id, $lag, max(1, $periode_nr), $tid_sek, $scorer_id, $assist1_id, $assist2_id]);
        $ny_maal_id = (int)$pdo->lastInsertId();
        if ($kamp['status'] === 'avsluttet') synk_treningsresultat($pdo, $kamp_id, $kamp);
        ks_ok(['maal_id' => $ny_maal_id]);

    case 'maal_rediger':
        $maal_id    = (int)($_POST['maal_id'] ?? 0);
        if (!$maal_id) ks_feil('Ugyldig mål-ID.');
        $m = $pdo->prepare('SELECT id FROM kampsekretariat_maal WHERE id = ? AND kamp_id = ?');
        $m->execute([$maal_id, $kamp_id]);
        if (!$m->fetch()) ks_feil('Mål ikke funnet.');
        $scorer_id  = (int)($_POST['scorer_id']  ?? 0) ?: null;
        $assist1_id = (int)($_POST['assist1_id'] ?? 0) ?: null;
        $assist2_id = (int)($_POST['assist2_id'] ?? 0) ?: null;
        $tid_sek = max(0, (int)($_POST['tid_sek'] ?? 0));
        $pdo->prepare(
            'UPDATE kampsekretariat_maal SET scorer_id = ?, assist1_id = ?, assist2_id = ?, tid_sek = ? WHERE id = ?'
        )->execute([$scorer_id, $assist1_id, $assist2_id, $tid_sek, $maal_id]);
        if ($kamp['status'] === 'avsluttet') synk_treningsresultat($pdo, $kamp_id, $kamp);
        ks_ok();

    case 'maal_slett':
        $maal_id = (int)($_POST['maal_id'] ?? 0);
        if (!$maal_id) ks_feil('Ugyldig mål-ID.');
        $m = $pdo->prepare('SELECT id FROM kampsekretariat_maal WHERE id = ? AND kamp_id = ?');
        $m->execute([$maal_id, $kamp_id]);
        if (!$m->fetch()) ks_feil('Mål ikke funnet.');
        $pdo->prepare('DELETE FROM kampsekretariat_maal WHERE id = ?')->execute([$maal_id]);
        if ($kamp['status'] === 'avsluttet') synk_treningsresultat($pdo, $kamp_id, $kamp);
        ks_ok();

    case 'utvisning':
        if ($kamp['status'] === 'avsluttet') ks_feil('Kampen er avsluttet.');
        $utv_lag     = ($_POST['lag'] ?? '') === 'borte' ? 'borte' : 'hjemme';
        $utv_tid_sek = max(0, (int)($_POST['tid_sek'] ?? 0));
        $utv_spl_id  = (int)($_POST['spiller_id'] ?? 0) ?: null;
        $utv_type    = $_POST['varighet_type'] ?? '2';
        $utv_grunn   = trim(substr($_POST['grunn'] ?? '', 0, 100));
        $tillatt_typer = ['2','3','5','9','match','tilpasss','dobbel_3_9'];
        if (!in_array($utv_type, $tillatt_typer, true)) $utv_type = '2';
        $utv_min = match($utv_type) {
            '2'         => 2,
            '3'         => 3,
            '5'         => 5,
            '9'         => 9,
            'match'     => 999,
            'dobbel_3_9'=> 12,
            'tilpasss'  => max(1, (int)($_POST['varighet_min'] ?? 2)),
            default     => 2,
        };
        // Duplikatsjekk: avvis hvis samme lag+spiller ble utvist siste 4 sekunder
        try {
            $dup = $pdo->prepare(
                "SELECT COUNT(*) FROM kampsekretariat_utvisninger
                 WHERE kamp_id = ? AND lag = ? AND spiller_id IS ?
                 AND opprettet > datetime('now','localtime','-4 seconds')"
            );
            $dup->execute([$kamp_id, $utv_lag, $utv_spl_id]);
            if ((int)$dup->fetchColumn() > 0) ks_feil('duplikat');
        } catch (\Exception $e) {}
        $pdo->prepare(
            'INSERT INTO kampsekretariat_utvisninger (kamp_id, spiller_id, lag, periode, tid_sek, varighet_type, varighet_min, grunn)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$kamp_id, $utv_spl_id, $utv_lag, max(1, $periode_nr), $utv_tid_sek, $utv_type, $utv_min, $utv_grunn]);
        ks_ok(['utvisning_id' => (int)$pdo->lastInsertId()]);

    case 'utvisning_rediger':
        if ($kamp['status'] === 'avsluttet') ks_feil('Kampen er avsluttet.');
        $utv_id = (int)($_POST['utvisning_id'] ?? 0);
        if (!$utv_id) ks_feil('Ugyldig utvisnings-ID.');
        $u = $pdo->prepare('SELECT id FROM kampsekretariat_utvisninger WHERE id = ? AND kamp_id = ?');
        $u->execute([$utv_id, $kamp_id]);
        if (!$u->fetch()) ks_feil('Utvisning ikke funnet.');
        $utv_spl_id  = (int)($_POST['spiller_id'] ?? 0) ?: null;
        $utv_type    = $_POST['varighet_type'] ?? '2';
        $utv_grunn   = trim(substr($_POST['grunn'] ?? '', 0, 100));
        $tillatt_typer = ['2','3','5','9','match','tilpasss','dobbel_3_9'];
        if (!in_array($utv_type, $tillatt_typer, true)) $utv_type = '2';
        $utv_min = match($utv_type) {
            '2'         => 2,
            '3'         => 3,
            '5'         => 5,
            '9'         => 9,
            'match'     => 999,
            'dobbel_3_9'=> 12,
            'tilpasss'  => max(1, (int)($_POST['varighet_min'] ?? 2)),
            default     => 2,
        };
        $utv_tid_sek = max(0, (int)($_POST['tid_sek'] ?? 0));
        $pdo->prepare(
            'UPDATE kampsekretariat_utvisninger SET spiller_id = ?, varighet_type = ?, varighet_min = ?, tid_sek = ?, grunn = ? WHERE id = ?'
        )->execute([$utv_spl_id, $utv_type, $utv_min, $utv_tid_sek, $utv_grunn, $utv_id]);
        ks_ok();

    case 'utvisning_opphev':
        if ($kamp['status'] === 'avsluttet') ks_feil('Kampen er avsluttet.');
        $utv_id = (int)($_POST['utvisning_id'] ?? 0);
        if (!$utv_id) ks_feil('Ugyldig utvisnings-ID.');
        $u = $pdo->prepare('SELECT id FROM kampsekretariat_utvisninger WHERE id = ? AND kamp_id = ?');
        $u->execute([$utv_id, $kamp_id]);
        if (!$u->fetch()) ks_feil('Utvisning ikke funnet.');
        $pdo->prepare('UPDATE kampsekretariat_utvisninger SET opphevet = 1 WHERE id = ?')->execute([$utv_id]);
        ks_ok();

    case 'utvisning_slett':
        $utv_id = (int)($_POST['utvisning_id'] ?? 0);
        if (!$utv_id) ks_feil('Ugyldig utvisnings-ID.');
        $u = $pdo->prepare('SELECT id FROM kampsekretariat_utvisninger WHERE id = ? AND kamp_id = ?');
        $u->execute([$utv_id, $kamp_id]);
        if (!$u->fetch()) ks_feil('Utvisning ikke funnet.');
        $pdo->prepare('DELETE FROM kampsekretariat_utvisninger WHERE id = ?')->execute([$utv_id]);
        ks_ok();

    case 'sett_sluttresultat':
        // Rask registrering av sluttresultat uten løpende scoring (kun anonyme mål).
        // Brukes også for å korrigere resultat etter avslutning.
        $hjemme_maal_inp = max(0, (int)($_POST['hjemme_maal'] ?? 0));
        $borte_maal_inp  = max(0, (int)($_POST['borte_maal']  ?? 0));
        // Avvis hvis det allerede finnes navngitte mål
        $navngitt_stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM kampsekretariat_maal WHERE kamp_id = ? AND scorer_id IS NOT NULL'
        );
        $navngitt_stmt->execute([$kamp_id]);
        if ((int)$navngitt_stmt->fetchColumn() > 0) ks_feil('Kampen har allerede registrerte mål med navngitte scorere. Bruk ordinær målredigering.');
        // Slett alle eksisterende (anonyme) mål og sett inn nye
        $pdo->prepare('DELETE FROM kampsekretariat_maal WHERE kamp_id = ?')->execute([$kamp_id]);
        $ins = $pdo->prepare(
            "INSERT INTO kampsekretariat_maal (kamp_id, lag, periode, tid_sek, scorer_id, assist1_id, assist2_id)
             VALUES (?, ?, 1, 0, NULL, NULL, NULL)"
        );
        for ($i = 0; $i < $hjemme_maal_inp; $i++) $ins->execute([$kamp_id, 'hjemme']);
        for ($i = 0; $i < $borte_maal_inp;  $i++) $ins->execute([$kamp_id, 'borte']);
        // Sett kampen som avsluttet hvis den ikke allerede er det
        if ($kamp['status'] !== 'avsluttet') {
            if ($periode_aktiv) {
                $pdo->prepare(
                    "UPDATE kampsekretariat_perioder SET avsluttet = datetime('now', 'localtime')
                     WHERE kamp_id = ? AND periode = ?"
                )->execute([$kamp_id, $periode_nr]);
            }
            $pdo->prepare(
                "UPDATE kampsekretariat_kamper SET status = 'avsluttet' WHERE id = ?"
            )->execute([$kamp_id]);
            $kamp['status'] = 'avsluttet';
        }
        synk_treningsresultat($pdo, $kamp_id, $kamp);
        ks_ok();

    case 'ny_kampkode':
        $ny_token = generer_kamptoken();
        $pdo->prepare('UPDATE kampsekretariat_kamper SET deling_token = ? WHERE id = ? AND lag_id = ?')
            ->execute([$ny_token, $kamp_id, $lag_id]);
        ks_ok(['token' => $ny_token]);

    case 'keeper_sett':
        $sp_id = (int)($_POST['spiller_id'] ?? 0);
        if (!$sp_id) ks_feil('Ugyldig spiller-ID.');
        $lag = ($_POST['lag'] ?? '') === 'borte' ? 'borte' : 'hjemme';
        $sp_chk = $pdo->prepare('SELECT id FROM lag_spillere WHERE spiller_id = ? AND lag_id = ? AND aktiv = 1');
        $sp_chk->execute([$sp_id, $lag_id]);
        if (!$sp_chk->fetch()) ks_feil('Spilleren er ikke aktiv på dette laget.');
        try {
            $pdo->prepare(
                'INSERT OR REPLACE INTO ks_keeper_kamper (kamp_id, spiller_id, lag, tel_vinn_tap, tel_baklengsmaal) VALUES (?, ?, ?, 1, 1)'
            )->execute([$kamp_id, $sp_id, $lag]);
        } catch (\Exception $e) {
            ks_feil('Kunne ikke registrere keeper: ' . $e->getMessage());
        }
        ks_ok();

    case 'keeper_fjern':
        $lag = ($_POST['lag'] ?? '') === 'borte' ? 'borte' : 'hjemme';
        $pdo->prepare('DELETE FROM ks_keeper_kamper WHERE kamp_id = ? AND lag = ?')
            ->execute([$kamp_id, $lag]);
        ks_ok();

    case 'keeper_optout':
        $lag  = ($_POST['lag'] ?? '') === 'borte' ? 'borte' : 'hjemme';
        $type = $_POST['type'] ?? '';
        $verdi = (int)($_POST['verdi'] ?? 1) ? 1 : 0;
        if ($type === 'vinn_tap') {
            $pdo->prepare('UPDATE ks_keeper_kamper SET tel_vinn_tap = ? WHERE kamp_id = ? AND lag = ?')
                ->execute([$verdi, $kamp_id, $lag]);
        } elseif ($type === 'baklengsmaal') {
            $pdo->prepare('UPDATE ks_keeper_kamper SET tel_baklengsmaal = ? WHERE kamp_id = ? AND lag = ?')
                ->execute([$verdi, $kamp_id, $lag]);
        } else {
            ks_feil('Ukjent type.');
        }
        ks_ok();

    case 'kampstropp_legg_til':
        if (!$kamp['trening_id']) ks_feil('Kampen er ikke koblet til en treningsøkt.');
        $sp_id = (int)($_POST['spiller_id'] ?? 0);
        if (!$sp_id) ks_feil('Ugyldig spiller-ID.');
        // Verifiser at spilleren tilhører laget
        $sp_chk = $pdo->prepare('SELECT id FROM lag_spillere WHERE spiller_id = ? AND lag_id = ? AND aktiv = 1');
        $sp_chk->execute([$sp_id, $lag_id]);
        if (!$sp_chk->fetch()) ks_feil('Spilleren er ikke aktiv på dette laget.');
        try {
            $pdo->prepare('INSERT INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)')
                ->execute([$kamp['trening_id'], $sp_id]);
        } catch (\Exception $e) {
            ks_feil('Spilleren er allerede i kampstropp.');
        }
        ks_ok();

    case 'kampstropp_fjern':
        if (!$kamp['trening_id']) ks_feil('Kampen er ikke koblet til en treningsøkt.');
        $sp_id = (int)($_POST['spiller_id'] ?? 0);
        if (!$sp_id) ks_feil('Ugyldig spiller-ID.');
        $pdo->prepare('DELETE FROM deltakelse WHERE trening_id = ? AND spiller_id = ?')
            ->execute([$kamp['trening_id'], $sp_id]);
        ks_ok();

    default:
        ks_feil('Ukjent handling.');
}
