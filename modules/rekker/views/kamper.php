<?php
declare(strict_types=1);
krev_rolle(1);
$kan_redigere = har_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'slett_kamp' && $kan_redigere) {
    csrf_verifiser();
    $slett_id = (int)($_POST['trening_id'] ?? 0);
    if ($slett_id) {
        $pdo->prepare('DELETE FROM treninger WHERE id = ? AND lag_id = ? AND type = ?')
            ->execute([$slett_id, $lag_id, 'kamp']);
    }
    flash_sett('ok', 'Kamp slettet.');
    redirect('rekker/kamper');
}

$sql_felles =
    "SELECT t.*, s.navn AS sted_navn, s.adresse AS sted_adresse,
            COUNT(DISTINCT d.id) AS antall_deltakere,
            tr.lag_a_maal, tr.lag_b_maal,
            COUNT(DISTINCT km.id) AS antall_maal
     FROM treninger t
     LEFT JOIN steder s ON s.id = t.sted_id
     LEFT JOIN deltakelse d ON d.trening_id = t.id
     LEFT JOIN treningsresultat tr ON tr.trening_id = t.id
     LEFT JOIN kamp_mal km ON km.trening_id = t.id
     WHERE t.lag_id = ? AND t.type = 'kamp' AND t.dato %s ?
     GROUP BY t.id";
$i_dag = (new DateTimeImmutable('now', new DateTimeZone('Europe/Oslo')))->format('Y-m-d');

// Kommende: nærmeste først. Tidligere: nyeste først.
$stmt = $pdo->prepare(sprintf($sql_felles, '>=') . ' ORDER BY t.dato ASC, t.starttid ASC, t.id ASC');
$stmt->execute([$lag_id, $i_dag]);
$kommende = $stmt->fetchAll();

$stmt = $pdo->prepare(sprintf($sql_felles, '<') . ' ORDER BY t.dato DESC, t.starttid DESC, t.id DESC LIMIT 50');
$stmt->execute([$lag_id, $i_dag]);
$tidligere = $stmt->fetchAll();

$kamper = array_merge($kommende, $tidligere);

$sidetittel = 'Kamper';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold<?= $kan_redigere ? ' side-innhold--bred' : '' ?>">
    <?php if ($kan_redigere): ?>
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
    <?php endif; ?>

    <div class="sidetopp">
        <h1 class="sidetopp__tittel">Kamper</h1>
        <div class="knapp-rad" style="margin-top:0">
            <?php if ($kan_redigere): ?>
                <a href="<?= url('rekker/ny') ?>?type=kamp" class="knapp knapp--primaer">+ Ny kamp</a>
            <?php endif; ?>
            <a href="<?= url('rekker/kampstatistikk') ?>" class="knapp knapp--sekunder">Kampstatistikk</a>
        </div>
    </div>

    <?php if (empty($kamper)): ?>
        <div class="kort" style="text-align:center;padding:3rem">
            <p style="color:var(--gra-600);margin-bottom:1.5rem">Ingen kamper registrert ennå.</p>
            <?php if ($kan_redigere): ?>
                <a href="<?= url('rekker/ny') ?>?type=kamp" class="knapp knapp--primaer knapp--stor">Opprett første kamp</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php foreach ([[t('kommende'), $kommende], [t('tidligere'), $tidligere]] as [$seksjon_tittel, $liste]): ?>
        <?php if (!$liste) continue; ?>
        <h2 class="seksjonstittel"><?= h($seksjon_tittel) ?></h2>
        <div class="tabell-wrapper" style="margin-bottom:1.5rem">
            <table class="tabell">
                <thead>
                    <tr>
                        <th>Dato</th>
                        <th>Motstander</th>
                        <th>Sted</th>
                        <th>Deltakere</th>
                        <th>Resultat</th>
                        <th>Mål</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($liste as $k): ?>
                    <tr>
                        <td><strong><?= h(dato_no($k['dato'])) ?></strong></td>
                        <td><?= $k['motstander'] ? h($k['motstander']) : '<span style="color:var(--gra-400)">–</span>' ?></td>
                        <td>
                            <?php if ($k['sted_navn']): ?>
                                <?= h($k['sted_navn']) ?>
                                <?php if ($k['sted_adresse']): ?>
                                    <a href="https://maps.google.com/?q=<?= urlencode($k['sted_adresse']) ?>"
                                       target="_blank" rel="noopener" title="Åpne i Google Maps"
                                       style="font-size:0.8rem;margin-left:0.3rem;color:var(--gra-400)">🗺</a>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="color:var(--gra-400)">–</span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int)$k['antall_deltakere'] ?></td>
                        <td>
                            <?php if ($k['lag_a_maal'] !== null): ?>
                                <strong><?= (int)$k['lag_a_maal'] ?> – <?= (int)$k['lag_b_maal'] ?></strong>
                                <?php if ($k['motstander']): ?>
                                    <span style="font-size:0.8rem;color:var(--gra-500)">mot <?= h($k['motstander']) ?></span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="color:var(--gra-300)">–</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php $n = (int)$k['antall_maal']; ?>
                            <?php if ($n > 0): ?>
                                <span class="merke merke--ok"><?= $n ?> registrert</span>
                            <?php else: ?>
                                <span style="color:var(--gra-400)">–</span>
                            <?php endif; ?>
                        </td>
                        <td style="white-space:nowrap">
                            <?php if ($kan_redigere): ?>
                                <a href="<?= url('rekker/rediger') ?>?trening_id=<?= $k['id'] ?>" class="knapp knapp--sekunder knapp--liten">Rekker</a>
                                <a href="<?= url('rekker/kamp-maal') ?>?trening_id=<?= $k['id'] ?>" class="knapp knapp--primaer knapp--liten" style="margin-left:0.25rem">Mål</a>
                                <form method="POST" style="display:inline;margin-left:0.35rem">
                                    <?= csrf_felt() ?>
                                    <input type="hidden" name="handling" value="slett_kamp">
                                    <input type="hidden" name="trening_id" value="<?= $k['id'] ?>">
                                    <button type="submit" class="knapp knapp--fare knapp--liten"
                                            data-slett-bekreft="Slett kamp <?= h(dato_no($k['dato'])) ?>?">
                                        Slett
                                    </button>
                                </form>
                            <?php else: ?>
                                <a href="<?= url('rekker/kamp-maal') ?>?trening_id=<?= $k['id'] ?>" class="knapp knapp--sekunder knapp--liten">Se mål</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($kan_redigere): ?></div></div><?php endif; ?>
</div>
<?php require __DIR__ . '/../../../includes/footer.php'; ?>
