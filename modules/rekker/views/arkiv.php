<?php
declare(strict_types=1);
krev_rolle(2);

$pdo = db();

// Enkel paginering
$side  = max(1, (int)($_GET['side'] ?? 1));
$per_s = 30;
$offset = ($side - 1) * $per_s;

$lag_id = aktiv_lag_id();
$tot_stmt = $pdo->prepare('SELECT COUNT(*) FROM treninger WHERE lag_id = ?');
$tot_stmt->execute([$lag_id]);
$totalt = (int)$tot_stmt->fetchColumn();
$sider  = (int)ceil($totalt / $per_s);

$treninger = $pdo->prepare(
    'SELECT t.*, s.navn AS sted_navn,
            COUNT(DISTINCT d.id) AS ant_deltakere,
            COUNT(DISTINCT r.id) AS ant_rekker
     FROM treninger t
     LEFT JOIN steder s ON s.id = t.sted_id
     LEFT JOIN deltakelse d ON d.trening_id = t.id
     LEFT JOIN rekker r ON r.trening_id = t.id
     WHERE t.lag_id = ?
     GROUP BY t.id
     ORDER BY t.dato DESC, t.id DESC
     LIMIT ? OFFSET ?'
);
$treninger->execute([$lag_id, $per_s, $offset]);
$treninger = $treninger->fetchAll();

$sidetittel = t('treningsarkiv');
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
    <div class="sidetopp">
        <h1 class="sidetopp__tittel"><?= h(t('treningsarkiv')) ?> (<?= $totalt ?>)</h1>
        <a href="<?= url('rekker/ny') ?>" class="knapp knapp--primaer"><?= h(t('ny_trening_btn')) ?></a>
    </div>

    <div class="tabell-wrapper">
        <table class="tabell">
            <thead>
                <tr>
                    <th><?= h(t('dato')) ?></th>
                    <th><?= h(t('starttid')) ?></th>
                    <th><?= h(t('sted')) ?></th>
                    <th><?= h(t('type')) ?></th>
                    <th><?= h(t('deltakere')) ?></th>
                    <th><?= h(t('rekker_tittel')) ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($treninger as $t): ?>
                <tr>
                    <td><strong><?= h(dato_no($t['dato'])) ?></strong></td>
                    <td><?= $t['starttid'] ? h(substr($t['starttid'], 0, 5)) : '–' ?></td>
                    <td><?= $t['sted_navn'] ? h($t['sted_navn']) : '–' ?></td>
                    <td>
                        <?php if (($t['type'] ?? 'trening') === 'kamp'): ?>
                            <span class="merke merke--aksent"><?= h(t('kamp_type')) ?></span>
                        <?php else: ?>
                            <span class="merke merke--gra"><?= h(t('trening')) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= (int)$t['ant_deltakere'] ?></td>
                    <td>
                        <?php if ($t['ant_rekker'] > 0): ?>
                            <span class="merke merke--ok"><?= h(t('ja')) ?></span>
                        <?php else: ?>
                            <span class="merke merke--gra"><?= h(t('nei')) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="<?= url('rekker/rediger') ?>?trening_id=<?= $t['id'] ?>" class="knapp knapp--sekunder knapp--liten"><?= h(t('aapne')) ?></a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($treninger)): ?>
                    <tr><td colspan="7" style="text-align:center;color:var(--gra-400);padding:2rem"><?= h(t('ingen_treninger')) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($sider > 1): ?>
    <div style="display:flex;gap:0.5rem;margin-top:1.5rem;flex-wrap:wrap">
        <?php for ($i = 1; $i <= $sider; $i++): ?>
            <a href="?side=<?= $i ?>" class="knapp <?= $i === $side ? 'knapp--primaer' : 'knapp--sekunder' ?> knapp--liten"><?= $i ?></a>
        <?php endfor; ?>
    </div>
    <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
