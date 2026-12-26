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
        ks_ok();

    case 'maal':
        if ($kamp['status'] === 'avsluttet') ks_feil('Kampen er avsluttet.');
        $lag = ($_POST['lag'] ?? '') === 'borte' ? 'borte' : 'hjemme';
        $tid_sek    = max(0, (int)($_POST['tid_sek'] ?? 0));
        $scorer_id  = (int)($_POST['scorer_id']  ?? 0) ?: null;
        $assist1_id = (int)($_POST['assist1_id'] ?? 0) ?: null;
        $assist2_id = (int)($_POST['assist2_id'] ?? 0) ?: null;
        $pdo->prepare(
            'INSERT INTO kampsekretariat_maal (kamp_id, lag, periode, tid_sek, scorer_id, assist1_id, assist2_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$kamp_id, $lag, max(1, $periode_nr), $tid_sek, $scorer_id, $assist1_id, $assist2_id]);
        ks_ok(['maal_id' => (int)$pdo->lastInsertId()]);

    case 'maal_rediger':
        if ($kamp['status'] === 'avsluttet') ks_feil('Kampen er avsluttet.');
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
        ks_ok();

    case 'maal_slett':
        if ($kamp['status'] === 'avsluttet') ks_feil('Kampen er avsluttet.');
        $maal_id = (int)($_POST['maal_id'] ?? 0);
        if (!$maal_id) ks_feil('Ugyldig mål-ID.');
        $m = $pdo->prepare('SELECT id FROM kampsekretariat_maal WHERE id = ? AND kamp_id = ?');
        $m->execute([$maal_id, $kamp_id]);
        if (!$m->fetch()) ks_feil('Mål ikke funnet.');
        $pdo->prepare('DELETE FROM kampsekretariat_maal WHERE id = ?')->execute([$maal_id]);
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

    case 'utvisning_slett':
        if ($kamp['status'] === 'avsluttet') ks_feil('Kampen er avsluttet.');
        $utv_id = (int)($_POST['utvisning_id'] ?? 0);
        if (!$utv_id) ks_feil('Ugyldig utvisnings-ID.');
        $u = $pdo->prepare('SELECT id FROM kampsekretariat_utvisninger WHERE id = ? AND kamp_id = ?');
        $u->execute([$utv_id, $kamp_id]);
        if (!$u->fetch()) ks_feil('Utvisning ikke funnet.');
        $pdo->prepare('DELETE FROM kampsekretariat_utvisninger WHERE id = ?')->execute([$utv_id]);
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
