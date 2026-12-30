<?php
declare(strict_types=1);
krev_rolle(1);

$pdo    = db();
$lag_id = aktiv_lag_id();
$kamp_id = (int)($_GET['kamp_id'] ?? 0);

$kamp = null;
if ($kamp_id) {
    $s = $pdo->prepare('SELECT * FROM kampsekretariat_kamper WHERE id = ? AND lag_id = ?');
    $s->execute([$kamp_id, $lag_id]);
    $kamp = $s->fetch();
}
if (!$kamp) {
    flash_sett('feil', 'Kamp ikke funnet.');
    redirect('kampsekretariat');
}

// Mål per periode
$maal_stmt = $pdo->prepare(
    "SELECT m.*, s.visningsnavn AS scorer_navn, a1.visningsnavn AS assist1_navn, a2.visningsnavn AS assist2_navn
     FROM kampsekretariat_maal m
     LEFT JOIN spillere s  ON s.id = m.scorer_id
     LEFT JOIN spillere a1 ON a1.id = m.assist1_id
     LEFT JOIN spillere a2 ON a2.id = m.assist2_id
     WHERE m.kamp_id = ?
     ORDER BY m.periode, m.tid_sek, m.id"
);
$maal_stmt->execute([$kamp_id]);
$alle_maal = $maal_stmt->fetchAll();

$maal_hjemme        = count(array_filter($alle_maal, fn($m) => $m['lag'] === 'hjemme'));
$maal_borte         = count(array_filter($alle_maal, fn($m) => $m['lag'] === 'borte'));
$har_navngitte_maal = !empty(array_filter($alle_maal, fn($m) => $m['scorer_id'] !== null));

// Utvisninger (try/catch i tilfelle tabellen ikke er migrert ennå)
$alle_utvisninger = [];
try {
    $utv_stmt = $pdo->prepare(
        "SELECT u.*, s.visningsnavn AS spiller_navn, s.fornavn AS spiller_fnavn, s.etternavn AS spiller_enavn, ls.draktnummer
         FROM kampsekretariat_utvisninger u
         LEFT JOIN spillere s ON s.id = u.spiller_id
         LEFT JOIN lag_spillere ls ON ls.spiller_id = u.spiller_id AND ls.lag_id = ?
         WHERE u.kamp_id = ?
         ORDER BY u.periode, u.tid_sek, u.id"
    );
    $utv_stmt->execute([$lag_id, $kamp_id]);
    $alle_utvisninger = $utv_stmt->fetchAll();
} catch (\Exception $e) {
    // Tabellen finnes ikke ennå – kjør migrering.php
}

// Aktiv periode
$per_stmt = $pdo->prepare(
    'SELECT * FROM kampsekretariat_perioder WHERE kamp_id = ? ORDER BY periode DESC LIMIT 1'
);
$per_stmt->execute([$kamp_id]);
$aktiv_periode = $per_stmt->fetch();

// Periode-info for JS-timer
$periode_nr      = (int)($aktiv_periode['periode'] ?? 0);
$periode_startet = $aktiv_periode['startet'] ?? null;
$periode_avsluttet = $aktiv_periode['avsluttet'] ?? null;
$periode_aktiv   = $periode_startet && !$periode_avsluttet;

// Server-tid for å kalibrere timer
$server_tid_ms = (int)(microtime(true) * 1000);
$start_tid_ms  = $periode_aktiv ? (int)(strtotime($periode_startet) * 1000) : 0;
$forloept_sek  = $periode_aktiv ? max(0, (int)(($server_tid_ms - $start_tid_ms) / 1000)) : 0;

// Spillerliste for scorervalg
$spillere_stmt = $pdo->prepare(
    "SELECT s.id, s.visningsnavn, s.fornavn, s.etternavn, ls.draktnummer
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     WHERE s.aktiv = 1
     ORDER BY ls.draktnummer IS NULL, ls.draktnummer, s.etternavn, s.fornavn"
);
$spillere_stmt->execute([$lag_id]);
$spillerliste = $spillere_stmt->fetchAll();

// Rekker-kobling for intern treningskamp
$er_intern        = empty($kamp['motstander']) || $kamp['motstander'] === 'Intern';
$spillere_hjemme  = $spillerliste;
$spillere_borte   = [];
$kampstropp_satt  = false; // Settes til true når en tilpasset tropp er bygget

$er_avsluttet = $kamp['status'] === 'avsluttet';
$lag_obj      = aktiv_lag();
if ($er_intern) {
    // Bruk innstilte lagnavn — overskrives av rekker-data hvis tilgjengelig
    $hjemme_navn = innstilling('lag_a_navn', 'Lag A');
    $borte_navn  = innstilling('lag_b_navn', 'Lag B');
} else {
    $lag_navn    = $lag_obj['navn'] ?? innstilling('sitenavn', 'Hjemmelaget');
    $motstander  = $kamp['motstander'];
    $hjemme_navn = $kamp['hjemme'] ? $lag_navn : $motstander;
    $borte_navn  = $kamp['hjemme'] ? $motstander : $lag_navn;
}

$alle_deltakere            = []; // Nåværende kampstropp fra deltakelse (admin-seksjon)
$spillerliste_ikke_i_tropp = []; // Spillere som kan legges til troppen

if ($kamp['trening_id']) {
    $rr = $pdo->prepare('SELECT * FROM rekker WHERE trening_id = ?');
    $rr->execute([$kamp['trening_id']]);
    $rekker_rader = $rr->fetchAll();

    if ($rekker_rader) {
        $lag_navn_map    = [];
        $lag_id_spillere = [1 => [], 2 => []];
        $posisjonskol    = ['keeper','venstre_back','hoeyre_back','venstre_wing','senter','hoeyre_wing'];

        foreach ($rekker_rader as $rekke) {
            $lid = (int)$rekke['lag_id'];
            if (!isset($lag_navn_map[$lid]) && $rekke['lag_navn']) {
                $lag_navn_map[$lid] = $rekke['lag_navn'];
            }
            foreach ($posisjonskol as $kol) {
                if ($rekke[$kol]) $lag_id_spillere[$lid][(int)$rekke[$kol]] = true;
            }
        }

        $hjemme_ids = array_keys($lag_id_spillere[1]);
        $borte_ids  = array_keys($lag_id_spillere[2]);

        if ($er_intern) {
            // Intern treningskamp: lag_id=1→hjemme, lag_id=2→borte
            $spillere_hjemme = array_values(array_filter($spillerliste, fn($s) => in_array((int)$s['id'], $hjemme_ids)));
            $spillere_borte  = array_values(array_filter($spillerliste, fn($s) => in_array((int)$s['id'], $borte_ids)));
            if (isset($lag_navn_map[1])) $hjemme_navn = $lag_navn_map[1];
            if (isset($lag_navn_map[2])) $borte_navn  = $lag_navn_map[2];
        } else {
            // Ekstern kamp med rekker: lag_id=1 = eget lag (hjemme eller borte)
            $eget_lag_spillere = array_values(array_filter($spillerliste, fn($s) => in_array((int)$s['id'], $hjemme_ids)));
            if ($kamp['hjemme']) {
                $spillere_hjemme = $eget_lag_spillere;
                $spillere_borte  = [];
            } else {
                $spillere_hjemme = [];
                $spillere_borte  = $eget_lag_spillere;
            }
        }
        $kampstropp_satt = true;
    } elseif (!$er_intern) {
        // Ekstern kamp uten rekker: bruk deltakelse som kampstropp
        $d_stmt = $pdo->prepare('SELECT spiller_id FROM deltakelse WHERE trening_id = ?');
        $d_stmt->execute([$kamp['trening_id']]);
        $deltaker_ids = array_map('intval', array_column($d_stmt->fetchAll(), 'spiller_id'));
        if ($deltaker_ids) {
            $kampstropp = array_values(array_filter(
                $spillerliste,
                fn($s) => in_array((int)$s['id'], $deltaker_ids)
            ));
            if ($kamp['hjemme']) {
                $spillere_hjemme = $kampstropp;
                $spillere_borte  = [];
            } else {
                $spillere_hjemme = [];
                $spillere_borte  = $kampstropp;
            }
            $kampstropp_satt = true;
        }
    }

    // Bygg lister for kampstropp-administrasjon (ekstern kamp, admin-seksjon)
    if (!$er_intern) {
        $ad_stmt = $pdo->prepare(
            'SELECT s.id, s.visningsnavn, s.fornavn, s.etternavn, ls.draktnummer
             FROM deltakelse d
             JOIN spillere s  ON s.id = d.spiller_id
             JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
             WHERE d.trening_id = ? AND s.aktiv = 1
             ORDER BY ls.draktnummer IS NULL, ls.draktnummer, s.etternavn'
        );
        $ad_stmt->execute([$lag_id, $kamp['trening_id']]);
        $alle_deltakere = $ad_stmt->fetchAll();

        $deltaker_sp_ids = array_map('intval', array_column($alle_deltakere, 'id'));
        $spillerliste_ikke_i_tropp = array_values(array_filter(
            $spillerliste,
            fn($s) => !in_array((int)$s['id'], $deltaker_sp_ids)
        ));
    }
}

// Bortekamp uten egendefinert kampstropp: spillerlisten tilhører borte-laget
if (!$er_intern && !(bool)$kamp['hjemme'] && !$kampstropp_satt) {
    $spillere_borte  = $spillerliste;
    $spillere_hjemme = [];
}

// Keepere registrert for kampen (try/catch i tilfelle tabellen ikke er migrert)
$keeper_liste = [];
try {
    $kk_stmt = $pdo->prepare(
        'SELECT kk.lag, kk.tel_vinn_tap, kk.tel_baklengsmaal,
                s.id, s.visningsnavn, s.fornavn, s.etternavn, ls.draktnummer
         FROM ks_keeper_kamper kk
         JOIN spillere s ON s.id = kk.spiller_id
         LEFT JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
         WHERE kk.kamp_id = ?'
    );
    $kk_stmt->execute([$lag_id, $kamp_id]);
    foreach ($kk_stmt->fetchAll() as $k) {
        $keeper_liste[$k['lag']] = $k;
    }
} catch (\Exception $e) {}

// Kamptoken — 6 tegn fra et lesbart alfabet; generer også ved gamle lange tokens
if (!($kamp['deling_token'] ?? '') || strlen($kamp['deling_token']) > 7) {
    $deling_token = generer_kamptoken();
    $pdo->prepare('UPDATE kampsekretariat_kamper SET deling_token = ? WHERE id = ?')
        ->execute([$deling_token, $kamp_id]);
    $kamp['deling_token'] = $deling_token;
}
$pub_url = rtrim(APP_URL, '/') . '/live?t='  . urlencode($kamp['deling_token']);
$sb_url  = rtrim(APP_URL, '/') . '/tavle?t=' . urlencode($kamp['deling_token']);

// Utvisningslogg-hjelpefunksjoner
function utv_etikett(string $type, int $min): string {
    return match($type) {
        'match'      => 'Matchstraff',
        'dobbel_3_9' => 'Dobbeltstraff 3+9',
        'tilpasss'   => $min . ' min',
        default      => $type . ' min',
    };
}

