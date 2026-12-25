<?php
declare(strict_types=1);

$min_rolle = max(1, (int)innstilling('statistikk_min_rolle', '1'));
krev_rolle($min_rolle);

$pdo          = db();
$lag_id       = aktiv_lag_id();
$er_admin     = har_rolle(2);
$er_superadmin = har_rolle(3);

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
            COUNT(DISTINCT d.trening_id) AS ant_deltatt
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

// ═══════════════════════════════════════════════════════════════════════════════
// FANE 3 – KAMP
// ═══════════════════════════════════════════════════════════════════════════════
$kamp_tot_stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM treninger WHERE lag_id = ? AND type = 'kamp' AND dato BETWEEN ? AND ?"
);
$kamp_tot_stmt->execute([$lag_id, $fra, $til]);
$ant_kamper = (int)$kamp_tot_stmt->fetchColumn();

$kamp_maal_stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM kamp_mal km JOIN treninger t ON t.id = km.trening_id
     WHERE t.lag_id = ? AND t.dato BETWEEN ? AND ?"
);
$kamp_maal_stmt->execute([$lag_id, $fra, $til]);
$ant_maal_totalt = (int)$kamp_maal_stmt->fetchColumn();

// Kampresultater
$kamp_res_stmt = $pdo->prepare(
    "SELECT t.dato, t.motstander, tr.lag_a_maal, tr.lag_b_maal, s.navn AS sted_navn
     FROM treninger t
     LEFT JOIN treningsresultat tr ON tr.trening_id = t.id
     LEFT JOIN steder s ON s.id = t.sted_id
     WHERE t.lag_id = ? AND t.type = 'kamp' AND t.dato BETWEEN ? AND ?
     ORDER BY t.dato DESC"
);
$kamp_res_stmt->execute([$lag_id, $fra, $til]);
$kamp_resultater = $kamp_res_stmt->fetchAll();

