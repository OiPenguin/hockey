<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();

// POST-handlinger
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $handling = $_POST['handling'] ?? '';
    $kamp_id  = (int)($_POST['kamp_id'] ?? 0);

    // Verifiser at kampen tilhører laget
    $kamp_sjekk = $pdo->prepare('SELECT id, status, er_demo FROM kampsekretariat_kamper WHERE id = ? AND lag_id = ? LIMIT 1');
    $kamp_sjekk->execute([$kamp_id, $lag_id]);
    $kamp_sjekk = $kamp_sjekk->fetch();

    if ($kamp_sjekk && $handling === 'nullstill' && $kamp_sjekk['er_demo']) {
        $pdo->prepare('DELETE FROM kampsekretariat_maal WHERE kamp_id = ?')->execute([$kamp_id]);
        $pdo->prepare('DELETE FROM kampsekretariat_perioder WHERE kamp_id = ?')->execute([$kamp_id]);
        $pdo->prepare("UPDATE kampsekretariat_kamper SET status = 'planlagt' WHERE id = ?")->execute([$kamp_id]);
        flash_sett('ok', 'Kampen er nullstilt og klar for ny gjennomkjøring.');
        redirect('kampsekretariat');
    } elseif ($kamp_sjekk && $handling === 'aapne_rediger' && $kamp_sjekk['status'] === 'avsluttet') {
        $pdo->prepare("UPDATE kampsekretariat_kamper SET status = 'aktiv' WHERE id = ?")->execute([$kamp_id]);
        flash_sett('ok', 'Kampen er åpnet for redigering.');
        redirect('kampsekretariat/live?kamp_id=' . $kamp_id);
    } elseif ($kamp_sjekk && $handling === 'slett') {
        $pdo->prepare('DELETE FROM kampsekretariat_kamper WHERE id = ? AND lag_id = ?')->execute([$kamp_id, $lag_id]);
        flash_sett('ok', 'Kamp slettet.');
        redirect('kampsekretariat');
    }
}

$kamper = $pdo->prepare(
    "SELECT k.*,
            (SELECT COUNT(*) FROM kampsekretariat_maal WHERE kamp_id = k.id AND lag = 'hjemme') AS maal_hjemme,
            (SELECT COUNT(*) FROM kampsekretariat_maal WHERE kamp_id = k.id AND lag = 'borte')  AS maal_borte,
            t.dato AS trening_dato, t.starttid AS trening_starttid
     FROM kampsekretariat_kamper k
     LEFT JOIN treninger t ON t.id = k.trening_id
     WHERE k.lag_id = ?
     ORDER BY k.dato DESC, k.opprettet DESC
     LIMIT 50"
);
$kamper->execute([$lag_id]);
$kamper = $kamper->fetchAll();

