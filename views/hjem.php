<?php
declare(strict_types=1);

if (er_innlogget() && har_rolle(2)) {
    redirect('rekker');
}

$sidenavn    = innstilling('sitenavn', 'Hockey-app');
$slogan      = innstilling('slogan', '');
$pdo         = db();
$lag_id      = aktiv_lag_id();
$redir_param = $_GET['redir'] ?? '';
$logg_inn_url = url('logg-inn') . ($redir_param ? '?redir=' . urlencode($redir_param) : '');
$vis_velkommen = er_innlogget() && !har_rolle(2) && (int)($_SESSION['bruker']['velkommen_vist'] ?? 1) === 0;

if ($vis_velkommen && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'velkommen_avvis') {
    csrf_verifiser();
    $pdo->prepare('UPDATE brukere SET velkommen_vist = 1 WHERE id = ?')
        ->execute([(int)($_SESSION['bruker_id'] ?? 0)]);
    $_SESSION['bruker']['velkommen_vist'] = 1;
    redirect('');
}

// Hent siste 3 gjennomførte aktiviteter – kun for innloggede
$siste = [];
if (er_innlogget()) {
    $i_dag = (new DateTimeImmutable('now', new DateTimeZone('Europe/Oslo')))->format('Y-m-d');
    $siste_stmt = $pdo->prepare(
        "SELECT t.dato, t.starttid, t.type, t.motstander, s.navn AS sted_navn,
                COUNT(d.id) AS antall
         FROM treninger t
         LEFT JOIN steder s ON s.id = t.sted_id
         LEFT JOIN deltakelse d ON d.trening_id = t.id
         WHERE t.lag_id = ? AND t.dato < ?
         GROUP BY t.id
         ORDER BY t.dato DESC
         LIMIT 3"
    );
    $siste_stmt->execute([$lag_id, $i_dag]);
    $siste = $siste_stmt->fetchAll();
}

