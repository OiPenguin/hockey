<?php
declare(strict_types=1);
krev_rolle(2);

$pdo = db();

$pos_labels = [
    ''             => '–',
    'keeper'       => 'Keeper',
    'venstre_wing' => 'V-ving',
    'senter'       => 'Senter',
    'hoeyre_wing'  => 'H-ving',
    'venstre_back' => 'V-back',
    'hoeyre_back'  => 'H-back',
];

// Sortering
$sorter_felt = in_array($_GET['sorter'] ?? '', ['etternavn', 'fornavn', 'nivaa', 'spillerstatus'])
    ? $_GET['sorter'] : 'etternavn';
$sorter_ret  = ($_GET['ret'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

// Filter
$vis_inaktive = isset($_GET['inaktive']);
$lag_id = aktiv_lag_id();
$aktiv_filter = $vis_inaktive ? '' : ' AND aktiv = 1';

$aktiv_filter_sql = $vis_inaktive ? '' : ' AND ls.aktiv = 1';
$stmt = $pdo->prepare(
    "SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, s.epost, s.telefon,
            ls.nivaa, ls.posisjon1, ls.spillerstatus,
            ls.foretrukket_medspiller1, ls.foretrukket_medspiller2,
            ls.aktiv, ls.bruker_id
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     WHERE s.aktiv = 1 {$aktiv_filter_sql}
     ORDER BY {$sorter_felt} {$sorter_ret}, s.fornavn ASC"
);
$stmt->execute([$lag_id]);
$spillere = $stmt->fetchAll();

// Hent spillernavn for medspiller-oppslag
$alle_spillernavn = [];
$sn_stmt = $pdo->prepare(
    'SELECT s.id, s.fornavn, s.etternavn FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     WHERE s.aktiv = 1'
);
$sn_stmt->execute([$lag_id]);
foreach ($sn_stmt->fetchAll() as $s) {
    $alle_spillernavn[$s['id']] = $s['fornavn'] . ' ' . $s['etternavn'];
}

$sidetittel = 'Spillere';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Spillere (<?= count($spillere) ?>)</h1>
                <div class="knapp-rad" style="margin-top:0">
                    <a href="<?= url('admin/spillere/rediger') ?>" class="knapp knapp--primaer">+ Ny spiller</a>
                    <a href="<?= url('admin/import') ?>" class="knapp knapp--sekunder">Importer</a>
                </div>
            </div>

            <div style="margin-bottom:var(--gap-m)">
                <label style="display:inline-flex;align-items:center;gap:var(--gap-s);font-size:0.9rem">
                    <input type="checkbox" <?= $vis_inaktive ? 'checked' : '' ?>
                           onchange="location.href='<?= url('admin/spillere') ?>?inaktive=' + (this.checked ? '1' : '')">
                    Vis inaktive spillere
                </label>
            </div>

            <div class="tabell-wrapper">
                <table class="tabell">
                    <thead>
                        <tr>
                            <th><a href="?sorter=etternavn&ret=<?= $sorter_felt === 'etternavn' && $sorter_ret === 'asc' ? 'desc' : 'asc' ?>">Navn</a></th>
                            <th>Visningsnavn</th>
                            <th>Posisjon</th>
                            <th><a href="?sorter=nivaa&ret=<?= $sorter_felt === 'nivaa' && $sorter_ret === 'asc' ? 'desc' : 'asc' ?>">Nivå</a></th>
                            <th>Status</th>
                            <th>Foretrukket medspiller</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($spillere)): ?>
                            <tr><td colspan="7" style="color:var(--gra-400);text-align:center;padding:2rem">
                                Ingen spillere registrert ennå.
                                <a href="<?= url('admin/import') ?>">Importer spillere</a> eller
                                <a href="<?= url('admin/spillere/rediger') ?>">legg til manuelt</a>.
                            </td></tr>
                        <?php endif; ?>
                        <?php foreach ($spillere as $s): ?>
                            <tr>
                                <td>
                                    <strong><?= h($s['etternavn']) ?>, <?= h($s['fornavn']) ?></strong>
                                    <?php if (!$s['aktiv']): ?>
                                        <span class="merke merke--gra" style="margin-left:0.5rem">Inaktiv</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= h($s['visningsnavn'] ?? '') ?></td>
                                <td>
                                    <form method="POST" action="<?= url('admin/spillere/hurtig') ?>">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <input type="hidden" name="felt" value="posisjon1">
                                        <select name="verdi" onchange="this.form.submit()" class="hurtig-select hurtig-select--pos">
                                            <?php foreach ($pos_labels as $val => $label): ?>
                                                <option value="<?= h($val) ?>" <?= ($s['posisjon1'] ?? '') === $val ? 'selected' : '' ?>><?= h($label) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                </td>
                                <td>
                                    <?php $n = (int)$s['nivaa']; ?>
                                    <form method="POST" action="<?= url('admin/spillere/hurtig') ?>" style="display:flex;align-items:center;gap:0.4rem">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <input type="hidden" name="felt" value="nivaa">
                                        <span class="nivaa-stolper" aria-hidden="true">
                                            <?php for ($i = 1; $i <= 10; $i++): ?>
                                                <span class="nivaa-stolper__stav <?= $i <= $n ? 'nivaa-stolper__stav--aktiv' : '' ?>"
                                                      style="height:<?= (4 + $i * 1.2) ?>px"></span>
                                            <?php endfor; ?>
                                        </span>
                                        <input type="number" name="verdi" value="<?= $n ?>" min="1" max="10"
                                               onchange="this.form.submit()" class="nivaa-input">
                                    </form>
                                </td>
                                <td>
                                    <form method="POST" action="<?= url('admin/spillere/hurtig') ?>">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <input type="hidden" name="felt" value="spillerstatus">
                                        <select name="verdi" onchange="this.form.submit()" class="hurtig-select hurtig-select--<?= h($s['spillerstatus']) ?>">
                                            <option value="lag" <?= $s['spillerstatus']==='lag' ? 'selected' : '' ?>>Lag</option>
                                            <option value="gjest" <?= $s['spillerstatus']==='gjest' ? 'selected' : '' ?>>Gjest</option>
                                            <option value="lagledelse" <?= $s['spillerstatus']==='lagledelse' ? 'selected' : '' ?>>Lagledelse</option>
                                            <option value="passiv" <?= $s['spillerstatus']==='passiv' ? 'selected' : '' ?>>Passiv</option>
                                        </select>
                                    </form>
                                </td>
                                <td style="font-size:0.85rem;color:var(--gra-600)">
                                    <?= $s['foretrukket_medspiller1'] ? h($alle_spillernavn[$s['foretrukket_medspiller1']] ?? '?') : '' ?>
                                    <?php if ($s['foretrukket_medspiller2']): ?>
                                        <br><?= h($alle_spillernavn[$s['foretrukket_medspiller2']] ?? '?') ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="<?= url('admin/spillere/rediger') ?>?id=<?= $s['id'] ?>" class="knapp knapp--sekunder knapp--liten">Rediger</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
