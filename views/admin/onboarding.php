<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();
$lag    = aktiv_lag();

// Sjekk status for hvert steg
$sp_stmt = $pdo->prepare('SELECT COUNT(*) FROM lag_spillere WHERE lag_id = ? AND aktiv = 1');
$sp_stmt->execute([$lag_id]);
$ant_spillere = (int)$sp_stmt->fetchColumn();

$st_stmt = $pdo->prepare('SELECT COUNT(*) FROM steder WHERE aktiv = 1 AND (lag_id IS NULL OR lag_id = ?)');
$st_stmt->execute([$lag_id]);
$ant_steder = (int)$st_stmt->fetchColumn();

$tr_stmt = $pdo->prepare("SELECT COUNT(*) FROM treninger WHERE lag_id = ? AND type = 'trening'");
$tr_stmt->execute([$lag_id]);
$ant_treninger = (int)$tr_stmt->fetchColumn();

$rek_stmt = $pdo->prepare('SELECT COUNT(*) FROM rekker r JOIN treninger t ON t.id = r.trening_id WHERE t.lag_id = ?');
$rek_stmt->execute([$lag_id]);
$ant_rekker = (int)$rek_stmt->fetchColumn();

$standard_sted_ok = (int)innstilling('standard_sted_id', '0') > 0;

$steg = [
    [
        'nr'     => 1,
        'tittel' => t('onb_legg_til_spillere'),
        'ferdig' => $ant_spillere > 0,
        'info'   => $ant_spillere > 0 ? t('onb_spillere_ferdig', ['ant' => $ant_spillere]) : t('ingen_spillere'),
        'lenker' => [
            ['url' => 'admin/import',   'tekst' => t('onb_importer_spond')],
            ['url' => 'admin/spillere', 'tekst' => t('onb_se_spillerliste')],
        ],
        'hint'   => t('onb_spillere_hint'),
    ],
    [
        'nr'     => 2,
        'tittel' => t('onb_legg_til_sted'),
        'ferdig' => $ant_steder > 0,
        'info'   => $ant_steder > 0 ? t('onb_steder_ferdig', ['ant' => $ant_steder]) : t('onb_steder_tom'),
        'lenker' => [
            ['url' => 'admin/steder', 'tekst' => t('onb_steder_meny')],
        ],
        'hint'   => t('onb_steder_hint'),
    ],
    [
        'nr'     => 3,
        'tittel' => t('onb_standard_sted'),
        'ferdig' => $standard_sted_ok,
        'info'   => $standard_sted_ok ? t('onb_standard_ok') : t('onb_standard_tom'),
        'lenker' => $ant_steder > 0 ? [
            ['url' => 'admin/steder', 'tekst' => t('onb_standard_meny')],
        ] : [],
        'hint'   => t('onb_standard_hint'),
    ],
    [
        'nr'     => 4,
        'tittel' => t('onb_forste_trening'),
        'ferdig' => $ant_treninger > 0,
        'info'   => $ant_treninger > 0 ? t('onb_treninger_ferdig', ['ant' => $ant_treninger]) : t('onb_treninger_tom'),
        'lenker' => [
            ['url' => 'rekker/ny', 'tekst' => t('onb_ny_trening_meny')],
        ],
        'hint'   => t('onb_treninger_hint'),
    ],
    [
        'nr'     => 5,
        'tittel' => t('sett_opp_rekker'),
        'ferdig' => $ant_rekker > 0,
        'info'   => $ant_rekker > 0 ? t('onb_rekker_ferdig') : t('onb_rekker_tom'),
        'lenker' => [
            ['url' => 'rekker', 'tekst' => t('onb_treningsoversikt')],
        ],
        'hint'   => t('onb_rekker_hint'),
    ],
];

$ant_ferdig  = count(array_filter(array_column($steg, 'ferdig')));
$alle_ferdig = $ant_ferdig === count($steg);

$sidetittel = t('kom_i_gang');
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">

        <?php require __DIR__ . '/sidemeny.php'; ?>

        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel"><?= h(t('kom_i_gang')) ?></h1>
                <span class="merke merke--gra"><?= h(t('steg_fullfort', ['ant' => $ant_ferdig, 'total' => count($steg)])) ?></span>
            </div>

            <?php if ($alle_ferdig): ?>
            <div class="melding melding--ok" style="margin-bottom:1.5rem">
                <?= h(t('alt_satt_opp')) ?>
                <a href="<?= url('rekker') ?>" style="margin-left:0.75rem" class="knapp knapp--sekunder knapp--liten"><?= h(t('apne_treninger')) ?></a>
            </div>
            <?php else: ?>
            <p style="color:var(--gra-600);margin-bottom:1.5rem"><?= h(t('folg_stegene', ['lag' => $lag['navn'] ?? ''])) ?></p>
            <?php endif; ?>

            <?php foreach ($steg as $s): ?>
            <div class="kort" style="margin-bottom:1rem">
                <div style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
                    <div style="flex-shrink:0;width:36px;height:36px;border-radius:50%;background:<?= $s['ferdig'] ? 'var(--farge-ok,#1a7a4a)' : 'var(--gra-200)' ?>;color:<?= $s['ferdig'] ? '#fff' : 'var(--gra-500)' ?>;font-weight:700;font-size:1rem;display:flex;align-items:center;justify-content:center">
                        <?= $s['ferdig'] ? '✓' : $s['nr'] ?>
                    </div>
                    <div style="flex:1 1 200px;min-width:0">
                        <div style="font-weight:700;font-size:1rem<?= $s['ferdig'] ? ';color:var(--gra-500)' : '' ?>">
                            <?= h($s['tittel']) ?>
                            <?php if ($s['ferdig']): ?>
                                <span style="font-size:0.8rem;font-weight:normal;color:var(--gra-500);margin-left:0.5rem"><?= h($s['info']) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (!$s['ferdig']): ?>
                            <p style="font-size:0.875rem;color:var(--gra-600);margin:0.25rem 0 0"><?= h($s['hint']) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if (!$s['ferdig'] && !empty($s['lenker'])): ?>
                    <div style="flex-shrink:0">
                        <?php foreach ($s['lenker'] as $lenke): ?>
                            <a href="<?= url($lenke['url']) ?>" class="knapp knapp--primaer knapp--liten" style="display:block;margin-bottom:0.3rem;white-space:nowrap"><?= h($lenke['tekst']) ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php elseif ($s['ferdig'] && !empty($s['lenker'])): ?>
                    <div style="flex-shrink:0">
                        <a href="<?= url($s['lenker'][0]['url']) ?>" class="knapp knapp--sekunder knapp--liten" style="white-space:nowrap"><?= h($s['lenker'][0]['tekst']) ?></a>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <div class="kort" style="margin-top:1.5rem;background:var(--gra-50)">
                <div class="kort__tittel"><?= h(t('hjelp_veiledning')) ?></div>
                <div class="knapp-rad" style="margin-top:0.5rem">
                    <a href="<?= url('admin/hjelp') ?>" class="knapp knapp--sekunder"><?= h(t('hjelp_og_dok')) ?></a>
                    <a href="<?= url('rekker/regler') ?>" class="knapp knapp--sekunder"><?= h(t('meny_rekke_regler')) ?></a>
                </div>
            </div>

        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
