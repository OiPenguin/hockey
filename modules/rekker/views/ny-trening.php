<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$feil   = [];
$steder = $pdo->query('SELECT id, navn FROM steder WHERE aktiv = 1 ORDER BY navn')->fetchAll();

// POST: Opprett trening og hopp til rekke-editor
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    $handling = $_POST['handling'] ?? 'opprett';

    $dato      = trim($_POST['dato']      ?? '');
    $starttid  = trim($_POST['starttid']  ?? '');
    $sluttid   = trim($_POST['sluttid']   ?? '');
    $sted_id   = (int)($_POST['sted_id']  ?? 0) ?: null;
    $nytt_sted = trim($_POST['nytt_sted'] ?? '');
    $kommentar = trim($_POST['kommentar'] ?? '');

    // Deltakerliste – navn, én per linje
    $deltaker_tekst = trim($_POST['deltakere'] ?? '');

    if (!$dato) $feil[] = 'Dato er påkrevd.';
    if ($dato && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dato)) $feil[] = 'Ugyldig datoformat.';

    // Håndter nytt sted
    if ($nytt_sted && !$sted_id) {
        // Legg til sted
        $sted_sjekk = $pdo->prepare('SELECT id FROM steder WHERE navn = ?');
        $sted_sjekk->execute([$nytt_sted]);
        $eks_sted = $sted_sjekk->fetch();
        if ($eks_sted) {
            $sted_id = (int)$eks_sted['id'];
        } else {
            $pdo->prepare('INSERT INTO steder (navn) VALUES (?)')->execute([$nytt_sted]);
            $sted_id = (int)$pdo->lastInsertId();
            // Oppdater stedliste for videre bruk
            $steder = $pdo->query('SELECT id, navn FROM steder WHERE aktiv = 1 ORDER BY navn')->fetchAll();
        }
    }

    if (empty($feil)) {
        // Opprett trening
        $pdo->prepare(
            'INSERT INTO treninger (dato, starttid, sluttid, sted_id, kommentar, opprettet_av)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $dato,
            $starttid ?: null,
            $sluttid  ?: null,
            $sted_id,
            $kommentar ?: null,
            $_SESSION['bruker_id'] ?? null,
        ]);
        $trening_id = (int)$pdo->lastInsertId();

        // Registrer deltakere fra tekstliste
        if ($deltaker_tekst) {
            $linjer = preg_split('/\r\n|\r|\n/', $deltaker_tekst);
            $linjer = array_filter(array_map('trim', $linjer));

            foreach ($linjer as $linje) {
                // Prøv å matche mot spillerdatabasen
                $deler     = preg_split('/\s+/', $linje, 2);
                $fornavn   = $deler[0] ?? '';
                $etternavn = $deler[1] ?? '';

                $spiller = null;

                // Eksakt match på fornavn + etternavn
                if ($etternavn) {
                    $stmt = $pdo->prepare('SELECT id FROM spillere WHERE fornavn = ? AND etternavn = ? AND aktiv = 1 LIMIT 1');
                    $stmt->execute([$fornavn, $etternavn]);
                    $spiller = $stmt->fetch();
                }

                // Fuzzy: vis_navn-match
                if (!$spiller) {
                    $stmt = $pdo->prepare('SELECT id FROM spillere WHERE visningsnavn = ? AND aktiv = 1 LIMIT 1');
                    $stmt->execute([$linje]);
                    $spiller = $stmt->fetch();
                }

                // Fornavn-only match (siste utvei)
                if (!$spiller && $fornavn) {
                    $stmt = $pdo->prepare('SELECT id FROM spillere WHERE fornavn = ? AND aktiv = 1 LIMIT 1');
                    $stmt->execute([$fornavn]);
                    $spiller = $stmt->fetch();
                }

                if ($spiller) {
                    // Legg til deltakelse (ignorer duplikater)
                    try {
                        $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)')
                            ->execute([$trening_id, $spiller['id']]);
                    } catch (PDOException $e) {
                        // Ignorer
                    }
                }
                // Spillere som ikke matches legges i ventesone i rekke-editoren
            }
        }

        flash_sett('ok', 'Trening opprettet.');
        redirect('rekker/rediger?trening_id=' . $trening_id);
    }
}