$sidetittel = t('ks_tittel');
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel"><?= h(t('ks_tittel')) ?></h1>
                <div class="knapp-rad" style="margin-top:0">
                    <a href="<?= url('kampsekretariat/ny') ?>" class="knapp knapp--sekunder" title="Kamp uten treningskobling — alltid demo">+ Demo-kamp</a>
                    <a href="<?= url('rekker/statistikk') ?>?fane=kamp" class="knapp knapp--sekunder"><?= h(t('meny_statistikk')) ?></a>
                    <a href="<?= url('rekker') ?>" class="knapp knapp--sekunder">← Aktiviteter</a>
                </div>
            </div>

            <?php if (empty($kamper)): ?>
                <div class="melding melding--info"><?= h(t('ks_ingen_kamper')) ?></div>
            <?php else: ?>
            <div class="tabell-wrapper">
                <table class="tabell">
                    <thead>
                        <tr>
                            <th><?= h(t('dato')) ?></th>
                            <th><?= h(t('ks_motstander')) ?></th>
                            <th><?= h(t('ks_hjemme')) ?> / <?= h(t('ks_borte')) ?></th>
                            <th><?= h(t('ks_resultat')) ?></th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($kamper as $k):
                            $k_pub_url = rtrim(APP_URL, '/') . '/live?t=' . urlencode($k['deling_token'] ?? '');
                            $k_sb_url  = rtrim(APP_URL, '/') . '/tavle?t=' . urlencode($k['deling_token'] ?? '');
                        ?>
                        <tr>
                            <td>
                                <?= h(dato_no($k['dato'])) ?><?= $k['starttid'] ? ' ' . substr($k['starttid'], 0, 5) : '' ?>
                                <?php if ($k['trening_id']): ?>
                                    <br><span class="merke merke--gra" style="font-size:0.7rem">Trening</span>
                                <?php endif; ?>
                                <?php if ($k['er_demo']): ?>
                                    <br><span class="merke merke--adv" style="font-size:0.7rem">Demo</span>
                                <?php endif; ?>
                            </td>
                            <td><?= h($k['motstander'] ?: 'Intern') ?></td>
                            <td><span class="merke"><?= $k['hjemme'] ? h(t('ks_hjemme')) : h(t('ks_borte')) ?></span></td>
                            <td style="font-weight:600;font-size:1.05rem">
                                <?php if ($k['status'] !== 'planlagt'): ?>
                                    <?= (int)$k['maal_hjemme'] ?> – <?= (int)$k['maal_borte'] ?>
                                <?php else: ?>
                                    <span style="color:var(--gra-400)">–</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                $status_kl = match($k['status']) {
                                    'aktiv'     => 'merke--ok',
                                    'avsluttet' => 'merke--gra',
                                    default     => '',
                                };
                                ?>
                                <span class="merke <?= $status_kl ?>"><?= h(t('ks_' . $k['status'])) ?></span>
                            </td>
                            <td style="white-space:nowrap">
                                <?php if ($k['deling_token']): ?>
                                <div style="font-size:0.7rem;color:#999;margin-bottom:0.3rem">
                                    Kode: <strong><?= h($k['deling_token']) ?></strong>
                                    &nbsp;<a href="<?= h($k_pub_url) ?>" target="_blank" title="Live-visning">Live ↗</a>
                                    · <a href="<?= h($k_sb_url) ?>" target="_blank" title="Resultavtavle">Tavle ↗</a>
                                </div>
                                <?php endif; ?>
                                <div style="display:flex;align-items:center;gap:0.35rem;flex-wrap:nowrap">
                                <?php if ($k['status'] !== 'avsluttet'): ?>
                                    <a href="<?= url('kampsekretariat/live') ?>?kamp_id=<?= $k['id'] ?>"
                                       class="knapp knapp--primaer knapp--liten">Live</a>
                                <?php else: ?>
                                    <a href="<?= url('kampsekretariat/live') ?>?kamp_id=<?= $k['id'] ?>"
                                       class="knapp knapp--sekunder knapp--liten">Vis</a>
                                    <form method="POST" style="display:contents">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="handling" value="aapne_rediger">
                                        <input type="hidden" name="kamp_id" value="<?= $k['id'] ?>">
                                        <button type="submit" class="knapp knapp--sekunder knapp--liten"
                                                title="Åpne for redigering etter kamp">Rediger</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($k['er_demo']): ?>
                                    <form method="POST" style="display:contents">
                                        <?= csrf_felt() ?>
                                        <input type="hidden" name="handling" value="nullstill">
                                        <input type="hidden" name="kamp_id" value="<?= $k['id'] ?>">
                                        <button type="submit" class="knapp knapp--sekunder knapp--liten"
                                                title="Nullstill demokamp for ny gjennomkjøring"
                                                data-slett-bekreft="Nullstille demokampen? Alle mål og perioder slettes og kampen starter på nytt.">↺</button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($k['er_demo']): ?>
                                <form method="POST" style="display:contents">
                                    <?= csrf_felt() ?>
                                    <input type="hidden" name="handling" value="slett">
                                    <input type="hidden" name="kamp_id" value="<?= $k['id'] ?>">
                                    <button type="submit" class="knapp knapp--fare knapp--liten"
                                            data-slett-bekreft="Slette demokampen? Alle data slettes permanent.">
                                        Slett
                                    </button>
                                </form>
                                <?php else: ?>
                                <button type="button" class="knapp knapp--fare knapp--liten"
                                        data-slett-kamp="<?= $k['id'] ?>"
                                        data-slett-info="<?= h(dato_no($k['dato']) . ($k['motstander'] ? ' mot ' . $k['motstander'] : ' (intern kamp)') . '. Alle mål og periodedata slettes permanent.') ?>">
                                    Slett
                                </button>
                                <?php endif; ?>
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
</div>
<dialog id="slett-kamp-dialog" class="ks-modal">
    <form method="POST" id="slett-kamp-form">
        <?= csrf_felt() ?>
        <input type="hidden" name="handling" value="slett">
        <input type="hidden" name="kamp_id" id="slett-kamp-id">
        <h2>Slett kamp</h2>
        <p id="slett-kamp-info" style="margin:0 0 1rem;color:var(--gra-700,#555);font-size:0.9rem"></p>
        <p style="margin:0 0 0.4rem;font-size:0.9rem">Skriv <strong>SLETT</strong> for å bekrefte:</p>
        <input type="text" id="slett-kamp-input" autocomplete="off" placeholder="SLETT"
               style="width:100%;box-sizing:border-box;margin-bottom:1rem;padding:0.5rem 0.75rem;
                      border:1px solid var(--gra-300,#ccc);border-radius:var(--radius-s,4px);font-size:1rem">
        <div style="display:flex;gap:0.5rem;justify-content:flex-end">
            <button type="button" id="slett-kamp-avbryt" class="knapp knapp--sekunder">Avbryt</button>
            <button type="submit" id="slett-kamp-bekreft" class="knapp knapp--fare" disabled>Slett kamp</button>
        </div>
    </form>
</dialog>
<style>
dialog.ks-modal { border:none; border-radius:var(--radius-m,8px); padding:1.5rem; max-width:420px; width:90vw; box-shadow:0 8px 32px rgba(0,0,0,0.25); margin:auto; }
dialog.ks-modal::backdrop { background:rgba(0,0,0,0.5); }
dialog.ks-modal h2 { margin:0 0 1rem; font-size:1.1rem; }
</style>
<script>
(function () {
    const dialog    = document.getElementById('slett-kamp-dialog');
    const kampId    = document.getElementById('slett-kamp-id');
    const infoEl    = document.getElementById('slett-kamp-info');
    const tekstEl   = document.getElementById('slett-kamp-input');
    const bekreft   = document.getElementById('slett-kamp-bekreft');
    const avbryt    = document.getElementById('slett-kamp-avbryt');

    document.querySelectorAll('[data-slett-kamp]').forEach(btn => {
        btn.addEventListener('click', () => {
            kampId.value       = btn.dataset.slettKamp;
            infoEl.textContent = btn.dataset.slettInfo;
            tekstEl.value      = '';
            bekreft.disabled   = true;
            dialog.showModal();
            tekstEl.focus();
        });
    });

    tekstEl.addEventListener('input', () => {
        bekreft.disabled = tekstEl.value !== 'SLETT';
    });

    avbryt.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
})();
</script>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