// Per-spiller kampstatistikk
$kamp_sp_stmt = $pdo->prepare("
    SELECT * FROM (
        SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1,
            (SELECT COUNT(*) FROM deltakelse d
             JOIN treninger t ON t.id = d.trening_id
             WHERE d.spiller_id = s.id AND t.lag_id = ? AND t.type = 'kamp' AND t.dato BETWEEN ? AND ?) AS ant_kamper,
            (SELECT COUNT(*) FROM kamp_mal km
             JOIN treninger t ON t.id = km.trening_id
             WHERE km.spiller_id = s.id AND t.lag_id = ? AND t.dato BETWEEN ? AND ?) AS ant_maal,
            (SELECT COUNT(*) FROM kamp_mal km
             JOIN treninger t ON t.id = km.trening_id
             WHERE km.assist1_id = s.id AND t.lag_id = ? AND t.dato BETWEEN ? AND ?) AS ant_assist1,
            (SELECT COUNT(*) FROM kamp_mal km
             JOIN treninger t ON t.id = km.trening_id
             WHERE km.assist2_id = s.id AND t.lag_id = ? AND t.dato BETWEEN ? AND ?) AS ant_assist2
        FROM spillere s
        JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
        WHERE s.aktiv = 1
    ) sub
    WHERE ant_kamper > 0 OR ant_maal > 0 OR ant_assist1 > 0 OR ant_assist2 > 0
    ORDER BY (ant_maal + ant_assist1 + ant_assist2) DESC, ant_maal DESC
");
$kamp_sp_stmt->execute([
    $lag_id, $fra, $til,
    $lag_id, $fra, $til,
    $lag_id, $fra, $til,
    $lag_id, $fra, $til,
    $lag_id,
]);
$kamp_spillere = $kamp_sp_stmt->fetchAll();

// Seier/tap-statistikk per spiller
$seiertap_stmt = $pdo->prepare(
    "SELECT s.id,
            COUNT(DISTINCT r.trening_id) AS kamper,
            SUM(CASE WHEN (r.lag_id=1 AND tr.lag_a_maal > tr.lag_b_maal) OR
                          (r.lag_id=2 AND tr.lag_b_maal > tr.lag_a_maal) THEN 1 ELSE 0 END) AS seire,
            SUM(CASE WHEN tr.lag_a_maal = tr.lag_b_maal THEN 1 ELSE 0 END) AS uavgjort,
            SUM(CASE WHEN (r.lag_id=1 AND tr.lag_a_maal < tr.lag_b_maal) OR
                          (r.lag_id=2 AND tr.lag_b_maal < tr.lag_a_maal) THEN 1 ELSE 0 END) AS tap
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     JOIN rekker r ON (r.keeper=s.id OR r.venstre_back=s.id OR r.hoeyre_back=s.id OR
                       r.venstre_wing=s.id OR r.senter=s.id OR r.hoeyre_wing=s.id)
     JOIN treninger t ON t.id = r.trening_id AND t.lag_id = ? AND t.dato BETWEEN ? AND ?
     JOIN treningsresultat tr ON tr.trening_id = t.id
     WHERE s.aktiv = 1
     GROUP BY s.id"
);
$seiertap_stmt->execute([$lag_id, $lag_id, $fra, $til]);
$seiertap = array_column($seiertap_stmt->fetchAll(), null, 'id');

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
    <h1 class="sidetopp__tittel"><?= h(t('statistikk_tittel')) ?></h1>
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
    foreach ($faner as $id => $navn):
    ?>
    <button class="fane-knapp<?= $aktiv_fane === $id ? ' fane-knapp--aktiv' : '' ?>"
            data-fane="<?= $id ?>"><?= h($navn) ?></button>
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
                ?>
                <div style="display:flex;align-items:center;gap:0.6rem;font-size:0.85rem">
                    <span style="min-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= $navn ?></span>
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

    <div class="to-kol" style="margin-bottom:1.5rem">
        <!-- Treninger per måned -->
        <div class="kort" style="max-width:100%">
            <div class="kort__tittel"><?= h(t('treninger_per_maaned')) ?></div>
            <?php if (empty($mnd_data)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_data')) ?></p>
            <?php else:
                $tr_chart = array_map(fn($r) => ['label' => date('M', strtotime($r['mnd'].'-01')), 'val' => $r['ant_treninger']], $mnd_data);
            ?>
            <div style="margin-top:0.75rem"><?= svg_bars($tr_chart, 'label', 'val', 140) ?></div>
            <?php endif; ?>
        </div>

        <!-- Aktive spillere per posisjon -->
        <div class="kort">
            <div class="kort__tittel"><?= h(t('spillere_per_posisjon')) ?></div>
            <?php if (empty($per_posisjon)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_data')) ?></p>
            <?php else: ?>
            <div style="display:flex;gap:0.75rem;font-size:0.75rem;color:var(--gra-500);margin-top:0.75rem;margin-bottom:0.75rem">
                <span style="display:flex;align-items:center;gap:0.3rem">
                    <span style="width:10px;height:10px;border-radius:2px;background:var(--farge-primaer);display:inline-block"></span><?= h(t('lag')) ?>
                </span>
                <span style="display:flex;align-items:center;gap:0.3rem">
                    <span style="width:10px;height:10px;border-radius:2px;background:var(--farge-aksent);opacity:0.6;display:inline-block"></span><?= h(t('status_gjest')) ?>
                </span>
            </div>
            <?php
            $totaler = array_map(fn($v) => $v['lag'] + $v['gjest'], $per_posisjon);
            $maks_pos = $totaler ? max($totaler) : 1;
            foreach ($per_posisjon as $pos => $tall):
                $w_lag   = $maks_pos > 0 ? round(($tall['lag']   / $maks_pos) * 100) : 0;
                $w_gjest = $maks_pos > 0 ? round(($tall['gjest'] / $maks_pos) * 100) : 0;
            ?>
            <div style="display:flex;align-items:center;gap:0.6rem;font-size:0.85rem;margin-bottom:0.4rem">
                <span style="min-width:80px;color:var(--gra-600)"><?= h($pos_labels[$pos] ?? $pos ?: '–') ?></span>
                <div style="flex:1;background:var(--gra-100);border-radius:3px;height:16px;overflow:hidden;display:flex">
                    <?php if ($w_lag): ?>
                        <div style="width:<?= $w_lag ?>%;background:var(--farge-primaer);height:100%"></div>
                    <?php endif; ?>
                    <?php if ($w_gjest): ?>
                        <div style="width:<?= $w_gjest ?>%;background:var(--farge-aksent);opacity:0.6;height:100%"></div>
                    <?php endif; ?>
                </div>
                <span style="min-width:30px;text-align:right;font-size:0.8rem;color:var(--gra-600)">
                    <?= $tall['lag'] ?><?= $tall['gjest'] ? '+' . $tall['gjest'] : '' ?>
                </span>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Treningsliste -->
    <div class="kort">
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
</div>

<!-- ══ FANE: KAMP ══════════════════════════════════════════════════════════════ -->
<div id="fane-kamp" class="fane-innhold" <?= $aktiv_fane !== 'kamp' ? 'hidden' : '' ?>>

    <div class="statistikk-rad" style="margin-bottom:1.5rem">
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= $ant_kamper ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('kamper_totalt')) ?></span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= $ant_maal_totalt ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('registrerte_maal')) ?></span>
        </div>
        <?php
        $med_res = array_filter($kamp_resultater, fn($r) => $r['lag_a_maal'] !== null);
        $seire_ant = count(array_filter($med_res, fn($r) => $r['lag_a_maal'] > $r['lag_b_maal']));
        ?>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= $seire_ant ?>/<?= count($med_res) ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('seire_med_resultat')) ?></span>
        </div>
    </div>

    <div class="to-kol" style="margin-bottom:1.5rem">
        <!-- Kampresultater -->
        <div class="kort">
            <div class="kort__tittel"><?= h(t('kampresultater')) ?></div>
            <?php if (empty($kamp_resultater)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_kamper_reg')) ?></p>
            <?php else: ?>
            <div class="tabell-wrapper" style="margin-top:0.75rem">
                <table class="tabell tabell--kompakt">
                    <thead><tr><th><?= h(t('dato')) ?></th><th><?= h(t('mot')) ?></th><th><?= h(t('ks_resultat')) ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($kamp_resultater as $k):
                            $seier = $k['lag_a_maal'] !== null && $k['lag_a_maal'] > $k['lag_b_maal'];
                            $tap   = $k['lag_a_maal'] !== null && $k['lag_a_maal'] < $k['lag_b_maal'];
                        ?>
                        <tr>
                            <td><?= h(dato_no($k['dato'])) ?></td>
                            <td><?= $k['motstander'] ? h($k['motstander']) : '<span style="color:var(--gra-400)">–</span>' ?></td>
                            <td>
                                <?php if ($k['lag_a_maal'] !== null): ?>
                                <span style="font-weight:600;color:<?= $seier ? 'var(--farge-ok,#1a7a4a)' : ($tap ? 'var(--farge-feil,#c0392b)' : 'var(--gra-600)') ?>">
                                    <?= $k['lag_a_maal'] ?>–<?= $k['lag_b_maal'] ?>
                                    <?= $seier ? 'S' : ($tap ? 'T' : 'U') ?>
                                </span>
                                <?php else: ?>
                                    <span style="color:var(--gra-400)"><?= h(t('ikke_registrert')) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <!-- Scoringsliste -->
        <div class="kort">
            <div class="kort__tittel"><?= h(t('toppscoreliste')) ?></div>
            <?php if (empty($kamp_spillere)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem"><?= h(t('ingen_kampdata')) ?></p>
            <?php else: ?>
            <div class="tabell-wrapper" style="margin-top:0.75rem">
                <table class="tabell tabell--kompakt">
                    <thead>
                        <tr><th>#</th><th><?= h(t('spiller')) ?></th><th><?= h(t('kamper')) ?></th><th><?= h(t('maal_header')) ?></th><th><?= h(t('ast_header')) ?></th><th><?= h(t('poeng_kort')) ?></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($kamp_spillere as $i => $sp):
                            $poeng = $sp['ant_maal'] + $sp['ant_assist1'] + $sp['ant_assist2'];
                        ?>
                        <tr>
                            <td style="color:var(--gra-500)"><?= $i + 1 ?></td>
                            <td><strong><?= h($sp['visningsnavn'] ?: $sp['fornavn'] . ' ' . $sp['etternavn']) ?></strong>
                                <span style="font-size:0.75rem;color:var(--gra-500)"> <?= h($pos_labels[$sp['posisjon1'] ?? ''] ?? '–') ?></span>
                            </td>
                            <td><?= (int)$sp['ant_kamper'] ?></td>
                            <td style="font-weight:600"><?= (int)$sp['ant_maal'] ?></td>
                            <td><?= (int)$sp['ant_assist1'] + (int)$sp['ant_assist2'] ?></td>
                            <td style="font-weight:600;color:var(--farge-primaer)"><?= $poeng ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Seier/tap per spiller -->
    <?php if (!empty($seiertap)): ?>
    <div class="kort">
        <div class="kort__tittel"><?= h(t('seier_tap_per_spiller')) ?></div>
        <div class="tabell-wrapper" style="margin-top:0.75rem">
            <table class="tabell tabell--kompakt">
                <thead><tr><th>#</th><th><?= h(t('spiller')) ?></th><th><?= h(t('kamper')) ?></th><th><?= h(t('seire')) ?></th><th><?= h(t('uavgjort')) ?></th><th><?= h(t('tap')) ?></th><th>%</th></tr></thead>
                <tbody>
                    <?php $i = 0; foreach ($seiertap as $sp_id => $st):
                        // Finn spiller-info fra kamp_spillere-lista
                        $info = null;
                        foreach ($kamp_spillere as $ks) { if ((int)$ks['id'] === (int)$sp_id) { $info = $ks; break; } }
                        // Finn i oppmoete
                        if (!$info) foreach ($oppmoete as $op) { if ((int)$op['id'] === (int)$sp_id) { $info = $op; break; } }
                        if (!$info) continue;
                        $pct = $st['kamper'] > 0 ? round(($st['seire'] / $st['kamper']) * 100) : 0;
                        $i++;
                    ?>
                    <tr>
                        <td style="color:var(--gra-500)"><?= $i ?></td>
                        <td><strong><?= h($info['visningsnavn'] ?: $info['fornavn'] . ' ' . $info['etternavn']) ?></strong></td>
                        <td><?= (int)$st['kamper'] ?></td>
                        <td style="color:var(--farge-ok,#1a7a4a);font-weight:600"><?= (int)$st['seire'] ?></td>
                        <td style="color:var(--gra-600)"><?= (int)$st['uavgjort'] ?></td>
                        <td style="color:var(--farge-feil,#c0392b)"><?= (int)$st['tap'] ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:0.5rem">
                                <div style="width:50px;background:var(--gra-100);border-radius:3px;height:10px;overflow:hidden">
                                    <div style="width:<?= $pct ?>%;background:var(--farge-primaer);height:100%;border-radius:3px"></div>
                                </div>
                                <span style="font-size:0.8rem;color:var(--gra-600)"><?= $pct ?>%</span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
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
</script>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
