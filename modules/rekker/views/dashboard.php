<?php
declare(strict_types=1);
krev_rolle(1);
$kan_redigere = har_rolle(2);

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'toggle_type' && $kan_redigere) {
    csrf_verifiser();
    $toggle_id = (int)($_POST['trening_id'] ?? 0);
    if ($toggle_id) {
        $pdo->prepare("UPDATE treninger SET type = CASE WHEN type = 'kamp' THEN 'trening' ELSE 'kamp' END WHERE id = ? AND lag_id = ?")
            ->execute([$toggle_id, aktiv_lag_id()]);
    }
    redirect('rekker');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'toggle_avlyst' && $kan_redigere) {
    csrf_verifiser();
    $toggle_id = (int)($_POST['trening_id'] ?? 0);
    if ($toggle_id) {
        $pdo->prepare('UPDATE treninger SET avlyst = CASE WHEN avlyst = 1 THEN 0 ELSE 1 END WHERE id = ? AND lag_id = ?')
            ->execute([$toggle_id, aktiv_lag_id()]);
    }
    redirect('rekker');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['handling'] ?? '', ['slett_trening', 'slett_kamp']) && $kan_redigere) {
    csrf_verifiser();
    $slett_id = (int)($_POST['trening_id'] ?? 0);
    if ($slett_id) {
        $pdo->prepare('DELETE FROM treninger WHERE id = ? AND lag_id = ?')
            ->execute([$slett_id, aktiv_lag_id()]);
    }
    flash_sett('ok', t('aktivitet_slettet'));
    redirect('rekker');
}

$lag_id_dash = aktiv_lag_id();

$sql_felles =
    "SELECT t.*, s.navn AS sted_navn, s.adresse AS sted_adresse,
            COUNT(DISTINCT d.id) AS antall_deltakere,
            MAX(CASE WHEN r.id IS NOT NULL THEN 1 ELSE 0 END) AS har_rekker,
            MAX(tr.lag_a_maal) AS lag_a_maal, MAX(tr.lag_b_maal) AS lag_b_maal,
            COALESCE(t.avlyst, 0) AS avlyst,
            MAX(CASE WHEN kk.status = 'avsluttet' THEN 1 ELSE 0 END) AS ks_avsluttet
     FROM treninger t
     LEFT JOIN steder s ON s.id = t.sted_id
     LEFT JOIN deltakelse d ON d.trening_id = t.id
     LEFT JOIN rekker r ON r.trening_id = t.id
     LEFT JOIN treningsresultat tr ON tr.trening_id = t.id
     LEFT JOIN kampsekretariat_kamper kk ON kk.trening_id = t.id AND (kk.er_demo = 0 OR kk.er_demo IS NULL)
     WHERE t.lag_id = ? AND t.dato %s ?
     GROUP BY t.id";
$i_dag = (new DateTimeImmutable('now', new DateTimeZone('Europe/Oslo')))->format('Y-m-d');

// Kommende: nærmeste først. Tidligere: nyeste først.
$stmt = $pdo->prepare(sprintf($sql_felles, '>=') . ' ORDER BY t.dato ASC, t.starttid ASC, t.id ASC');
$stmt->execute([$lag_id_dash, $i_dag]);
$kommende = $stmt->fetchAll();

$stmt = $pdo->prepare(sprintf($sql_felles, '<') . ' ORDER BY t.dato DESC, t.starttid DESC, t.id DESC LIMIT 20');
$stmt->execute([$lag_id_dash, $i_dag]);
$tidligere = $stmt->fetchAll();

$treninger = array_merge($kommende, $tidligere);

$deltakere_per_tr = [];
if ($treninger) {
    $alle_ids = array_column($treninger, 'id');
    $in_p = implode(',', array_fill(0, count($alle_ids), '?'));
    $d_stmt = $pdo->prepare(
        "SELECT d.trening_id, s.fornavn, s.etternavn, s.visningsnavn
         FROM deltakelse d
         JOIN spillere s ON s.id = d.spiller_id
         WHERE d.trening_id IN ($in_p)
         ORDER BY s.etternavn, s.fornavn"
    );
    $d_stmt->execute($alle_ids);
    foreach ($d_stmt->fetchAll() as $d) {
        $deltakere_per_tr[(int)$d['trening_id']][] = $d['visningsnavn'] ?: trim($d['fornavn'] . ' ' . $d['etternavn']);
    }
}

