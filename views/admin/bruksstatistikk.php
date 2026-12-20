<?php
declare(strict_types=1);
krev_rolle(2);

$pdo           = db();
$er_superadmin = har_rolle(3);
$lag_id        = aktiv_lag_id();

// ── Superadmin: oversikt over alle lag ───────────────────────────────────────
$alle_lag_stats = [];
if ($er_superadmin) {
    $stmt = $pdo->prepare("
        SELECT l.id, l.navn, l.slug,
               COUNT(sv.id)                                             AS total_visninger,
               COUNT(DISTINCT sv.bruker_id)                             AS unike_brukere,
               COUNT(DISTINCT CASE WHEN sv.tidspunkt >= datetime('now','-7 days') THEN sv.id END) AS siste_7_dager,
               MAX(sv.tidspunkt)                                        AS sist_besok
        FROM lag l
        LEFT JOIN sidevisninger sv ON sv.lag_id = l.id
        WHERE l.aktiv = 1
        GROUP BY l.id
        ORDER BY siste_7_dager DESC, total_visninger DESC
    ");
    $stmt->execute();
    $alle_lag_stats = $stmt->fetchAll();
}

// ── Gjeldende lag: sidestatistikk ───────────────────────────────────────────
$topp_sider = [];
if ($lag_id) {
    $stmt = $pdo->prepare("
        SELECT rute, COUNT(*) AS ant,
               COUNT(DISTINCT bruker_id) AS unike,
               MAX(tidspunkt) AS sist
        FROM sidevisninger
        WHERE lag_id = ?
        GROUP BY rute
        ORDER BY ant DESC
        LIMIT 25
    ");
    $stmt->execute([$lag_id]);
    $topp_sider = $stmt->fetchAll();
}

// ── Gjeldende lag: aktivitet per dag (siste 30 dager) ───────────────────────
$per_dag = [];
if ($lag_id) {
    $stmt = $pdo->prepare("
        SELECT date(tidspunkt) AS dag, COUNT(*) AS ant
        FROM sidevisninger
        WHERE lag_id = ? AND tidspunkt >= datetime('now','-30 days')
        GROUP BY dag
        ORDER BY dag
    ");
    $stmt->execute([$lag_id]);
    $per_dag = $stmt->fetchAll();
}

// ── Gjeldende lag: aktive brukere siste 30 dager ────────────────────────────
$aktive_brukere = [];
if ($lag_id) {
    $stmt = $pdo->prepare("
        SELECT b.navn, COUNT(sv.id) AS ant, MAX(sv.tidspunkt) AS sist
        FROM sidevisninger sv
        JOIN brukere b ON b.id = sv.bruker_id
        WHERE sv.lag_id = ? AND sv.tidspunkt >= datetime('now','-30 days')
        GROUP BY sv.bruker_id
        ORDER BY ant DESC
    ");
    $stmt->execute([$lag_id]);
    $aktive_brukere = $stmt->fetchAll();
}

// ── Totalt for lag ───────────────────────────────────────────────────────────
$lag_totalt = ['total' => 0, 'siste_7' => 0, 'siste_30' => 0, 'unike_brukere' => 0];
if ($lag_id) {
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            COUNT(CASE WHEN tidspunkt >= datetime('now','-7 days') THEN 1 END) AS siste_7,
            COUNT(CASE WHEN tidspunkt >= datetime('now','-30 days') THEN 1 END) AS siste_30,
            COUNT(DISTINCT bruker_id) AS unike_brukere
        FROM sidevisninger WHERE lag_id = ?
    ");
    $stmt->execute([$lag_id]);
    $lag_totalt = $stmt->fetch() ?: $lag_totalt;
}

$sidetittel = 'Bruksstatistikk';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Bruksstatistikk</h1>
            </div>

            <?php if ($lag_id): ?>
            <!-- Nøkkeltall -->
            <div class="to-kol" style="margin-bottom:1.5rem">
                <?php foreach ([
                    ['Siste 7 dager', (int)$lag_totalt['siste_7'],  'sidevisninger'],
                    ['Siste 30 dager',(int)$lag_totalt['siste_30'], 'sidevisninger'],
                    ['Totalt',        (int)$lag_totalt['total'],     'sidevisninger'],
                    ['Aktive brukere',(int)$lag_totalt['unike_brukere'], 'noen gang'],
                ] as [$etikett, $verdi, $enhet]): ?>
                <div class="nokkelinfo" style="background:var(--hvit);border-radius:var(--radius-m);padding:1rem 1.25rem;border:1px solid var(--gra-200)">
                    <div class="nokkelinfo__etikett"><?= h($etikett) ?></div>
                    <div class="nokkelinfo__verdi"><?= $verdi ?></div>
                    <div style="color:var(--gra-500);font-size:0.8rem"><?= h($enhet) ?></div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Graf: aktivitet per dag -->
            <?php if ($per_dag): ?>
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Daglig aktivitet – siste 30 dager</div>
                <?php
                $maks = max(array_column($per_dag, 'ant') ?: [1]);
                $alle_dager = [];
                for ($i = 29; $i >= 0; $i--) {
                    $alle_dager[date('Y-m-d', strtotime("-{$i} days"))] = 0;
                }
                foreach ($per_dag as $r) $alle_dager[$r['dag']] = (int)$r['ant'];
                ?>
                <div style="display:flex;align-items:flex-end;gap:2px;height:80px;margin-top:0.75rem">
                    <?php foreach ($alle_dager as $dag => $ant): ?>
                    <?php $h = $maks > 0 ? max(2, round(80 * $ant / $maks)) : 2; ?>
                    <div title="<?= date('d.m', strtotime($dag)) ?>: <?= $ant ?>"
                         style="flex:1;height:<?= $h ?>px;background:<?= $ant > 0 ? 'var(--farge-primaer)' : 'var(--gra-200)' ?>;border-radius:2px 2px 0 0;opacity:<?= $ant > 0 ? '0.75' : '1' ?>;min-width:4px"></div>
                    <?php endforeach; ?>
                </div>
                <div style="display:flex;justify-content:space-between;color:var(--gra-500);font-size:0.75rem;margin-top:0.25rem">
                    <span><?= date('d.m', strtotime('-29 days')) ?></span>
                    <span>i dag</span>
                </div>
            </div>
            <?php endif; ?>

            <div class="to-kol" style="align-items:start;margin-bottom:1.5rem">
                <!-- Topp sider -->
                <div class="kort">
                    <div class="kort__tittel">Mest besøkte sider</div>
                    <table class="tabell tabell--kompakt" style="margin-top:0.75rem">
                        <thead><tr><th>Side</th><th style="text-align:right">Besøk</th><th style="text-align:right">Brukere</th></tr></thead>
                        <tbody>
                            <?php foreach ($topp_sider as $r): ?>
                            <tr>
                                <td style="font-family:var(--font-mono);font-size:0.8rem"><?= h($r['rute'] ?: '(forside)') ?></td>
                                <td style="text-align:right"><?= (int)$r['ant'] ?></td>
                                <td style="text-align:right;color:var(--gra-500)"><?= (int)$r['unike'] ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($topp_sider)): ?>
                            <tr><td colspan="3" style="color:var(--gra-500)">Ingen data ennå.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Aktive brukere -->
                <div class="kort">
                    <div class="kort__tittel">Aktive brukere – siste 30 dager</div>
                    <table class="tabell tabell--kompakt" style="margin-top:0.75rem">
                        <thead><tr><th>Bruker</th><th style="text-align:right">Besøk</th><th>Sist sett</th></tr></thead>
                        <tbody>
                            <?php foreach ($aktive_brukere as $r): ?>
                            <tr>
                                <td><?= h($r['navn']) ?></td>
                                <td style="text-align:right"><?= (int)$r['ant'] ?></td>
                                <td style="color:var(--gra-500);font-size:0.85rem"><?= dato_no(substr($r['sist'], 0, 10)) ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($aktive_brukere)): ?>
                            <tr><td colspan="3" style="color:var(--gra-500)">Ingen data ennå.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($er_superadmin): ?>
            <!-- Superadmin: alle lag -->
            <div class="kort">
                <div class="kort__tittel">Alle lag – oversikt</div>
                <div class="tabell-wrapper">
                <table class="tabell" style="margin-top:0.75rem">
                    <thead>
                        <tr>
                            <th>Lag</th>
                            <th style="text-align:right">Siste 7 dager</th>
                            <th style="text-align:right">Totalt</th>
                            <th style="text-align:right">Brukere</th>
                            <th>Sist aktiv</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($alle_lag_stats as $l): ?>
                        <tr>
                            <td>
                                <strong><?= h($l['navn']) ?></strong>
                                <span style="color:var(--gra-500);font-size:0.8rem;margin-left:0.4rem"><?= h($l['slug']) ?></span>
                            </td>
                            <td style="text-align:right"><strong><?= (int)$l['siste_7_dager'] ?></strong></td>
                            <td style="text-align:right"><?= (int)$l['total_visninger'] ?></td>
                            <td style="text-align:right"><?= (int)$l['unike_brukere'] ?></td>
                            <td style="color:var(--gra-500);font-size:0.85rem">
                                <?= $l['sist_besok'] ? dato_no(substr($l['sist_besok'], 0, 10)) : '–' ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
