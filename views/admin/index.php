<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();

$sp_stmt = $pdo->prepare('SELECT COUNT(*) FROM lag_spillere WHERE lag_id = ? AND aktiv = 1');
$sp_stmt->execute([$lag_id]);
$ant_spillere = (int)$sp_stmt->fetchColumn();

$ant_brukere = (int)$pdo->query('SELECT COUNT(*) FROM brukere WHERE aktiv = 1')->fetchColumn();

$tr_stmt = $pdo->prepare("SELECT COUNT(*) FROM treninger WHERE lag_id = ? AND type = 'trening'");
$tr_stmt->execute([$lag_id]);
$ant_treninger = (int)$tr_stmt->fetchColumn();

$ka_stmt = $pdo->prepare("SELECT COUNT(*) FROM treninger WHERE lag_id = ? AND type = 'kamp'");
$ka_stmt->execute([$lag_id]);
$ant_kamper = (int)$ka_stmt->fetchColumn();

$st_stmt = $pdo->prepare('SELECT COUNT(*) FROM steder WHERE aktiv = 1 AND (lag_id IS NULL OR lag_id = ?)');
$st_stmt->execute([$lag_id]);
$ant_steder = (int)$st_stmt->fetchColumn();

$siste_stmt = $pdo->prepare('SELECT dato, starttid, type, motstander FROM treninger WHERE lag_id = ? ORDER BY dato DESC, id DESC LIMIT 1');
$siste_stmt->execute([$lag_id]);
$siste_trening = $siste_stmt->fetch();

$db_versjon     = (int)innstilling('db_versjon', '1');
$migrering_ok   = $db_versjon >= 120;
$er_ny           = $ant_spillere === 0 && $ant_treninger === 0;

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

            <?php if (!$migrering_ok): ?>
            <div class="melding melding--adv" style="margin-bottom:1rem">
                Databasen er ikke oppdatert til siste versjon (nåværende: v<?= $db_versjon ?>, krever v120).
                <?php if (har_rolle(3)): ?>
                    <a href="<?= url('admin/migrering') ?>" class="knapp knapp--adv knapp--liten" style="margin-left:0.5rem">Kjør migrering</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($er_ny): ?>
            <div class="kort" style="margin-bottom:1.5rem;border-left:4px solid var(--farge-primaer)">
                <div class="kort__tittel">Kom i gang</div>
                <p style="font-size:0.9rem;color:var(--gra-600);margin-bottom:0.75rem">
                    Velkommen! Sett opp laget med spillere, treningssted og første trening.
                </p>
                <a href="<?= url('admin/onboarding') ?>" class="knapp knapp--primaer">Åpne oppsettsveileder →</a>
            </div>
            <?php endif; ?>

            <!-- Nøkkeltall -->
            <div class="statistikk-rad">
                <div class="statistikk-kort">
                    <span class="statistikk-kort__tall"><?= $ant_spillere ?></span>
                    <span class="statistikk-kort__etikett">Aktive spillere</span>
                </div>
                <div class="statistikk-kort">
                    <span class="statistikk-kort__tall"><?= $ant_treninger ?></span>
                    <span class="statistikk-kort__etikett">Treninger</span>
                </div>
                <div class="statistikk-kort">
                    <span class="statistikk-kort__tall"><?= $ant_kamper ?></span>
                    <span class="statistikk-kort__etikett">Kamper</span>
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
            <div class="kort" style="margin-top:1.5rem">
                <div class="kort__tittel">
                    <?= ($siste_trening['type'] ?? 'trening') === 'kamp' ? 'Siste kamp' : 'Siste trening' ?>
                </div>
                <p>
                    <?= h(dato_no($siste_trening['dato'])) ?>
                    <?php if ($siste_trening['starttid']): ?>
                        kl. <?= h(substr($siste_trening['starttid'], 0, 5)) ?>
                    <?php endif; ?>
                    <?php if (($siste_trening['type'] ?? '') === 'kamp' && $siste_trening['motstander']): ?>
                        – mot <?= h($siste_trening['motstander']) ?>
                    <?php endif; ?>
                </p>
                <div class="knapp-rad">
                    <a href="<?= url(($siste_trening['type'] ?? 'trening') === 'kamp' ? 'rekker/kamper' : 'rekker') ?>" class="knapp knapp--primaer">
                        <?= ($siste_trening['type'] ?? 'trening') === 'kamp' ? 'Kamper' : 'Treningsoversikt' ?>
                    </a>
                </div>
            </div>
            <?php endif; ?>

            <div class="kort" style="margin-top:1.5rem">
                <div class="kort__tittel">Hurtiglenker</div>
                <div class="knapp-rad">
                    <a href="<?= url('rekker/ny') ?>" class="knapp knapp--sekunder">Ny trening</a>
                    <a href="<?= url('rekker/ny') ?>?type=kamp" class="knapp knapp--sekunder">Ny kamp</a>
                    <a href="<?= url('admin/import') ?>" class="knapp knapp--sekunder">Importer spillere</a>
                    <a href="<?= url('admin/spillere') ?>" class="knapp knapp--sekunder">Spillere</a>
                    <?php if (!$er_ny): ?>
                    <a href="<?= url('admin/onboarding') ?>" class="knapp knapp--sekunder">Oppsettsveileder</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