// Statistikk for admin
$dash_stats = null;
if ($kan_redigere) {
    $sp_st = $pdo->prepare('SELECT COUNT(*) FROM lag_spillere WHERE lag_id = ? AND aktiv = 1');
    $sp_st->execute([$lag_id_dash]);
    $tr_st = $pdo->prepare("SELECT COUNT(*) FROM treninger WHERE lag_id = ? AND type = 'trening' AND dato < ?");
    $tr_st->execute([$lag_id_dash, $i_dag]);
    $ka_st = $pdo->prepare("SELECT COUNT(*) FROM treninger WHERE lag_id = ? AND type = 'kamp' AND dato < ?");
    $ka_st->execute([$lag_id_dash, $i_dag]);
    $dash_stats = [
        'spillere'  => (int)$sp_st->fetchColumn(),
        'treninger' => (int)$tr_st->fetchColumn(),
        'kamper'    => (int)$ka_st->fetchColumn(),
    ];
}

// DB-varsling (vises her siden admin-index fjernes)
$db_versjon   = (int)innstilling('db_versjon', '1');
$migrering_ok = $db_versjon >= 187;

$sidetittel = t('meny_aktiviteter');
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold<?= $kan_redigere ? ' side-innhold--bred' : '' ?>">
    <?php if ($kan_redigere): ?>
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
    <?php endif; ?>

    <?php if (!$migrering_ok && har_rolle(3)): ?>
    <div class="melding melding--adv" style="margin-bottom:1rem">
        <?= h(t('db_ikke_oppdatert', ['ver' => $db_versjon, 'krev' => 120])) ?>
        <a href="<?= url('admin/migrering') ?>" class="knapp knapp--adv knapp--liten" style="margin-left:0.5rem"><?= h(t('kjoer_migrering')) ?></a>
    </div>
    <?php endif; ?>

    <?php if ($dash_stats): ?>
    <div class="statistikk-rad" style="margin-bottom:1.25rem">
        <a href="<?= url('admin/spillere') ?>" class="statistikk-kort statistikk-kort--lenke">
            <span class="statistikk-kort__tall"><?= $dash_stats['spillere'] ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('aktive_spillere')) ?></span>
        </a>
        <a href="#" class="statistikk-kort statistikk-kort--lenke" style="pointer-events:none;cursor:default">
            <span class="statistikk-kort__tall"><?= $dash_stats['treninger'] ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('treninger')) ?></span>
        </a>
        <a href="<?= url('rekker/kamper') ?>" class="statistikk-kort statistikk-kort--lenke">
            <span class="statistikk-kort__tall"><?= $dash_stats['kamper'] ?></span>
            <span class="statistikk-kort__etikett"><?= h(t('kamper')) ?></span>
        </a>
    </div>
    <style>
    .statistikk-kort--lenke { display:flex;flex-direction:column;align-items:center;text-decoration:none;color:inherit;cursor:pointer;transition:box-shadow .15s,transform .1s }
    .statistikk-kort--lenke:hover { box-shadow:0 4px 16px rgba(0,0,0,.12);transform:translateY(-1px);text-decoration:none }
    .statistikk-kort--lenke .statistikk-kort__tall { color:var(--farge-primaer) }
    </style>
    <?php endif; ?>

    <div class="sidetopp">
        <h1 class="sidetopp__tittel"><?= h(t('meny_aktiviteter')) ?></h1>
        <div class="knapp-rad" style="margin-top:0">
            <?php if ($kan_redigere): ?>
                <a href="<?= url('rekker/sjekkinn') ?>" class="knapp knapp--sekunder"><?= h(t('meny_sjekkinn')) ?></a>
                <?php if (modul_aktiv('spond')): ?>
                    <a href="<?= url('admin/spond-aktiviteter') ?>" class="knapp knapp--sekunder">Spond-aktiviteter</a>
                <?php endif; ?>
                <button type="button" id="skjul-avlyste-knapp" class="knapp knapp--sekunder" style="display:none"
                        onclick="toggleAvlyste()">Skjul avlyste</button>
            <?php endif; ?>
        </div>
    </div>

    <?php if (empty($treninger)):
        $spond_konfigurert = (bool)innstilling('spond_gruppe_id', '');
    ?>
        <?php if ($spond_konfigurert): ?>
        <div class="kort" style="margin-bottom:1.25rem;border-left:4px solid var(--farge-primaer)">
            <div class="kort__tittel"><?= h(t('spond_importer_hent_tittel')) ?></div>
            <p style="color:var(--gra-600);font-size:0.9rem;margin:0.4rem 0 1rem">
                <?= h(t('spond_importer_hent_tekst')) ?>
            </p>
            <div class="knapp-rad" style="margin:0">
                <a href="<?= url('admin/spond-aktiviteter') ?>" class="knapp knapp--primaer"><?= h(t('importer_fra_spond')) ?></a>
                <a href="<?= url('rekker/ny') ?>" class="knapp knapp--sekunder"><?= h(t('opprett_manuelt')) ?></a>
            </div>
        </div>
        <?php else: ?>
        <div class="kort" style="text-align:center;padding:3rem">
            <p style="color:var(--gra-600);margin-bottom:1.5rem"><?= h(t('ingen_aktiviteter_enda')) ?></p>
            <a href="<?= url('rekker/ny') ?>" class="knapp knapp--primaer knapp--stor"><?= h(t('opprett_forste_trening')) ?></a>
        </div>
        <?php endif; ?>
    <?php else: ?>
        <?php foreach ([[t('kommende'), $kommende], [t('tidligere'), $tidligere]] as [$seksjon_tittel, $liste]): ?>
        <?php if (!$liste) continue; ?>
        <h2 class="seksjonstittel"><?= h($seksjon_tittel) ?></h2>
        <div class="tabell-wrapper" style="margin-bottom:1.5rem">
            <table class="tabell">
                <thead>
                    <tr>
                        <th><?= h(t('dato')) ?></th>
                        <th><?= h(t('tid')) ?></th>
                        <th><?= h(t('sted')) ?></th>
                        <th><?= h(t('deltakere')) ?></th>
                        <th><?= h(t('status')) ?></th>
                        <th><?= h(t('resultat')) ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($liste as $t):
                        $n              = (int)$t['antall_deltakere'];
                        $har_rekker     = (bool)$t['har_rekker'];
                        $er_kamp        = $t['type'] === 'kamp';
                        $er_avlyst      = !empty($t['avlyst']);
                        $ks_avsluttet   = !empty($t['ks_avsluttet']);
                        $rediger_url    = url('rekker/rediger') . '?trening_id=' . $t['id'];
                    ?>
                    <tr<?= $er_avlyst ? ' class="rad-avlyst"' : '' ?>>
                        <td>
                            <strong<?= $er_avlyst ? ' style="text-decoration:line-through;color:var(--gra-500)"' : '' ?>><?= h(dato_no($t['dato'])) ?></strong><br>
                            <?php if ($er_avlyst): ?>
                                <span class="merke merke--gra" style="font-size:0.7rem">Avlyst</span>
                            <?php elseif ($kan_redigere): ?>
                                <form method="POST" style="display:inline">
                                    <?= csrf_felt() ?>
                                    <input type="hidden" name="handling" value="toggle_type">
                                    <input type="hidden" name="trening_id" value="<?= $t['id'] ?>">
                                    <button type="submit" class="merke <?= $er_kamp ? 'merke--aksent' : 'merke--gra' ?>"
                                            style="font-size:0.7rem;cursor:pointer;border:none;padding:0 0.4em;line-height:1.5"
                                            title="Klikk for å bytte mellom Kamp og Trening">
                                        <?= $er_kamp ? 'Kamp' : 'Trening' ?>
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="merke <?= $er_kamp ? 'merke--aksent' : 'merke--gra' ?>" style="font-size:0.7rem"><?= $er_kamp ? 'Kamp' : 'Trening' ?></span>
                            <?php endif; ?>
                            <?php if (!empty($t['spond_event_id'])): ?>
                                <span class="merke merke--gra" style="font-size:0.7rem" title="Importert fra Spond">Spond</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $t['starttid'] ? h(substr($t['starttid'], 0, 5)) : '–' ?></td>
                        <td>
                            <?php if ($t['sted_navn']): ?>
                                <?= h($t['sted_navn']) ?>
                                <?php if ($t['sted_adresse']): ?>
                                    <a href="https://maps.google.com/?q=<?= urlencode($t['sted_adresse']) ?>"
                                       target="_blank" rel="noopener" title="Åpne i Google Maps"
                                       style="font-size:0.8rem;margin-left:0.3rem;color:var(--gra-400)">🗺</a>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="color:var(--gra-400)">–</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($n > 0): ?>
                                <button type="button" class="vis-deltakere-knapp"
                                        data-id="<?= $t['id'] ?>"
                                        data-dato="<?= h(dato_no($t['dato'])) ?>"
                                        style="background:none;border:none;padding:0;cursor:pointer;color:var(--farge-primaer);font-weight:600;text-decoration:underline;font-size:inherit">
                                    <?= $n ?>
                                </button>
                            <?php else: ?>
                                <span style="color:var(--gra-400)">0</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($har_rekker): ?>
                                <a href="<?= url('rekker/vis') ?>?trening_id=<?= $t['id'] ?>" class="merke merke--ok" style="text-decoration:none"><?= h(t('rekker_satt')) ?></a>
                            <?php elseif (!$er_kamp && $n > 0): ?>
                                <span class="merke merke--adv"><?= h(t('ingen_rekker')) ?></span>
                            <?php else: ?>
                                <span style="color:var(--gra-400)">–</span>
                            <?php endif; ?>
                        </td>
                        <td style="white-space:nowrap">
                            <?php if ($t['lag_a_maal'] !== null): ?>
                                <a href="<?= url('rekker/vis') ?>?trening_id=<?= $t['id'] ?>#resultat" title="Se resultat"
                                   style="font-weight:700;text-decoration:none"><?= (int)$t['lag_a_maal'] ?> – <?= (int)$t['lag_b_maal'] ?></a>
                                <?php if ($ks_avsluttet): ?>
                                    <span class="merke merke--ok" style="font-size:0.7rem;margin-left:0.3rem">Ferdig</span>
                                <?php endif; ?>
                            <?php elseif ($ks_avsluttet): ?>
                                <span class="merke merke--ok" style="font-size:0.75rem">Ferdig</span>
                            <?php elseif ($kan_redigere && aktivitet_startet($t['dato'], $t['starttid'])): ?>
                                <a href="<?= $er_kamp ? url('rekker/kamp-maal').'?trening_id='.$t['id'] : url('rekker/vis').'?trening_id='.$t['id'].'#resultat' ?>" style="font-size:0.85rem"><?= h(t('registrer')) ?></a>
                            <?php else: ?>
                                <span style="color:var(--gra-400)">–</span>
                            <?php endif; ?>
                        </td>
                        <td style="white-space:nowrap">
                            <?php if ($kan_redigere): ?>
                                <div style="display:flex;align-items:center;gap:0.35rem;flex-wrap:nowrap">
                                <?php if (!$er_avlyst): ?>
                                <a href="<?= $rediger_url ?>" class="knapp knapp--primaer knapp--liten">
                                    <?= $har_rekker ? h(t('rekker_btn')) : h(t('sett_opp_rekker')) ?>
                                </a>
                                <?php if (modul_aktiv('kampsekretariat')): ?>
                                <a href="<?= url('kampsekretariat/ny') ?>?trening_id=<?= $t['id'] ?>"
                                   class="knapp knapp--sekunder knapp--liten" title="<?= h(t('meny_kampsekretariat')) ?>"><?= h(t('kampsekretariat_btn')) ?></a>
                                <?php endif; ?>
                                <?php endif; ?>
                                <form method="POST" style="display:contents">
                                    <?= csrf_felt() ?>
                                    <input type="hidden" name="handling" value="toggle_avlyst">
                                    <input type="hidden" name="trening_id" value="<?= $t['id'] ?>">
                                    <button type="submit" class="knapp knapp--sekunder knapp--liten" title="<?= $er_avlyst ? 'Merk som aktiv' : 'Merk som avlyst' ?>">
                                        <?= $er_avlyst ? '↩' : '✕' ?>
                                    </button>
                                </form>
                                <form method="POST" style="display:contents">
                                    <?= csrf_felt() ?>
                                    <input type="hidden" name="handling" value="<?= $er_kamp ? 'slett_kamp' : 'slett_trening' ?>">
                                    <input type="hidden" name="trening_id" value="<?= $t['id'] ?>">
                                    <button type="submit" class="knapp knapp--fare knapp--liten"
                                            data-slett-bekreft="<?= h($er_kamp ? t('slett_kamp_bekreft', ['dato' => dato_no($t['dato'])]) : t('slett_trening_bekreft', ['dato' => dato_no($t['dato'])])) ?>">
                                        <?= h(t('slett')) ?>
                                    </button>
                                </form>
                                </div>
                            <?php elseif ($har_rekker): ?>
                                <a href="<?= url('rekker/vis') ?>?trening_id=<?= $t['id'] ?>" class="knapp knapp--sekunder knapp--liten"><?= h(t('se_rekker')) ?></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endforeach; ?>
        <?php if (count($tidligere) === 20 && $kan_redigere): ?>
            <p style="color:var(--gra-600);margin-top:1rem;font-size:0.9rem">Viser de 20 siste tidligere treningene. <a href="<?= url('rekker/arkiv') ?>">Se fullstendig arkiv</a>.</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($kan_redigere): ?></div></div><?php endif; ?>
