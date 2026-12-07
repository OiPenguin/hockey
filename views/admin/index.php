<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();

$s1 = $pdo->prepare('SELECT COUNT(*) FROM lag_spillere WHERE lag_id = ? AND aktiv = 1');
$s1->execute([$lag_id]);
$ant_spillere = (int)$s1->fetchColumn();

$ant_brukere = (int)$pdo->query('SELECT COUNT(*) FROM brukere WHERE aktiv = 1')->fetchColumn();

$s2 = $pdo->prepare('SELECT COUNT(*) FROM treninger WHERE lag_id = ?');
$s2->execute([$lag_id]);
$ant_treninger = (int)$s2->fetchColumn();

$s3 = $pdo->prepare('SELECT COUNT(*) FROM steder WHERE aktiv = 1 AND (lag_id IS NULL OR lag_id = ?)');
$s3->execute([$lag_id]);
$ant_steder = (int)$s3->fetchColumn();

$s4 = $pdo->prepare('SELECT dato, starttid FROM treninger WHERE lag_id = ? ORDER BY dato DESC, id DESC LIMIT 1');
$s4->execute([$lag_id]);
$siste_trening = $s4->fetch();

$sidetittel = 'Adminpanel';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">

        <?php require __DIR__ . '/sidemeny.php'; ?>

        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Oversikt</h1>
                <span class="merke merke--gra"><?= h(rollenavn((int)($_SESSION['bruker_rolle'] ?? 0))) ?></span>
            </div>

            <div class="statistikk-rad">
                <div class="statistikk-kort">
                    <span class="statistikk-kort__tall"><?= $ant_spillere ?></span>
                    <span class="statistikk-kort__etikett">Aktive spillere</span>
                </div>
                <div class="statistikk-kort">
                    <span class="statistikk-kort__tall"><?= $ant_treninger ?></span>
                    <span class="statistikk-kort__etikett">Treningsøkter</span>
                </div>
                <div class="statistikk-kort">
                    <span class="statistikk-kort__tall"><?= $ant_steder ?></span>
                    <span class="statistikk-kort__etikett">Treningssteder</span>
                </div>
                <?php if (har_rolle(3)): ?>
                <div class="statistikk-kort">
                    <span class="statistikk-kort__tall"><?= $ant_brukere ?></span>
                    <span class="statistikk-kort__etikett">Adminbrukere</span>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($siste_trening): ?>
            <div class="kort">
                <div class="kort__tittel">Siste trening</div>
                <p><?= h(dato_no($siste_trening['dato'])) ?>
                   <?php if ($siste_trening['starttid']): ?>
                       kl. <?= h(substr($siste_trening['starttid'], 0, 5)) ?>
                   <?php endif; ?>
                </p>
                <div class="knapp-rad">
                    <a href="<?= url('rekker') ?>" class="knapp knapp--primaer">Åpne rekke-modul</a>
                </div>
            </div>
            <?php endif; ?>

            <div class="kort">
                <div class="kort__tittel">Hurtiglenker</div>
                <div class="knapp-rad">
                    <a href="<?= url('admin/spillere') ?>" class="knapp knapp--sekunder">Spillere</a>
                    <a href="<?= url('admin/import') ?>" class="knapp knapp--sekunder">Importer spillere</a>
                    <a href="<?= url('rekker/ny') ?>" class="knapp knapp--sekunder">Ny trening</a>
                    <a href="<?= url('admin/innstillinger') ?>" class="knapp knapp--sekunder">Innstillinger</a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
