<?php
declare(strict_types=1);
krev_rolle(1);
redirect('rekker/statistikk?fane=kamp');
exit;

$pdo    = db();
$lag_id = aktiv_lag_id();

// Internkamper (motstander = '' eller 'Intern') teller alle mål uavhengig av lag-side.
// Vanlige kamper teller kun hjemme-lag-mål (motstander er ikke vår spiller).
$spillere_stmt = $pdo->prepare(
    "SELECT
        s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1,
        (SELECT COUNT(DISTINCT km.kamp_id)
         FROM kampsekretariat_maal km
         JOIN kampsekretariat_kamper k ON k.id = km.kamp_id
         WHERE (km.scorer_id = s.id OR km.assist1_id = s.id OR km.assist2_id = s.id)
           AND k.lag_id = ? AND (km.lag = 'hjemme' OR k.motstander IN ('', 'Intern'))) AS ant_kamper,
        (SELECT COUNT(*) FROM kampsekretariat_maal km
         JOIN kampsekretariat_kamper k ON k.id = km.kamp_id
         WHERE km.scorer_id = s.id AND k.lag_id = ?
           AND (km.lag = 'hjemme' OR k.motstander IN ('', 'Intern'))) AS ant_maal,
        (SELECT COUNT(*) FROM kampsekretariat_maal km
         JOIN kampsekretariat_kamper k ON k.id = km.kamp_id
         WHERE km.assist1_id = s.id AND k.lag_id = ?
           AND (km.lag = 'hjemme' OR k.motstander IN ('', 'Intern'))) AS ant_assist1,
        (SELECT COUNT(*) FROM kampsekretariat_maal km
         JOIN kampsekretariat_kamper k ON k.id = km.kamp_id
         WHERE km.assist2_id = s.id AND k.lag_id = ?
           AND (km.lag = 'hjemme' OR k.motstander IN ('', 'Intern'))) AS ant_assist2
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     WHERE s.aktiv = 1 AND ls.aktiv = 1 AND ls.spillerstatus IN ('lag', 'gjest')
     ORDER BY (ant_maal + ant_assist1 + ant_assist2) DESC, ant_maal DESC, s.etternavn ASC"
);
$spillere_stmt->execute([$lag_id, $lag_id, $lag_id, $lag_id, $lag_id]);
$spillere = $spillere_stmt->fetchAll();

$ant_kamper_stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM kampsekretariat_kamper WHERE lag_id = ? AND status = 'avsluttet'"
);
$ant_kamper_stmt->execute([$lag_id]);
$ant_kamper_total = (int)$ant_kamper_stmt->fetchColumn();

$sidetittel = t('kampstatistikk');
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel"><?= h(t('kampstatistikk')) ?></h1>
                <a href="<?= url('kampsekretariat') ?>" class="knapp knapp--sekunder">← <?= h(t('ks_tittel')) ?></a>
            </div>

            <?php if ($ant_kamper_total === 0): ?>
                <div class="melding melding--info"><?= h(t('ingen_avsluttede_kamper')) ?></div>
            <?php else: ?>
            <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1rem">
                <?= h(t('kampstat_basert_paa', ['ant' => $ant_kamper_total])) ?>
            </p>
            <div class="tabell-wrapper">
                <table class="tabell">
                    <thead>
                        <tr>
                            <th><?= h(t('spiller')) ?></th>
                            <th><?= h(t('posisjon_kort')) ?></th>
                            <th title="<?= h(t('kamper')) ?>">K</th>
                            <th><?= h(t('maal_header')) ?></th>
                            <th><?= h(t('assist_header')) ?></th>
                            <th title="<?= h(t('maal_header')) ?> + <?= h(t('assist_header')) ?>"><?= h(t('poeng_header')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($spillere as $s):
                            $poeng = (int)$s['ant_maal'] + (int)$s['ant_assist1'] + (int)$s['ant_assist2'];
                            if ($poeng === 0 && (int)$s['ant_kamper'] === 0) continue;
                        ?>
                        <tr>
                            <td><?= h($s['visningsnavn'] ?: $s['fornavn'] . ' ' . $s['etternavn']) ?></td>
                            <td style="color:var(--gra-500);font-size:0.85rem"><?= h($s['posisjon1'] ?? '–') ?></td>
                            <td><?= (int)$s['ant_kamper'] ?: '–' ?></td>
                            <td style="font-weight:600"><?= (int)$s['ant_maal'] ?: '–' ?></td>
                            <td><?= (int)($s['ant_assist1'] + $s['ant_assist2']) ?: '–' ?></td>
                            <td style="font-weight:700;color:var(--farge-primaer)"><?= $poeng ?: '–' ?></td>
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
