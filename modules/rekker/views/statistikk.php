<?php
declare(strict_types=1);

$min_rolle = max(1, (int)innstilling('statistikk_min_rolle', '1'));
krev_rolle($min_rolle);

$pdo          = db();
$lag_id       = aktiv_lag_id();
$er_admin     = har_rolle(2);
$er_superadmin = har_rolle(3);

// Spillere som er skjult fra statistikk av personvernsyn
$skjulte_ids = [];
try {
    $skj = $pdo->prepare('SELECT spiller_id FROM lag_spillere WHERE lag_id = ? AND skjul_statistikk = 1');
    $skj->execute([$lag_id]);
    $skjulte_ids = array_map(fn($r) => (int)$r['spiller_id'], $skj->fetchAll());
} catch (\Exception $e) {}

// ── Sesong-filter ─────────────────────────────────────────────────────────────
try {
    $alle_sesonger_stmt = $pdo->prepare('SELECT * FROM sesonger WHERE lag_id = ? ORDER BY start_dato DESC');
    $alle_sesonger_stmt->execute([$lag_id]);
    $alle_sesonger = $alle_sesonger_stmt->fetchAll();
} catch (Exception $e) {
    $alle_sesonger = [];
}

$valgt_sesong_id = (int)($_GET['sesong'] ?? 0);
$sesong = null;
foreach ($alle_sesonger as $s) {
    if ($s['aktiv'] && !$valgt_sesong_id) { $sesong = $s; }
    if ($valgt_sesong_id && (int)$s['id'] === $valgt_sesong_id) { $sesong = $s; }
}
$fra  = $sesong['start_dato'] ?? '2000-01-01';
$idag = date('Y-m-d');
$til  = min($sesong['slutt_dato'] ?? $idag, $idag);

// ── Fane som vises ────────────────────────────────────────────────────────────
$aktiv_fane = $_GET['fane'] ?? 'oppmoete';
$gyldige_faner = ['oppmoete', 'trening', 'kamp'];
if ($er_admin)      $gyldige_faner[] = 'besok';
if ($er_superadmin) $gyldige_faner[] = 'bruk';
if (!in_array($aktiv_fane, $gyldige_faner, true)) $aktiv_fane = 'oppmoete';

// ── Felles hjelper ────────────────────────────────────────────────────────────
$pos_labels = [
    'keeper'       => t('pos_keeper'),
    'venstre_wing' => t('pos_venstre_wing'),
    'hoeyre_wing'  => t('pos_hoeyre_wing'),
    'senter'       => t('pos_senter'),
    'venstre_back' => t('pos_venstre_back'),
    'hoeyre_back'  => t('pos_hoeyre_back'),
    ''             => '–',
];

// ═══════════════════════════════════════════════════════════════════════════════
// FANE 1 – OPPMØTE
// ═══════════════════════════════════════════════════════════════════════════════
// Totalt antall treninger i perioden
$tot_tr_stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM treninger WHERE lag_id = ? AND type = 'trening' AND dato BETWEEN ? AND ?"
);
$tot_tr_stmt->execute([$lag_id, $fra, $til]);
$tot_treninger = (int)$tot_tr_stmt->fetchColumn();

// Per-spiller oppmøte
$opp_stmt = $pdo->prepare(
    "SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1, ls.spillerstatus,
            COUNT(DISTINCT t.id) AS ant_deltatt
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     LEFT JOIN deltakelse d ON d.spiller_id = s.id
     LEFT JOIN treninger t ON t.id = d.trening_id AND t.lag_id = ? AND t.type = 'trening'
                          AND t.dato BETWEEN ? AND ?
     WHERE s.aktiv = 1 AND ls.spillerstatus IN ('lag', 'gjest')
     GROUP BY s.id
     ORDER BY ant_deltatt DESC, s.etternavn, s.fornavn"
);
$opp_stmt->execute([$lag_id, $lag_id, $fra, $til]);
$oppmoete_alle = $opp_stmt->fetchAll();
if (!$er_admin && $skjulte_ids) {
    $oppmoete_alle = array_values(array_filter($oppmoete_alle, fn($sp) => !in_array((int)$sp['id'], $skjulte_ids)));
}
// Rosterdata for snittberegning (alle), displaylist uten 0-deltakere
$oppmoete = array_values(array_filter($oppmoete_alle, fn($sp) => (int)$sp['ant_deltatt'] > 0));

// Fremmøte per måned
$mnd_stmt = $pdo->prepare(
    "SELECT strftime('%Y-%m', t.dato) AS mnd,
            COUNT(DISTINCT t.id) AS ant_treninger,
            COUNT(d.id) AS ant_deltakelser
     FROM treninger t
     LEFT JOIN deltakelse d ON d.trening_id = t.id
     WHERE t.lag_id = ? AND t.type = 'trening' AND t.dato BETWEEN ? AND ?
     GROUP BY mnd ORDER BY mnd"
);
$mnd_stmt->execute([$lag_id, $fra, $til]);
$mnd_data = $mnd_stmt->fetchAll();

// Kampoppmøte
$tot_kamp_stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM treninger WHERE lag_id = ? AND type = 'kamp' AND dato BETWEEN ? AND ?"
);
$tot_kamp_stmt->execute([$lag_id, $fra, $til]);
$tot_kamper = (int)$tot_kamp_stmt->fetchColumn();

$kamp_opp_stmt = $pdo->prepare(
    "SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1,
            COUNT(DISTINCT t.id) AS ant_deltatt
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     LEFT JOIN deltakelse d ON d.spiller_id = s.id
     LEFT JOIN treninger t ON t.id = d.trening_id AND t.lag_id = ? AND t.type = 'kamp'
                          AND t.dato BETWEEN ? AND ?
     WHERE s.aktiv = 1 AND ls.spillerstatus IN ('lag', 'gjest')
     GROUP BY s.id
     ORDER BY ant_deltatt DESC, s.etternavn, s.fornavn"
);
$kamp_opp_stmt->execute([$lag_id, $lag_id, $fra, $til]);
$kamp_oppmoete_alle = $kamp_opp_stmt->fetchAll();
if (!$er_admin && $skjulte_ids) {
    $kamp_oppmoete_alle = array_values(array_filter($kamp_oppmoete_alle, fn($sp) => !in_array((int)$sp['id'], $skjulte_ids)));
}
$kamp_oppmoete = array_values(array_filter($kamp_oppmoete_alle, fn($sp) => (int)$sp['ant_deltatt'] > 0));

// ═══════════════════════════════════════════════════════════════════════════════
// FANE 2 – TRENING
// ═══════════════════════════════════════════════════════════════════════════════
$trening_tot_stmt = $pdo->prepare(
    "SELECT COUNT(*) AS ant_treninger,
            COALESCE(AVG(d.ant), 0) AS snitt_deltakere,
            COALESCE(SUM(d.ant), 0) AS tot_deltakelser
     FROM treninger t
     LEFT JOIN (SELECT trening_id, COUNT(*) AS ant FROM deltakelse GROUP BY trening_id) d ON d.trening_id = t.id
     WHERE t.lag_id = ? AND t.type = 'trening' AND t.dato BETWEEN ? AND ?"
);
$trening_tot_stmt->execute([$lag_id, $fra, $til]);
$trening_tot = $trening_tot_stmt->fetch();

$siste_tr_stmt = $pdo->prepare(
    "SELECT t.dato, t.starttid, s.navn AS sted_navn, COUNT(d.id) AS ant
     FROM treninger t
     LEFT JOIN steder s ON s.id = t.sted_id
     LEFT JOIN deltakelse d ON d.trening_id = t.id
     WHERE t.lag_id = ? AND t.type = 'trening' AND t.dato BETWEEN ? AND ?
     GROUP BY t.id ORDER BY t.dato DESC LIMIT 10"
);
$siste_tr_stmt->execute([$lag_id, $fra, $til]);
$siste_treninger = $siste_tr_stmt->fetchAll();

// Spillere per posisjon
$pos_stmt = $pdo->prepare(
    "SELECT COALESCE(ls.posisjon1, '') AS posisjon, ls.spillerstatus, COUNT(*) AS antall
     FROM lag_spillere ls
     JOIN spillere s ON s.id = ls.spiller_id AND s.aktiv = 1
     WHERE ls.lag_id = ? AND ls.aktiv = 1 AND ls.spillerstatus IN ('lag', 'gjest')
     GROUP BY ls.posisjon1, ls.spillerstatus"
);
$pos_stmt->execute([$lag_id]);
$per_posisjon = [];
foreach ($pos_stmt->fetchAll() as $r) {
    $p = $r['posisjon'];
    if (!isset($per_posisjon[$p])) $per_posisjon[$p] = ['lag' => 0, 'gjest' => 0];
    $per_posisjon[$p][$r['spillerstatus']] = (int)$r['antall'];
}
uasort($per_posisjon, fn($a, $b) => ($b['lag'] + $b['gjest']) <=> ($a['lag'] + $a['gjest']));
if (isset($per_posisjon[''])) { $u = $per_posisjon['']; unset($per_posisjon['']); $per_posisjon[''] = $u; }

