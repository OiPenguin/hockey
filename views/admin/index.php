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

$i_dag = (new DateTimeImmutable('now', new DateTimeZone('Europe/Oslo')))->format('Y-m-d');

$akt_sql =
    "SELECT t.id, t.type, t.dato, t.starttid, t.motstander, s.navn AS sted_navn,
            COUNT(DISTINCT d.id) AS antall_deltakere,
            MAX(CASE WHEN r.id IS NOT NULL THEN 1 ELSE 0 END) AS har_rekker
     FROM treninger t
     LEFT JOIN steder s ON s.id = t.sted_id
     LEFT JOIN deltakelse d ON d.trening_id = t.id
     LEFT JOIN rekker r ON r.trening_id = t.id
     WHERE t.lag_id = ?";

$neste_stmt = $pdo->prepare($akt_sql . " AND t.dato >= ? GROUP BY t.id ORDER BY t.dato ASC, t.starttid ASC LIMIT 1");
$neste_stmt->execute([$lag_id, $i_dag]);
$neste_akt = $neste_stmt->fetch();

$siste_stmt = $pdo->prepare($akt_sql . " AND t.dato < ? GROUP BY t.id ORDER BY t.dato DESC, t.starttid DESC LIMIT 1");
$siste_stmt->execute([$lag_id, $i_dag]);
$siste_akt = $siste_stmt->fetch();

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

            <!-- Nøkkeltall: klikkbare kort -->
            <div class="statistikk-rad">
                <a href="<?= url('admin/spillere') ?>" class="statistikk-kort statistikk-kort--lenke">
                    <span class="statistikk-kort__tall"><?= $ant_spillere ?></span>
                    <span class="statistikk-kort__etikett">Aktive spillere</span>
                </a>
                <a href="<?= url('rekker') ?>" class="statistikk-kort statistikk-kort--lenke">
                    <span class="statistikk-kort__tall"><?= $ant_treninger ?></span>
                    <span class="statistikk-kort__etikett">Treninger</span>
                </a>
                <a href="<?= url('rekker/kamper') ?>" class="statistikk-kort statistikk-kort--lenke">
                    <span class="statistikk-kort__tall"><?= $ant_kamper ?></span>
                    <span class="statistikk-kort__etikett">Kamper</span>
                </a>
                <a href="<?= url('admin/steder') ?>" class="statistikk-kort statistikk-kort--lenke">
                    <span class="statistikk-kort__tall"><?= $ant_steder ?></span>
                    <span class="statistikk-kort__etikett">Treningssteder</span>
                </a>
                <?php if (har_rolle(3)): ?>
                <a href="<?= url('admin/brukere') ?>" class="statistikk-kort statistikk-kort--lenke">
                    <span class="statistikk-kort__tall"><?= $ant_brukere ?></span>
                    <span class="statistikk-kort__etikett">Adminbrukere</span>
                </a>
                <?php endif; ?>
            </div>

            <!-- Neste og siste aktivitet -->
            <?php if ($neste_akt || $siste_akt): ?>
            <div class="to-kol" style="margin-top:1.5rem">
                <?php foreach ([['Neste aktivitet', $neste_akt, true], ['Siste aktivitet', $siste_akt, false]] as [$tittel, $akt, $er_neste]):
                    if (!$akt) continue;
                    $er_kamp = ($akt['type'] ?? 'trening') === 'kamp';
                    $akt_url = $er_kamp ? url('rekker/kamper') : url('rekker');
                    $rediger_url = $er_kamp
                        ? url('rekker/kamp-rediger') . '?trening_id=' . $akt['id']
                        : url('rekker/rediger') . '?trening_id=' . $akt['id'];
                ?>
                <div class="kort">
                    <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:0.5rem">
                        <div class="kort__tittel" style="margin-bottom:0"><?= $tittel ?></div>
                        <span class="merke <?= $er_kamp ? 'merke--feil' : 'merke--primaer' ?>" style="font-size:0.7rem"><?= $er_kamp ? 'Kamp' : 'Trening' ?></span>
                    </div>
                    <div style="font-size:1.1rem;font-weight:600;color:var(--gra-800)"><?= dato_no($akt['dato']) ?></div>
                    <?php if ($akt['starttid']): ?>
                    <div style="color:var(--gra-600);font-size:0.9rem">kl. <?= h(substr($akt['starttid'], 0, 5)) ?><?php if ($akt['sted_navn']): ?> · <?= h($akt['sted_navn']) ?><?php endif; ?></div>
                    <?php endif; ?>
                    <?php if ($er_kamp && $akt['motstander']): ?>
                    <div style="color:var(--gra-700);font-size:0.9rem;margin-top:0.15rem">vs. <?= h($akt['motstander']) ?></div>
                    <?php endif; ?>
                    <div style="color:var(--gra-500);font-size:0.8rem;margin-top:0.25rem"><?= (int)$akt['antall_deltakere'] ?> <?= $er_neste ? 'påmeldt' : 'deltakere' ?></div>
                    <div class="knapp-rad" style="margin-top:0.75rem">
                        <?php if ($er_neste): ?>
                            <?php if ($akt['har_rekker']): ?>
                                <a href="<?= $rediger_url ?>" class="knapp knapp--sekunder knapp--liten">Rediger rekker</a>
                            <?php else: ?>
                                <a href="<?= $rediger_url ?>" class="knapp knapp--primaer knapp--liten">Sett opp rekker</a>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if ($akt['har_rekker']): ?>
                                <a href="<?= url('rekker/vis') . '?trening_id=' . $akt['id'] ?>" class="knapp knapp--sekunder knapp--liten">Vis rekker</a>
                            <?php else: ?>
                                <a href="<?= $akt_url ?>" class="knapp knapp--sekunder knapp--liten">Se oversikt</a>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Hurtiglenker: Ny trening + Ny kamp på egen rad, resten under -->
            <div class="kort" style="margin-top:1.5rem">
                <div class="kort__tittel">Hurtiglenker</div>
                <div class="knapp-rad" style="margin-bottom:0.5rem">
                    <a href="<?= url('rekker/ny') ?>" class="knapp knapp--primaer">+ Ny trening</a>
                    <a href="<?= url('rekker/ny') ?>?type=kamp" class="knapp knapp--kamp">+ Ny kamp</a>
                </div>
                <div class="knapp-rad">
                    <a href="<?= url('admin/spillere') ?>" class="knapp knapp--sekunder">Spillere</a>
                    <a href="<?= url('admin/import') ?>" class="knapp knapp--sekunder">Importer spillere</a>
                    <?php if (!$er_ny): ?>
                    <a href="<?= url('admin/onboarding') ?>" class="knapp knapp--sekunder">Oppsettsveileder</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<style>
.statistikk-kort--lenke {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-decoration: none;
    color: inherit;
    cursor: pointer;
    transition: box-shadow 0.15s, transform 0.1s;
}
.statistikk-kort--lenke:hover {
    box-shadow: 0 4px 16px rgba(0,0,0,.12);
    transform: translateY(-1px);
    text-decoration: none;
}
.statistikk-kort--lenke .statistikk-kort__tall { color: var(--farge-primaer); }
</style>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
