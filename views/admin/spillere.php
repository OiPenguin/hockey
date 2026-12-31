<?php
declare(strict_types=1);
krev_rolle(2);

$pdo = db();

$pos_labels = [
    ''             => '–',
    'keeper'       => t('pos_keeper'),
    'venstre_wing' => t('pos_v_wing'),
    'senter'       => t('pos_senter'),
    'hoeyre_wing'  => t('pos_h_wing'),
    'venstre_back' => t('pos_v_back'),
    'hoeyre_back'  => t('pos_h_back'),
];

$sorter_felt = in_array($_GET['sorter'] ?? '', ['etternavn', 'fornavn', 'nivaa', 'spillerstatus', 'posisjon1', 'draktnummer'])
    ? $_GET['sorter'] : 'etternavn';
$sorter_ret  = ($_GET['ret'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

$vis_inaktive   = isset($_GET['inaktive']);
$filter_status  = in_array($_GET['status'] ?? '', ['lag', 'gjest', 'lagledelse', 'passiv'])
    ? $_GET['status'] : '';
$filter_posisjon = in_array($_GET['pos'] ?? '', ['keeper', 'venstre_wing', 'senter', 'hoeyre_wing', 'venstre_back', 'hoeyre_back'])
    ? $_GET['pos'] : '';
$filter_aktivitet = max(0, (int)($_GET['akt'] ?? 0));

$lag_id = aktiv_lag_id();

// Hent siste aktiviteter for aktivitetsfilter-dropdown
$aktiviteter_stmt = $pdo->prepare(
    "SELECT t.id, t.dato, t.type, s.navn AS sted_navn,
            COUNT(d.id) AS ant_deltakere
     FROM treninger t
     LEFT JOIN steder s ON s.id = t.sted_id
     LEFT JOIN deltakelse d ON d.trening_id = t.id
     WHERE t.lag_id = ? AND t.dato <= date('now')
     GROUP BY t.id ORDER BY t.dato DESC LIMIT 25"
);
$aktiviteter_stmt->execute([$lag_id]);
$aktiviteter_for_filter = $aktiviteter_stmt->fetchAll();

$where = ['s.aktiv = 1'];
$params = [$lag_id];
if (!$vis_inaktive) $where[] = 'ls.aktiv = 1';
if ($filter_status)   { $where[] = 'ls.spillerstatus = ?'; $params[] = $filter_status; }
if ($filter_posisjon) { $where[] = 'ls.posisjon1 = ?';     $params[] = $filter_posisjon; }
if ($filter_aktivitet) {
    $where[] = 's.id IN (SELECT spiller_id FROM deltakelse WHERE trening_id = ?)';
    $params[] = $filter_aktivitet;
}
$where_sql = implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, s.epost, s.telefon, s.bilde,
            ls.nivaa, ls.draktnummer, ls.posisjon1, ls.spillerstatus,
            ls.foretrukket_medspiller1, ls.foretrukket_medspiller2,
            ls.aktiv, ls.bruker_id
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     WHERE {$where_sql}
     ORDER BY CASE WHEN {$sorter_felt} IS NULL THEN 1 ELSE 0 END,
              {$sorter_felt} {$sorter_ret}, s.fornavn ASC"
);
$stmt->execute($params);
$spillere = $stmt->fetchAll();
$ids_param = implode(',', array_column($spillere, 'id'));

$alle_spillernavn = [];
$sn_stmt = $pdo->prepare(
    "SELECT s.id, s.fornavn, s.etternavn FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     WHERE s.aktiv = 1 AND ls.spillerstatus IN ('lag', 'gjest')"
);
$sn_stmt->execute([$lag_id]);
foreach ($sn_stmt->fetchAll() as $sn) {
    $alle_spillernavn[$sn['id']] = $sn['fornavn'] . ' ' . $sn['etternavn'];
}

$hurtig_url = url('admin/spillere/hurtig');

// Bygg tilbake-querystring for å bevare filter etter inline-endringer
$tilbake_qs = http_build_query(array_filter([
    'sorter'   => $_GET['sorter']   ?? '',
    'ret'      => $_GET['ret']      ?? '',
    'inaktive' => isset($_GET['inaktive']) ? '1' : '',
    'status'   => $_GET['status']   ?? '',
    'pos'      => $_GET['pos']      ?? '',
    'akt'      => $filter_aktivitet ?: '',
]));

$sidetittel = t('spillere');
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel"><?= h(t('spillere')) ?> (<?= count($spillere) ?>)</h1>
                <div class="knapp-rad" style="margin-top:0">
                    <a href="<?= url('admin/spillere/rediger') ?>" class="knapp knapp--primaer"><?= h(t('ny_spiller')) ?></a>
                    <a href="<?= url('admin/import') ?>" class="knapp knapp--sekunder"><?= h(t('meny_importer')) ?></a>
                    <a href="<?= url('admin/spillere/auto-passiv') ?>" class="knapp knapp--sekunder" title="<?= h(t('auto_passiv_tittel')) ?>"><?= h(t('auto_passiv')) ?></a>
                    <a href="<?= url('admin/spillere/duplikater') ?>" class="knapp knapp--sekunder" title="Finn spillere som kan være registrert to ganger">Duplikatsjekk</a>
                </div>
            </div>

            <?php
            function filter_url(array|string $endre, string $verdi = ''): string {
                global $filter_aktivitet;
                $p = array_filter([
                    'sorter'   => $_GET['sorter']  ?? '',
                    'ret'      => $_GET['ret']     ?? '',
                    'inaktive' => isset($_GET['inaktive']) ? '1' : '',
                    'status'   => $_GET['status']  ?? '',
                    'pos'      => $_GET['pos']     ?? '',
                    'akt'      => $filter_aktivitet ?: '',
                ]);
                $endringer = is_array($endre) ? $endre : [$endre => $verdi];
                foreach ($endringer as $k => $v) {
                    if ($v === '') unset($p[$k]);
                    else $p[$k] = $v;
                }
                return url('admin/spillere') . ($p ? '?' . http_build_query($p) : '');
            }
            ?>
            <div style="margin-bottom:var(--gap-s)">
                <input type="text" id="spiller-sok" placeholder="<?= h(t('sok_paa_navn')) ?>"
                       style="width:100%;max-width:280px;padding:0.4rem 0.75rem;border:1px solid var(--gra-200);border-radius:var(--radius-s);font-size:0.875rem">
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:0.4rem;margin-bottom:var(--gap-m);align-items:center">
                <span style="font-size:0.8rem;color:var(--gra-500)"><?= h(t('spillerstatus')) ?>:</span>
                <?php foreach (['' => t('alle'), 'lag' => t('lag'), 'gjest' => t('status_gjest'), 'lagledelse' => t('status_lagledelse'), 'passiv' => t('status_passiv')] as $val => $lbl): ?>
                    <a href="<?= filter_url('status', $val) ?>"
                       class="knapp knapp--liten <?= $filter_status === $val ? 'knapp--primaer' : 'knapp--sekunder' ?>">
                        <?= h($lbl) ?>
                    </a>
                <?php endforeach; ?>
                <span style="font-size:0.8rem;color:var(--gra-500);margin-left:0.5rem"><?= h(t('posisjon')) ?>:</span>
                <?php foreach (['' => t('alle'), 'keeper' => t('pos_keeper'), 'venstre_wing' => t('pos_v_wing'), 'senter' => t('pos_senter'), 'hoeyre_wing' => t('pos_h_wing'), 'venstre_back' => t('pos_v_back'), 'hoeyre_back' => t('pos_h_back')] as $val => $lbl): ?>
                    <a href="<?= filter_url('pos', $val) ?>"
                       class="knapp knapp--liten <?= $filter_posisjon === $val ? 'knapp--primaer' : 'knapp--sekunder' ?>">
                        <?= h($lbl) ?>
                    </a>
                <?php endforeach; ?>
                <span style="color:var(--gra-200);margin-left:0.25rem">|</span>
                <a href="<?= filter_url('inaktive', $vis_inaktive ? '' : '1') ?>"
                   class="knapp knapp--liten <?= $vis_inaktive ? 'knapp--primaer' : 'knapp--sekunder' ?>">
                    <?= h(t('vis_inaktive')) ?>
                </a>
            </div>
            <?php if (!empty($aktiviteter_for_filter)): ?>
            <div style="display:flex;align-items:center;gap:0.5rem;margin-bottom:var(--gap-m);flex-wrap:wrap">
                <span style="font-size:0.8rem;color:var(--gra-500)">Aktivitetsfilter:</span>
                <form method="GET" action="" style="display:flex;gap:0.5rem;align-items:center">
                    <?php foreach (['sorter','ret','status','pos'] as $_k): if (!empty($_GET[$_k])): ?>
                        <input type="hidden" name="<?= h($_k) ?>" value="<?= h($_GET[$_k]) ?>">
                    <?php endif; endforeach; ?>
                    <?php if (isset($_GET['inaktive'])): ?><input type="hidden" name="inaktive" value="1"><?php endif; ?>
                    <select name="akt" onchange="this.form.submit()" style="font-size:0.85rem;padding:0.3rem 0.5rem;border:1px solid var(--gra-200);border-radius:var(--radius-s);max-width:280px">
                        <option value="">– Alle spillere –</option>
                        <?php foreach ($aktiviteter_for_filter as $akt): ?>
                        <option value="<?= (int)$akt['id'] ?>" <?= $filter_aktivitet === (int)$akt['id'] ? 'selected' : '' ?>>
                            <?= h(dato_no($akt['dato'])) ?><?= $akt['type'] === 'kamp' ? ' (kamp)' : '' ?><?= $akt['sted_navn'] ? ' – ' . h($akt['sted_navn']) : '' ?> (<?= (int)$akt['ant_deltakere'] ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($filter_aktivitet): ?>
                    <a href="<?= filter_url('akt', '') ?>" class="knapp knapp--liten knapp--sekunder">×</a>
                    <?php endif; ?>
                </form>
                <?php if ($filter_aktivitet): ?>
                <span style="font-size:0.8rem;color:var(--farge-primaer);font-weight:600">
                    <?= count($spillere) ?> spillere i denne aktiviteten
                </span>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="tabell-wrapper">
                <table class="tabell">
                    <thead>
                        <tr>
                            <?php
                            function sort_pil(string $felt, string $akt_felt, string $akt_ret): string {
                                return $akt_felt === $felt ? ($akt_ret === 'asc' ? ' ▲' : ' ▼') : '';
                            }
                            ?>
                            <th><a href="<?= filter_url(['sorter'=>'etternavn','ret'=>$sorter_felt==='etternavn'&&$sorter_ret==='asc'?'desc':'asc']) ?>"><?= h(t('navn')) ?><?= sort_pil('etternavn',$sorter_felt,$sorter_ret) ?></a></th>
                            <th><?= h(t('visningsnavn')) ?></th>
                            <th><a href="<?= filter_url(['sorter'=>'draktnummer','ret'=>$sorter_felt==='draktnummer'&&$sorter_ret==='asc'?'desc':'asc']) ?>">#<?= sort_pil('draktnummer',$sorter_felt,$sorter_ret) ?></a></th>
                            <th><a href="<?= filter_url(['sorter'=>'posisjon1','ret'=>$sorter_felt==='posisjon1'&&$sorter_ret==='asc'?'desc':'asc']) ?>"><?= h(t('posisjon')) ?><?= sort_pil('posisjon1',$sorter_felt,$sorter_ret) ?></a></th>
                            <th><a href="<?= filter_url(['sorter'=>'nivaa','ret'=>$sorter_felt==='nivaa'&&$sorter_ret==='asc'?'desc':'asc']) ?>"><?= h(t('nivaa')) ?><?= sort_pil('nivaa',$sorter_felt,$sorter_ret) ?></a></th>
                            <th><a href="<?= filter_url(['sorter'=>'spillerstatus','ret'=>$sorter_felt==='spillerstatus'&&$sorter_ret==='asc'?'desc':'asc']) ?>"><?= h(t('spillerstatus')) ?><?= sort_pil('spillerstatus',$sorter_felt,$sorter_ret) ?></a></th>
                            <th><?= h(t('medspiller_1')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($spillere)): ?>
                            <tr><td colspan="7" style="color:var(--gra-400);text-align:center;padding:2rem">
                                <?= h(t('ingen_spillere')) ?>
                                <a href="<?= url('admin/import') ?>"><?= h(t('importer_spillere')) ?></a> <?= h(t('eller')) ?>
                                <a href="<?= url('admin/spillere/rediger') ?>"><?= h(t('legg_til_manuelt')) ?></a>.
                            </td></tr>
                        <?php endif; ?>
                        <?php foreach ($spillere as $s): ?>
                            <tr class="<?= !$s['aktiv'] ? 'rad--inaktiv' : '' ?>" data-navn="<?= h(mb_strtolower($s['etternavn'] . ' ' . $s['fornavn'])) ?>">
                                <td style="min-width:160px;white-space:nowrap">
                                    <span class="spiller-navn" style="display:inline-flex;align-items:center;gap:0.4rem">
                                        <?= spiller_avatar_html($s['bilde'] ?? null, $s['fornavn'] . ' ' . $s['etternavn'], 28) ?>
                                        <span><strong><?= h($s['etternavn']) ?></strong>, <?= h($s['fornavn']) ?></span>
                                        <?php if ($s['bruker_id']): ?>
                                            <span title="Koblet til brukerkonto" style="color:var(--farge-primaer);font-size:0.65rem;vertical-align:middle">●</span>
                                        <?php endif; ?>
                                    </span>
                                    <?php if (!$s['aktiv']): ?>
                                        <span class="merke merke--gra" style="font-size:0.65rem;vertical-align:middle"><?= h(t('inaktiv')) ?></span>
                                    <?php endif; ?>
                                    <div class="spiller-actions">
                                        <form method="POST" action="<?= $hurtig_url ?>" style="display:inline">
                                            <?= csrf_felt() ?>
                                            <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                            <input type="hidden" name="felt" value="aktiv">
                                            <input type="hidden" name="verdi" value="<?= $s['aktiv'] ? '0' : '1' ?>">
                                            <input type="hidden" name="tilbake_qs" value="<?= h($tilbake_qs) ?>">
                                            <button type="submit" class="spiller-toggle-aktiv" title="<?= $s['aktiv'] ? h(t('deaktiver_spiller')) : h(t('aktiver_spiller')) ?>">
                                                <?= $s['aktiv'] ? h(t('deaktiver')) : h(t('aktiver')) ?>
                                            </button>
                                        </form>
                                        <a href="<?= url('admin/spillere/rediger') ?>?id=<?= $s['id'] ?><?= $tilbake_qs ? '&tilbake=' . urlencode($tilbake_qs) : '' ?><?= $ids_param ? '&ids=' . urlencode($ids_param) : '' ?>" class="spiller-rediger-lenke"><?= h(t('rediger')) ?></a>
                                    </div>
                                </td>
                                <td>
                                    <form method="POST" action="<?= $hurtig_url ?>">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <input type="hidden" name="felt" value="visningsnavn">
                                        <input type="hidden" name="tilbake_qs" value="<?= h($tilbake_qs) ?>">
                                        <input type="text" name="verdi" value="<?= h($s['visningsnavn'] ?? '') ?>"
                                               placeholder="–"
                                               class="hurtig-tekst"
                                               style="width:85px"
                                               onblur="if(this.value !== this.defaultValue) this.form.submit()"
                                               onkeydown="if(event.key==='Enter'){event.preventDefault();this.form.submit()}">
                                    </form>
                                </td>
                                <td>
                                    <form method="POST" action="<?= $hurtig_url ?>">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <input type="hidden" name="felt" value="draktnummer">
                                        <input type="hidden" name="tilbake_qs" value="<?= h($tilbake_qs) ?>">
                                        <input type="number" name="verdi" value="<?= (int)($s['draktnummer'] ?? 0) ?: '' ?>"
                                               min="1" max="99" placeholder="–"
                                               class="hurtig-tekst"
                                               style="width:62px;text-align:center"
                                               onblur="if(this.value !== this.defaultValue) this.form.submit()"
                                               onkeydown="if(event.key==='Enter'){event.preventDefault();this.form.submit()}">
                                    </form>
                                </td>
                                <td>
                                    <form method="POST" action="<?= $hurtig_url ?>">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <input type="hidden" name="felt" value="posisjon1">
                                        <input type="hidden" name="tilbake_qs" value="<?= h($tilbake_qs) ?>">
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
                                        <input type="hidden" name="tilbake_qs" value="<?= h($tilbake_qs) ?>">
                                        <span class="nivaa-stolper" aria-hidden="true">
                                            <?php for ($i = 1; $i <= 10; $i++): ?>
                                                <span class="nivaa-stolper__stav <?= $i <= $n ? 'nivaa-stolper__stav--aktiv' : '' ?>"
                                                      style="height:<?= (4 + $i * 1.2) ?>px"></span>
                                            <?php endfor; ?>
                                        </span>
                                        <input type="number" name="verdi" value="<?= $n ?>" min="1" max="10"
                                               onblur="if(this.value!=this.defaultValue)this.form.submit()"
                                               onkeydown="if(event.key==='Enter'){event.preventDefault();this.form.submit()}"
                                               class="nivaa-input">
                                    </form>
                                </td>
                                <td>
                                    <form method="POST" action="<?= $hurtig_url ?>">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <input type="hidden" name="felt" value="spillerstatus">
                                        <input type="hidden" name="tilbake_qs" value="<?= h($tilbake_qs) ?>">
                                        <select name="verdi" onchange="this.form.submit()" class="hurtig-select hurtig-select--<?= h($s['spillerstatus']) ?>">
                                            <option value="lag" <?= $s['spillerstatus']==='lag' ? 'selected' : '' ?>><?= h(t('lag')) ?></option>
                                            <option value="gjest" <?= $s['spillerstatus']==='gjest' ? 'selected' : '' ?>><?= h(t('status_gjest')) ?></option>
                                            <option value="lagledelse" <?= $s['spillerstatus']==='lagledelse' ? 'selected' : '' ?>><?= h(t('status_lagledelse')) ?></option>
                                            <option value="passiv" <?= $s['spillerstatus']==='passiv' ? 'selected' : '' ?>><?= h(t('status_passiv')) ?></option>
                                        </select>
                                    </form>
                                </td>
                                <td style="max-width:140px">
                                    <form method="POST" action="<?= $hurtig_url ?>">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <input type="hidden" name="felt" value="foretrukket_medspiller1">
                                        <input type="hidden" name="tilbake_qs" value="<?= h($tilbake_qs) ?>">
                                        <select name="verdi" onchange="this.form.submit()" class="hurtig-select" style="max-width:135px">
                                            <option value="0">–</option>
                                            <?php foreach ($alle_spillernavn as $sid => $snavn): ?>
                                                <?php if ($sid === $s['id']) continue; ?>
                                                <option value="<?= $sid ?>" <?= (int)$s['foretrukket_medspiller1'] === $sid ? 'selected' : '' ?>><?= h($snavn) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </form>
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
.spiller-toggle-aktiv {
    background: none;
    border: 1px solid currentColor;
    border-radius: 3px;
    padding: 0.1rem 0.4rem;
    font-size: 0.65rem;
    color: var(--gra-500);
    cursor: pointer;
    vertical-align: middle;
}
.spiller-toggle-aktiv:hover { color: var(--farge-primaer); border-color: var(--farge-primaer); }
.rad--inaktiv .spiller-toggle-aktiv { color: var(--farge-primaer); border-color: var(--farge-primaer); font-weight: 600; }
.spiller-actions { display:flex; align-items:center; gap:0.5rem; margin-top:0.2rem; }
.spiller-rediger-lenke {
    display:inline-block;
    font-size:0.75rem;
    padding:0.1rem 0.5rem;
    border:1px solid var(--farge-primaer);
    border-radius:var(--radius-s);
    color:var(--farge-primaer);
    text-decoration:none;
    line-height:1.6;
    white-space:nowrap;
}
.spiller-rediger-lenke:hover { background:var(--farge-primaer); color:#fff; text-decoration:none; }
.rad--inaktiv td { color: var(--gra-400, #aaa); }
.rad--inaktiv td select, .rad--inaktiv td input { opacity: 0.5; }
.rad--inaktiv .nivaa-stolper__stav--aktiv { opacity: 0.4; }
.tabell td { padding-top: 0.3rem; padding-bottom: 0.3rem; }
</style>
<script>
document.getElementById('spiller-sok').addEventListener('input', function() {
    const q = this.value.toLowerCase().trim();
    document.querySelectorAll('.tabell tbody tr[data-navn]').forEach(tr => {
        tr.style.display = !q || tr.dataset.navn.includes(q) ? '' : 'none';
    });
});
</script>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
