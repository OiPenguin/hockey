<?php
declare(strict_types=1);
krev_rolle(2);

$pdo = db();
$lag_id = aktiv_lag_id();
$trening_id = (int)($_GET['trening_id'] ?? 0);

// Hent siste 10 treninger for dette laget
$tr_stmt = $pdo->prepare(
    'SELECT t.id, t.dato, t.starttid, s.navn AS sted_navn
     FROM treninger t LEFT JOIN steder s ON s.id = t.sted_id
     WHERE t.lag_id = ?
     ORDER BY t.dato DESC, t.id DESC LIMIT 10'
);
$tr_stmt->execute([$lag_id]);
$treninger = $tr_stmt->fetchAll();

// Standard: siste trening
if (!$trening_id && !empty($treninger)) {
    $trening_id = (int)$treninger[0]['id'];
}

$trening = null;
if ($trening_id) {
    $stmt = $pdo->prepare(
        'SELECT t.*, s.navn AS sted_navn FROM treninger t
         LEFT JOIN steder s ON s.id = t.sted_id WHERE t.id = ? AND t.lag_id = ?'
    );
    $stmt->execute([$trening_id, $lag_id]);
    $trening = $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $trening_id) {
    csrf_verifiser();
    $valgte = array_map('intval', $_POST['spillere'] ?? []);
    $pdo->prepare('DELETE FROM deltakelse WHERE trening_id = ?')->execute([$trening_id]);
    $stmt = $pdo->prepare('INSERT INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)');
    foreach ($valgte as $sid) {
        if ($sid > 0) $stmt->execute([$trening_id, $sid]);
    }
    flash_sett('ok', count($valgte) . ' spillere sjekket inn.');
    redirect('rekker/sjekkinn?trening_id=' . $trening_id);
}

// Hent alle aktive spillere for dette laget (lag først, deretter gjest)
$sp_stmt = $pdo->prepare(
    "SELECT s.id, s.fornavn, s.etternavn, s.visningsnavn, ls.posisjon1, ls.spillerstatus, ls.nivaa
     FROM spillere s
     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
     WHERE s.aktiv = 1
     ORDER BY
         CASE ls.spillerstatus WHEN 'lag' THEN 0 WHEN 'gjest' THEN 1 ELSE 2 END,
         s.etternavn, s.fornavn"
);
$sp_stmt->execute([$lag_id]);
$alle_spillere = $sp_stmt->fetchAll();

// Hvem er allerede innsjekket?
$deltakere_ids = [];
if ($trening_id) {
    $d = $pdo->prepare('SELECT spiller_id FROM deltakelse WHERE trening_id = ?');
    $d->execute([$trening_id]);
    $deltakere_ids = array_map('intval', array_column($d->fetchAll(), 'spiller_id'));
}

$posisjon_visning = [
    'keeper'       => 'K',
    'venstre_back' => 'VB', 'hoeyre_back'  => 'HB',
    'venstre_wing' => 'VV', 'hoeyre_wing'  => 'HV', 'senter' => 'C',
];