$sidetittel = $sidenavn;
require __DIR__ . '/../includes/header.php';
?>
<div class="hoved-innhold">

    <!-- Hero -->
    <div class="hjem-hero">
        <h1 class="hjem-hero__tittel"><?= h($sidenavn) ?></h1>
        <?php if ($slogan): ?>
            <p class="hjem-hero__slogan"><?= h($slogan) ?></p>
        <?php else: ?>
            <p class="hjem-hero__slogan"><?= h(t('hjem_slogan_standard')) ?></p>
        <?php endif; ?>

        <?php if (!er_innlogget()): ?>
            <a href="<?= $logg_inn_url ?>" class="knapp knapp--primaer knapp--stor" style="margin-top:0.5rem"><?= h(t('logg_inn')) ?></a>
        <?php else: ?>
            <div class="knapp-rad" style="justify-content:center;margin-top:0.5rem">
                <?php foreach (last_moduler() as $id => $modul): ?>
                    <?php if (!modul_aktiv($id) || !isset($modul['nav'])) continue; ?>
                    <?php if (isset($modul['krev_rolle']) && !har_rolle($modul['krev_rolle'])) continue; ?>
                    <a href="<?= url(h($modul['nav']['url'])) ?>" class="knapp knapp--primaer knapp--stor">
                        <?= h($modul['nav']['tittel']) ?>
                    </a>
                <?php endforeach; ?>
                <?php if (har_rolle(2)): ?>
                    <a href="<?= url('admin') ?>" class="knapp knapp--sekunder"><?= h(t('adminpanel')) ?></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Velkomstbanner for nye brukere (rolle=1) -->
    <?php if ($vis_velkommen): ?>
    <div style="max-width:900px;margin:1.5rem auto 0;padding:0 1rem">
        <div class="kort" style="border:2px solid var(--farge-primaer);background:color-mix(in srgb,var(--farge-primaer) 5%,white)">
            <div class="kort__tittel"><?= h(t('velkommen_banner_tittel', ['sitenavn' => $sidenavn])) ?></div>
            <p style="font-size:0.9rem;color:var(--gra-700);margin:0.5rem 0 1rem"><?= h(t('velkommen_banner_intro')) ?></p>
            <div style="display:flex;flex-direction:column;gap:0.5rem;font-size:0.875rem;color:var(--gra-700);margin-bottom:1rem">
                <div><strong><?= h(t('velkommen_hva_lagres')) ?>:</strong> <?= h(t('velkommen_hva_lagres_tekst')) ?></div>
                <div><strong><?= h(t('velkommen_hvem_ansvarlig')) ?>:</strong> <?= h(t('velkommen_hvem_ansvarlig_tekst')) ?></div>
                <div><strong><?= h(t('velkommen_dine_rettigheter')) ?>:</strong> <?= h(t('velkommen_dine_rettigheter_tekst')) ?></div>
            </div>
            <form method="POST" style="display:inline">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="velkommen_avvis">
                <button type="submit" class="knapp knapp--primaer"><?= h(t('velkommen_banner_avvis')) ?></button>
            </form>
            <p style="font-size:0.8rem;color:var(--gra-500);margin-top:0.75rem"><?= h(t('velkommen_aksept')) ?></p>
        </div>
    </div>
    <?php endif; ?>

    <!-- Hva er dette? -->
    <div style="max-width:900px;margin:0 auto;padding:0 1rem 2rem">

        <?php if (!er_innlogget()): ?>
        <!-- Funksjoner: 2×2 -->
        <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:1.25rem;margin-bottom:3rem">

            <div class="kort" style="text-align:center">
                <div style="font-size:2rem;margin-bottom:0.5rem">🏒</div>
                <div style="font-weight:700;margin-bottom:0.4rem"><?= h(t('automatiske_rekker')) ?></div>
                <p style="font-size:0.9rem;color:var(--gra-600);margin:0">
                    <?= h(t('automatiske_rekker_tekst')) ?>
                </p>
            </div>

            <div class="kort" style="text-align:center">
                <div style="font-size:2rem;margin-bottom:0.5rem">🔗</div>
                <div style="font-weight:700;margin-bottom:0.4rem"><?= h(t('spond_integrasjon_tittel')) ?></div>
                <p style="font-size:0.9rem;color:var(--gra-600);margin:0">
                    <?= h(t('spond_integrasjon_tekst')) ?>
                </p>
            </div>

            <div class="kort" style="text-align:center">
                <div style="font-size:2rem;margin-bottom:0.5rem">⚡</div>
                <div style="font-weight:700;margin-bottom:0.4rem"><?= h(t('kampregistrering')) ?></div>
                <p style="font-size:0.9rem;color:var(--gra-600);margin:0">
                    <?= h(t('kampregistrering_tekst')) ?>
                </p>
            </div>

            <div class="kort" style="text-align:center">
                <div style="font-size:2rem;margin-bottom:0.5rem">📊</div>
                <div style="font-weight:700;margin-bottom:0.4rem"><?= h(t('statistikk_tittel')) ?></div>
                <p style="font-size:0.9rem;color:var(--gra-600);margin:0">
                    <?= h(t('statistikk_tekst')) ?>
                </p>
            </div>

        </div>
        <?php endif; ?>

        <!-- Siste aktivitet -->
        <?php if (!empty($siste)): ?>
        <div class="kort" style="margin-bottom:2rem">
            <div class="kort__tittel"><?= h(t('siste_aktivitet')) ?></div>
            <div class="tabell-wrapper" style="margin-top:0.75rem">
                <table class="tabell tabell--kompakt">
                    <thead>
                        <tr>
                            <th><?= h(t('dato')) ?></th>
                            <th><?= h(t('type')) ?></th>
                            <th><?= h(t('sted')) ?></th>
                            <th><?= h(t('deltakere')) ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($siste as $t_rad): ?>
                        <tr>
                            <td><?= h(dato_no($t_rad['dato'])) ?></td>
                            <td>
                                <?php if ($t_rad['type'] === 'kamp'): ?>
                                    <span class="merke merke--adv"><?= h(t('kamp_type')) ?></span>
                                    <?php if ($t_rad['motstander']): ?> <?= h($t_rad['motstander']) ?><?php endif; ?>
                                <?php else: ?>
                                    <?= h(t('trening')) ?>
                                <?php endif; ?>
                            </td>
                            <td><?= $t_rad['sted_navn'] ? h($t_rad['sted_navn']) : '<span style="color:var(--gra-400)">–</span>' ?></td>
                            <td><?= (int)$t_rad['antall'] ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!er_innlogget()): ?>
        <div style="text-align:center;padding:2rem 0">
            <p style="color:var(--gra-500);margin-bottom:1rem"><?= h(t('admin_krever_innlogging')) ?></p>
            <a href="<?= $logg_inn_url ?>" class="knapp knapp--primaer"><?= h(t('logg_inn')) ?></a>
        </div>
        <?php endif; ?>

    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