</div>
<div id="deltakere-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:1000;align-items:center;justify-content:center">
    <div style="background:white;border-radius:8px;padding:1.5rem;max-width:380px;width:90%;max-height:80vh;overflow-y:auto;position:relative;box-shadow:0 8px 32px rgba(0,0,0,.18)">
        <button onclick="lukkDeltakereModal()" style="position:absolute;top:0.75rem;right:0.75rem;background:none;border:none;font-size:1.4rem;line-height:1;cursor:pointer;color:var(--gra-500)">&times;</button>
        <div id="deltakere-modal-tittel" style="font-weight:700;font-size:1.05rem;margin-bottom:1rem;padding-right:2rem"></div>
        <div id="deltakere-modal-liste"></div>
    </div>
</div>
<script>
const DELTAKERE = <?= json_encode($deltakere_per_tr, JSON_UNESCAPED_UNICODE) ?>;
const DL_T = {
    tittel: <?= json_encode(t('deltakerliste_tittel')) ?>,
    ingen:  <?= json_encode(t('ingen_deltakere_reg')) ?>,
};
function esc(s) { return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
function visDeltakereModal(id, dato) {
    const liste = DELTAKERE[id] || [];
    document.getElementById('deltakere-modal-tittel').textContent = DL_T.tittel.replace('{dato}', dato);
    const container = document.getElementById('deltakere-modal-liste');
    if (!liste.length) {
        container.innerHTML = '<p style="color:var(--gra-500)">' + esc(DL_T.ingen) + '</p>';
    } else {
        container.innerHTML = '<div style="display:flex;flex-direction:column;gap:0.3rem">' +
            liste.map((n, i) => '<div style="font-size:0.9rem;padding:0.2rem 0;border-bottom:1px solid var(--gra-100)">' +
                '<span style="color:var(--gra-400);font-size:0.78rem;margin-right:0.5rem">' + (i+1) + '</span>' + esc(n) +
            '</div>').join('') + '</div>' +
            '<div style="margin-top:0.75rem;font-size:0.8rem;color:var(--gra-500)">' + liste.length + ' deltakere</div>';
    }
    const m = document.getElementById('deltakere-modal');
    m.style.display = 'flex';
}
function lukkDeltakereModal() {
    document.getElementById('deltakere-modal').style.display = 'none';
}
document.getElementById('deltakere-modal').addEventListener('click', function(e) {
    if (e.target === this) lukkDeltakereModal();
});
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') lukkDeltakereModal();
});
document.querySelectorAll('.vis-deltakere-knapp').forEach(btn => {
    btn.addEventListener('click', () => visDeltakereModal(btn.dataset.id, btn.dataset.dato));
});
// Avlyste: vis/skjul knapp og toggle
var _avlysteSkjult = false;
(function() {
    var avlysteRader = document.querySelectorAll('.rad-avlyst');
    var knapp = document.getElementById('skjul-avlyste-knapp');
    if (avlysteRader.length && knapp) {
        knapp.style.display = '';
        knapp.addEventListener('click', toggleAvlyste);
    }
})();
function toggleAvlyste() {
    _avlysteSkjult = !_avlysteSkjult;
    document.querySelectorAll('.rad-avlyst').forEach(r => { r.style.display = _avlysteSkjult ? 'none' : ''; });
    var knapp = document.getElementById('skjul-avlyste-knapp');
    if (knapp) knapp.textContent = _avlysteSkjult ? 'Vis avlyste' : 'Skjul avlyste';
}
</script>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