$sidetittel = 'Sjekkinn';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
    <div class="sidetopp">
        <div>
            <h1 class="sidetopp__tittel">Sjekkinn</h1>
            <?php if ($trening): ?>
            <p style="color:var(--gra-600);font-size:0.9rem">
                <?= h(dato_no($trening['dato'])) ?>
                <?= $trening['starttid'] ? ' kl. ' . h(substr($trening['starttid'], 0, 5)) : '' ?>
                <?= $trening['sted_navn'] ? ' – ' . h($trening['sted_navn']) : '' ?>
            </p>
            <?php endif; ?>
        </div>
        <div class="knapp-rad" style="margin-top:0">
            <a href="<?= url('rekker/ny') ?>" class="knapp knapp--sekunder knapp--liten">+ Ny trening</a>
            <a href="<?= url('rekker') ?>" class="knapp knapp--sekunder knapp--liten">← Tilbake</a>
        </div>
    </div>

    <?php if (count($treninger) > 1): ?>
    <div style="display:flex;gap:0.5rem;flex-wrap:wrap;align-items:center;margin-bottom:var(--gap-l)">
        <span style="font-size:0.8rem;color:var(--gra-600)">Velg trening:</span>
        <?php foreach ($treninger as $t): ?>
        <a href="<?= url('rekker/sjekkinn') ?>?trening_id=<?= $t['id'] ?>"
           class="knapp knapp--liten <?= (int)$t['id'] === $trening_id ? 'knapp--primaer' : 'knapp--sekunder' ?>">
            <?= h(dato_no($t['dato'])) ?>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (!$trening): ?>
        <div class="melding melding--advarsel">
            Ingen trening funnet. <a href="<?= url('rekker/ny') ?>">Opprett en ny trening</a> for å komme i gang.
        </div>
    <?php else: ?>

    <form method="POST" id="sjekkinn-form">
        <?= csrf_felt() ?>
        <input type="hidden" name="trening_id" value="<?= $trening_id ?>">

        <?php
        $forrige_status = null;
        foreach ($alle_spillere as $s):
            if ($s['spillerstatus'] !== $forrige_status):
                if ($forrige_status !== null) echo '</div>'; // lukk forrige grid
                $seksjon = match($s['spillerstatus']) {
                    'lag'       => 'Lagspillere',
                    'gjest'     => 'Gjester',
                    'lagledelse'=> 'Lagledelse',
                    default     => ucfirst($s['spillerstatus']),
                };
        ?>
            <div class="sjekkinn-seksjon-tittel"><?= h($seksjon) ?></div>
            <div class="sjekkinn-grid">
        <?php $forrige_status = $s['spillerstatus']; endif;

            $er_med = in_array((int)$s['id'], $deltakere_ids, true);
            $vn = $s['visningsnavn'] ?: ($s['fornavn'] . ' ' . mb_strtoupper(mb_substr($s['etternavn'], 0, 1)) . '.');
            $pos_kort = $s['posisjon1'] ? ($posisjon_visning[$s['posisjon1']] ?? $s['posisjon1']) : '';
        ?>
                <label class="sjekkinn-kort <?= $er_med ? 'sjekkinn-kort--aktiv' : '' ?>">
                    <input type="checkbox" name="spillere[]" value="<?= $s['id'] ?>"
                           <?= $er_med ? 'checked' : '' ?> class="sjekkinn-cb">
                    <span class="sjekkinn-kort__navn"><?= h($vn) ?></span>
                    <?php if ($pos_kort): ?>
                        <span class="sjekkinn-kort__pos"><?= h($pos_kort) ?></span>
                    <?php endif; ?>
                </label>
        <?php endforeach; ?>
        <?php if ($forrige_status !== null) echo '</div>'; ?>

        <div class="sjekkinn-bunn">
            <span class="sjekkinn-teller" id="sjekkinn-teller">
                <?= count($deltakere_ids) ?> / <?= count($alle_spillere) ?> valgt
            </span>
            <button type="submit" class="knapp knapp--primaer knapp--stor">Lagre</button>
            <?php if (!empty($deltakere_ids)): ?>
            <a href="<?= url('rekker/rediger') ?>?trening_id=<?= $trening_id ?>"
               class="knapp knapp--sekunder">Generer rekker →</a>
            <?php endif; ?>
        </div>
    </form>

    <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.sjekkinn-cb').forEach(cb => {
    cb.addEventListener('change', () => {
        cb.closest('.sjekkinn-kort').classList.toggle('sjekkinn-kort--aktiv', cb.checked);
        const valgt = document.querySelectorAll('.sjekkinn-cb:checked').length;
        const totalt = document.querySelectorAll('.sjekkinn-cb').length;
        document.getElementById('sjekkinn-teller').textContent = valgt + ' / ' + totalt + ' valgt';
    });
});
</script>

<?php require __DIR__ . '/../../../includes/footer.php'; ?>