// Bygg sortert hendelsesliste for Kamphendelser-seksjonen
$kamphendelser = [];
foreach ($alle_maal as $m) {
    $kamphendelser[] = ['type' => 'maal', 'periode' => (int)$m['periode'], 'tid_sek' => (int)$m['tid_sek'], 'd' => $m];
}
foreach ($alle_utvisninger as $u) {
    $kamphendelser[] = ['type' => 'utv', 'periode' => (int)$u['periode'], 'tid_sek' => (int)$u['tid_sek'], 'd' => $u];
}
usort($kamphendelser, fn($a, $b) => $a['periode'] <=> $b['periode'] ?: $a['tid_sek'] <=> $b['tid_sek'] ?: ($a['type'] === 'maal' ? -1 : 1));

// Beregn initial tilstandsstreng for synkroniseringspolling
$_poll_max_m = 0; $_poll_max_u = 0;
try {
    $s = $pdo->prepare('SELECT COALESCE(MAX(id),0) FROM kampsekretariat_maal WHERE kamp_id = ?');
    $s->execute([$kamp_id]); $_poll_max_m = (int)$s->fetchColumn();
    $s = $pdo->prepare('SELECT COALESCE(MAX(id),0) FROM kampsekretariat_utvisninger WHERE kamp_id = ?');
    $s->execute([$kamp_id]); $_poll_max_u = (int)$s->fetchColumn();
} catch (\Exception $e) {}
$_siste_id_str = "{$_poll_max_m},{$_poll_max_u},{$periode_nr}," . ($er_avsluttet ? '1' : '0');

