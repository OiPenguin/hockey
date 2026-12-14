<?php
declare(strict_types=1);
krev_rolle(1);

$pdo    = db();
$lag_id = aktiv_lag_id();

// Treninger per måned (siste 12 måneder)
$stmt = $pdo->prepare(
    "SELECT strftime('%Y-%m', dato) AS mnd, COUNT(*) AS antall
     FROM treninger
     WHERE lag_id = ? AND dato >= date('now', '-12 months')
     GROUP BY mnd
     ORDER BY mnd"
);
$stmt->execute([$lag_id]);
$treninger_per_mnd = array_map(function (array $r): array {
    $r['mnd_navn'] = date('M Y', strtotime($r['mnd'] . '-01'));
    return $r;
}, $stmt->fetchAll());

// Total statistikk
$tot_stmt = $pdo->prepare(
    "SELECT COUNT(*) AS ant_treninger,
            COALESCE(SUM(d.ant), 0) AS tot_deltakelser,
            COALESCE(AVG(d.ant), 0) AS snitt_deltakere
     FROM treninger t
     LEFT JOIN (
         SELECT trening_id, COUNT(*) AS ant FROM deltakelse GROUP BY trening_id
     ) d ON d.trening_id = t.id
     WHERE t.lag_id = ?"
);
$tot_stmt->execute([$lag_id]);
$totalt = $tot_stmt->fetch();

// Topp 10 spillere (flest treninger)
$topp_stmt = $pdo->prepare(
    "SELECT s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1,
            COUNT(d.id) AS ant_treninger
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     JOIN deltakelse d ON d.spiller_id = s.id
     JOIN treninger t ON t.id = d.trening_id AND t.lag_id = ?
     WHERE s.aktiv = 1 AND ls.aktiv = 1
     GROUP BY s.id
     ORDER BY ant_treninger DESC
     LIMIT 10"
);
$topp_stmt->execute([$lag_id, $lag_id]);
$topp_spillere = $topp_stmt->fetchAll();

// Siste 5 treninger med fremmøte
$siste_stmt = $pdo->prepare(
    "SELECT t.dato, t.starttid, s.navn AS sted_navn, COUNT(d.id) AS ant
     FROM treninger t
     LEFT JOIN steder s ON s.id = t.sted_id
     LEFT JOIN deltakelse d ON d.trening_id = t.id
     WHERE t.lag_id = ?
     GROUP BY t.id
     ORDER BY t.dato DESC
     LIMIT 5"
);
$siste_stmt->execute([$lag_id]);
$siste_treninger = $siste_stmt->fetchAll();

// Spillere per posisjon – lag og gjest separat
$pos_labels = [
    'keeper'       => 'Keeper',
    'venstre_wing' => 'V-ving',
    'hoeyre_wing'  => 'H-ving',
    'senter'       => 'Senter',
    'venstre_back' => 'V-back',
    'hoeyre_back'  => 'H-back',
    ''             => 'Ukjent',
];
$pos_stmt = $pdo->prepare(
    "SELECT COALESCE(ls.posisjon1, '') AS posisjon, ls.spillerstatus, COUNT(*) AS antall
     FROM lag_spillere ls
     JOIN spillere s ON s.id = ls.spiller_id AND s.aktiv = 1
     WHERE ls.lag_id = ? AND ls.aktiv = 1 AND ls.spillerstatus IN ('lag', 'gjest')
     GROUP BY ls.posisjon1, ls.spillerstatus
     ORDER BY ls.posisjon1 IS NULL ASC, antall DESC"
);
$pos_stmt->execute([$lag_id]);
$per_posisjon_rader = $pos_stmt->fetchAll();
// Bygg per-posisjon-struktur: posisjon → {lag: N, gjest: N}
$per_posisjon = [];
foreach ($per_posisjon_rader as $r) {
    $p = $r['posisjon'];
    if (!isset($per_posisjon[$p])) $per_posisjon[$p] = ['lag' => 0, 'gjest' => 0];
    $per_posisjon[$p][$r['spillerstatus']] = (int)$r['antall'];
}
// Sorter etter total (lag+gjest), ukjent sist
uasort($per_posisjon, function($a, $b) use (&$per_posisjon) {
    return ($b['lag'] + $b['gjest']) <=> ($a['lag'] + $a['gjest']);
});
if (isset($per_posisjon[''])) {
    $ukjent = $per_posisjon[''];
    unset($per_posisjon['']);
    $per_posisjon[''] = $ukjent;
}

