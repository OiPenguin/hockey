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

$sorter_felt = in_array($_GET['sorter'] ?? '', ['etternavn', 'fornavn', 'nivaa', 'spillerstatus'])
    ? $_GET['sorter'] : 'etternavn';
$sorter_ret  = ($_GET['ret'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

$vis_inaktive = isset($_GET['inaktive']);
$lag_id = aktiv_lag_id();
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

$hurtig_url = url('admin/spillere/hurtig');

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
                            <th>Medspiller 1</th>
                            <th>Medspiller 2</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($spillere)): ?>
                            <tr><td colspan="8" style="color:var(--gra-400);text-align:center;padding:2rem">
                                Ingen spillere registrert ennå.
                                <a href="<?= url('admin/import') ?>">Importer spillere</a> eller
                                <a href="<?= url('admin/spillere/rediger') ?>">legg til manuelt</a>.
                            </td></tr>
                        <?php endif; ?>
                        <?php foreach ($spillere as $s): ?>
                            <tr>
                                <td>
                                    <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap">
                                        <strong><?= h($s['etternavn']) ?>, <?= h($s['fornavn']) ?></strong>
                                        <form method="POST" action="<?= $hurtig_url ?>" style="line-height:1">
                                            <?= csrf_felt() ?>
                                            <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                            <input type="hidden" name="felt" value="aktiv">
                                            <label title="<?= $s['aktiv'] ? 'Deaktiver' : 'Aktiver' ?>"
                                                   style="cursor:pointer;display:inline-flex;align-items:center;gap:0.25rem;font-size:0.75rem;color:var(--gra-500)">
                                                <input type="checkbox" name="verdi" value="1"
                                                       <?= $s['aktiv'] ? 'checked' : '' ?>
                                                       onchange="document.getElementById('aktiv-form-<?= $s['id'] ?>').submit()"
                                                       style="margin:0">
                                            </label>
                                            <button type="submit" id="aktiv-form-<?= $s['id'] ?>" style="display:none"></button>
                                        </form>
                                        <?php if (!$s['aktiv']): ?>
                                            <span class="merke merke--gra">Inaktiv</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <form method="POST" action="<?= $hurtig_url ?>">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <input type="hidden" name="felt" value="visningsnavn">
                                        <input type="text" name="verdi" value="<?= h($s['visningsnavn'] ?? '') ?>"
                                               placeholder="–"
                                               class="hurtig-tekst"
                                               onblur="if(this.value !== this.defaultValue) this.form.submit()"
                                               onkeydown="if(event.key==='Enter'){event.preventDefault();this.form.submit()}">
                                    </form>
                                </td>
                                <td>
                                    <form method="POST" action="<?= $hurtig_url ?>">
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
                                    <form method="POST" action="<?= $hurtig_url ?>" style="display:flex;align-items:center;gap:0.4rem">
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
                                    <form method="POST" action="<?= $hurtig_url ?>">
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
                                <td>
                                    <form method="POST" action="<?= $hurtig_url ?>">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <input type="hidden" name="felt" value="foretrukket_medspiller1">
                                        <select name="verdi" onchange="this.form.submit()" class="hurtig-select">
                                            <option value="0">–</option>
                                            <?php foreach ($alle_spillernavn as $sid => $snavn): ?>
                                                <?php if ($sid === $s['id']) continue; ?>
                                                <option value="<?= $sid ?>" <?= (int)$s['foretrukket_medspiller1'] === $sid ? 'selected' : '' ?>><?= h($snavn) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
                                </td>
                                <td>
                                    <form method="POST" action="<?= $hurtig_url ?>">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <input type="hidden" name="felt" value="foretrukket_medspiller2">
                                        <select name="verdi" onchange="this.form.submit()" class="hurtig-select">
                                            <option value="0">–</option>
                                            <?php foreach ($alle_spillernavn as $sid => $snavn): ?>
                                                <?php if ($sid === $s['id']) continue; ?>
                                                <option value="<?= $sid ?>" <?= (int)$s['foretrukket_medspiller2'] === $sid ? 'selected' : '' ?>><?= h($snavn) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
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
<style>
.hurtig-tekst {
    width: 110px;
    font-size: 0.85rem;
    padding: 0.2rem 0.4rem;
    border: 1px solid var(--gra-200);
    border-radius: var(--radius-s);
    background: transparent;
}
.hurtig-tekst:focus {
    border-color: var(--farge-primaer);
    outline: none;
    background: #fff;
}
</style>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
