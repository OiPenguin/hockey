<?php
declare(strict_types=1);
krev_rolle(1);
redirect('rekker/statistikk?fane=kamp');
exit;

$pdo    = db();
$lag_id = aktiv_lag_id();

$kan_redigere = har_rolle(2);

// Per-player: antall kamper, mål, assist
$stmt = $pdo->prepare("
    SELECT * FROM (
        SELECT
            s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1,
            (SELECT COUNT(*) FROM deltakelse d
             JOIN treninger t ON t.id = d.trening_id
             WHERE d.spiller_id = s.id AND t.lag_id = ? AND t.type = 'kamp') AS ant_kamper,
            (SELECT COUNT(*) FROM kamp_mal km
             JOIN treninger t ON t.id = km.trening_id
             WHERE km.spiller_id = s.id AND t.lag_id = ?) AS ant_maal,
            (SELECT COUNT(*) FROM kamp_mal km
             JOIN treninger t ON t.id = km.trening_id
             WHERE km.assist1_id = s.id AND t.lag_id = ?) AS ant_assist1,
            (SELECT COUNT(*) FROM kamp_mal km
             JOIN treninger t ON t.id = km.trening_id
             WHERE km.assist2_id = s.id AND t.lag_id = ?) AS ant_assist2
        FROM spillere s
        JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
        WHERE s.aktiv = 1 AND ls.aktiv = 1
    ) sub
    WHERE ant_kamper > 0 OR ant_maal > 0 OR ant_assist1 > 0 OR ant_assist2 > 0
    ORDER BY (ant_maal + ant_assist1 + ant_assist2) DESC, ant_maal DESC, ant_kamper DESC
");
$stmt->execute([$lag_id, $lag_id, $lag_id, $lag_id, $lag_id]);
$statistikk = $stmt->fetchAll();

// Totale kamper spilt
$tot_stmt = $pdo->prepare("SELECT COUNT(*) FROM treninger WHERE lag_id = ? AND type = 'kamp'");
$tot_stmt->execute([$lag_id]);
$ant_kamper_totalt = (int)$tot_stmt->fetchColumn();

// Totale mål
$tot_maal_stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM kamp_mal km JOIN treninger t ON t.id = km.trening_id WHERE t.lag_id = ?"
);
$tot_maal_stmt->execute([$lag_id]);
$ant_maal_totalt = (int)$tot_maal_stmt->fetchColumn();

$sidetittel = 'Kampstatistikk';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold<?= $kan_redigere ? ' side-innhold--bred' : '' ?>">
    <?php if ($kan_redigere): ?>
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
    <?php endif; ?>

    <div class="sidetopp">
        <h1 class="sidetopp__tittel">Kampstatistikk</h1>
        <a href="<?= url('rekker/kamper') ?>" class="knapp knapp--sekunder">← Kamper</a>
    </div>

    <!-- Nøkkeltall -->
    <div class="statistikk-rad" style="margin-bottom:2rem">
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= $ant_kamper_totalt ?></span>
            <span class="statistikk-kort__etikett">Kamper totalt</span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= $ant_maal_totalt ?></span>
            <span class="statistikk-kort__etikett">Registrerte mål</span>
        </div>
        <div class="statistikk-kort">
            <span class="statistikk-kort__tall"><?= count($statistikk) ?></span>
            <span class="statistikk-kort__etikett">Spillere med poeng</span>
        </div>
    </div>

    <?php if (empty($statistikk)): ?>
        <div class="kort" style="text-align:center;padding:3rem">
            <p style="color:var(--gra-600);margin-bottom:1.5rem">
                Ingen kampdata registrert ennå.
                <?php if ($kan_redigere): ?>
                    <br><br><a href="<?= url('rekker/kamper') ?>" class="knapp knapp--primaer">Gå til kamper</a>
                <?php endif; ?>
            </p>
        </div>
    <?php else: ?>
        <div class="kort">
            <div class="kort__tittel">Spilleroversikt – alle kamper</div>
            <div class="tabell-wrapper" style="margin-top:0.75rem">
                <table class="tabell">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Spiller</th>
                            <th>Pos</th>
                            <th>Kamper</th>
                            <th>Mål</th>
                            <th>Assist 1</th>
                            <th>Assist 2</th>
                            <th>Poeng</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($statistikk as $i => $s):
                            $maal     = (int)$s['ant_maal'];
                            $a1       = (int)$s['ant_assist1'];
                            $a2       = (int)$s['ant_assist2'];
                            $assist   = $a1 + $a2;
                            $poeng    = $maal + $assist;
                        ?>
                        <tr>
                            <td style="color:var(--gra-500)"><?= $i + 1 ?></td>
                            <td><strong><?= h($s['visningsnavn'] ?: $s['fornavn'] . ' ' . $s['etternavn']) ?></strong></td>
                            <td style="color:var(--gra-500)"><?= h($s['posisjon1'] ?? '–') ?></td>
                            <td><?= (int)$s['ant_kamper'] ?></td>
                            <td style="font-weight:600;color:var(--farge-primaer)"><?= $maal ?></td>
                            <td><?= $a1 ?></td>
                            <td><?= $a2 ?></td>
                            <td>
                                <strong><?= $poeng ?></strong>
                                <?php if ($poeng > 0): ?>
                                    <span style="font-size:0.75rem;color:var(--gra-500);margin-left:0.3rem">(<?= $maal ?>+<?= $assist ?>)</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p style="font-size:0.8rem;color:var(--gra-500);margin-top:0.75rem">Poeng = mål + assist. Spillere uten kampdeltakelse og poeng vises ikke.</p>
        </div>
    <?php endif; ?>

    <?php if ($kan_redigere): ?></div></div><?php endif; ?>
</div>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