// Keeperstatistikk fra treninger (rekker-tabellen)
$keeper_stats_trening = [];
try {
    $kp_tr_stmt = $pdo->prepare("
        SELECT sub.spiller_id, sub.lag_id,
               s.visningsnavn, s.fornavn, s.etternavn,
               tr.lag_a_maal, tr.lag_b_maal
        FROM (
            SELECT MIN(r.keeper) AS spiller_id, r.trening_id, r.lag_id
            FROM rekker r
            JOIN treninger t ON t.id = r.trening_id
              AND t.lag_id = ? AND t.type = 'trening' AND t.dato BETWEEN ? AND ?
            WHERE r.keeper IS NOT NULL
            GROUP BY r.trening_id, r.lag_id
        ) sub
        JOIN spillere s ON s.id = sub.spiller_id
        JOIN lag_spillere ls ON ls.spiller_id = sub.spiller_id AND ls.lag_id = ? AND ls.aktiv = 1
        LEFT JOIN treningsresultat tr ON tr.trening_id = sub.trening_id
        ORDER BY sub.trening_id
    ");
    $kp_tr_stmt->execute([$lag_id, $fra, $til, $lag_id]);
    foreach ($kp_tr_stmt->fetchAll() as $r) {
        $sp_id = (int)$r['spiller_id'];
        if (!isset($keeper_stats_trening[$sp_id])) {
            $keeper_stats_trening[$sp_id] = [
                'id'               => $sp_id,
                'navn'             => $r['visningsnavn'] ?: trim($r['fornavn'] . ' ' . $r['etternavn']),
                'ant_treninger'    => 0,
                'ant_seire'        => 0,
                'ant_tap'          => 0,
                'ant_baklengsmaal' => 0,
            ];
        }
        $keeper_stats_trening[$sp_id]['ant_treninger']++;
        if ($r['lag_a_maal'] !== null) {
            $eget = (int)($r['lag_id'] == 1 ? $r['lag_a_maal'] : $r['lag_b_maal']);
            $mot  = (int)($r['lag_id'] == 1 ? $r['lag_b_maal'] : $r['lag_a_maal']);
            $keeper_stats_trening[$sp_id]['ant_baklengsmaal'] += $mot;
            if ($eget > $mot)     $keeper_stats_trening[$sp_id]['ant_seire']++;
            elseif ($eget < $mot) $keeper_stats_trening[$sp_id]['ant_tap']++;
        }
    }
    uasort($keeper_stats_trening, fn($a, $b) => $b['ant_treninger'] <=> $a['ant_treninger']);
} catch (Exception $e) {}

// ═══════════════════════════════════════════════════════════════════════════════
// FANE 3 – TRENING/KAMP fra kampsekretariat (ekskl. demo-kamper)
// Internkamper vises i Trening-fanen, eksterne kamper i Kamp-fanen
// ═══════════════════════════════════════════════════════════════════════════════
$ks_filter      = "(k.er_demo = 0 OR k.er_demo IS NULL) AND k.dato BETWEEN ? AND ? AND k.status = 'avsluttet'";
$ks_cond_intern = "(k.motstander IS NULL OR k.motstander IN ('','Intern'))";
$ks_cond_ekstern= "k.motstander IS NOT NULL AND k.motstander NOT IN ('','Intern')";
$ks_lag_a_navn  = innstilling('lag_a_navn', 'Lag A');
$ks_lag_b_navn  = innstilling('lag_b_navn', 'Lag B');

$stmt = $pdo->prepare("SELECT COUNT(*) FROM kampsekretariat_kamper k WHERE k.lag_id = ? AND $ks_filter AND $ks_cond_intern");
$stmt->execute([$lag_id, $fra, $til]);
$ant_ks_intern = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM kampsekretariat_kamper k WHERE k.lag_id = ? AND $ks_filter AND $ks_cond_ekstern");
$stmt->execute([$lag_id, $fra, $til]);
$ant_ks_ekstern = (int)$stmt->fetchColumn();

$ant_ks_kamper = $ant_ks_intern + $ant_ks_ekstern;

$stmt = $pdo->prepare("SELECT COUNT(*) FROM kampsekretariat_maal km JOIN kampsekretariat_kamper k ON k.id = km.kamp_id WHERE k.lag_id = ? AND $ks_filter AND $ks_cond_intern");
$stmt->execute([$lag_id, $fra, $til]);
$ant_ks_maal_intern = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM kampsekretariat_maal km JOIN kampsekretariat_kamper k ON k.id = km.kamp_id WHERE k.lag_id = ? AND $ks_filter AND $ks_cond_ekstern AND ((k.hjemme = 1 AND km.lag = 'hjemme') OR (k.hjemme = 0 AND km.lag = 'borte'))");
$stmt->execute([$lag_id, $fra, $til]);
$ant_ks_maal_ekstern = (int)$stmt->fetchColumn();

$ant_ks_maal = $ant_ks_maal_intern + $ant_ks_maal_ekstern;

// Alle kampresultater, splittet i PHP
$ks_res_stmt = $pdo->prepare(
    "SELECT k.dato, k.motstander, k.hjemme,
            SUM(CASE WHEN km.lag = 'hjemme' THEN 1 ELSE 0 END) AS hjemme_maal,
            SUM(CASE WHEN km.lag = 'borte'  THEN 1 ELSE 0 END) AS borte_maal
     FROM kampsekretariat_kamper k
     LEFT JOIN kampsekretariat_maal km ON km.kamp_id = k.id
     WHERE k.lag_id = ? AND $ks_filter
     GROUP BY k.id ORDER BY k.dato DESC"
);
$ks_res_stmt->execute([$lag_id, $fra, $til]);
$ks_resultater  = $ks_res_stmt->fetchAll();
$ks_res_intern  = array_values(array_filter($ks_resultater, fn($kr) => $kr['motstander'] === '' || $kr['motstander'] === 'Intern'));
$ks_res_ekstern = array_values(array_filter($ks_resultater, fn($kr) => $kr['motstander'] !== '' && $kr['motstander'] !== 'Intern'));

$ks_seire = $ks_tap = $ks_uavgjort = 0;
foreach ($ks_res_ekstern as $kr) {
    $hjemme_er_vi = (bool)$kr['hjemme'];
    $vaar = (int)($hjemme_er_vi ? $kr['hjemme_maal'] : $kr['borte_maal']);
    $mot  = (int)($hjemme_er_vi ? $kr['borte_maal']  : $kr['hjemme_maal']);
    if ($vaar > $mot)     $ks_seire++;
    elseif ($vaar < $mot) $ks_tap++;
    else                  $ks_uavgjort++;
}

// Spillerstatistikk – internkamper
$ks_sp_intern_stmt = $pdo->prepare("
    SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1,
        (SELECT COUNT(DISTINCT k2.id)
         FROM deltakelse d2
         JOIN kampsekretariat_kamper k2 ON k2.trening_id = d2.trening_id
         WHERE d2.spiller_id = s.id AND k2.lag_id = ?
           AND (k2.er_demo = 0 OR k2.er_demo IS NULL)
           AND k2.dato BETWEEN ? AND ? AND k2.status = 'avsluttet'
           AND (k2.motstander IS NULL OR k2.motstander IN ('','Intern'))) AS gp,
        SUM(CASE WHEN km.scorer_id  = s.id THEN 1 ELSE 0 END) AS ant_maal,
        SUM(CASE WHEN km.assist1_id = s.id THEN 1 ELSE 0 END) AS ant_assist1,
        SUM(CASE WHEN km.assist2_id = s.id THEN 1 ELSE 0 END) AS ant_assist2
    FROM spillere s
    JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
    LEFT JOIN kampsekretariat_maal km ON (km.scorer_id = s.id OR km.assist1_id = s.id OR km.assist2_id = s.id)
    LEFT JOIN kampsekretariat_kamper k ON k.id = km.kamp_id
        AND k.lag_id = ? AND (k.er_demo = 0 OR k.er_demo IS NULL)
        AND (k.motstander IS NULL OR k.motstander IN ('','Intern'))
        AND k.dato BETWEEN ? AND ? AND k.status = 'avsluttet'
    WHERE s.aktiv = 1 AND (km.id IS NULL OR k.id IS NOT NULL) GROUP BY s.id HAVING gp > 0
    ORDER BY (ant_maal + ant_assist1 + ant_assist2) DESC, ant_maal DESC
");
$ks_sp_intern_stmt->execute([$lag_id, $fra, $til, $lag_id, $lag_id, $fra, $til]);
$ks_spillere_intern = $ks_sp_intern_stmt->fetchAll();
if (!$er_admin && $skjulte_ids) {
    $ks_spillere_intern = array_values(array_filter($ks_spillere_intern, fn($sp) => !in_array((int)$sp['id'], $skjulte_ids)));
}

// Spillerstatistikk – eksterne kamper
$ks_sp_ekstern_stmt = $pdo->prepare("
    SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1,
        (SELECT COUNT(DISTINCT k2.id)
         FROM deltakelse d2
         JOIN kampsekretariat_kamper k2 ON k2.trening_id = d2.trening_id
         WHERE d2.spiller_id = s.id AND k2.lag_id = ?
           AND (k2.er_demo = 0 OR k2.er_demo IS NULL)
           AND k2.dato BETWEEN ? AND ? AND k2.status = 'avsluttet'
           AND k2.motstander IS NOT NULL AND k2.motstander NOT IN ('','Intern')) AS gp,
        SUM(CASE WHEN km.scorer_id  = s.id THEN 1 ELSE 0 END) AS ant_maal,
        SUM(CASE WHEN km.assist1_id = s.id THEN 1 ELSE 0 END) AS ant_assist1,
        SUM(CASE WHEN km.assist2_id = s.id THEN 1 ELSE 0 END) AS ant_assist2
    FROM spillere s
    JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
    LEFT JOIN kampsekretariat_maal km ON (km.scorer_id = s.id OR km.assist1_id = s.id OR km.assist2_id = s.id)
    LEFT JOIN kampsekretariat_kamper k ON k.id = km.kamp_id
        AND k.lag_id = ? AND (k.er_demo = 0 OR k.er_demo IS NULL)
        AND k.motstander IS NOT NULL AND k.motstander NOT IN ('','Intern')
        AND ((k.hjemme = 1 AND km.lag = 'hjemme') OR (k.hjemme = 0 AND km.lag = 'borte'))
        AND k.dato BETWEEN ? AND ? AND k.status = 'avsluttet'
    WHERE s.aktiv = 1 AND (km.id IS NULL OR k.id IS NOT NULL) GROUP BY s.id HAVING gp > 0
    ORDER BY (ant_maal + ant_assist1 + ant_assist2) DESC, ant_maal DESC
");
$ks_sp_ekstern_stmt->execute([$lag_id, $fra, $til, $lag_id, $lag_id, $fra, $til]);
$ks_spillere_ekstern = $ks_sp_ekstern_stmt->fetchAll();
if (!$er_admin && $skjulte_ids) {
    $ks_spillere_ekstern = array_values(array_filter($ks_spillere_ekstern, fn($sp) => !in_array((int)$sp['id'], $skjulte_ids)));
}

// Bakoverkompatibilitet: behold $ks_spillere for evt. annen bruk
$ks_spillere = $ks_spillere_intern;

// +/- og V/T per spiller fra deltakelse (bare eksterne kamper)
$gp_wl_stmt = $pdo->prepare("
    SELECT d.spiller_id,
        SUM(CASE WHEN (k.motstander IS NULL OR k.motstander IN ('','Intern')) THEN 0
                 WHEN (k.hjemme = 1 AND COALESCE(g.hjemme,0) > COALESCE(g.borte,0))
                   OR (k.hjemme = 0 AND COALESCE(g.borte,0)  > COALESCE(g.hjemme,0)) THEN 1 ELSE 0 END) AS ant_seire,
        SUM(CASE WHEN (k.motstander IS NULL OR k.motstander IN ('','Intern')) THEN 0
                 WHEN (k.hjemme = 1 AND COALESCE(g.hjemme,0) < COALESCE(g.borte,0))
                   OR (k.hjemme = 0 AND COALESCE(g.borte,0)  < COALESCE(g.hjemme,0)) THEN 1 ELSE 0 END) AS ant_tap,
        SUM(CASE WHEN (k.motstander IS NULL OR k.motstander IN ('','Intern')) THEN 0
                 ELSE CASE WHEN k.hjemme = 1
                           THEN COALESCE(g.hjemme,0) - COALESCE(g.borte,0)
                           ELSE COALESCE(g.borte,0)  - COALESCE(g.hjemme,0) END END) AS plusminus
    FROM deltakelse d
    JOIN treninger tr ON tr.id = d.trening_id AND tr.lag_id = ?
    JOIN kampsekretariat_kamper k ON k.trening_id = tr.id
        AND k.lag_id = ? AND (k.er_demo = 0 OR k.er_demo IS NULL)
        AND k.dato BETWEEN ? AND ? AND k.status = 'avsluttet'
    LEFT JOIN (
        SELECT kamp_id,
            SUM(CASE WHEN lag = 'hjemme' THEN 1 ELSE 0 END) AS hjemme,
            SUM(CASE WHEN lag = 'borte'  THEN 1 ELSE 0 END) AS borte
        FROM kampsekretariat_maal GROUP BY kamp_id
    ) g ON g.kamp_id = k.id
    GROUP BY d.spiller_id
");
$gp_wl_stmt->execute([$lag_id, $lag_id, $fra, $til]);
$gp_wl_map = [];
foreach ($gp_wl_stmt->fetchAll() as $row) {
    $gp_wl_map[(int)$row['spiller_id']] = $row;
}

// +/- for interne kamper via rekker-unpivot
$int_wl_map = [];
try {
    $int_wl_stmt = $pdo->prepare("
        SELECT ra.sp_id,
            SUM(CASE WHEN (ra.lag_id = 1 AND COALESCE(res.lag_a_maal,0) > COALESCE(res.lag_b_maal,0))
                      OR (ra.lag_id = 2 AND COALESCE(res.lag_b_maal,0) > COALESCE(res.lag_a_maal,0)) THEN 1 ELSE 0 END) AS int_seire,
            SUM(CASE WHEN (ra.lag_id = 1 AND COALESCE(res.lag_a_maal,0) < COALESCE(res.lag_b_maal,0))
                      OR (ra.lag_id = 2 AND COALESCE(res.lag_b_maal,0) < COALESCE(res.lag_a_maal,0)) THEN 1 ELSE 0 END) AS int_tap,
            SUM(CASE WHEN ra.lag_id = 1
                     THEN COALESCE(res.lag_a_maal,0) - COALESCE(res.lag_b_maal,0)
                     ELSE COALESCE(res.lag_b_maal,0) - COALESCE(res.lag_a_maal,0) END) AS int_pm
        FROM (
            SELECT MIN(r2.lag_id) AS lag_id, r2.trening_id, r2.sp_id FROM (
                SELECT trening_id, lag_id, keeper      AS sp_id FROM rekker WHERE keeper IS NOT NULL
                UNION ALL SELECT trening_id, lag_id, venstre_back FROM rekker WHERE venstre_back IS NOT NULL
                UNION ALL SELECT trening_id, lag_id, hoeyre_back  FROM rekker WHERE hoeyre_back IS NOT NULL
                UNION ALL SELECT trening_id, lag_id, venstre_wing FROM rekker WHERE venstre_wing IS NOT NULL
                UNION ALL SELECT trening_id, lag_id, senter       FROM rekker WHERE senter IS NOT NULL
                UNION ALL SELECT trening_id, lag_id, hoeyre_wing  FROM rekker WHERE hoeyre_wing IS NOT NULL
            ) r2 GROUP BY r2.trening_id, r2.sp_id
        ) ra
        JOIN treninger tr ON tr.id = ra.trening_id AND tr.lag_id = ? AND tr.dato BETWEEN ? AND ?
        JOIN kampsekretariat_kamper k ON k.trening_id = tr.id AND k.lag_id = ?
            AND (k.motstander IS NULL OR k.motstander IN ('','Intern'))
            AND (k.er_demo = 0 OR k.er_demo IS NULL) AND k.status = 'avsluttet'
        LEFT JOIN treningsresultat res ON res.trening_id = tr.id
        GROUP BY ra.sp_id
    ");
    $int_wl_stmt->execute([$lag_id, $fra, $til, $lag_id]);
    foreach ($int_wl_stmt->fetchAll() as $row) {
        $int_wl_map[(int)$row['sp_id']] = $row;
    }
} catch (Exception $e) {}

// PIM-indeks fra ks_utvisninger (fylles etter $ks_utvisninger er hentet)
$pim_map = [];

// Keeperstatistikk fra ks
$keeper_stats = [];
try {
    $ks_kp_stmt = $pdo->prepare("
        SELECT
            s.id, s.visningsnavn, s.fornavn, s.etternavn,
            kk.lag, kk.tel_vinn_tap, kk.tel_baklengsmaal,
            (SELECT COUNT(*) FROM kampsekretariat_maal km WHERE km.kamp_id = kk.kamp_id AND km.lag != kk.lag) AS baklengsmaal_kamp,
            (SELECT COUNT(*) FROM kampsekretariat_maal km WHERE km.kamp_id = kk.kamp_id AND km.lag  = kk.lag) AS eget_maal_kamp
        FROM ks_keeper_kamper kk
        JOIN spillere s ON s.id = kk.spiller_id
        JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
        JOIN kampsekretariat_kamper k ON k.id = kk.kamp_id
        WHERE k.lag_id = ? AND (k.er_demo = 0 OR k.er_demo IS NULL)
          AND k.dato BETWEEN ? AND ? AND k.status = 'avsluttet'
        ORDER BY s.etternavn, s.fornavn, k.dato
    ");
    $ks_kp_stmt->execute([$lag_id, $lag_id, $fra, $til]);
    foreach ($ks_kp_stmt->fetchAll() as $r) {
        $sp_id = (int)$r['id'];
        if (!isset($keeper_stats[$sp_id])) {
            $keeper_stats[$sp_id] = [
                'id'               => $sp_id,
                'navn'             => $r['visningsnavn'] ?: trim($r['fornavn'] . ' ' . $r['etternavn']),
                'ant_kamper'       => 0,
                'ant_seire'        => 0,
                'ant_tap'          => 0,
                'ant_baklengsmaal' => 0,
            ];
        }
        $keeper_stats[$sp_id]['ant_kamper']++;
        if ((int)$r['tel_baklengsmaal']) {
            $keeper_stats[$sp_id]['ant_baklengsmaal'] += (int)$r['baklengsmaal_kamp'];
        }
        if ((int)$r['tel_vinn_tap']) {
            $eget = (int)$r['eget_maal_kamp'];
            $mot  = (int)$r['baklengsmaal_kamp'];
            if ($eget > $mot)     $keeper_stats[$sp_id]['ant_seire']++;
            elseif ($eget < $mot) $keeper_stats[$sp_id]['ant_tap']++;
        }
    }
    uasort($keeper_stats, fn($a, $b) => $b['ant_kamper'] <=> $a['ant_kamper']);
} catch (Exception $e) {}

// Utvisninger per spiller fra ks
$ks_utv_stmt = $pdo->prepare("
    SELECT
        s.id, s.fornavn, s.etternavn, s.visningsnavn,
        COUNT(*) AS ant_utv,
        SUM(CASE WHEN u.varighet_type = 'match' THEN 1 ELSE 0 END) AS ant_match,
        SUM(CASE WHEN u.varighet_type NOT IN ('match','dobbel_3_9') THEN CAST(u.varighet_min AS INTEGER) ELSE 0 END) AS tot_min
    FROM spillere s
    JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
    JOIN kampsekretariat_utvisninger u ON u.spiller_id = s.id
    JOIN kampsekretariat_kamper k ON k.id = u.kamp_id
        AND k.lag_id = ? AND (k.er_demo = 0 OR k.er_demo IS NULL)
        AND k.dato BETWEEN ? AND ? AND k.status = 'avsluttet'
    WHERE s.aktiv = 1
    GROUP BY s.id
    ORDER BY ant_utv DESC
");
$ks_utv_stmt->execute([$lag_id, $lag_id, $fra, $til]);
$ks_utvisninger = $ks_utv_stmt->fetchAll();

// PIM-indeks: spiller_id → straffeминutter
foreach ($ks_utvisninger as $uu) {
    $pim_map[(int)$uu['id']] = (int)$uu['tot_min'];
}

// ═══════════════════════════════════════════════════════════════════════════════
// FANE 4 – BESØK (admin)
// ═══════════════════════════════════════════════════════════════════════════════
$besok_data = $topp_sider = $innlogg_data = [];
$ant_unike_brukere = 0;
if ($er_admin) {
    try {
        // Sidevisninger per dag siste 30 dager
        $besok_stmt = $pdo->prepare(
            "SELECT date(tidspunkt) AS dag, COUNT(*) AS ant
             FROM sidevisninger
             WHERE lag_id = ? AND tidspunkt >= date('now', '-30 days')
             GROUP BY dag ORDER BY dag"
        );
        $besok_stmt->execute([$lag_id]);
        $besok_data = $besok_stmt->fetchAll();

        // Topp sider
        $topp_stmt = $pdo->prepare(
            "SELECT rute, COUNT(*) AS ant
             FROM sidevisninger
             WHERE lag_id = ? AND tidspunkt >= date('now', '-30 days')
             GROUP BY rute ORDER BY ant DESC LIMIT 10"
        );
        $topp_stmt->execute([$lag_id]);
        $topp_sider = $topp_stmt->fetchAll();

        // Unike brukere siste 30 dager
        $unike_stmt = $pdo->prepare(
            "SELECT COUNT(DISTINCT bruker_id) FROM sidevisninger
             WHERE lag_id = ? AND tidspunkt >= date('now', '-30 days') AND bruker_id IS NOT NULL"
        );
        $unike_stmt->execute([$lag_id]);
        $ant_unike_brukere = (int)$unike_stmt->fetchColumn();

        // Innlogginger per dag (passord_tokens type reset brukes ikke her; bruk sidevisninger med rute logg-inn)
        $innlogg_stmt = $pdo->prepare(
            "SELECT date(tidspunkt) AS dag, COUNT(DISTINCT bruker_id) AS ant
             FROM sidevisninger
             WHERE lag_id = ? AND rute = '' AND tidspunkt >= date('now', '-30 days')
             GROUP BY dag ORDER BY dag"
        );
        $innlogg_stmt->execute([$lag_id]);
        $innlogg_data = $innlogg_stmt->fetchAll();
    } catch (Exception $e) {}
}

// ═══════════════════════════════════════════════════════════════════════════════
// FANE 5 – BRUK (superadmin)
// ═══════════════════════════════════════════════════════════════════════════════
$alle_lag_bruk = [];
if ($er_superadmin) {
    try {
        $bruk_stmt = db()->query(
            "SELECT l.navn, l.slug, l.id,
                    (SELECT COUNT(*) FROM lag_spillere ls WHERE ls.lag_id = l.id AND ls.aktiv = 1) AS ant_spillere,
                    (SELECT COUNT(*) FROM treninger WHERE lag_id = l.id AND dato >= date('now','-30 days')) AS treninger_30d,
                    (SELECT COUNT(*) FROM sidevisninger sv WHERE sv.lag_id = l.id AND sv.tidspunkt >= date('now','-30 days')) AS visninger_30d,
                    (SELECT COUNT(DISTINCT sv.bruker_id) FROM sidevisninger sv WHERE sv.lag_id = l.id AND sv.tidspunkt >= date('now','-7 days')) AS aktive_7d
             FROM lag l WHERE l.aktiv = 1 ORDER BY visninger_30d DESC"
        );
        $alle_lag_bruk = $bruk_stmt->fetchAll();
    } catch (Exception $e) {}
}

$sidetittel = t('statistikk_tittel');
require __DIR__ . '/../../../includes/header.php';

// Hjelpefunksjon: SVG søylediagram
function svg_bars(array $data, string $key_label, string $key_val, int $h = 160, string $farge = 'var(--farge-primaer)'): string {
    if (!$data) return '<p style="color:var(--gra-500);font-size:0.9rem">Ingen data.</p>';
    $maks = max(array_column($data, $key_val)) ?: 1;
    $n    = count($data);
    $w    = max(400, $n * 36);
    $pad  = 40;
    $bar_w = max(16, min(40, (int)(($w - $pad * 2) / $n) - 4));
    $out  = "<svg viewBox='0 0 {$w} " . ($h + $pad + 20) . "' style='width:100%;height:auto;display:block'>";
    foreach ($data as $i => $r) {
        $val    = (float)$r[$key_val];
        $bar_h  = $maks > 0 ? (int)(($val / $maks) * $h) : 0;
        $x      = (int)($pad + $i * (($w - $pad * 2) / $n) + (($w - $pad * 2) / $n - $bar_w) / 2);
        $y      = $h - $bar_h + 4;
        $label  = htmlspecialchars($r[$key_label], ENT_QUOTES);
        if ($bar_h > 0) {
            $out .= "<rect x='{$x}' y='{$y}' width='{$bar_w}' height='{$bar_h}' fill='{$farge}' rx='3'/>";
        }
        if ($val > 0) {
            $lx = $x + (int)($bar_w / 2);
            $out .= "<text x='{$lx}' y='" . ($y - 4) . "' text-anchor='middle' font-size='11' fill='var(--gra-700)'>{$val}</text>";
        }
        // X-label (rotert)
        $lx = $x + (int)($bar_w / 2);
        $out .= "<text x='{$lx}' y='" . ($h + $pad - 2) . "' text-anchor='end' font-size='10' fill='var(--gra-500)' transform='rotate(-35,{$lx}," . ($h + $pad - 2) . ")'>{$label}</text>";
    }
    $out .= '</svg>';
    return $out;
}
?>
<div class="side-innhold<?= $er_admin ? ' side-innhold--bred' : '' ?>">
<?php if ($er_admin): ?>
<div class="admin-layout">
    <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
    <div>
<?php endif; ?>

<div class="sidetopp" style="flex-wrap:wrap;gap:0.5rem">
    <div style="display:flex;align-items:center;gap:0.6rem">
        <img src="<?= asset_url('public/img/vp-logo.svg') ?>?v=<?= APP_VERSION ?>" alt="VP" style="width:34px;height:34px;flex-shrink:0">
        <h1 class="sidetopp__tittel" style="margin:0">Veteran prospects</h1>
    </div>
    <div style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap">
        <?php if (!empty($alle_sesonger)): ?>
        <form method="GET" action="" style="display:flex;gap:0.5rem;align-items:center">
            <label style="font-size:0.85rem;color:var(--gra-600)"><?= h(t('sesong')) ?>:</label>
            <select name="sesong" onchange="this.form.submit()" style="font-size:0.85rem;padding:0.3rem 0.5rem">
                <?php foreach ($alle_sesonger as $s): ?>
                <option value="<?= $s['id'] ?>" <?= (int)$s['id'] === (int)($sesong['id'] ?? 0) ? 'selected' : '' ?>>
                    <?= h($s['navn']) ?><?= $s['aktiv'] ? ' ' . h(t('aktiv_parentes')) : '' ?>
                </option>
                <?php endforeach; ?>
            </select>
            <input type="hidden" name="fane" value="<?= h($aktiv_fane) ?>">
        </form>
        <?php endif; ?>
        <?php if ($er_admin): ?>
        <a href="<?= url('admin/sesonger') ?>" class="knapp knapp--sekunder knapp--liten"><?= h(t('administrer_sesonger')) ?></a>
        <?php endif; ?>
    </div>
</div>

<!-- Fanemeny -->
<div class="fane-nav" style="display:flex;gap:0;border-bottom:2px solid var(--gra-200);margin-bottom:1.5rem;overflow-x:auto;scrollbar-width:none;-ms-overflow-style:none">
    <?php
    $faner = ['oppmoete' => t('fane_oppmoete'), 'trening' => t('trening'), 'kamp' => t('kamp_type')];
    if ($er_admin)      $faner['besok'] = t('fane_besok');
    if ($er_superadmin) $faner['bruk']  = t('fane_bruk');
    foreach ($faner as $_fane_id => $navn):
    ?>
    <button class="fane-knapp<?= $aktiv_fane === $_fane_id ? ' fane-knapp--aktiv' : '' ?>"
            data-fane="<?= $_fane_id ?>"><?= h($navn) ?></button>
    <?php endforeach; ?>
</div>

<!-- ══ FANE: OPPMØTE ═════════════════════════════════════════════════════════ -->
<div id="fane-oppmoete" class="fane-innhold" <?= $aktiv_fane !== 'oppmoete' ? 'hidden' : '' ?>>

    <div class="statistikk-rad" style="margin-bottom:1.5rem">
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= $tot_treninger ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('treninger_i_sesongen')) ?></span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= count($oppmoete_alle) ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('aktive_spillere')) ?></span>
        </div>
        <?php
        $snitt_oppm = $tot_treninger > 0 && count($oppmoete_alle) > 0
            ? round(array_sum(array_column($oppmoete_alle, 'ant_deltatt')) / count($oppmoete_alle), 1) : 0;
        ?>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= number_format($snitt_oppm, 1, ',', '') ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('snitt_treninger_per_sp')) ?></span>
        </div>
    </div>

    <!-- Fremmøte per spiller -->
    <div style="margin-bottom:1.5rem">
        <div class="kort">
            <div class="kort__tittel"><?= h(t('fremmote_per_spiller')) ?></div>
            <?php if (empty($oppmoete)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_data')) ?></p>
            <?php else: ?>
            <div style="margin-top:0.75rem;display:flex;flex-direction:column;gap:0.4rem">
                <?php foreach ($oppmoete as $sp):
                    $pct = $tot_treninger > 0 ? round(($sp['ant_deltatt'] / $tot_treninger) * 100) : 0;
                    $navn = h($sp['visningsnavn'] ?: $sp['fornavn'] . ' ' . $sp['etternavn']);
                    $farge = $pct >= 80 ? 'var(--farge-ok,#1a7a4a)' : ($pct >= 50 ? 'var(--farge-primaer)' : 'var(--farge-adv,#b7791f)');
                    $er_sp_skjult = $er_admin && in_array((int)$sp['id'], $skjulte_ids);
                ?>
                <div style="display:flex;align-items:center;gap:0.6rem;font-size:0.85rem">
                    <span style="min-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= $navn ?><?php if ($er_sp_skjult): ?>&nbsp;<span style="font-size:0.7rem" title="Skjult fra statistikk">🔒</span><?php endif; ?></span>
                    <div style="flex:1;background:var(--gra-100);border-radius:3px;height:14px;overflow:hidden">
                        <div style="width:<?= $pct ?>%;background:<?= $farge ?>;height:100%;border-radius:3px;transition:width 0.3s"></div>
                    </div>
                    <span style="min-width:60px;text-align:right;color:var(--gra-600)"><?= $sp['ant_deltatt'] ?>/<?= $tot_treninger ?> (<?= $pct ?>%)</span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Fremmøte per måned -->
        <div class="kort" style="margin-top:1.5rem">
            <div class="kort__tittel"><?= h(t('deltakere_per_maaned')) ?></div>
            <?php if (empty($mnd_data)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_data')) ?></p>
            <?php else:
                $mnd_chart = array_map(function($r) {
                    return ['label' => date('M', strtotime($r['mnd'].'-01')), 'val' => $r['ant_treninger'] > 0 ? round($r['ant_deltakelser'] / $r['ant_treninger'], 1) : 0];
                }, $mnd_data);
            ?>
            <div style="margin-top:0.75rem"><?= svg_bars($mnd_chart, 'label', 'val', 140) ?></div>
            <p style="font-size:0.75rem;color:var(--gra-500);margin-top:0.25rem"><?= h(t('snitt_deltakere_forklaring')) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Kampoppmøte -->
    <?php if ($tot_kamper > 0 || !empty($kamp_oppmoete)): ?>
    <div>
        <h2 class="seksjonstittel" style="margin-bottom:0.75rem"><?= h(t('kampoppmoete')) ?></h2>
        <div class="statistikk-rad" style="margin-bottom:1rem">
            <div class="statistikk-kort">
                <span class="statistikk-kort__tall"><?= $tot_kamper ?></span>
                <span class="statistikk-kort__etikett"><?= h(t('kamper_i_sesongen')) ?></span>
            </div>
            <?php if ($tot_kamper > 0 && count($kamp_oppmoete_alle) > 0): ?>
            <div class="statistikk-kort">
                <?php $snitt_kamp_opp = round(array_sum(array_column($kamp_oppmoete_alle, 'ant_deltatt')) / count($kamp_oppmoete_alle), 1); ?>
                <span class="statistikk-kort__tall"><?= number_format($snitt_kamp_opp, 1, ',', '') ?></span>
                <span class="statistikk-kort__etikett"><?= h(t('snitt_kamper_per_sp')) ?></span>
            </div>
            <?php endif; ?>
        </div>
        <div class="kort">
            <div class="kort__tittel"><?= h(t('kampfremmote_per_spiller')) ?></div>
            <?php if (empty($kamp_oppmoete)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_data')) ?></p>
            <?php else: ?>
            <div style="margin-top:0.75rem;display:flex;flex-direction:column;gap:0.4rem">
                <?php foreach ($kamp_oppmoete as $sp):
                    $pct = $tot_kamper > 0 ? round(($sp['ant_deltatt'] / $tot_kamper) * 100) : 0;
                    $navn = h($sp['visningsnavn'] ?: $sp['fornavn'] . ' ' . $sp['etternavn']);
                    $farge = $pct >= 80 ? 'var(--farge-ok,#1a7a4a)' : ($pct >= 50 ? 'var(--farge-primaer)' : 'var(--farge-adv,#b7791f)');
                    $er_sp_skjult = $er_admin && in_array((int)$sp['id'], $skjulte_ids);
                ?>
                <div style="display:flex;align-items:center;gap:0.6rem;font-size:0.85rem">
                    <span style="min-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= $navn ?><?php if ($er_sp_skjult): ?>&nbsp;<span style="font-size:0.7rem" title="Skjult fra statistikk">🔒</span><?php endif; ?></span>
                    <div style="flex:1;background:var(--gra-100);border-radius:3px;height:14px;overflow:hidden">
                        <div style="width:<?= $pct ?>%;background:<?= $farge ?>;height:100%;border-radius:3px;transition:width 0.3s"></div>
                    </div>
                    <span style="min-width:60px;text-align:right;color:var(--gra-600)"><?= $sp['ant_deltatt'] ?>/<?= $tot_kamper ?> (<?= $pct ?>%)</span>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- ══ FANE: TRENING ══════════════════════════════════════════════════════════ -->
<div id="fane-trening" class="fane-innhold" <?= $aktiv_fane !== 'trening' ? 'hidden' : '' ?>>

    <div class="statistikk-rad" style="margin-bottom:1.5rem">
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= (int)$trening_tot['ant_treninger'] ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('treningsoekter')) ?></span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= number_format((float)$trening_tot['snitt_deltakere'], 1, ',', '') ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('snitt_deltakere')) ?></span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= (int)$trening_tot['tot_deltakelser'] ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('totalt_deltakelser')) ?></span>
        </div>
    </div>

    <!-- Internkamp spillerstatistikk -->
    <?php if (!empty($ks_spillere_intern)): ?>
    <div class="kort">
        <div class="kort__tittel"><?= h(t('ks_intern_spillerstat')) ?></div>
        <div class="tabell-wrapper" style="margin-top:0.75rem">
            <table class="tabell tabell--kompakt tabell--sorterbar">
                <thead>
                    <tr>
                        <th>#</th>
                        <th data-col="1"><?= h(t('spiller')) ?></th>
                        <th data-col="2" title="Kamper spilt">GP</th>
                        <th data-col="3" title="Mål" class="stat-abs-kol"><?= h(t('maal_header')) ?></th>
                        <th data-col="4" title="Mål per kamp" class="stat-gp-kol">/GP</th>
                        <th data-col="5" title="Assists" class="stat-abs-kol"><?= h(t('ast_header')) ?></th>
                        <th data-col="6" title="Assists per kamp" class="stat-gp-kol">/GP</th>
                        <th data-col="7" title="Poeng" class="stat-abs-kol"><?= h(t('poeng_header')) ?></th>
                        <th data-col="8" title="Poeng per kamp" class="stat-gp-kol">/GP</th>
                        <th data-col="9" title="Straffeминutter">PIM</th>
                        <th data-col="10" title="Vinn-Tap">V-T</th>
                        <th data-col="11" title="Pluss/minus">+/-</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ks_spillere_intern as $i => $sp):
                        $gp_sp    = (int)($sp['gp'] ?? 0);
                        $g_sp     = (int)$sp['ant_maal'];
                        $a_sp     = (int)$sp['ant_assist1'] + (int)$sp['ant_assist2'];
                        $pts_sp   = $g_sp + $a_sp;
                        $pim_sp   = $pim_map[(int)$sp['id']] ?? 0;
                        $int_wl   = $int_wl_map[(int)$sp['id']] ?? [];
                        $seire    = (int)($int_wl['int_seire'] ?? 0);
                        $tap_sp   = (int)($int_wl['int_tap']   ?? 0);
                        $pm       = (int)($int_wl['int_pm']    ?? 0);
                        $pm_farge = $pm > 0 ? 'var(--farge-ok,#1a7a4a)' : ($pm < 0 ? 'var(--farge-feil,#c0392b)' : 'var(--gra-500)');
                        $g_per_gp   = ($gp_sp > 0 && $g_sp   > 0) ? round($g_sp   / $gp_sp, 4) : -1;
                        $a_per_gp   = ($gp_sp > 0 && $a_sp   > 0) ? round($a_sp   / $gp_sp, 4) : -1;
                        $pts_per_gp = ($gp_sp > 0 && $pts_sp > 0) ? round($pts_sp / $gp_sp, 4) : -1;
                        $er_sp_skjult = $er_admin && in_array((int)$sp['id'], $skjulte_ids);
                    ?>
                    <tr>
                        <td style="color:var(--gra-500)"><?= $i + 1 ?></td>
                        <td><strong><?= h($sp['visningsnavn'] ?: $sp['fornavn'] . ' ' . $sp['etternavn']) ?></strong><?php if ($er_sp_skjult): ?>&nbsp;<span style="font-size:0.7rem" title="Skjult fra statistikk">🔒</span><?php endif; ?></td>
                        <td data-sort="<?= $gp_sp ?>"><?= $gp_sp ?: '–' ?></td>
                        <td data-sort="<?= $g_sp ?>" class="stat-abs-kol" style="font-weight:600"><?= $g_sp ?: '–' ?></td>
                        <td data-sort="<?= $g_per_gp ?>" class="stat-gp-kol"><?= ($gp_sp > 0 && $g_sp > 0) ? number_format($g_sp/$gp_sp, 2, '.', '') : '–' ?></td>
                        <td data-sort="<?= $a_sp ?>" class="stat-abs-kol"><?= $a_sp ?: '–' ?></td>
                        <td data-sort="<?= $a_per_gp ?>" class="stat-gp-kol"><?= ($gp_sp > 0 && $a_sp > 0) ? number_format($a_sp/$gp_sp, 2, '.', '') : '–' ?></td>
                        <td data-sort="<?= $pts_sp ?>" class="stat-abs-kol" style="font-weight:700;color:var(--farge-primaer)"><?= $pts_sp ?: '–' ?></td>
                        <td data-sort="<?= $pts_per_gp ?>" class="stat-gp-kol"><?= ($gp_sp > 0 && $pts_sp > 0) ? number_format($pts_sp/$gp_sp, 2, '.', '') : '–' ?></td>
                        <td data-sort="<?= $pim_sp ?>" style="color:var(--gra-600)"><?= $pim_sp ?: '–' ?></td>
                        <td data-sort="<?= $seire ?>"><?= ($seire || $tap_sp) ? "{$seire}-{$tap_sp}" : '–' ?></td>
                        <td data-sort="<?= $pm ?>" style="font-weight:600;color:<?= $pm_farge ?>"><?= $pm > 0 ? "+{$pm}" : ($pm < 0 ? $pm : '–') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Treningsliste -->
    <div class="kort" style="margin-top:1.5rem">
        <div class="kort__tittel"><?= h(t('treningsoversikt_siste10')) ?></div>
        <?php if (empty($siste_treninger)): ?>
            <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_treninger_reg')) ?></p>
        <?php else: ?>
        <div class="tabell-wrapper" style="margin-top:0.75rem">
            <table class="tabell tabell--kompakt">
                <thead><tr><th><?= h(t('dato')) ?></th><th><?= h(t('sted')) ?></th><th><?= h(t('deltakere')) ?></th></tr></thead>
                <tbody>
                    <?php foreach ($siste_treninger as $t): ?>
                    <tr>
                        <td><?= h(dato_no($t['dato'])) ?></td>
                        <td><?= $t['sted_navn'] ? h($t['sted_navn']) : '<span style="color:var(--gra-400)">–</span>' ?></td>
                        <td><strong><?= (int)$t['ant'] ?></strong></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Keeperstatistikk treninger -->
    <?php if (!empty($keeper_stats_trening)): ?>
    <div class="kort" style="margin-top:1.5rem">
        <div class="kort__tittel"><?= h(t('ks_keeperstat')) ?></div>
        <div class="tabell-wrapper" style="margin-top:0.75rem">
            <table class="tabell tabell--kompakt">
                <thead><tr>
                    <th>#</th>
                    <th><?= h(t('spiller')) ?></th>
                    <th title="<?= h(t('treningsoekter')) ?>">K</th>
                    <th title="<?= h(t('ks_seire_tap')) ?>"><?= h(t('ks_seire_abr')) ?></th>
                    <th title="<?= h(t('ks_seire_tap')) ?>"><?= h(t('ks_tap_abr')) ?></th>
                    <th title="Baklengsmål"><?= h(t('ks_baklengsmaal_abr')) ?></th>
                </tr></thead>
                <tbody>
                    <?php foreach (array_values($keeper_stats_trening) as $i => $kp): ?>
                    <tr>
                        <td style="color:var(--gra-500)"><?= $i + 1 ?></td>
                        <td><strong><?= h($kp['navn']) ?></strong></td>
                        <td><?= (int)$kp['ant_treninger'] ?></td>
                        <td style="color:var(--farge-ok,#1a7a4a);font-weight:600"><?= (int)$kp['ant_seire'] ?: '–' ?></td>
                        <td style="color:var(--farge-feil,#c0392b)"><?= (int)$kp['ant_tap'] ?: '–' ?></td>
                        <td style="font-weight:600"><?= (int)$kp['ant_baklengsmaal'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p style="font-size:0.75rem;color:var(--gra-500);margin-top:0.5rem"><?= h(t('trening_keeperstat_tips')) ?></p>
    </div>
    <?php endif; ?>

    <!-- Internkamp kampresultater -->
    <?php if (!empty($ks_res_intern)): ?>
    <div class="kort" style="margin-top:1.5rem">
        <div class="kort__tittel"><?= h(t('ks_intern_resultater')) ?></div>
        <div class="tabell-wrapper" style="margin-top:0.75rem">
            <table class="tabell tabell--kompakt">
                <thead><tr>
                    <th><?= h(t('dato')) ?></th>
                    <th><?= h($ks_lag_a_navn) ?></th>
                    <th><?= h($ks_lag_b_navn) ?></th>
                </tr></thead>
                <tbody>
                    <?php foreach ($ks_res_intern as $kr):
                        $a_maal = (int)$kr['hjemme_maal'];
                        $b_maal = (int)$kr['borte_maal'];
                    ?>
                    <tr>
                        <td><?= h(dato_no($kr['dato'])) ?></td>
                        <td style="font-weight:600<?= $a_maal > $b_maal ? ';color:var(--farge-ok,#1a7a4a)' : ($a_maal < $b_maal ? ';color:var(--farge-feil,#c0392b)' : '') ?>"><?= $a_maal ?></td>
                        <td style="font-weight:600<?= $b_maal > $a_maal ? ';color:var(--farge-ok,#1a7a4a)' : ($b_maal < $a_maal ? ';color:var(--farge-feil,#c0392b)' : '') ?>"><?= $b_maal ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

</div>

<!-- ══ FANE: KAMP ══════════════════════════════════════════════════════════════ -->
<div id="fane-kamp" class="fane-innhold" <?= $aktiv_fane !== 'kamp' ? 'hidden' : '' ?>>

    <?php if ($ant_ks_ekstern === 0): ?>
        <div class="melding melding--info"><?= h(t('ks_ingen_kamper')) ?></div>
    <?php else: ?>

    <div class="statistikk-rad" style="margin-bottom:1.5rem">
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= $ant_ks_ekstern ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('ks_kamper_avsluttet')) ?></span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= $ant_ks_maal_ekstern ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('ks_maal_scoret')) ?></span>
        </div>
    </div>

    <!-- Kampresultater -->
    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel"><?= h(t('kampresultater')) ?></div>
        <div class="tabell-wrapper" style="margin-top:0.75rem">
            <table class="tabell tabell--kompakt">
                <thead><tr>
                    <th><?= h(t('dato')) ?></th>
                    <th><?= h(t('mot')) ?></th>
                    <th><?= h(t('ks_res_vaar')) ?></th>
                    <th><?= h(t('ks_res_mot')) ?></th>
                </tr></thead>
                <tbody>
                    <?php foreach ($ks_res_ekstern as $kr):
                        $hjemme_er_vi = (bool)$kr['hjemme'];
                        $vaar = (int)($hjemme_er_vi ? $kr['hjemme_maal'] : $kr['borte_maal']);
                        $mot  = (int)($hjemme_er_vi ? $kr['borte_maal']  : $kr['hjemme_maal']);
                        $seier = $vaar > $mot;
                        $tap_k = $vaar < $mot;
                    ?>
                    <tr>
                        <td><?= h(dato_no($kr['dato'])) ?></td>
                        <td><?= h($kr['motstander']) ?></td>
                        <td style="font-weight:600;color:<?= $seier ? 'var(--farge-ok,#1a7a4a)' : ($tap_k ? 'var(--farge-feil,#c0392b)' : 'var(--gra-700)') ?>"><?= $vaar ?></td>
                        <td style="color:var(--gra-600)"><?= $mot ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Spillerstatistikk -->
    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel"><?= h(t('toppscoreliste')) ?></div>
        <?php if (empty($ks_spillere_ekstern)): ?>
            <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_kampdata')) ?></p>
        <?php else: ?>
        <div class="tabell-wrapper" style="margin-top:0.75rem">
            <table class="tabell tabell--kompakt tabell--sorterbar">
                <thead>
                    <tr>
                        <th>#</th>
                        <th data-col="1"><?= h(t('spiller')) ?></th>
                        <th data-col="2" title="Kamper spilt">GP</th>
                        <th data-col="3" title="Mål"><?= h(t('maal_header')) ?></th>
                        <th data-col="4" title="Assists"><?= h(t('ast_header')) ?></th>
                        <th data-col="5" title="Poeng"><?= h(t('poeng_header')) ?></th>
                        <th data-col="6" title="Straffeминutter">PIM</th>
                        <th data-col="7" title="Seire-Tap">V-T</th>
                        <th data-col="8" title="Pluss/minus">+/-</th>
                        <th data-col="9" title="Mål per kamp">G/GP</th>
                        <th data-col="10" title="Poeng per kamp">P/GP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ks_spillere_ekstern as $i => $sp):
                        $gp_sp   = (int)($sp['gp'] ?? 0);
                        $g_sp    = (int)$sp['ant_maal'];
                        $a_sp    = (int)$sp['ant_assist1'] + (int)$sp['ant_assist2'];
                        $pts_sp  = $g_sp + $a_sp;
                        $pim_sp  = $pim_map[(int)$sp['id']] ?? 0;
                        $wl      = $gp_wl_map[(int)$sp['id']] ?? [];
                        $seire   = (int)($wl['ant_seire'] ?? 0);
                        $tap_sp  = (int)($wl['ant_tap']   ?? 0);
                        $pm      = (int)($wl['plusminus'] ?? 0);
                        $g_per_gp_v = $gp_sp > 0 ? round($g_sp / $gp_sp, 2) : null;
                        $p_per_gp_v = $gp_sp > 0 ? round($pts_sp / $gp_sp, 2) : null;
                        $g_per_gp = $g_per_gp_v !== null ? number_format($g_per_gp_v, 2, '.', '') : '–';
                        $p_per_gp = $p_per_gp_v !== null ? number_format($p_per_gp_v, 2, '.', '') : '–';
                        $pm_farge = $pm > 0 ? 'var(--farge-ok,#1a7a4a)' : ($pm < 0 ? 'var(--farge-feil,#c0392b)' : 'var(--gra-500)');
                        $er_sp_skjult = $er_admin && in_array((int)$sp['id'], $skjulte_ids);
                    ?>
                    <tr>
                        <td style="color:var(--gra-500)"><?= $i + 1 ?></td>
                        <td><strong><?= h($sp['visningsnavn'] ?: $sp['fornavn'] . ' ' . $sp['etternavn']) ?></strong><?php if ($er_sp_skjult): ?>&nbsp;<span style="font-size:0.7rem" title="Skjult fra statistikk">🔒</span><?php endif; ?></td>
                        <td data-sort="<?= $gp_sp ?>"><?= $gp_sp ?: '–' ?></td>
                        <td data-sort="<?= $g_sp ?>" style="font-weight:600"><?= $g_sp ?: '–' ?></td>
                        <td data-sort="<?= $a_sp ?>"><?= $a_sp ?: '–' ?></td>
                        <td data-sort="<?= $pts_sp ?>" style="font-weight:700;color:var(--farge-primaer)"><?= $pts_sp ?: '–' ?></td>
                        <td data-sort="<?= $pim_sp ?>" style="color:var(--gra-600)"><?= $pim_sp ?: '–' ?></td>
                        <td data-sort="<?= $seire ?>"><?= $seire || $tap_sp ? "{$seire}-{$tap_sp}" : '–' ?></td>
                        <td data-sort="<?= $pm ?>" style="font-weight:600;color:<?= $pm_farge ?>"><?= $pm > 0 ? "+{$pm}" : ($pm < 0 ? $pm : '–') ?></td>
                        <td data-sort="<?= $g_per_gp_v ?? -1 ?>" style="color:var(--gra-600);font-size:0.85rem"><?= $g_per_gp ?></td>
                        <td data-sort="<?= $p_per_gp_v ?? -1 ?>" style="color:var(--gra-600);font-size:0.85rem"><?= $p_per_gp ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- Utvisninger per spiller -->
    <?php if (!empty($ks_utvisninger)): ?>
    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel"><?= h(t('ks_utvisninger_tittel')) ?></div>
        <div class="tabell-wrapper" style="margin-top:0.75rem">
            <table class="tabell tabell--kompakt">
                <thead><tr>
                    <th>#</th><th><?= h(t('spiller')) ?></th>
                    <th title="Utvisninger"><?= h(t('ks_utvisninger_tittel')) ?></th>
                    <th title="Straffeминutter"><?= h(t('ks_min')) ?></th>
                    <th title="Matchstraff"><?= h(t('ks_matchstraff_abr')) ?></th>
                </tr></thead>
                <tbody>
                    <?php foreach ($ks_utvisninger as $i => $u): ?>
                    <tr>
                        <td style="color:var(--gra-500)"><?= $i + 1 ?></td>
                        <td><strong><?= h($u['visningsnavn'] ?: $u['fornavn'] . ' ' . $u['etternavn']) ?></strong></td>
                        <td style="font-weight:600"><?= (int)$u['ant_utv'] ?></td>
                        <td style="color:var(--gra-600)"><?= (int)$u['tot_min'] ?></td>
                        <td style="color:var(--farge-feil,#c0392b)"><?= (int)$u['ant_match'] ?: '–' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- Keeperstatistikk -->
    <?php if (!empty($keeper_stats)): ?>
    <div class="kort" style="margin-bottom:1.5rem">
        <div class="kort__tittel"><?= h(t('ks_keeperstat')) ?></div>
        <div class="tabell-wrapper" style="margin-top:0.75rem">
            <table class="tabell tabell--kompakt">
                <thead><tr>
                    <th>#</th>
                    <th><?= h(t('spiller')) ?></th>
                    <th title="<?= h(t('kamper')) ?>">K</th>
                    <th title="<?= h(t('ks_seire_tap')) ?>"><?= h(t('ks_seire_abr')) ?></th>
                    <th title="<?= h(t('ks_seire_tap')) ?>"><?= h(t('ks_tap_abr')) ?></th>
                    <th title="Baklengsmål"><?= h(t('ks_baklengsmaal_abr')) ?></th>
                </tr></thead>
                <tbody>
                    <?php foreach (array_values($keeper_stats) as $i => $kp): ?>
                    <tr>
                        <td style="color:var(--gra-500)"><?= $i + 1 ?></td>
                        <td><strong><?= h($kp['navn']) ?></strong></td>
                        <td><?= (int)$kp['ant_kamper'] ?></td>
                        <td style="color:var(--farge-ok,#1a7a4a);font-weight:600"><?= (int)$kp['ant_seire'] ?: '–' ?></td>
                        <td style="color:var(--farge-feil,#c0392b)"><?= (int)$kp['ant_tap'] ?: '–' ?></td>
                        <td style="font-weight:600"><?= (int)$kp['ant_baklengsmaal'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p style="font-size:0.75rem;color:var(--gra-500);margin-top:0.5rem"><?= h(t('ks_keeperstat_tips')) ?></p>
    </div>
    <?php endif; ?>

    <?php endif; // ant_ks_ekstern > 0 ?>
</div>

<?php if ($er_admin): ?>
<!-- ══ FANE: BESØK ════════════════════════════════════════════════════════════ -->
<div id="fane-besok" class="fane-innhold" <?= $aktiv_fane !== 'besok' ? 'hidden' : '' ?>>

    <div class="statistikk-rad" style="margin-bottom:1.5rem">
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= array_sum(array_column($besok_data, 'ant')) ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('sidevisninger_30d')) ?></span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= $ant_unike_brukere ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('unike_brukere_30d')) ?></span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= count($besok_data) ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('aktive_dager_30d')) ?></span>
        </div>
    </div>

    <?php if (empty($besok_data)): ?>
        <div class="kort"><p style="color:var(--gra-500)"><?= h(t('ingen_besok_data')) ?></p></div>
    <?php else: ?>
    <div style="margin-bottom:1.5rem">
        <div class="kort" style="margin-bottom:1.5rem">
            <div class="kort__tittel"><?= h(t('sidevisninger_per_dag')) ?></div>
            <?php
            $besok_chart = array_map(fn($r) => ['label' => date('d.m', strtotime($r['dag'])), 'val' => $r['ant']], $besok_data);
            echo '<div style="margin-top:0.75rem">' . svg_bars($besok_chart, 'label', 'val', 140, 'var(--farge-primaer)') . '</div>';
            ?>
        </div>
        <div class="kort">
            <div class="kort__tittel"><?= h(t('mest_besoke_sider')) ?></div>
            <?php if (empty($topp_sider)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_data')) ?></p>
            <?php else: ?>
            <div class="tabell-wrapper" style="margin-top:0.75rem">
                <table class="tabell tabell--kompakt">
                    <thead><tr><th><?= h(t('side_header')) ?></th><th><?= h(t('visninger')) ?></th></tr></thead>
                    <tbody>
                        <?php $maks_side = max(array_column($topp_sider, 'ant')) ?: 1; ?>
                        <?php foreach ($topp_sider as $s): ?>
                        <tr>
                            <td style="font-family:var(--font-mono);font-size:0.8rem"><?= h($s['rute'] ?: t('forside_parentes')) ?></td>
                            <td>
                                <div style="display:flex;align-items:center;gap:0.5rem">
                                    <div style="width:60px;background:var(--gra-100);border-radius:3px;height:10px;overflow:hidden">
                                        <div style="width:<?= round($s['ant']/$maks_side*100) ?>%;background:var(--farge-primaer);height:100%;border-radius:3px"></div>
                                    </div>
                                    <strong><?= (int)$s['ant'] ?></strong>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>


<?php if ($er_superadmin): ?>
<!-- ══ FANE: BRUK (superadmin) ═══════════════════════════════════════════════ -->
<div id="fane-bruk" class="fane-innhold" <?= $aktiv_fane !== 'bruk' ? 'hidden' : '' ?>>
    <?php if (empty($alle_lag_bruk)): ?>
        <div class="kort"><p style="color:var(--gra-500)">Ingen data.</p></div>
    <?php else: ?>
    <div class="kort">
        <div class="kort__tittel"><?= h(t('bruk_per_lag_siste30')) ?></div>
        <div class="tabell-wrapper" style="margin-top:0.75rem">
            <table class="tabell">
                <thead>
                    <tr>
                        <th><?= h(t('lag')) ?></th>
                        <th><?= h(t('spillere')) ?></th>
                        <th><?= h(t('treninger_30d_kort')) ?></th>
                        <th><?= h(t('sidevisn_30d_kort')) ?></th>
                        <th><?= h(t('aktive_brukere_7d')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($alle_lag_bruk as $lbruk): ?>
                    <tr>
                        <td><strong><?= h($lbruk['navn']) ?></strong>
                            <span style="font-size:0.75rem;color:var(--gra-500)"> /<?= h($lbruk['slug']) ?></span>
                        </td>
                        <td><?= (int)$lbruk['ant_spillere'] ?></td>
                        <td><?= (int)$lbruk['treninger_30d'] ?></td>
                        <td><strong><?= (int)$lbruk['visninger_30d'] ?></strong></td>
                        <td><?= (int)$lbruk['aktive_7d'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($er_admin): ?></div></div><?php endif; ?>
</div>

<style>
.fane-knapp {
    padding: 0.6rem 1.1rem;
    border: none;
    background: none;
    font-size: 0.9rem;
    color: var(--gra-600);
    cursor: pointer;
    border-bottom: 2px solid transparent;
    margin-bottom: -2px;
    white-space: nowrap;
    transition: color 0.1s, border-color 0.1s;
}
.fane-knapp:hover { color: var(--svart); }
.fane-knapp--aktiv { color: var(--farge-primaer); border-bottom-color: var(--farge-primaer); font-weight: 600; }
.fane-nav::-webkit-scrollbar { display: none; }
.sorterbar-kol { cursor: pointer; user-select: none; white-space: nowrap; }
.sorterbar-kol:hover { background: var(--gra-50, #f9fafb); }
.sorterbar-kol--asc::after { content: ' ▲'; font-size: 0.65em; opacity: 0.5; }
.sorterbar-kol--desc::after { content: ' ▼'; font-size: 0.65em; opacity: 0.5; }
.stat-abs-kol { padding-right: 0.1rem !important; }
.stat-gp-kol  { padding-left:  0.1rem !important; color: var(--gra-500); font-size: 0.82em; }
</style>

<script>
document.querySelectorAll('.fane-knapp').forEach(btn => {
    btn.addEventListener('click', () => {
        const fane = btn.dataset.fane;
        document.querySelectorAll('.fane-knapp').forEach(b => b.classList.remove('fane-knapp--aktiv'));
        document.querySelectorAll('.fane-innhold').forEach(el => el.hidden = true);
        btn.classList.add('fane-knapp--aktiv');
        const el = document.getElementById('fane-' + fane);
        if (el) el.hidden = false;
        // Oppdater URL uten reload
        const url = new URL(window.location);
        url.searchParams.set('fane', fane);
        history.replaceState(null, '', url);
    });
});

function initSorterbarTabell(tabell) {
    tabell.querySelectorAll('thead th[data-col]').forEach(th => {
        th.classList.add('sorterbar-kol');
        th.addEventListener('click', () => {
            const col = parseInt(th.dataset.col);
            const asc = th.dataset.asc !== '1';
            const tbody = tabell.querySelector('tbody');
            const rader = Array.from(tbody.querySelectorAll('tr'));
            rader.sort((a, b) => {
                const aCell = a.cells[col];
                const bCell = b.cells[col];
                const av = aCell?.dataset.sort ?? aCell?.textContent.trim() ?? '';
                const bv = bCell?.dataset.sort ?? bCell?.textContent.trim() ?? '';
                const an = parseFloat(String(av).replace(',', '.'));
                const bn = parseFloat(String(bv).replace(',', '.'));
                if (!isNaN(an) && !isNaN(bn)) return asc ? an - bn : bn - an;
                return asc ? String(av).localeCompare(String(bv), 'nb') : String(bv).localeCompare(String(av), 'nb');
            });
            rader.forEach(r => tbody.appendChild(r));
            tabell.querySelectorAll('thead th[data-col]').forEach(h => {
                h.dataset.asc = '';
                h.classList.remove('sorterbar-kol--asc', 'sorterbar-kol--desc');
            });
            th.dataset.asc = asc ? '1' : '0';
            th.classList.add(asc ? 'sorterbar-kol--asc' : 'sorterbar-kol--desc');
        });
    });
}
document.querySelectorAll('.tabell--sorterbar').forEach(initSorterbarTabell);
</script>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