$sidetittel = t('ks_tittel') . ' — ' . ($er_intern ? "$hjemme_navn vs $borte_navn" : $kamp['motstander']);
require __DIR__ . '/../../../includes/header.php';
?>
<style>
/* Kampledelse live-visning */
.ks-live {
    max-width: 540px;
    margin: 0 auto;
    padding: var(--gap-m);
    display: flex;
    flex-direction: column;
    gap: var(--gap-m);
}
.ks-scoreboard {
    background: var(--farge-primaer, #1a5276);
    color: #fff;
    border-radius: var(--radius-m, 8px);
    padding: 1.25rem 1rem 1rem;
    text-align: center;
    position: relative;
}
.ks-scoreboard__lag {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 1rem;
    margin-bottom: 0.4rem;
}
.ks-scoreboard__navn {
    font-size: 0.9rem;
    opacity: 0.85;
    flex: 1;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.ks-scoreboard__navn--borte { text-align: right; }
.ks-score {
    font-size: 3.5rem;
    font-weight: 700;
    letter-spacing: 0.05em;
    line-height: 1;
}
.ks-scoreboard__meta {
    font-size: 0.8rem;
    opacity: 0.7;
    margin-top: 0.5rem;
}
.ks-timer {
    font-size: 2rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    margin-top: 0.25rem;
    letter-spacing: 0.04em;
}
/* Utvisningsklokker i scoreboard */
.ks-utv-rad {
    display: flex;
    justify-content: space-between;
    gap: 0.4rem;
    margin: 0.4rem 0 0;
    min-height: 1.2rem;
}
.ks-utv-kolonne {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    align-items: flex-start;
}
.ks-utv-kolonne--borte { align-items: flex-end; }
.ks-utv-klokke {
    background: rgba(231,76,60,0.3);
    border: 1px solid rgba(231,76,60,0.5);
    border-radius: 4px;
    padding: 0.15rem 0.4rem;
    font-size: 0.75rem;
    color: #fff;
    display: flex;
    align-items: center;
    gap: 0.35rem;
    max-width: 100%;
}
.ks-utv-klokke.utv-ferdig {
    background: rgba(46,204,113,0.35);
    border-color: rgba(46,204,113,0.6);
}
.utv-tid {
    font-variant-numeric: tabular-nums;
    font-weight: 700;
    font-size: 0.85rem;
    min-width: 32px;
}
.utv-spiller { opacity: 0.9; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 80px; }
.utv-slett-sb {
    background: none;
    border: none;
    color: rgba(255,255,255,0.6);
    cursor: pointer;
    font-size: 0.7rem;
    padding: 0;
    line-height: 1;
    touch-action: manipulation;
}
.utv-slett-sb:hover { color: #fff; }
/* Fullskjerm-knapp */
.ks-fs-knapp {
    position: absolute;
    top: 0.5rem;
    right: 0.5rem;
    background: rgba(255,255,255,0.15);
    border: 1px solid rgba(255,255,255,0.3);
    color: rgba(255,255,255,0.7);
    border-radius: 4px;
    padding: 0.2rem 0.5rem;
    font-size: 0.72rem;
    cursor: pointer;
    touch-action: manipulation;
}
.ks-fs-knapp:hover { background: rgba(255,255,255,0.25); color: #fff; }
.ks-maal-knapper {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: var(--gap-s);
}
.ks-maal-knapp {
    padding: 1.2rem 0.5rem;
    font-size: 1.1rem;
    font-weight: 600;
    border: none;
    border-radius: var(--radius-m, 8px);
    cursor: pointer;
    touch-action: manipulation;
    transition: opacity 0.1s;
}
.ks-maal-knapp:active { opacity: 0.75; }
.ks-maal-knapp--hjemme { background: var(--farge-primaer, #1a5276); color: #fff; }
.ks-maal-knapp--borte  { background: var(--farge-primaer, #1a5276); color: #fff; }
.ks-utv-knapper {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: var(--gap-s);
}
.ks-utv-knapp {
    padding: 0.75rem 0.5rem;
    font-size: 0.95rem;
    font-weight: 600;
    border: 2px solid #c0392b;
    border-radius: var(--radius-m, 8px);
    cursor: pointer;
    touch-action: manipulation;
    background: none;
    color: #c0392b;
    transition: background 0.1s, color 0.1s;
}
.ks-utv-knapp:hover, .ks-utv-knapp:active { background: #c0392b; color: #fff; }
.ks-kontroller {
    display: flex;
    gap: var(--gap-s);
    flex-wrap: wrap;
}
.ks-kontroller .knapp { flex: 1; min-width: 120px; justify-content: center; }
.ks-maal-liste { list-style: none; margin: 0; padding: 0; }
.ks-maal-liste li {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.4rem 0;
    border-bottom: 1px solid var(--gra-100);
    font-size: 0.95rem;
}
.ks-maal-liste li:last-child { border-bottom: none; }
.ks-maal-tid {
    font-variant-numeric: tabular-nums;
    color: var(--gra-500);
    min-width: 48px;
    font-size: 0.8rem;
}
.ks-maal-lag {
    font-weight: 600;
    min-width: 60px;
}
.ks-maal-lag--hjemme { color: var(--farge-primaer, #1a5276); }
.ks-maal-lag--borte  { color: var(--gra-700, #333); }
/* Utvisningslogg */
.ks-utv-liste { list-style: none; margin: 0; padding: 0; }
.ks-utv-liste li {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.35rem 0;
    border-bottom: 1px solid var(--gra-100);
    font-size: 0.88rem;
}
.ks-utv-liste li:last-child { border-bottom: none; }
.ks-utv-liste .ks-maal-tid { color: var(--gra-500); }
.ks-utv-merke {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 0.1rem 0.4rem;
    border-radius: 3px;
    background: #fdecea;
    color: #c0392b;
    white-space: nowrap;
}

/* Wake Lock toggle */
.ks-wakelock-rad { display: flex; align-items: center; gap: 0.6rem; padding-top: 0.5rem; border-top: 1px solid var(--gra-100); margin-top: 0.25rem; font-size: 0.82rem; color: var(--gra-500); }
.ks-wakelock-toggle { position: relative; width: 40px; height: 22px; flex-shrink: 0; }
.ks-wakelock-toggle input { opacity: 0; width: 0; height: 0; position: absolute; }
.ks-wakelock-spor { position: absolute; cursor: pointer; inset: 0; background: #ccc; border-radius: 22px; transition: background 0.2s; }
.ks-wakelock-spor:before { content: ''; position: absolute; width: 16px; height: 16px; left: 3px; bottom: 3px; background: #fff; border-radius: 50%; transition: transform 0.2s; }
.ks-wakelock-toggle input:checked + .ks-wakelock-spor { background: #2ecc71; }
.ks-wakelock-toggle input:checked + .ks-wakelock-spor:before { transform: translateX(18px); }

/* Mål-modal og utvisning-modal */
dialog.ks-modal {
    border: none;
    border-radius: var(--radius-m, 8px);
    padding: 1.5rem;
    max-width: 420px;
    width: 90vw;
    box-shadow: 0 8px 32px rgba(0,0,0,0.25);
    margin: auto;
}
dialog.ks-modal::backdrop { background: rgba(0,0,0,0.5); }
dialog.ks-modal h2 { margin: 0 0 1rem; font-size: 1.1rem; }
.ks-spiller-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
    gap: 0.5rem;
    max-height: 50vh;
    overflow-y: auto;
    margin-bottom: 1rem;
}
.ks-spiller-btn {
    padding: 0.6rem 0.4rem;
    text-align: center;
    border: 2px solid var(--gra-200);
    border-radius: var(--radius-s, 4px);
    cursor: pointer;
    background: none;
    font-size: 0.85rem;
    touch-action: manipulation;
    transition: border-color 0.1s, background 0.1s;
}
.ks-spiller-btn:hover, .ks-spiller-btn.valgt {
    border-color: var(--farge-primaer, #1a5276);
    background: var(--farge-primaer, #1a5276);
    color: #fff;
}
.ks-spiller-btn .ks-nr {
    display: block;
    font-size: 1.1rem;
    font-weight: 700;
    line-height: 1.2;
}
/* Varighets-grid for utvisning */
.ks-varighet-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 0.4rem;
    margin-bottom: 1rem;
}
.ks-varighet-btn {
    padding: 0.75rem 0.3rem;
    text-align: center;
    border: 2px solid var(--gra-200);
    border-radius: var(--radius-s, 4px);
    cursor: pointer;
    background: none;
    font-size: 0.95rem;
    font-weight: 600;
    touch-action: manipulation;
    transition: border-color 0.1s, background 0.1s, color 0.1s;
}
.ks-varighet-btn:hover, .ks-varighet-btn.valgt {
    border-color: #c0392b;
    background: #c0392b;
    color: #fff;
}
.ks-varighet-btn--dobbel {
    grid-column: 1 / -1;
    font-size: 0.85rem;
    padding: 0.65rem;
    border-color: #8e44ad;
    color: #8e44ad;
}
.ks-varighet-btn--dobbel:hover, .ks-varighet-btn--dobbel.valgt {
    background: #8e44ad;
    border-color: #8e44ad;
    color: #fff;
}
.ks-tilpasss-rad { display: flex; align-items: center; gap: 0.5rem; margin-bottom: 1rem; }
.ks-tilpasss-rad input { width: 70px; font-size: 1rem; padding: 0.3rem 0.5rem; border: 1px solid var(--gra-300); border-radius: 4px; }

@media (orientation: landscape) and (max-width: 900px) {
    .ks-live { padding: 0.5rem; gap: 0.5rem; }
    .ks-score { font-size: 2.5rem; }
    .ks-timer { font-size: 1.5rem; }
    .ks-maal-knapp { padding: 0.9rem 0.5rem; font-size: 1rem; }
}
</style>

<div id="ks-sync-banner" role="status" aria-live="polite"
     style="display:none;position:fixed;top:0;left:0;right:0;z-index:999;color:#fff;text-align:center;padding:0.45rem 1rem;font-size:0.85rem;font-weight:600;box-shadow:0 2px 8px rgba(0,0,0,0.2)"></div>

<div class="side-innhold">
    <div class="ks-live">

        <!-- Scoretavle -->
        <div class="ks-scoreboard">
            <button class="ks-fs-knapp" onclick="toggleFs()">⛶</button>
            <div class="ks-scoreboard__lag">
                <span class="ks-scoreboard__navn"><?= h($hjemme_navn) ?></span>
                <span></span>
                <span class="ks-scoreboard__navn ks-scoreboard__navn--borte"><?= h($borte_navn) ?></span>
            </div>
            <div style="text-align:center;margin-bottom:0.1rem">
                <span class="ks-score" id="ks-score"><?= $maal_hjemme ?> – <?= $maal_borte ?></span>
            </div>
            <!-- Utvisningsklokker -->
            <div class="ks-utv-rad" id="ks-utv-rad">
                <div class="ks-utv-kolonne" id="ks-utv-hjemme">
                    <?php foreach ($alle_utvisninger as $u):
                        if ($u['lag'] !== 'hjemme' || (int)$u['periode'] !== $periode_nr || !empty($u['opphevet'])) continue;
                        $nr   = $u['draktnummer'] ? '#'.$u['draktnummer'] : '';
                        $navn = $u['spiller_navn'] ?: trim(($u['spiller_fnavn'] ?? '') . ' ' . ($u['spiller_enavn'] ?? ''));
                        $visn = trim("$nr $navn") ?: 'Ukjent';
                    ?>
                    <div class="ks-utv-klokke" id="utv-klokke-<?= $u['id'] ?>">
                        <span class="utv-spiller" title="<?= h($visn) ?>"><?= h($visn) ?></span>
                        <span class="utv-tid" id="utv-tid-<?= $u['id'] ?>">--:--</span>
                        <?php if (!$er_avsluttet && har_rolle(2)): ?>
                        <button class="utv-slett-sb" onclick="opphevUtvisning(<?= $u['id'] ?>)" title="Opphev utvisning">✕</button>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="ks-utv-kolonne ks-utv-kolonne--borte" id="ks-utv-borte">
                    <?php foreach ($alle_utvisninger as $u):
                        if ($u['lag'] !== 'borte' || (int)$u['periode'] !== $periode_nr || !empty($u['opphevet'])) continue;
                        $nr   = $u['draktnummer'] ? '#'.$u['draktnummer'] : '';
                        $navn = $u['spiller_navn'] ?: trim(($u['spiller_fnavn'] ?? '') . ' ' . ($u['spiller_enavn'] ?? ''));
                        $visn = trim("$nr $navn") ?: 'Ukjent';
                    ?>
                    <div class="ks-utv-klokke" id="utv-klokke-<?= $u['id'] ?>">
                        <?php if (!$er_avsluttet && har_rolle(2)): ?>
                        <button class="utv-slett-sb" onclick="opphevUtvisning(<?= $u['id'] ?>)" title="Opphev utvisning">✕</button>
                        <?php endif; ?>
                        <span class="utv-tid" id="utv-tid-<?= $u['id'] ?>">--:--</span>
                        <span class="utv-spiller" title="<?= h($visn) ?>"><?= h($visn) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div style="display:flex;flex-direction:column;align-items:center;gap:0.4rem;margin-top:0.5rem">
                <div class="ks-timer" id="ks-timer">00:00</div>
                <?php if (!$er_avsluttet && $periode_nr === 0): ?>
                <button id="klokke-toggle" onclick="toggleNedtelling()"
                        style="font-size:0.85rem;background:rgba(255,255,255,0.2);border:1px solid rgba(255,255,255,0.4);color:#fff;border-radius:5px;padding:0.35rem 1.2rem;cursor:pointer;touch-action:manipulation">
                    Tell opp
                </button>
                <?php endif; ?>
            </div>
            <?php if (!$er_avsluttet && har_rolle(2)): ?>
            <div style="margin-top:0.2rem;text-align:center">
                <span id="ks-sync-ind" title="Live-synkronisering aktiv"
                      style="display:inline-block;width:7px;height:7px;border-radius:50%;background:#2ecc71;vertical-align:middle;margin-right:4px;transition:opacity 0.4s"></span>
                <span style="font-size:0.65rem;opacity:0.55;color:#fff">synk</span>
            </div>
            <?php endif; ?>
            <div class="ks-scoreboard__meta" id="ks-meta">
                <?php if ($periode_nr > 0): ?>
                    <?= t('ks_periode') ?> <?= $periode_nr ?> / <?= (int)$kamp['periode_ant'] ?>
                    <?php if ($er_avsluttet): ?> — <?= h(t('ks_avsluttet')) ?><?php endif; ?>
                <?php else: ?>
                    <?= h(t('ks_klar_til_start')) ?>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!$er_avsluttet && har_rolle(2)): ?>
        <!-- Mål-knapper -->
        <div class="ks-maal-knapper">
            <button class="ks-maal-knapp ks-maal-knapp--hjemme"
                    onclick="aapneMaalModal('hjemme')" id="knapp-maal-hjemme">
                <?= h(t('ks_maal_hjemme')) ?>
            </button>
            <button class="ks-maal-knapp ks-maal-knapp--borte"
                    onclick="<?= $er_intern ? "aapneMaalModal('borte')" : 'registrerMaalBorte()' ?>"
                    id="knapp-maal-borte">
                <?= h(t('ks_maal_borte')) ?>
            </button>
        </div>

        <!-- Utvisning-knapper -->
        <div class="ks-utv-knapper">
            <button class="ks-utv-knapp" onclick="aapneUtvModal('hjemme')">
                ⬛ Utvisning <?= h($hjemme_navn) ?>
            </button>
            <button class="ks-utv-knapp" onclick="aapneUtvModal('borte')">
                ⬛ Utvisning <?= h($borte_navn) ?>
            </button>
        </div>

        <!-- Periode-/kampkontroller -->
        <div class="ks-kontroller">
            <?php if (!$periode_aktiv && $periode_nr < (int)$kamp['periode_ant'] && $kamp['status'] !== 'avsluttet'): ?>
                <button class="knapp knapp--primaer" onclick="startPeriode()">
                    <?= h(t('ks_start_periode')) ?> <?= $periode_nr + 1 ?>
                </button>
            <?php elseif ($periode_aktiv): ?>
                <button class="knapp knapp--sekunder" id="knapp-avslutt-periode"
                        onclick="avsluttPeriode()">
                    <?= h(t('ks_avslutt_periode')) ?> <?= $periode_nr ?>
                </button>
            <?php endif; ?>

            <?php if ($periode_nr >= (int)$kamp['periode_ant'] && !$periode_aktiv && $kamp['status'] !== 'avsluttet'): ?>
                <button class="knapp knapp--fare" onclick="avsluttKamp()">
                    <?= h(t('ks_avslutt_kamp')) ?>
                </button>
            <?php endif; ?>

            <a href="<?= url('kampsekretariat') ?>" class="knapp knapp--sekunder">← Liste</a>
            <?php if ($alle_maal): ?>
            <?php $siste_maal = end($alle_maal); ?>
            <button class="knapp knapp--sekunder" onclick="slettMaal(<?= $siste_maal['id'] ?>, true)" title="Fjern siste mål">↩ Angre mål</button>
            <?php endif; ?>
        </div>
        <!-- Rask resultatregistrering: vises når ingen perioder er startet og ingen navngitte mål -->
        <?php if (!$er_avsluttet && $periode_nr === 0 && !$har_navngitte_maal): ?>
        <div class="kort kort--kompakt">
            <div class="kort__tittel">Registrer sluttresultat</div>
            <p style="font-size:0.9rem;color:var(--gra-500);margin-bottom:1rem">Fyll inn sluttresultat direkte uten å føre perioder og mål løpende.</p>
            <div style="display:flex;align-items:center;gap:1rem;justify-content:center;margin-bottom:1rem">
                <div style="text-align:center">
                    <div style="font-size:0.8rem;color:var(--gra-500);margin-bottom:0.3rem"><?= h($hjemme_navn) ?></div>
                    <input type="number" id="sr-hjemme" min="0" max="99" value="0"
                           style="width:4.5rem;text-align:center;font-size:1.5rem;padding:0.3rem;border:1px solid var(--gra-300);border-radius:4px">
                </div>
                <span style="font-size:1.5rem;color:var(--gra-400)">–</span>
                <div style="text-align:center">
                    <div style="font-size:0.8rem;color:var(--gra-500);margin-bottom:0.3rem"><?= h($borte_navn) ?></div>
                    <input type="number" id="sr-borte" min="0" max="99" value="0"
                           style="width:4.5rem;text-align:center;font-size:1.5rem;padding:0.3rem;border:1px solid var(--gra-300);border-radius:4px">
                </div>
            </div>
            <div style="text-align:center">
                <button class="knapp knapp--primaer" onclick="settSluttresultat()">Lagre og avslutt kamp</button>
            </div>
        </div>
        <?php endif; ?>

        <?php else: ?>
        <div class="ks-kontroller">
            <a href="<?= url('kampsekretariat') ?>" class="knapp knapp--sekunder">← Liste</a>
        </div>
        <?php endif; ?>

        <!-- Kamphendelser (mål + utvisninger, sortert) -->
        <?php if ($kamphendelser): ?>
        <div class="kort">
            <div class="kort__tittel">Kamphendelser</div>
            <ul class="ks-maal-liste">
                <?php foreach ($kamphendelser as $hend):
                    $h_min = intdiv($hend['tid_sek'], 60);
                    $h_sek = $hend['tid_sek'] % 60;
                    $h_tid = str_pad((string)$h_min, 2, '0', STR_PAD_LEFT) . ':' . str_pad((string)$h_sek, 2, '0', STR_PAD_LEFT);
                ?>
                <?php if ($hend['type'] === 'maal'): $m = $hend['d']; ?>
                <li id="maal-<?= $m['id'] ?>">
                    <span class="ks-maal-tid">P<?= (int)$m['periode'] ?> <?= h($h_tid) ?></span>
                    <span class="ks-maal-lag ks-maal-lag--<?= h($m['lag']) ?>">
                        <?= $m['lag'] === 'hjemme' ? h($hjemme_navn) : h($borte_navn) ?>
                    </span>
                    <span style="flex:1;font-size:1rem">
                        <?php if ($m['scorer_id']): ?>
                            <strong><?= h($m['scorer_navn'] ?? 'Ukjent') ?></strong>
                            <?php if ($m['assist1_id']): ?>
                                <span style="color:var(--gra-500);font-size:0.85rem">
                                    (<?= h($m['assist1_navn'] ?? '') ?><?= $m['assist2_id'] ? ', ' . h($m['assist2_navn'] ?? '') : '' ?>)
                                </span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </span>
                    <?php if (har_rolle(2)): ?>
                    <div style="display:flex;gap:0.2rem">
                    <button onclick="redigerMaal(<?= $m['id'] ?>, <?= (int)($m['scorer_id'] ?? 0) ?>, <?= (int)($m['assist1_id'] ?? 0) ?>, <?= (int)($m['assist2_id'] ?? 0) ?>, '<?= h($m['lag']) ?>', <?= (int)$m['tid_sek'] ?>)"
                            class="knapp knapp--sekunder knapp--liten" title="Rediger mål">✎</button>
                    <button onclick="slettMaal(<?= $m['id'] ?>)" class="knapp knapp--fare knapp--liten"
                            title="<?= h(t('ks_slett_maal')) ?>">✕</button>
                    </div>
                    <?php endif; ?>
                </li>
                <?php else: $u = $hend['d'];
                    $unr   = $u['draktnummer'] ? '#'.$u['draktnummer'] : '';
                    $unavn = $u['spiller_navn'] ?: trim(($u['spiller_fnavn'] ?? '') . ' ' . ($u['spiller_enavn'] ?? ''));
                    $uvisn = trim("$unr $unavn") ?: 'Ukjent';
                    $er_opphevet = !empty($u['opphevet']);
                ?>
                <li<?= $er_opphevet ? ' style="opacity:0.45"' : '' ?>>
                    <span class="ks-maal-tid">P<?= (int)$u['periode'] ?> <?= h($h_tid) ?></span>
                    <span class="ks-maal-lag ks-maal-lag--<?= h($u['lag']) ?>">
                        <?= $u['lag'] === 'hjemme' ? h($hjemme_navn) : h($borte_navn) ?>
                    </span>
                    <span style="flex:1">
                        <?= h($uvisn) ?>
                        <span class="ks-utv-merke"><?= h(utv_etikett($u['varighet_type'], (int)$u['varighet_min'])) ?></span>
                        <?php if (!empty($u['grunn'])): ?> <span style="color:var(--gra-400);font-size:0.8em"><?= h($u['grunn']) ?></span><?php endif; ?>
                        <?php if ($er_opphevet): ?> <span style="color:var(--gra-500);font-size:0.8em;font-style:italic">Opphevet</span><?php endif; ?>
                    </span>
                    <?php if (har_rolle(2)): ?>
                    <div style="display:flex;gap:0.2rem">
                    <?php if (!$er_opphevet): ?>
                    <button onclick="redigerUtvisning(<?= $u['id'] ?>, '<?= h($u['lag']) ?>', <?= (int)($u['spiller_id'] ?? 0) ?>, '<?= h($u['varighet_type']) ?>', <?= (int)$u['varighet_min'] ?>, <?= (int)$u['tid_sek'] ?>)"
                            class="knapp knapp--sekunder knapp--liten" title="<?= h(t('ks_rediger_utvisning')) ?>">✎</button>
                    <button onclick="opphevUtvisning(<?= $u['id'] ?>)" class="knapp knapp--fare knapp--liten" title="Opphev utvisning">✕</button>
                    <?php else: ?>
                    <button onclick="slettUtvisningHard(<?= $u['id'] ?>)" class="knapp knapp--fare knapp--liten" title="Slett (datafeil)">✕</button>
                    <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </li>
                <?php endif; ?>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <!-- Korriger sluttresultat: vises etter avsluttet kamp uten navngitte scorere -->
        <?php if ($er_avsluttet && !$har_navngitte_maal && har_rolle(2)): ?>
        <div class="kort kort--kompakt">
            <div class="kort__tittel">Korriger sluttresultat</div>
            <p style="font-size:0.9rem;color:var(--gra-500);margin-bottom:1rem">Kampen har ingen navngitte scorere. Juster stilling om det er feil.</p>
            <div style="display:flex;align-items:center;gap:1rem;justify-content:center;margin-bottom:1rem">
                <div style="text-align:center">
                    <div style="font-size:0.8rem;color:var(--gra-500);margin-bottom:0.3rem"><?= h($hjemme_navn) ?></div>
                    <input type="number" id="sr-hjemme" min="0" max="99" value="<?= $maal_hjemme ?>"
                           style="width:4.5rem;text-align:center;font-size:1.5rem;padding:0.3rem;border:1px solid var(--gra-300);border-radius:4px">
                </div>
                <span style="font-size:1.5rem;color:var(--gra-400)">–</span>
                <div style="text-align:center">
                    <div style="font-size:0.8rem;color:var(--gra-500);margin-bottom:0.3rem"><?= h($borte_navn) ?></div>
                    <input type="number" id="sr-borte" min="0" max="99" value="<?= $maal_borte ?>"
                           style="width:4.5rem;text-align:center;font-size:1.5rem;padding:0.3rem;border:1px solid var(--gra-300);border-radius:4px">
                </div>
            </div>
            <div style="text-align:center">
                <button class="knapp knapp--primaer" onclick="settSluttresultat()">Lagre korrigering</button>
            </div>
        </div>
        <?php endif; ?>

        <!-- Delingslenker (under mållogg) -->
        <?php if (har_rolle(2)): ?>
        <div class="kort kort--kompakt" style="font-size:0.85rem">
            <div class="kort__tittel" style="margin-bottom:0.75rem">Del kamp</div>
            <div style="text-align:center;background:var(--gra-50);border-radius:8px;padding:0.75rem 1rem;margin-bottom:1rem">
                <div style="font-size:0.72rem;color:var(--gra-500);margin-bottom:0.25rem;letter-spacing:0.04em">KAMPKODE</div>
                <div id="kamp-kode-vis" style="font-size:2rem;font-weight:800;letter-spacing:0.25em;font-family:var(--font-mono,monospace)"><?= h($kamp['deling_token']) ?></div>
                <button class="knapp knapp--sekunder knapp--liten" onclick="nyKampkode()" style="margin-top:0.4rem;font-size:0.7rem">Ny kode</button>
            </div>
            <div style="display:flex;flex-direction:column;gap:0.75rem">
                <div>
                    <div style="color:var(--gra-500);font-size:0.8rem;margin-bottom:0.1rem">Live-oppdatering</div>
                    <div style="color:var(--gra-400);font-size:0.72rem;margin-bottom:0.25rem">Enkel mobilvisning — deles med tilskuere</div>
                    <code data-url-pub style="display:block;background:var(--gra-50);padding:0.3rem 0.5rem;border-radius:4px;font-size:0.78rem;word-break:break-all;line-height:1.4"><?= h($pub_url) ?></code>
                    <div style="display:flex;gap:0.4rem;margin-top:0.35rem">
                        <button class="knapp knapp--sekunder knapp--liten" onclick="kopier(document.querySelector('[data-url-pub]').textContent, this)">Kopier</button>
                        <a href="<?= h($pub_url) ?>" target="_blank" class="knapp knapp--sekunder knapp--liten">↗</a>
                        <button class="knapp knapp--sekunder knapp--liten" onclick="visQr('qr-pub', this)">QR</button>
                    </div>
                    <div id="qr-pub" style="display:none;text-align:center;padding:0.75rem 0">
                        <img data-qr-pub src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=<?= urlencode($pub_url) ?>" width="200" height="200" style="border-radius:6px" alt="QR-kode live-visning">
                    </div>
                </div>
                <div>
                    <div style="color:var(--gra-500);font-size:0.8rem;margin-bottom:0.1rem">Resultavtavle</div>
                    <div style="color:var(--gra-400);font-size:0.72rem;margin-bottom:0.25rem">Stor skjerm til rink eller vegg</div>
                    <code data-url-sb style="display:block;background:var(--gra-50);padding:0.3rem 0.5rem;border-radius:4px;font-size:0.78rem;word-break:break-all;line-height:1.4"><?= h($sb_url) ?></code>
                    <div style="display:flex;gap:0.4rem;margin-top:0.35rem">
                        <button class="knapp knapp--sekunder knapp--liten" onclick="kopier(document.querySelector('[data-url-sb]').textContent, this)">Kopier</button>
                        <a href="<?= h($sb_url) ?>" target="_blank" class="knapp knapp--sekunder knapp--liten">↗</a>
                        <button class="knapp knapp--sekunder knapp--liten" onclick="visQr('qr-sb', this)">QR</button>
                    </div>
                    <div id="qr-sb" style="display:none;text-align:center;padding:0.75rem 0">
                        <img data-qr-sb src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=<?= urlencode($sb_url) ?>" width="200" height="200" style="border-radius:6px" alt="QR-kode resultavtavle">
                    </div>
                </div>
            </div>
            <div class="ks-wakelock-rad" id="ks-wakelock-rad" style="margin-top:0.75rem">
                <label class="ks-wakelock-toggle">
                    <input type="checkbox" id="ks-wakelock-cb">
                    <span class="ks-wakelock-spor"></span>
                </label>
                <span>Behold skjermen på under kampen</span>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!$er_intern && $kamp['trening_id'] && har_rolle(2)): ?>
        <!-- Kampstropp-administrasjon -->
        <div class="kort">
            <div class="kort__tittel"><?= h(t('ks_kampstropp')) ?></div>
            <?php if ($alle_deltakere): ?>
            <ul style="list-style:none;padding:0;margin:0 0 1rem;display:flex;flex-direction:column;gap:0.35rem">
                <?php foreach ($alle_deltakere as $d): ?>
                <li style="display:flex;align-items:center;gap:0.5rem;font-size:0.95rem">
                    <?php if ($d['draktnummer']): ?>
                    <span style="color:var(--gra-500);font-size:0.85rem;min-width:2rem">#<?= h($d['draktnummer']) ?></span>
                    <?php endif; ?>
                    <span style="flex:1"><?= h($d['visningsnavn'] ?: trim($d['fornavn'] . ' ' . $d['etternavn'])) ?></span>
                    <?php if (!$er_avsluttet): ?>
                    <button onclick="fjernFraTropp(<?= (int)$d['id'] ?>)"
                            class="knapp knapp--fare knapp--liten"
                            title="<?= h(t('ks_fjern_fra_tropp')) ?>">✕</button>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php else: ?>
            <p style="color:var(--gra-500);margin-bottom:1rem;font-size:0.9rem"><?= h(t('ks_ingen_i_tropp')) ?></p>
            <?php endif; ?>
            <?php if (!$er_avsluttet): ?>
            <?php if ($spillerliste_ikke_i_tropp): ?>
            <div style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap">
                <select id="legg-til-spiller"
                        style="flex:1;min-width:0;padding:0.4rem 0.6rem;border:1px solid var(--gra-300);border-radius:4px;font-size:0.9rem">
                    <?php foreach ($spillerliste_ikke_i_tropp as $sp): ?>
                    <option value="<?= (int)$sp['id'] ?>">
                        <?= $sp['draktnummer'] ? '#'.(int)$sp['draktnummer'].' ' : '' ?><?= h($sp['visningsnavn'] ?: trim($sp['fornavn'] . ' ' . $sp['etternavn'])) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <button onclick="leggTilITropp()" class="knapp knapp--sekunder"><?= h(t('ks_legg_til_i_tropp')) ?></button>
            </div>
            <p style="color:var(--gra-500);font-size:0.8rem;margin-top:0.5rem"><?= h(t('ks_kampstropp_tips')) ?></p>
            <?php else: ?>
            <p style="color:var(--gra-500);font-size:0.85rem"><?= h(t('ks_alle_i_tropp')) ?></p>
            <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (har_rolle(2)): ?>
        <!-- Keeper-registrering -->
        <div class="kort">
            <div class="kort__tittel"><?= h(t('ks_keeper')) ?></div>
            <?php
            // Visningssider: intern = hjemme + borte, ekstern = kun eget lag sin side
            $keeper_sider = $er_intern
                ? ['hjemme', 'borte']
                : ($kamp['hjemme'] ? ['hjemme'] : ['borte']);
            foreach ($keeper_sider as $ks_side):
                $keeper = $keeper_liste[$ks_side] ?? null;
                $ks_side_navn = $ks_side === 'hjemme' ? $hjemme_navn : $borte_navn;
            ?>
            <div style="margin-bottom:<?= count($keeper_sider) > 1 ? '1.25rem' : '0' ?>">
                <?php if (count($keeper_sider) > 1): ?>
                <div style="font-size:0.8rem;color:var(--gra-500);margin-bottom:0.4rem;font-weight:600"><?= h($ks_side_navn) ?></div>
                <?php endif; ?>
                <?php if ($keeper): ?>
                <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;margin-bottom:0.4rem">
                    <span style="font-weight:600">
                        <?= h($keeper['visningsnavn'] ?: trim($keeper['fornavn'] . ' ' . $keeper['etternavn'])) ?>
                        <?php if ($keeper['draktnummer']): ?>
                            <span style="color:var(--gra-500);font-size:0.85rem">(#<?= h($keeper['draktnummer']) ?>)</span>
                        <?php endif; ?>
                    </span>
                    <?php if (!$er_avsluttet): ?>
                    <button onclick="fjernKeeper('<?= $ks_side ?>')" class="knapp knapp--fare knapp--liten"><?= h(t('ks_fjern_keeper')) ?></button>
                    <?php endif; ?>
                </div>
                <div style="display:flex;gap:1.25rem;flex-wrap:wrap">
                    <label style="display:flex;align-items:center;gap:0.35rem;font-size:0.85rem;cursor:pointer">
                        <input type="checkbox" id="keeper-vt-<?= $ks_side ?>"
                               <?= !$er_avsluttet ? '' : 'disabled' ?>
                               onchange="keeperOptout('<?= $ks_side ?>', 'vinn_tap', this.checked ? 1 : 0)"
                               <?= $keeper['tel_vinn_tap'] ? 'checked' : '' ?>>
                        <?= h(t('ks_tell_vinn_tap')) ?>
                    </label>
                    <label style="display:flex;align-items:center;gap:0.35rem;font-size:0.85rem;cursor:pointer">
                        <input type="checkbox" id="keeper-bm-<?= $ks_side ?>"
                               <?= !$er_avsluttet ? '' : 'disabled' ?>
                               onchange="keeperOptout('<?= $ks_side ?>', 'baklengsmaal', this.checked ? 1 : 0)"
                               <?= $keeper['tel_baklengsmaal'] ? 'checked' : '' ?>>
                        <?= h(t('ks_tell_baklengsmaal')) ?>
                    </label>
                </div>
                <?php elseif (!$er_avsluttet): ?>
                <div style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap">
                    <select id="keeper-valg-<?= $ks_side ?>"
                            style="flex:1;min-width:0;padding:0.4rem 0.6rem;border:1px solid var(--gra-300);border-radius:4px;font-size:0.9rem">
                        <?php foreach ($spillerliste as $sp): ?>
                        <option value="<?= (int)$sp['id'] ?>">
                            <?= $sp['draktnummer'] ? '#'.(int)$sp['draktnummer'].' ' : '' ?><?= h($sp['visningsnavn'] ?: trim($sp['fornavn'] . ' ' . $sp['etternavn'])) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <button onclick="settKeeper('<?= $ks_side ?>')" class="knapp knapp--sekunder"><?= h(t('ks_sett_keeper')) ?></button>
                </div>
                <?php else: ?>
                <p style="color:var(--gra-500);font-size:0.85rem"><?= h(t('ks_ingen_keeper')) ?></p>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

    </div>
</div>

<!-- Mål-modal -->
<dialog class="ks-modal" id="maal-modal">
    <h2 id="modal-tittel"><?= h(t('ks_maal_hjemme')) ?></h2>
    <div id="modal-tid-rad" style="display:none;margin-bottom:1rem">
        <label style="font-size:0.85rem;color:var(--gra-500);display:block;margin-bottom:0.3rem">Tidspunkt (min:sek)</label>
        <input type="text" id="modal-tid-input" placeholder="00:00" maxlength="5"
               style="width:80px;font-family:var(--font-mono,monospace);font-size:1rem;padding:0.3rem 0.5rem;border:1px solid var(--gra-300);border-radius:4px">
    </div>
    <div id="modal-steg-scorer">
        <p style="font-size:0.85rem;color:var(--gra-500);margin-bottom:0.5rem"><?= h(t('ks_scorer')) ?></p>
        <div class="ks-spiller-grid" id="scorer-grid"></div>
        <button class="knapp knapp--sekunder" onclick="velgScorer(null)" style="width:100%;margin-bottom:0.75rem">
            <?= h(t('ks_ukjent_scorer')) ?>
        </button>
        <button class="knapp knapp--sekunder" style="width:100%" onclick="lukkModal('maal-modal')">
            <?= h(t('avbryt')) ?>
        </button>
    </div>
    <div id="modal-steg-assist" style="display:none">
        <p style="font-size:0.85rem;color:var(--gra-500);margin-bottom:0.5rem"><?= h(t('ks_assist1')) ?></p>
        <div class="ks-spiller-grid" id="assist1-grid"></div>
        <button class="knapp knapp--sekunder" onclick="velgAssist1(null)" style="width:100%;margin-bottom:0.75rem">
            <?= h(t('ks_ingen_assist')) ?>
        </button>
        <button class="knapp knapp--sekunder" style="width:100%" onclick="tilbakeScorer()">
            ← <?= h(t('tilbake')) ?>
        </button>
    </div>
    <div id="modal-steg-assist2" style="display:none">
        <p style="font-size:0.85rem;color:var(--gra-500);margin-bottom:0.5rem"><?= h(t('ks_assist2')) ?></p>
        <div class="ks-spiller-grid" id="assist2-grid"></div>
        <button class="knapp knapp--sekunder" onclick="bekreftMaal(null)" style="width:100%;margin-bottom:0.75rem">
            <?= h(t('ks_ingen_assist')) ?>
        </button>
        <button class="knapp knapp--sekunder" style="width:100%" onclick="tilbakeAssist1()">
            ← <?= h(t('tilbake')) ?>
        </button>
    </div>
</dialog>

<!-- Utvisning-modal (ny) -->
<dialog class="ks-modal" id="utv-modal">
    <h2 id="utv-modal-tittel"><?= h(t('ks_utvisning')) ?></h2>
    <!-- Steg 1: spillervalg -->
    <div id="utv-steg-spiller">
        <p style="font-size:0.85rem;color:var(--gra-500);margin-bottom:0.5rem"><?= h(t('ks_velg_spiller')) ?></p>
        <div class="ks-spiller-grid" id="utv-spiller-grid"></div>
        <button class="knapp knapp--sekunder" onclick="velgUtvSpiller(null)" style="width:100%;margin-bottom:0.75rem">
            <?= h(t('ks_ukjent_spiller')) ?>
        </button>
        <button class="knapp knapp--sekunder" style="width:100%" onclick="lukkModal('utv-modal')">
            <?= h(t('avbryt')) ?>
        </button>
    </div>
    <!-- Steg 2: varighet -->
    <div id="utv-steg-varighet" style="display:none">
        <div style="margin-bottom:0.75rem">
            <label for="utv-grunn" style="font-size:0.85rem;color:var(--gra-500);display:block;margin-bottom:0.3rem"><?= h(t('ks_utv_grunn')) ?></label>
            <input type="text" id="utv-grunn" placeholder="<?= h(t('ks_utv_grunn_placeholder')) ?>" maxlength="100"
                   style="width:100%;padding:0.4rem 0.6rem;border:1px solid var(--gra-300);border-radius:4px;font-size:0.95rem">
        </div>
        <p style="font-size:0.85rem;color:var(--gra-500);margin-bottom:0.75rem"><?= h(t('ks_varighet')) ?></p>
        <div class="ks-varighet-grid">
            <button class="ks-varighet-btn" onclick="velgUtvVarighet('2')">2 min</button>
            <button class="ks-varighet-btn" onclick="velgUtvVarighet('3')">3 min</button>
            <button class="ks-varighet-btn" onclick="velgUtvVarighet('5')">5 min</button>
            <button class="ks-varighet-btn" onclick="velgUtvVarighet('9')">9 min</button>
            <button class="ks-varighet-btn" onclick="velgUtvVarighet('match')">Match</button>
            <button class="ks-varighet-btn" onclick="visUtvTilpasss()">Tilpass</button>
            <button class="ks-varighet-btn ks-varighet-btn--dobbel" onclick="velgUtvVarighet('dobbel_3_9')">
                Dobbeltstraff 3+9 min (3 lag → 9 personlig)
            </button>
        </div>
        <div class="ks-tilpasss-rad" id="utv-tilpasss-rad" style="display:none">
            <label style="font-size:0.85rem;color:var(--gra-500)">Minutter:</label>
            <input type="number" id="utv-tilpasss-min" min="1" max="60" value="2">
            <button class="knapp knapp--primaer" onclick="bekreftUtvTilpasss()">OK</button>
        </div>
        <button class="knapp knapp--sekunder" style="width:100%;margin-top:0.5rem" onclick="tilbakeUtvSpiller()">
            ← Tilbake
        </button>
    </div>
</dialog>

<!-- Rediger utvisning-modal -->
<dialog class="ks-modal" id="rediger-utv-modal">
    <h2><?= h(t('ks_rediger_utvisning')) ?></h2>
    <div style="margin-bottom:0.75rem">
        <label style="font-size:0.85rem;color:var(--gra-500);display:block;margin-bottom:0.3rem"><?= h(t('ks_utv_tidspunkt')) ?></label>
        <input type="text" id="rediger-utv-tid" placeholder="00:00" maxlength="5"
               style="width:80px;font-family:var(--font-mono,monospace);font-size:1rem;padding:0.3rem 0.5rem;border:1px solid var(--gra-300);border-radius:4px">
    </div>
    <div style="margin-bottom:0.75rem">
        <label for="rediger-utv-grunn" style="font-size:0.85rem;color:var(--gra-500);display:block;margin-bottom:0.3rem"><?= h(t('ks_utv_grunn')) ?></label>
        <input type="text" id="rediger-utv-grunn" placeholder="<?= h(t('ks_utv_grunn_placeholder')) ?>" maxlength="100"
               style="width:100%;padding:0.4rem 0.6rem;border:1px solid var(--gra-300);border-radius:4px;font-size:0.95rem">
    </div>
    <p style="font-size:0.85rem;color:var(--gra-500);margin-bottom:0.5rem"><?= h(t('ks_spiller')) ?></p>
    <div class="ks-spiller-grid" id="rediger-utv-spiller-grid" style="margin-bottom:0.75rem"></div>
    <button class="knapp knapp--sekunder" onclick="redigerUtvVelgSpiller(null)" style="width:100%;margin-bottom:1rem">
        <?= h(t('ks_ukjent_spiller')) ?>
    </button>
    <p style="font-size:0.85rem;color:var(--gra-500);margin-bottom:0.75rem"><?= h(t('ks_varighet')) ?></p>
    <div class="ks-varighet-grid" id="rediger-utv-varighet-grid">
        <button class="ks-varighet-btn" onclick="redigerUtvVelgVarighet('2')">2 min</button>
        <button class="ks-varighet-btn" onclick="redigerUtvVelgVarighet('3')">3 min</button>
        <button class="ks-varighet-btn" onclick="redigerUtvVelgVarighet('5')">5 min</button>
        <button class="ks-varighet-btn" onclick="redigerUtvVelgVarighet('9')">9 min</button>
        <button class="ks-varighet-btn" onclick="redigerUtvVelgVarighet('match')">Match</button>
        <button class="ks-varighet-btn" onclick="redigerUtvVisTilpasss()">Tilpass</button>
        <button class="ks-varighet-btn ks-varighet-btn--dobbel" onclick="redigerUtvVelgVarighet('dobbel_3_9')">
            Dobbeltstraff 3+9 min
        </button>
    </div>
    <div class="ks-tilpasss-rad" id="rediger-utv-tilpasss-rad" style="display:none">
        <label style="font-size:0.85rem;color:var(--gra-500)">Minutter:</label>
        <input type="number" id="rediger-utv-tilpasss-min" min="1" max="60" value="2">
        <button class="knapp knapp--primaer" onclick="redigerUtvBekreftTilpasss()">OK</button>
    </div>
    <button class="knapp knapp--sekunder" style="width:100%;margin-top:0.5rem" onclick="lukkModal('rediger-utv-modal')">
        <?= h(t('avbryt')) ?>
    </button>
</dialog>

<!-- Penalty-nullstill-modal (etter mål) -->
<dialog class="ks-modal" id="utv-nullstill-modal">
    <h2><?= h(t('ks_utv_nullstill_tittel')) ?></h2>
    <p style="font-size:0.9rem;color:var(--gra-600);margin-bottom:1rem"><?= h(t('ks_utv_nullstill_tekst')) ?></p>
    <div id="utv-nullstill-liste" style="display:flex;flex-direction:column;gap:0.5rem;margin-bottom:1rem"></div>
    <button class="knapp knapp--sekunder" style="width:100%" onclick="bekreftUtvNullstill(null)">
        <?= h(t('ks_utv_nullstill_nei')) ?>
    </button>
</dialog>

<script>
const KAMP_ID     = <?= (int)$kamp_id ?>;
const KS_URL      = <?= json_encode(url('api/ks-live')) ?>;
const CSRF        = <?= json_encode(csrf_generer()) ?>;
const PUB_BASE    = <?= json_encode(rtrim(APP_URL, '/') . '/live?t=') ?>;
const SB_BASE     = <?= json_encode(rtrim(APP_URL, '/') . '/tavle?t=') ?>;
const PERIODE_ANT = <?= (int)$kamp['periode_ant'] ?>;
const PERIODE_MIN = <?= (int)$kamp['periode_min'] ?>;
const ER_AKTIV    = <?= $periode_aktiv ? 'true' : 'false' ?>;
const ER_INTERN     = <?= $er_intern ? 'true' : 'false' ?>;
const TITTEL_HJEMME = <?= json_encode(t('ks_maal_hjemme')) ?>;
const TITTEL_BORTE  = <?= json_encode(t('ks_maal_borte')) ?>;
const PERIODE_NR_JS = <?= $periode_nr ?>;
const KS_T = <?= json_encode([
    'utvisning'      => t('ks_utvisning'),
    'ukjent_spiller' => t('ks_ukjent_spiller'),
    'matchstraff'    => t('ks_matchstraff'),
    'dobbeltstraff'  => t('ks_dobbeltstraff'),
]) ?>;

// Spillerlister
<?php
$mapSp = fn($sp) => [
    'id'   => (int)$sp['id'],
    'navn' => $sp['visningsnavn'] ?: ($sp['fornavn'] . ' ' . $sp['etternavn']),
    'nr'   => $sp['draktnummer'] ? '#' . $sp['draktnummer'] : '',
];
?>
const SPILLERE        = <?= json_encode(array_values(array_map($mapSp, $spillerliste))) ?>;
const SPILLERE_HJEMME = <?= json_encode(array_values(array_map($mapSp, $spillere_hjemme))) ?>;
const SPILLERE_BORTE  = <?= json_encode(array_values(array_map($mapSp, $spillere_borte))) ?>;

// Utvisninger for JS (kun aktive – ikke opphevet)
const UTVISNINGER = <?= json_encode(array_values(array_map(fn($u) => [
    'id'           => (int)$u['id'],
    'lag'          => $u['lag'],
    'periode'      => (int)$u['periode'],
    'tid_sek'      => (int)$u['tid_sek'],
    'varighet_type'=> $u['varighet_type'],
    'varighet_min' => (int)$u['varighet_min'],
    'spiller_id'   => $u['spiller_id'] ? (int)$u['spiller_id'] : null,
    'spiller_navn' => $u['spiller_navn'] ?? null,
    'grunn'        => $u['grunn'] ?? '',
], array_filter($alle_utvisninger, fn($u) => empty($u['opphevet']))))) ?>;

let utvisningsDone = {};

// ─── Timer ───────────────────────────────────────────────────
let timerInterval = null;
let startMs       = <?= $start_tid_ms ?>;
let timerAktiv    = ER_AKTIV;
let forloeptSek   = <?= $forloept_sek ?>;
let nedtelling    = localStorage.getItem('ks_nedtelling_' + KAMP_ID) === '1';

function formatTid(sek) {
    const m = Math.floor(sek / 60);
    const s = sek % 60;
    return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
}

function visTid() {
    const vis = nedtelling
        ? formatTid(Math.max(0, PERIODE_MIN * 60 - forloeptSek))
        : formatTid(forloeptSek);
    document.getElementById('ks-timer').textContent = vis;
    const btn = document.getElementById('klokke-toggle');
    if (btn) btn.textContent = nedtelling ? 'Tell ned' : 'Tell opp';
}

function toggleNedtelling() {
    nedtelling = !nedtelling;
    localStorage.setItem('ks_nedtelling_' + KAMP_ID, nedtelling ? '1' : '0');
    visTid();
}

function startTimer() {
    if (timerInterval) return;
    timerInterval = setInterval(() => {
        forloeptSek = Math.floor((Date.now() - startMs) / 1000);
        visTid();
        oppdaterUtvisningsklokker();
    }, 500);
}

function stoppTimer() {
    clearInterval(timerInterval);
    timerInterval = null;
}

visTid();
oppdaterUtvisningsklokker();
if (timerAktiv) startTimer();

// ─── Utvisningsklokker ───────────────────────────────────────
function oppdaterUtvisningsklokker() {
    UTVISNINGER.forEach(u => {
        if (u.periode !== PERIODE_NR_JS) return;
        const tidEl    = document.getElementById('utv-tid-' + u.id);
        const klokkeEl = document.getElementById('utv-klokke-' + u.id);
        if (!tidEl || !klokkeEl) return;

        if (u.varighet_type === 'match') {
            tidEl.textContent = 'Match';
            return;
        }

        const sonet    = forloeptSek - u.tid_sek;
        const remaining = Math.max(0, u.varighet_min * 60 - Math.max(0, sonet));

        if (remaining <= 0) {
            if (!utvisningsDone[u.id]) {
                utvisningsDone[u.id] = Date.now();
                klokkeEl.classList.add('utv-ferdig');
            }
            tidEl.textContent = 'Inn!';
            if (Date.now() - utvisningsDone[u.id] > 10000) {
                klokkeEl.style.display = 'none';
            }
        } else {
            tidEl.textContent = formatTid(remaining);
            klokkeEl.classList.remove('utv-ferdig');
            delete utvisningsDone[u.id];
        }
    });
}

// ─── Kopier til utklippstavle ─────────────────────────────────
function kopier(tekst, el) {
    navigator.clipboard.writeText(tekst).then(function() {
        const orig = el.textContent;
        el.textContent = 'Kopiert!';
        setTimeout(function() { el.textContent = orig; }, 1500);
    }).catch(function() { prompt('Kopier lenken:', tekst); });
}

function visQr(id, el) {
    const panel = document.getElementById(id);
    const vis = panel.style.display === 'none';
    panel.style.display = vis ? 'block' : 'none';
    el.textContent = vis ? 'Skjul QR' : 'QR';
}

async function nyKampkode() {
    if (!confirm('Generer ny kampkode? Gamle lenker og QR-koder slutter å virke.')) return;
    const r = await ksPost({ handling: 'ny_kampkode' });
    if (!r.ok) { alert('Feil: ' + (r.feil ?? 'ukjent')); return; }
    const token = r.token;
    document.getElementById('kamp-kode-vis').textContent = token;
    const pubUrl = PUB_BASE + token;
    const sbUrl  = SB_BASE  + token;
    // Oppdater synlige URL-er og QR-koder
    document.querySelectorAll('[data-url-pub]').forEach(el => el.textContent = pubUrl);
    document.querySelectorAll('[data-url-sb]').forEach(el => el.textContent = sbUrl);
    document.querySelectorAll('[data-qr-pub]').forEach(el => el.src = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' + encodeURIComponent(pubUrl));
    document.querySelectorAll('[data-qr-sb]').forEach(el => el.src = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' + encodeURIComponent(sbUrl));
    // Skjul åpne QR-paneler etter tokenbytte
    document.getElementById('qr-pub').style.display = 'none';
    document.getElementById('qr-sb').style.display = 'none';
}

// ─── Fullskjerm ──────────────────────────────────────────────
function toggleFs() {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen().catch(() => {});
    } else {
        document.exitFullscreen();
    }
}

// ─── Wake Lock ───────────────────────────────────────────────
(function () {
    const rad = document.getElementById('ks-wakelock-rad');
    if (!rad || !('wakeLock' in navigator)) { if (rad) rad.style.display = 'none'; return; }
    const cb = document.getElementById('ks-wakelock-cb');
    let wakeLock = null;
    async function aktiverWakeLock() {
        try { wakeLock = await navigator.wakeLock.request('screen'); } catch (_) {}
    }
    function deaktiverWakeLock() {
        if (wakeLock) { wakeLock.release(); wakeLock = null; }
    }
    cb.addEventListener('change', () => {
        if (cb.checked) { aktiverWakeLock(); localStorage.setItem('hockey_wakelock', '1'); }
        else { deaktiverWakeLock(); localStorage.removeItem('hockey_wakelock'); }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && cb.checked) aktiverWakeLock();
    });
    if (localStorage.getItem('hockey_wakelock') === '1') { cb.checked = true; aktiverWakeLock(); }
})();

// ─── API-kall ───────────────────────────────────────────────
async function ksPost(data) {
    const res = await fetch(KS_URL, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ ...data, kamp_id: KAMP_ID, csrf_token: CSRF }),
    });
    return res.json();
}

// ─── Periode-håndtering ─────────────────────────────────────
async function startPeriode() {
    const json = await ksPost({ handling: 'periode_start' });
    if (json.ok) location.reload();
}

async function avsluttPeriode() {
    if (!confirm('Avslutte perioden?')) return;
    const json = await ksPost({ handling: 'periode_slutt' });
    if (json.ok) location.reload();
}

async function avsluttKamp() {
    if (!confirm('Avslutte kampen?')) return;
    const json = await ksPost({ handling: 'kamp_slutt' });
    if (json.ok) location.reload();
}

async function settSluttresultat() {
    const h = parseInt(document.getElementById('sr-hjemme')?.value ?? '0', 10);
    const b = parseInt(document.getElementById('sr-borte')?.value  ?? '0', 10);
    if (isNaN(h) || isNaN(b)) { alert('Ugyldig stilling.'); return; }
    const json = await ksPost({ handling: 'sett_sluttresultat', hjemme_maal: h, borte_maal: b });
    if (json.ok) location.reload();
    else alert('Feil: ' + (json.feil ?? 'ukjent'));
}

// ─── Mål-modal ──────────────────────────────────────────────
let valgtScorer     = null;
let valgtAssist1    = null;
let aktivtLag       = null;
let aktivSpillere   = SPILLERE;
let redigerMaalId   = null;
let redigerTidSek   = 0;
let preValgtAssist2 = null;

function spillerlisteForLag(lag) {
    if (ER_INTERN) {
        return lag === 'hjemme'
            ? (SPILLERE_HJEMME.length ? SPILLERE_HJEMME : SPILLERE)
            : (SPILLERE_BORTE.length  ? SPILLERE_BORTE  : SPILLERE);
    }
    // Ekstern kamp: kun eget lag har spillerliste, motstander returnerer tom liste
    return lag === 'hjemme' ? SPILLERE_HJEMME : SPILLERE_BORTE;
}

function byggSpillerGrid(containerId, spillere, klikk, unntatt = [], preValgt = null) {
    const container = document.getElementById(containerId);
    container.innerHTML = '';
    spillere.forEach(sp => {
        if (unntatt.includes(sp.id)) return;
        const btn = document.createElement('button');
        btn.className = 'ks-spiller-btn' + (preValgt && sp.id === preValgt ? ' valgt' : '');
        btn.type = 'button';
        btn.innerHTML = sp.nr ? `<span class="ks-nr">${sp.nr}</span>${sp.navn}` : sp.navn;
        btn.onclick = () => klikk(sp.id);
        container.appendChild(btn);
    });
}

function aapneMaalModal(lag) {
    redigerMaalId   = null;
    redigerTidSek   = 0;
    preValgtAssist2 = null;
    aktivtLag       = lag;
    valgtScorer     = null;
    valgtAssist1    = null;
    aktivSpillere   = spillerlisteForLag(lag);
    document.getElementById('modal-tittel').textContent = lag === 'hjemme' ? TITTEL_HJEMME : TITTEL_BORTE;
    document.getElementById('modal-tid-rad').style.display = 'none';
    document.getElementById('modal-steg-scorer').style.display = '';
    document.getElementById('modal-steg-assist').style.display = 'none';
    document.getElementById('modal-steg-assist2').style.display = 'none';
    byggSpillerGrid('scorer-grid', aktivSpillere, velgScorer);
    document.getElementById('maal-modal').showModal();
}

function redigerMaal(maalId, scorerId, assist1Id, assist2Id, lag, tidSek) {
    redigerMaalId   = maalId;
    redigerTidSek   = tidSek || 0;
    aktivtLag       = lag;
    valgtScorer     = scorerId  || null;
    valgtAssist1    = assist1Id || null;
    preValgtAssist2 = assist2Id || null;
    aktivSpillere   = spillerlisteForLag(lag);
    document.getElementById('modal-tittel').textContent = 'Rediger mål';
    const tidInput = document.getElementById('modal-tid-input');
    const m = Math.floor(redigerTidSek / 60), s = redigerTidSek % 60;
    tidInput.value = String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
    document.getElementById('modal-tid-rad').style.display = '';
    document.getElementById('modal-steg-scorer').style.display = '';
    document.getElementById('modal-steg-assist').style.display = 'none';
    document.getElementById('modal-steg-assist2').style.display = 'none';
    byggSpillerGrid('scorer-grid', aktivSpillere, velgScorer, [], valgtScorer);
    document.getElementById('maal-modal').showModal();
}

function getTidSekFraInput() {
    const val = document.getElementById('modal-tid-input').value.trim();
    const parts = val.split(':');
    if (parts.length === 2) {
        const m = parseInt(parts[0], 10), s = parseInt(parts[1], 10);
        if (!isNaN(m) && !isNaN(s)) return m * 60 + s;
    }
    return redigerTidSek;
}

function lukkModal(id) {
    document.getElementById(id).close();
}

function velgScorer(id) {
    valgtScorer = id;
    document.getElementById('modal-steg-scorer').style.display = 'none';
    document.getElementById('modal-steg-assist').style.display = '';
    byggSpillerGrid('assist1-grid', aktivSpillere, velgAssist1, id ? [id] : [], valgtAssist1);
}

function tilbakeScorer() {
    valgtScorer = null;
    document.getElementById('modal-steg-assist').style.display = 'none';
    document.getElementById('modal-steg-scorer').style.display = '';
    byggSpillerGrid('scorer-grid', aktivSpillere, velgScorer);
}

function velgAssist1(id) {
    valgtAssist1 = id;
    if (!id) { bekreftMaal(null); return; }
    document.getElementById('modal-steg-assist').style.display = 'none';
    document.getElementById('modal-steg-assist2').style.display = '';
    byggSpillerGrid('assist2-grid', aktivSpillere, bekreftMaal, [valgtScorer, id].filter(Boolean), preValgtAssist2);
}

function tilbakeAssist1() {
    valgtAssist1 = null;
    document.getElementById('modal-steg-assist2').style.display = 'none';
    document.getElementById('modal-steg-assist').style.display = '';
}

async function bekreftMaal(assist2Id) {
    lukkModal('maal-modal');
    const erRediger = !!redigerMaalId;
    const data = erRediger
        ? { handling: 'maal_rediger', maal_id: redigerMaalId,
            scorer_id: valgtScorer ?? '', assist1_id: valgtAssist1 ?? '', assist2_id: assist2Id ?? '',
            tid_sek: getTidSekFraInput() }
        : { handling: 'maal', lag: aktivtLag,
            scorer_id: valgtScorer ?? '', assist1_id: valgtAssist1 ?? '', assist2_id: assist2Id ?? '',
            tid_sek: Math.max(0, forloeptSek) };
    const json = await ksPost(data);
    if (json.ok) {
        if (navigator.vibrate) navigator.vibrate(150);
        if (!erRediger) {
            const motstanderLag = aktivtLag === 'hjemme' ? 'borte' : 'hjemme';
            sjekkPenaltyEtterMaal(motstanderLag, () => location.reload());
        } else {
            location.reload();
        }
    } else {
        alert('Feil ved lagring av mål.');
    }
}

async function registrerMaalBorte() {
    const json = await ksPost({
        handling: 'maal',
        lag:      'borte',
        tid_sek:  Math.max(0, forloeptSek),
    });
    if (json.ok) {
        // borte scorer → sjekk utvisning hos hjemmelaget
        sjekkPenaltyEtterMaal('hjemme', () => location.reload());
    } else {
        alert('Feil ved lagring av mål.');
    }
}

async function slettMaal(maalId, stille = false) {
    if (!stille && !confirm('Fjerne dette målet?')) return;
    const json = await ksPost({ handling: 'maal_slett', maal_id: maalId });
    if (json.ok) location.reload();
}

// ─── Utvisning-modal ────────────────────────────────────────
let utvAktivtLag    = null;
let utvValgtSpiller = null;

function aapneUtvModal(lag) {
    utvAktivtLag    = lag;
    utvValgtSpiller = null;
    document.getElementById('utv-modal-tittel').textContent =
        KS_T.utvisning + ' – ' + (lag === 'hjemme' ? <?= json_encode($hjemme_navn) ?> : <?= json_encode($borte_navn) ?>);
    document.getElementById('utv-steg-spiller').style.display = '';
    document.getElementById('utv-steg-varighet').style.display = 'none';
    document.getElementById('utv-tilpasss-rad').style.display = 'none';
    document.getElementById('utv-grunn').value = '';

    const grid = document.getElementById('utv-spiller-grid');
    grid.innerHTML = '';
    const liste = spillerlisteForLag(lag);
    liste.forEach(sp => {
        const btn = document.createElement('button');
        btn.className = 'ks-spiller-btn';
        btn.type = 'button';
        btn.innerHTML = sp.nr ? `<span class="ks-nr">${sp.nr}</span>${sp.navn}` : sp.navn;
        btn.onclick = () => velgUtvSpiller(sp.id);
        grid.appendChild(btn);
    });

    document.getElementById('utv-modal').showModal();
}

function velgUtvSpiller(id) {
    utvValgtSpiller = id;
    document.getElementById('utv-steg-spiller').style.display = 'none';
    document.getElementById('utv-steg-varighet').style.display = '';
    document.querySelectorAll('.ks-varighet-btn').forEach(b => b.classList.remove('valgt'));
}

function tilbakeUtvSpiller() {
    document.getElementById('utv-steg-varighet').style.display = 'none';
    document.getElementById('utv-steg-spiller').style.display = '';
}

function visUtvTilpasss() {
    const rad = document.getElementById('utv-tilpasss-rad');
    rad.style.display = rad.style.display === 'none' ? 'flex' : 'none';
}

async function bekreftUtvTilpasss() {
    const min = parseInt(document.getElementById('utv-tilpasss-min').value, 10);
    if (isNaN(min) || min < 1) return;
    await registrerUtvisning('tilpasss', min);
}

async function velgUtvVarighet(type) {
    if (type === 'tilpasss') { visUtvTilpasss(); return; }
    await registrerUtvisning(type, null);
}

async function registrerUtvisning(type, tilpasssMin) {
    lukkModal('utv-modal');
    const data = {
        handling:      'utvisning',
        lag:           utvAktivtLag,
        spiller_id:    utvValgtSpiller ?? '',
        tid_sek:       Math.max(0, forloeptSek),
        varighet_type: type,
        grunn:         document.getElementById('utv-grunn').value.trim(),
    };
    if (tilpasssMin !== null) data.varighet_min = tilpasssMin;
    const json = await ksPost(data);
    if (json.ok) {
        if (navigator.vibrate) navigator.vibrate([100, 50, 100]);
        location.reload();
    } else {
        alert('Feil ved registrering av utvisning.');
    }
}

async function opphevUtvisning(utvId) {
    if (!confirm('Oppheve utvisningen?')) return;
    const json = await ksPost({ handling: 'utvisning_opphev', utvisning_id: utvId });
    if (json.ok) location.reload();
}

async function slettUtvisningHard(utvId) {
    if (!confirm('Slette utvisningen permanent (bruk kun ved datafeil)?')) return;
    const json = await ksPost({ handling: 'utvisning_slett', utvisning_id: utvId });
    if (json.ok) location.reload();
}

// ─── Rediger utvisning ───────────────────────────────────────
let redigerUtvId       = null;
let redigerUtvSpiller  = null;
let redigerUtvLag      = null;

function redigerUtvisning(utvId, lag, spillerId, varighetType, varighetMin, tidSek) {
    redigerUtvId      = utvId;
    redigerUtvLag     = lag;
    redigerUtvSpiller = spillerId || null;

    // Fyll inn tidspunkt
    const m = Math.floor(tidSek / 60), s = tidSek % 60;
    document.getElementById('rediger-utv-tid').value =
        String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');

    // Bygg spillergrid for aktuelt lag
    const grid = document.getElementById('rediger-utv-spiller-grid');
    grid.innerHTML = '';
    const liste = spillerlisteForLag(lag);
    liste.forEach(sp => {
        const btn = document.createElement('button');
        btn.className = 'ks-spiller-btn' + (redigerUtvSpiller && sp.id === redigerUtvSpiller ? ' valgt' : '');
        btn.type = 'button';
        btn.innerHTML = sp.nr ? `<span class="ks-nr">${sp.nr}</span>${sp.navn}` : sp.navn;
        btn.onclick = () => redigerUtvVelgSpiller(sp.id);
        grid.appendChild(btn);
    });

    // Merk aktiv varighetknapp
    document.querySelectorAll('#rediger-utv-varighet-grid .ks-varighet-btn').forEach(b => b.classList.remove('valgt'));
    const aktiv = [...document.querySelectorAll('#rediger-utv-varighet-grid .ks-varighet-btn')]
        .find(b => b.getAttribute('onclick')?.includes("'" + varighetType + "'"));
    if (aktiv) aktiv.classList.add('valgt');

    document.getElementById('rediger-utv-tilpasss-rad').style.display = 'none';
    if (varighetType === 'tilpasss') {
        document.getElementById('rediger-utv-tilpasss-rad').style.display = 'flex';
        document.getElementById('rediger-utv-tilpasss-min').value = varighetMin;
    }

    // Fyll inn eksisterende grunn
    const utv = UTVISNINGER.find(u => u.id === utvId);
    document.getElementById('rediger-utv-grunn').value = utv?.grunn ?? '';

    document.getElementById('rediger-utv-modal').showModal();
}

function redigerUtvVelgSpiller(id) {
    redigerUtvSpiller = id;
    // Rebuild grid to reflect selection
    const grid = document.getElementById('rediger-utv-spiller-grid');
    grid.innerHTML = '';
    const liste = spillerlisteForLag(redigerUtvLag);
    liste.forEach(sp => {
        const btn = document.createElement('button');
        btn.className = 'ks-spiller-btn' + (id !== null && sp.id === id ? ' valgt' : '');
        btn.type = 'button';
        btn.innerHTML = sp.nr ? `<span class="ks-nr">${sp.nr}</span>${sp.navn}` : sp.navn;
        btn.onclick = () => redigerUtvVelgSpiller(sp.id);
        grid.appendChild(btn);
    });
}

function redigerUtvVisTilpasss() {
    const rad = document.getElementById('rediger-utv-tilpasss-rad');
    rad.style.display = rad.style.display === 'none' ? 'flex' : 'none';
}

async function redigerUtvBekreftTilpasss() {
    const min = parseInt(document.getElementById('rediger-utv-tilpasss-min').value, 10);
    if (isNaN(min) || min < 1) return;
    await lagreRedigertUtvisning('tilpasss', min);
}

async function redigerUtvVelgVarighet(type) {
    if (type === 'tilpasss') { redigerUtvVisTilpasss(); return; }
    await lagreRedigertUtvisning(type, null);
}

async function lagreRedigertUtvisning(type, tilpasssMin) {
    lukkModal('rediger-utv-modal');
    const val = document.getElementById('rediger-utv-tid').value.trim();
    const parts = val.split(':');
    let tidSek = 0;
    if (parts.length === 2) {
        const mm = parseInt(parts[0], 10), ss = parseInt(parts[1], 10);
        if (!isNaN(mm) && !isNaN(ss)) tidSek = mm * 60 + ss;
    }
    const data = {
        handling:      'utvisning_rediger',
        utvisning_id:  redigerUtvId,
        spiller_id:    redigerUtvSpiller ?? '',
        varighet_type: type,
        tid_sek:       tidSek,
        grunn:         document.getElementById('rediger-utv-grunn').value.trim(),
    };
    if (tilpasssMin !== null) data.varighet_min = tilpasssMin;
    const json = await ksPost(data);
    if (json.ok) location.reload();
    else alert('Feil ved redigering av utvisning.');
}

// ─── Penalty-nullstilling etter mål ─────────────────────────
let penaltyEtterMaalCb = null;

function aktiveUtvisningerForLag(lag) {
    return UTVISNINGER.filter(u => {
        if (u.lag !== lag) return false;
        if (u.periode !== PERIODE_NR_JS) return false;
        if (u.varighet_type === 'match') return true;
        const remaining = u.varighet_min * 60 - Math.max(0, forloeptSek - u.tid_sek);
        return remaining > 0;
    });
}

function sjekkPenaltyEtterMaal(motstanderLag, etterpaa) {
    const aktive = aktiveUtvisningerForLag(motstanderLag);
    if (aktive.length === 0) { etterpaa(); return; }

    penaltyEtterMaalCb = etterpaa;
    const liste = document.getElementById('utv-nullstill-liste');
    liste.innerHTML = '';
    aktive.forEach(u => {
        const pool = [...SPILLERE, ...SPILLERE_HJEMME, ...SPILLERE_BORTE];
        const sp = u.spiller_id ? pool.find(s => s.id === u.spiller_id) : null;
        const navn = sp?.navn ?? u.spiller_navn ?? KS_T.ukjent_spiller;
        const etikett = u.varighet_type === 'match' ? KS_T.matchstraff
                      : u.varighet_type === 'dobbel_3_9' ? KS_T.dobbeltstraff
                      : u.varighet_min + ' min';
        const btn = document.createElement('button');
        btn.className = 'knapp knapp--adv';
        btn.style.cssText = 'width:100%;justify-content:space-between;display:flex;gap:0.5rem';
        btn.textContent = navn + ' (' + etikett + ')';
        btn.onclick = () => bekreftUtvNullstill(u.id);
        liste.appendChild(btn);
    });

    document.getElementById('utv-nullstill-modal').showModal();
}

async function bekreftUtvNullstill(utvId) {
    document.getElementById('utv-nullstill-modal').close();
    if (utvId !== null) {
        const json = await ksPost({ handling: 'utvisning_opphev', utvisning_id: utvId });
        if (!json.ok) { alert('Feil ved opphev av utvisning.'); }
    }
    if (penaltyEtterMaalCb) { penaltyEtterMaalCb(); penaltyEtterMaalCb = null; }
}

// ─── Keeper-registrering ─────────────────────────────────────
async function settKeeper(lag) {
    const sel = document.getElementById('keeper-valg-' + lag);
    if (!sel || !sel.value) return;
    const json = await ksPost({ handling: 'keeper_sett', spiller_id: parseInt(sel.value, 10), lag });
    if (json.ok) location.reload();
    else alert(json.feil || 'Feil ved registrering av keeper.');
}

async function fjernKeeper(lag) {
    if (!confirm('Fjerne keeperen?')) return;
    const json = await ksPost({ handling: 'keeper_fjern', lag });
    if (json.ok) location.reload();
    else alert(json.feil || 'Feil ved fjerning av keeper.');
}

async function keeperOptout(lag, type, verdi) {
    const json = await ksPost({ handling: 'keeper_optout', lag, type, verdi });
    if (!json.ok) alert(json.feil || 'Feil ved oppdatering.');
}

// ─── Kampstropp-administrasjon ───────────────────────────────
async function leggTilITropp() {
    const sel = document.getElementById('legg-til-spiller');
    if (!sel || !sel.value) return;
    const json = await ksPost({ handling: 'kampstropp_legg_til', spiller_id: parseInt(sel.value, 10) });
    if (json.ok) location.reload();
    else alert(json.feil || 'Feil ved oppdatering av kampstropp.');
}

async function fjernFraTropp(spillerId) {
    if (!confirm('Fjerne spilleren fra kampstropp?')) return;
    const json = await ksPost({ handling: 'kampstropp_fjern', spiller_id: spillerId });
    if (json.ok) location.reload();
    else alert(json.feil || 'Feil ved fjerning fra kampstropp.');
}

// ─── Synkronisering for to operatører ───────────────────────
const SISTE_ID_INIT = <?= json_encode($_siste_id_str) ?>;
let syncId    = SISTE_ID_INIT;
let syncDirty = false;

function visSyncBanner(tekst, farge) {
    const b = document.getElementById('ks-sync-banner');
    if (!b) return;
    b.textContent = tekst;
    b.style.background = farge || 'var(--farge-primaer, #1a5276)';
    b.style.display = 'block';
}

function anyModalOpen() {
    return [...document.querySelectorAll('dialog.ks-modal')].some(d => d.open);
}

function handterSyncEndring() {
    if (anyModalOpen()) {
        syncDirty = true;
        visSyncBanner('⟳ Ny aktivitet fra annen enhet – oppdateres når dialogen lukkes', '#b7791f');
    } else {
        visSyncBanner('⟳ Oppdaterer…');
        setTimeout(() => location.reload(), 900);
    }
}

async function pollStatus() {
    try {
        const r = await ksPost({ handling: 'status' });
        if (!r.ok) return;
        const ind = document.getElementById('ks-sync-ind');
        if (ind) ind.style.opacity = '1';
        if (r.siste_id !== syncId) {
            syncId = r.siste_id;
            handterSyncEndring();
        }
    } catch (e) {
        const ind = document.getElementById('ks-sync-ind');
        if (ind) ind.style.opacity = '0.25';
    }
}

document.querySelectorAll('dialog.ks-modal').forEach(d => {
    d.addEventListener('close', () => {
        if (syncDirty && !anyModalOpen()) {
            syncDirty = false;
            visSyncBanner('⟳ Oppdaterer…');
            setTimeout(() => location.reload(), 900);
        }
    });
});

<?php if (!$er_avsluttet): ?>
setInterval(pollStatus, 5000);
<?php endif; ?>
</script>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