// Treningstetthet: antall treninger per uke i snitt siste 12 uker
$uke_stmt = $pdo->prepare(
    "SELECT COUNT(*) AS ant FROM treninger
     WHERE lag_id = ? AND dato >= date('now', '-84 days')"
);
$uke_stmt->execute([$lag_id]);
$uker_data     = (int)$uke_stmt->fetchColumn();
$snitt_per_uke = $uker_data > 0 ? round($uker_data / 12, 1) : 0;

// Spillerstatistikk (seier/tap/uavgjort per spiller)
$spiller_stat_stmt = $pdo->prepare(
    "SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1,
            COUNT(DISTINCT r.trening_id) AS kamper,
            SUM(CASE
                WHEN (r.lag_id = 1 AND tr.lag_a_maal > tr.lag_b_maal) OR
                     (r.lag_id = 2 AND tr.lag_b_maal > tr.lag_a_maal) THEN 1
                ELSE 0
            END) AS seire,
            SUM(CASE WHEN tr.lag_a_maal = tr.lag_b_maal THEN 1 ELSE 0 END) AS uavgjort,
            SUM(CASE
                WHEN (r.lag_id = 1 AND tr.lag_a_maal < tr.lag_b_maal) OR
                     (r.lag_id = 2 AND tr.lag_b_maal < tr.lag_a_maal) THEN 1
                ELSE 0
            END) AS tap
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     JOIN rekker r ON (r.keeper = s.id OR r.venstre_back = s.id OR r.hoeyre_back = s.id OR
                       r.venstre_wing = s.id OR r.senter = s.id OR r.hoeyre_wing = s.id)
     JOIN treninger t ON t.id = r.trening_id AND t.lag_id = ?
     JOIN treningsresultat tr ON tr.trening_id = t.id
     WHERE s.aktiv = 1 AND ls.aktiv = 1
     GROUP BY s.id
     ORDER BY seire DESC, kamper DESC"
);
$spiller_stat_stmt->execute([$lag_id, $lag_id]);
$spiller_statistikk = $spiller_stat_stmt->fetchAll();

// Antall treninger med registrert resultat
$med_resultat_stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM treningsresultat tr
     JOIN treninger t ON t.id = tr.trening_id WHERE t.lag_id = ?"
);
$med_resultat_stmt->execute([$lag_id]);
$ant_med_resultat = (int)$med_resultat_stmt->fetchColumn();

