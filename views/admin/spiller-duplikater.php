<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$lag_id = aktiv_lag_id();

// POST: slett spiller permanent
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'slett') {
    csrf_verifiser();
    $slett_id = (int)($_POST['spiller_id'] ?? 0);
    if ($slett_id) {
        $bs = $pdo->prepare('SELECT bilde FROM spillere WHERE id = ?');
        $bs->execute([$slett_id]);
        $bilde_fil = $bs->fetchColumn();

        // ON DELETE CASCADE fjerner lag_spillere og deltakelse
        $pdo->prepare('DELETE FROM spillere WHERE id = ?')->execute([$slett_id]);

        if ($bilde_fil) {
            $sti = __DIR__ . '/../../public/uploads/bilder/' . basename($bilde_fil);
            if (file_exists($sti)) unlink($sti);
        }

        flash_sett('ok', 'Spiller slettet permanent.');
    }
    redirect('admin/spillere/duplikater');
}

// Hent alle spillere i dette laget (inkl. inaktive for å finne alle duplikater)
$stmt = $pdo->prepare(
    'SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, s.bilde,
            ls.draktnummer, ls.spillerstatus, ls.posisjon1, ls.aktiv AS lag_aktiv,
            ls.nivaa, ls.bruker_id,
            (SELECT COUNT(*) FROM deltakelse d JOIN treninger t ON t.id = d.trening_id WHERE d.spiller_id = s.id AND t.dato <= date(\'now\')) AS antall_treninger
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
     WHERE s.aktiv = 1
     ORDER BY s.etternavn, s.fornavn'
);
$stmt->execute([$lag_id]);
$alle = $stmt->fetchAll();

function navn_fp(string $fornavn, string $etternavn): string {
    $alle = mb_strtolower(trim($fornavn . ' ' . $etternavn));
    $ord  = preg_split('/[\s\-\.]+/', $alle, -1, PREG_SPLIT_NO_EMPTY);
    sort($ord);
    return implode('|', $ord);
}

$grupper    = [];
foreach ($alle as $s) {
    $fp = navn_fp($s['fornavn'], $s['etternavn']);
    $grupper[$fp][] = $s;
}
$duplikater = array_values(array_filter($grupper, fn($g) => count($g) >= 2));

$pos_labels = [
    ''             => '–',
    'keeper'       => 'Keeper',
    'venstre_wing' => 'V-ving',
    'senter'       => 'Senter',
    'hoeyre_wing'  => 'H-ving',
    'venstre_back' => 'V-back',
    'hoeyre_back'  => 'H-back',
];

$sidetittel = 'Duplikatsjekk';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <div>
                    <h1 class="sidetopp__tittel">Duplikatsjekk</h1>
                    <p style="color:var(--gra-500);font-size:0.9rem">
                        Mulige duplikater basert på sammenligning av navnedeler, uavhengig av rekkefølge.
                    </p>
                </div>
                <a href="<?= url('admin/spillere') ?>" class="knapp knapp--sekunder">← Spillere</a>
            </div>

            <?php if (empty($duplikater)): ?>
            <div class="kort" style="text-align:center;padding:2rem;color:var(--gra-500)">
                Ingen mulige duplikater funnet i dette laget.
            </div>
            <?php else: ?>
            <div class="melding melding--advarsel" style="margin-bottom:1.5rem">
                <?= count($duplikater) ?> mulig<?= count($duplikater) !== 1 ? 'e duplikater' : ' duplikat' ?> funnet.
                Undersøk hvert par og slett den som er feil.
                Sletting er permanent og fjerner deltakelseshistorikk.
            </div>

            <?php foreach ($duplikater as $gruppe): ?>
            <div class="kort" style="margin-bottom:1rem">
                <div style="font-size:0.8rem;font-weight:600;color:var(--gra-500);margin-bottom:0.75rem">
                    Mulig duplikat
                </div>
                <div style="display:flex;flex-direction:column;gap:0.75rem">
                    <?php foreach ($gruppe as $s): ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;padding:0.75rem;background:var(--gra-50,#f8f9fa);border-radius:var(--radius-s)">
                        <div style="display:flex;align-items:center;gap:0.75rem">
                            <?= spiller_avatar_html($s['bilde'] ?? null, $s['fornavn'] . ' ' . $s['etternavn'], 36) ?>
                            <div>
                                <div style="font-weight:600">
                                    <?= h($s['etternavn'] . ', ' . $s['fornavn']) ?>
                                    <?php if ($s['draktnummer']): ?>
                                        <span style="color:var(--farge-primaer,#1a5276);font-weight:700"> #<?= (int)$s['draktnummer'] ?></span>
                                    <?php endif; ?>
                                    <?php if (!$s['lag_aktiv']): ?>
                                        <span class="merke merke--gra" style="font-size:0.7rem;vertical-align:middle">Inaktiv</span>
                                    <?php endif; ?>
                                    <?php if ($s['bruker_id']): ?>
                                        <span class="merke merke--ok" style="font-size:0.7rem;vertical-align:middle" title="Koblet til brukerkonto">Bruker</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($s['visningsnavn']): ?>
                                <div style="font-size:0.8rem;color:var(--gra-500)">
                                    Visningsnavn: <?= h($s['visningsnavn']) ?>
                                </div>
                                <?php endif; ?>
                                <div style="font-size:0.8rem;color:var(--gra-500)">
                                    ID <?= $s['id'] ?>
                                    &nbsp;·&nbsp; <?= h($pos_labels[$s['posisjon1'] ?? ''] ?? '–') ?>
                                    &nbsp;·&nbsp; <?= h(match($s['spillerstatus'] ?? '') {
                                        'lag'       => 'Lag',
                                        'gjest'     => 'Gjest',
                                        'passiv'    => 'Passiv',
                                        'lagledelse'=> 'Lagledelse',
                                        default     => '–',
                                    }) ?>
                                    &nbsp;·&nbsp; Nivå <?= (int)($s['nivaa'] ?? 0) ?>
                                    &nbsp;·&nbsp; <?= (int)$s['antall_treninger'] ?> trening<?= $s['antall_treninger'] !== 1 ? 'er' : '' ?>
                                </div>
                            </div>
                        </div>
                        <div style="display:flex;gap:0.5rem;flex-wrap:wrap">
                            <a href="<?= url('admin/spillere/rediger') ?>?id=<?= $s['id'] ?>"
                               class="knapp knapp--sekunder knapp--liten">Rediger</a>
                            <form method="POST" style="display:contents">
                                <?= csrf_felt() ?>
                                <input type="hidden" name="handling" value="slett">
                                <input type="hidden" name="spiller_id" value="<?= $s['id'] ?>">
                                <button type="submit" class="knapp knapp--fare knapp--liten"
                                        data-slett-bekreft="Slette <?= h($s['fornavn'] . ' ' . $s['etternavn']) ?> (ID <?= $s['id'] ?>) permanent? Deltakelseshistorikk slettes også.">
                                    Slett
                                </button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>

        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
