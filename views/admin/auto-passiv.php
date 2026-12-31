<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();
$antall_treninger  = max(1, min(20, (int)($_GET['n'] ?? 5)));
$maks_fremmote     = max(0, min(5,  (int)($_GET['m'] ?? 0)));

// Siste N treninger for dette laget
$siste_stmt = $pdo->prepare(
    "SELECT id, dato FROM treninger WHERE lag_id = ? AND dato <= date('now') ORDER BY dato DESC LIMIT ?"
);
$siste_stmt->execute([$lag_id, $antall_treninger]);
$siste_treninger = $siste_stmt->fetchAll();
$siste_ids = array_column($siste_treninger, 'id');

$kandidater = [];
if ($siste_ids) {
    $in = implode(',', array_fill(0, count($siste_ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT s.id, s.fornavn, s.etternavn, ls.spillerstatus,
                COUNT(d.id) AS oppmote
         FROM lag_spillere ls
         JOIN spillere s ON s.id = ls.spiller_id
         LEFT JOIN deltakelse d ON d.spiller_id = ls.spiller_id AND d.trening_id IN ($in)
         WHERE ls.lag_id = ? AND ls.spillerstatus IN ('lag','gjest') AND ls.aktiv = 1 AND s.aktiv = 1
         GROUP BY ls.spiller_id
         HAVING COUNT(d.id) <= ?
         ORDER BY s.etternavn, s.fornavn"
    );
    $stmt->execute([...$siste_ids, $lag_id, $maks_fremmote]);
    $kandidater = $stmt->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $ids = array_map('intval', $_POST['marker'] ?? []);
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE lag_spillere SET spillerstatus = 'passiv' WHERE spiller_id IN ($in) AND lag_id = ?")
            ->execute([...$ids, $lag_id]);
        flash_sett('ok', count($ids) . ' spiller(e) satt til passiv.');
    }
    redirect('admin/spillere');
}

$sidetittel = 'Auto-passiv';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Auto-passiv</h1>
                <a href="<?= url('admin/spillere') ?>" class="knapp knapp--sekunder">← Spillerliste</a>
            </div>

            <p style="color:var(--gra-600);margin-bottom:var(--gap-m)">
                Spillere med status <strong>Lag</strong> eller <strong>Gjest</strong> som har møtt opp
                færre ganger enn grensen de siste treningene. Merk av og sett til <strong>Passiv</strong> i ett steg.
            </p>

            <div style="margin-bottom:var(--gap-s);display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap">
                <span style="font-size:0.9rem">Sjekk siste</span>
                <?php foreach ([3, 5, 10] as $n): ?>
                    <a href="<?= url('admin/spillere/auto-passiv') ?>?n=<?= $n ?>&m=<?= $maks_fremmote ?>"
                       class="knapp knapp--liten <?= $antall_treninger === $n ? 'knapp--primaer' : 'knapp--sekunder' ?>">
                        <?= $n ?> treninger
                    </a>
                <?php endforeach; ?>
                <span style="font-size:0.8rem;color:var(--gra-500)">
                    (<?= count($siste_treninger) ?> treninger funnet)
                </span>
            </div>
            <div style="margin-bottom:var(--gap-m);display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap">
                <span style="font-size:0.9rem">Maks fremmøte</span>
                <?php foreach ([0 => '0 (aldri møtt)', 1 => '≤ 1', 2 => '≤ 2'] as $m => $lbl): ?>
                    <a href="<?= url('admin/spillere/auto-passiv') ?>?n=<?= $antall_treninger ?>&m=<?= $m ?>"
                       class="knapp knapp--liten <?= $maks_fremmote === $m ? 'knapp--primaer' : 'knapp--sekunder' ?>">
                        <?= $lbl ?>
                    </a>
                <?php endforeach; ?>
            </div>

            <?php if (empty($siste_treninger)): ?>
                <div class="melding melding--info">Ingen treninger registrert ennå.</div>
            <?php elseif (empty($kandidater)): ?>
                <div class="melding melding--ok">
                    Ingen spillere med ≤<?= $maks_fremmote ?> fremmøte de siste <?= $antall_treninger ?> treningene. Bra!
                </div>
            <?php else: ?>
                <form method="POST">
                    <?= csrf_felt() ?>
                    <div class="tabell-wrapper">
                        <table class="tabell">
                            <thead>
                                <tr>
                                    <th style="width:2rem">
                                        <input type="checkbox" id="merk-alle"
                                               onchange="document.querySelectorAll('.merk-spiller').forEach(c=>c.checked=this.checked)">
                                    </th>
                                    <th>Spiller</th>
                                    <th>Status</th>
                                    <th>Fremmøte (siste <?= $antall_treninger ?>)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($kandidater as $k): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" class="merk-spiller" name="marker[]"
                                               value="<?= $k['id'] ?>" checked>
                                    </td>
                                    <td>
                                        <a href="<?= url('admin/spillere/rediger') ?>?id=<?= $k['id'] ?>">
                                            <?= h($k['etternavn']) ?>, <?= h($k['fornavn']) ?>
                                        </a>
                                    </td>
                                    <td><span class="merke"><?= h($k['spillerstatus']) ?></span></td>
                                    <td style="color:var(--gra-500)"><?= (int)$k['oppmote'] ?> / <?= $antall_treninger ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="knapp-rad" style="margin-top:var(--gap-m)">
                        <button type="submit" class="knapp knapp--primaer">
                            Sett markerte til passiv
                        </button>
                        <a href="<?= url('admin/spillere') ?>" class="knapp knapp--sekunder">Avbryt</a>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
