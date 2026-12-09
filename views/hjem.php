<?php
declare(strict_types=1);

// Admin-brukere ledes direkte til adminpanelet
if (er_innlogget() && har_rolle(2)) {
    redirect('admin');
}

$sidenavn  = innstilling('sitenavn', 'Hockey-app');
$slogan    = innstilling('slogan', 'Verktøy for lagledere');
$sidetittel = $sidenavn;
require __DIR__ . '/../includes/header.php';
?>
<div class="hoved-innhold">
    <div class="hjem-hero">
        <h1 class="hjem-hero__tittel"><?= h($sidenavn) ?></h1>
        <?php if ($slogan): ?>
            <p class="hjem-hero__slogan"><?= h($slogan) ?></p>
        <?php endif; ?>

        <?php if (!er_innlogget()): ?>
            <a href="<?= url('logg-inn') ?>" class="knapp knapp--primaer knapp--stor">Logg inn</a>
        <?php else: ?>
            <div class="knapp-rad" style="justify-content:center">
                <?php foreach (last_moduler() as $id => $modul): ?>
                    <?php if (!modul_aktiv($id) || !isset($modul['nav'])) continue; ?>
                    <a href="<?= url(h($modul['nav']['url'])) ?>" class="knapp knapp--primaer knapp--stor">
                        <?= h($modul['nav']['tittel']) ?>
                    </a>
                <?php endforeach; ?>
                <?php if (har_rolle(2)): ?>
                    <a href="<?= url('admin') ?>" class="knapp knapp--sekunder">Adminpanel</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
