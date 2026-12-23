<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();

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
                    <a href="<?= url('kampsekretariat/ny') ?>" class="knapp knapp--primaer"><?= h(t('ks_ny_kamp')) ?></a>
                    <a href="<?= url('kampsekretariat/statistikk') ?>" class="knapp knapp--sekunder">Statistikk</a>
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
                        <?php foreach ($kamper as $k): ?>
                        <tr>
                            <td>
                                <?= h(dato_no($k['dato'])) ?><?= $k['starttid'] ? ' ' . substr($k['starttid'], 0, 5) : '' ?>
                                <?php if ($k['trening_id']): ?>
                                    <br><span class="merke merke--gra" style="font-size:0.7rem">Trening</span>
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
                                <?php if ($k['status'] !== 'avsluttet'): ?>
                                    <a href="<?= url('kampsekretariat/live') ?>?kamp_id=<?= $k['id'] ?>"
                                       class="knapp knapp--primaer knapp--liten">Live</a>
                                <?php else: ?>
                                    <a href="<?= url('kampsekretariat/live') ?>?kamp_id=<?= $k['id'] ?>"
                                       class="knapp knapp--sekunder knapp--liten">Vis</a>
                                <?php endif; ?>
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
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