$sidetittel = 'Ny trening';
require __DIR__ . '/../../../includes/header.php';
?>
<div class="side-innhold">
    <div class="sidetopp">
        <h1 class="sidetopp__tittel">Ny trening</h1>
        <a href="<?= url('rekker') ?>" class="knapp knapp--sekunder">← Tilbake</a>
    </div>

    <?php if (!empty($feil)): ?>
        <div class="melding melding--feil">
            <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" class="kort">
        <?= csrf_felt() ?>

        <div class="felt-rad">
            <div class="felt">
                <label for="dato">Dato *</label>
                <input type="date" id="dato" name="dato"
                       value="<?= h($_POST['dato'] ?? date('Y-m-d')) ?>" required>
            </div>
            <div class="felt">
                <label for="starttid">Starttid</label>
                <input type="time" id="starttid" name="starttid"
                       value="<?= h($_POST['starttid'] ?? '') ?>">
            </div>
            <div class="felt">
                <label for="sluttid">Sluttid</label>
                <input type="time" id="sluttid" name="sluttid"
                       value="<?= h($_POST['sluttid'] ?? '') ?>">
            </div>
        </div>

        <div class="felt">
            <label for="sted_id">Treningssted</label>
            <select id="sted_id" name="sted_id">
                <option value="">– Velg sted –</option>
                <?php foreach ($steder as $st): ?>
                    <option value="<?= $st['id'] ?>" <?= (int)($_POST['sted_id'] ?? 0) === $st['id'] ? 'selected' : '' ?>>
                        <?= h($st['navn']) ?>
                    </option>
                <?php endforeach; ?>
                <option value="-1">+ Legg til nytt sted...</option>
            </select>
        </div>

        <div class="felt" id="nytt-sted-felt" style="display:none">
            <label for="nytt_sted">Nytt stedsnavn</label>
            <input type="text" id="nytt_sted" name="nytt_sted"
                   value="<?= h($_POST['nytt_sted'] ?? '') ?>"
                   placeholder="F.eks. Vollen ishall">
            <div class="hint">Lagres automatisk for fremtidig bruk.</div>
        </div>

        <div class="felt">
            <label for="kommentar">Kommentar (valgfritt)</label>
            <input type="text" id="kommentar" name="kommentar"
                   value="<?= h($_POST['kommentar'] ?? '') ?>">
        </div>

        <div class="felt">
            <label for="deltakere">Deltakerliste (valgfritt)</label>
            <textarea id="deltakere" name="deltakere" rows="12"
                      placeholder="Ola Nordmann&#10;Kari Hansen&#10;Per Olsen&#10;..."><?= h($_POST['deltakere'] ?? '') ?></textarea>
            <div class="hint">
                Lim inn deltakerliste fra Spond eller annen kilde – ett navn per linje («Fornavn Etternavn»).
                Spillere matches automatisk mot databasen. Ukjente navn kan legges til manuelt i rekke-editoren.
            </div>
        </div>

        <div class="knapp-rad">
            <button type="submit" class="knapp knapp--primaer">Opprett trening og sett opp rekker →</button>
            <a href="<?= url('rekker') ?>" class="knapp knapp--sekunder">Avbryt</a>
        </div>
    </form>
</div>

<script>
document.getElementById('sted_id').addEventListener('change', function() {
    document.getElementById('nytt-sted-felt').style.display = this.value === '-1' ? '' : 'none';
    if (this.value !== '-1') document.getElementById('nytt_sted').value = '';
});
// Vis felt ved sidelasting om verdi er -1
if (document.getElementById('sted_id').value === '-1') {
    document.getElementById('nytt-sted-felt').style.display = '';
}
</script>

<?php require __DIR__ . '/../../../includes/footer.php'; ?>