$kan_redigere = har_rolle(2);
$sidetittel = 'Treningsstatistikk';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold<?= $kan_redigere ? ' side-innhold--bred' : '' ?>">
    <?php if ($kan_redigere): ?>
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
    <?php endif; ?>
    <div class="sidetopp">
        <h1 class="sidetopp__tittel">Treningsstatistikk</h1>
        <a href="<?= url('rekker') ?>" class="knapp knapp--sekunder">← Tilbake</a>
    </div>

    <!-- Nøkkeltall -->
    <div class="statistikk-rad" style="margin-bottom:2rem">
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= (int)$totalt['ant_treninger'] ?></span>
            <span class="statistikk-kort__etikett">Treningsøkter totalt</span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= number_format((float)$totalt['snitt_deltakere'], 1, ',', '') ?></span>
            <span class="statistikk-kort__etikett">Snitt deltakere per trening</span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= (int)$totalt['tot_deltakelser'] ?></span>
            <span class="statistikk-kort__etikett">Deltakelser registrert</span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= $snitt_per_uke ?></span>
            <span class="statistikk-kort__etikett">Treninger per uke (snitt, 12 uker)</span>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-bottom:1.5rem">

        <!-- Treninger per måned -->
        <div class="kort">
            <div class="kort__tittel">Treninger per måned (siste 12 mnd)</div>
            <?php if (empty($treninger_per_mnd)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem">Ingen data.</p>
            <?php else: ?>
                <div style="display:flex;flex-direction:column;gap:0.5rem;margin-top:0.75rem">
                    <?php
                    $maks = max(array_column($treninger_per_mnd, 'antall'));
                    foreach ($treninger_per_mnd as $r):
                        $bredde = $maks > 0 ? round(($r['antall'] / $maks) * 100) : 0;
                    ?>
                    <div style="display:flex;align-items:center;gap:0.75rem;font-size:0.85rem">
                        <span style="min-width:70px;color:var(--gra-600)"><?= h($r['mnd_navn']) ?></span>
                        <div style="flex:1;background:var(--gra-100);border-radius:3px;height:18px;overflow:hidden">
                            <div style="width:<?= $bredde ?>%;background:var(--farge-primaer);height:100%;border-radius:3px"></div>
                        </div>
                        <span style="min-width:16px;text-align:right;font-weight:600"><?= $r['antall'] ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Topp-deltakere -->
        <div class="kort">
            <div class="kort__tittel">Topp 10 – flest treninger</div>
            <?php if (empty($topp_spillere)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem">Ingen data.</p>
            <?php else: ?>
                <div class="tabell-wrapper" style="margin-top:0.75rem">
                    <table class="tabell tabell--kompakt">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Spiller</th>
                                <th>Pos</th>
                                <th>Treninger</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($topp_spillere as $i => $s): ?>
                            <tr>
                                <td style="color:var(--gra-500)"><?= $i + 1 ?></td>
                                <td><strong><?= h($s['visningsnavn'] ?: $s['fornavn'] . ' ' . $s['etternavn']) ?></strong></td>
                                <td style="color:var(--gra-500)"><?= h($s['posisjon1'] ?? '–') ?></td>
                                <td><strong><?= $s['ant_treninger'] ?></strong></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem">

        <!-- Siste treninger -->
        <div class="kort">
            <div class="kort__tittel">Siste 5 treninger</div>
            <?php if (empty($siste_treninger)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem">Ingen treninger.</p>
            <?php else: ?>
                <div class="tabell-wrapper" style="margin-top:0.75rem">
                    <table class="tabell tabell--kompakt">
                        <thead><tr><th>Dato</th><th>Sted</th><th>Deltakere</th></tr></thead>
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

        <!-- Spillere per posisjon -->
        <div class="kort">
            <div class="kort__tittel">Aktive spillere per posisjon</div>
            <?php if (empty($per_posisjon)): ?>
                <p style="color:var(--gra-500);font-size:0.9rem">Ingen data.</p>
            <?php else: ?>
                <div style="display:flex;gap:1rem;font-size:0.75rem;color:var(--gra-500);margin-top:0.5rem;margin-bottom:0.75rem">
                    <span style="display:flex;align-items:center;gap:0.3rem"><span style="width:10px;height:10px;border-radius:2px;background:var(--farge-primaer);display:inline-block"></span>Lag</span>
                    <span style="display:flex;align-items:center;gap:0.3rem"><span style="width:10px;height:10px;border-radius:2px;background:var(--farge-aksent);opacity:0.6;display:inline-block"></span>Gjest</span>
                </div>
                <div style="display:flex;flex-direction:column;gap:0.5rem">
                    <?php
                    $totaler = array_map(fn($v) => $v['lag'] + $v['gjest'], $per_posisjon);
                    $maks_pos = $totaler ? max($totaler) : 1;
                    foreach ($per_posisjon as $pos => $tall):
                        $total  = $tall['lag'] + $tall['gjest'];
                        $w_lag  = $maks_pos > 0 ? round(($tall['lag']  / $maks_pos) * 100) : 0;
                        $w_gjest = $maks_pos > 0 ? round(($tall['gjest'] / $maks_pos) * 100) : 0;
                        $etikett = $pos_labels[$pos] ?? h($pos);
                    ?>
                    <div style="display:flex;align-items:center;gap:0.75rem;font-size:0.85rem">
                        <span style="min-width:68px;color:var(--gra-600)"><?= $etikett ?></span>
                        <div style="flex:1;background:var(--gra-100);border-radius:3px;height:16px;overflow:hidden;display:flex">
                            <?php if ($w_lag): ?><div style="width:<?= $w_lag ?>%;background:var(--farge-primaer);height:100%"></div><?php endif; ?>
                            <?php if ($w_gjest): ?><div style="width:<?= $w_gjest ?>%;background:var(--farge-aksent);opacity:0.6;height:100%"></div><?php endif; ?>
                        </div>
                        <span style="min-width:30px;text-align:right;font-size:0.8rem;color:var(--gra-600)">
                            <?= $tall['lag'] ?><?= $tall['gjest'] ? '+' . $tall['gjest'] : '' ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Spillerstatistikk -->
    <div class="kort" style="margin-top:1.5rem">
        <div class="kort__tittel">
            Spillerstatistikk
            <?php if ($ant_med_resultat > 0): ?>
                <span style="font-size:0.8rem;font-weight:normal;color:var(--gra-500);margin-left:0.5rem">
                    (basert på <?= $ant_med_resultat ?> trening<?= $ant_med_resultat !== 1 ? 'er' : '' ?> med registrert resultat)
                </span>
            <?php endif; ?>
        </div>
        <?php if (empty($spiller_statistikk)): ?>
            <p style="color:var(--gra-500);font-size:0.9rem;margin-top:0.75rem">
                Ingen resultater registrert ennå. Registrer treningsresultat fra redigeringssiden.
            </p>
        <?php else: ?>
            <div class="tabell-wrapper" style="margin-top:0.75rem">
                <table class="tabell tabell--kompakt">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Spiller</th>
                            <th>Pos</th>
                            <th>Kamper</th>
                            <th>Seire</th>
                            <th>Uavgjort</th>
                            <th>Tap</th>
                            <th>%</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($spiller_statistikk as $i => $s):
                            $seire     = (int)$s['seire'];
                            $uavgjort  = (int)$s['uavgjort'];
                            $tap       = (int)$s['tap'];
                            $kamper    = (int)$s['kamper'];
                            $prosent   = $kamper > 0 ? round(($seire / $kamper) * 100) : 0;
                        ?>
                        <tr>
                            <td style="color:var(--gra-500)"><?= $i + 1 ?></td>
                            <td><strong><?= h($s['visningsnavn'] ?: $s['fornavn'] . ' ' . $s['etternavn']) ?></strong></td>
                            <td style="color:var(--gra-500)"><?= h($s['posisjon1'] ?? '–') ?></td>
                            <td><?= $kamper ?></td>
                            <td style="color:var(--farge-ok,#1a7a4a);font-weight:600"><?= $seire ?></td>
                            <td style="color:var(--gra-600)"><?= $uavgjort ?></td>
                            <td style="color:var(--farge-feil,#c0392b)"><?= $tap ?></td>
                            <td>
                                <div style="display:flex;align-items:center;gap:0.5rem">
                                    <div style="width:50px;background:var(--gra-100);border-radius:3px;height:10px;overflow:hidden">
                                        <div style="width:<?= $prosent ?>%;background:var(--farge-primaer);height:100%;border-radius:3px"></div>
                                    </div>
                                    <span style="font-size:0.8rem;color:var(--gra-600)"><?= $prosent ?>%</span>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($kan_redigere): ?></div></div><?php endif; ?>
</div>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
