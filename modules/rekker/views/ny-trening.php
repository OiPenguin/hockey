<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$feil   = [];
$lag_id = aktiv_lag_id();
$st_stmt = $pdo->prepare('SELECT id, navn FROM steder WHERE aktiv = 1 AND (lag_id IS NULL OR lag_id = ?) ORDER BY navn');
$st_stmt->execute([$lag_id]);
$steder = $st_stmt->fetchAll();

// POST: Opprett trening og hopp til rekke-editor
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    $handling = $_POST['handling'] ?? 'opprett';

    $dato      = trim($_POST['dato']      ?? '');
    $starttid  = trim($_POST['starttid']  ?? '');
    $sluttid   = trim($_POST['sluttid']   ?? '');
    $sted_id_raw = (int)($_POST['sted_id'] ?? 0);
    $sted_id     = $sted_id_raw > 0 ? $sted_id_raw : null;
    $nytt_sted = trim($_POST['nytt_sted'] ?? '');
    $kommentar = trim($_POST['kommentar'] ?? '');

    // Deltakerliste – navn, én per linje
    $deltaker_tekst = trim($_POST['deltakere'] ?? '');

    if (!$dato) $feil[] = 'Dato er påkrevd.';
    if ($dato && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dato)) $feil[] = 'Ugyldig datoformat.';

    // Håndter nytt sted
    $nytt_sted_adresse = trim($_POST['nytt_sted_adresse'] ?? '') ?: null;
    if ($nytt_sted && !$sted_id) {
        $sted_sjekk = $pdo->prepare('SELECT id FROM steder WHERE lag_id = ? AND navn = ?');
        $sted_sjekk->execute([$lag_id, $nytt_sted]);
        $eks_sted = $sted_sjekk->fetch();
        if ($eks_sted) {
            $sted_id = (int)$eks_sted['id'];
        } else {
            $pdo->prepare('INSERT INTO steder (lag_id, navn, adresse) VALUES (?, ?, ?)')->execute([$lag_id, $nytt_sted, $nytt_sted_adresse]);
            $sted_id = (int)$pdo->lastInsertId();
            $st_stmt = $pdo->prepare('SELECT id, navn FROM steder WHERE aktiv = 1 AND (lag_id IS NULL OR lag_id = ?) ORDER BY navn');
            $st_stmt->execute([$lag_id]);
            $steder = $st_stmt->fetchAll();
        }
    }

    if (empty($feil)) {
        // Opprett trening
        $pdo->prepare(
            'INSERT INTO treninger (lag_id, dato, starttid, sluttid, sted_id, kommentar, opprettet_av)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $lag_id,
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
                    $stmt = $pdo->prepare(
                        'SELECT s.id FROM spillere s
                         JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
                         WHERE s.fornavn = ? AND s.etternavn = ? AND s.aktiv = 1 LIMIT 1'
                    );
                    $stmt->execute([$lag_id, $fornavn, $etternavn]);
                    $spiller = $stmt->fetch();
                }

                // Fuzzy: vis_navn-match
                if (!$spiller) {
                    $stmt = $pdo->prepare(
                        'SELECT s.id FROM spillere s
                         JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
                         WHERE s.visningsnavn = ? AND s.aktiv = 1 LIMIT 1'
                    );
                    $stmt->execute([$lag_id, $linje]);
                    $spiller = $stmt->fetch();
                }

                // Fornavn-only match (siste utvei)
                if (!$spiller && $fornavn) {
                    $stmt = $pdo->prepare(
                        'SELECT s.id FROM spillere s
                         JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
                         WHERE s.fornavn = ? AND s.aktiv = 1 LIMIT 1'
                    );
                    $stmt->execute([$lag_id, $fornavn]);
                    $spiller = $stmt->fetch();
                }

                if ($spiller) {
                    // Legg til deltakelse (ignorer duplikater)
                    try {
                        $pdo->prepare('INSERT OR IGNORE INTO deltakelse (trening_id, spiller_id) VALUES (?, ?)')
                            ->execute([$trening_id, $spiller['id']]);
                    } catch (Exception $e) {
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
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/../../../views/admin/sidemeny.php'; ?>
        <div>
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
                <input type="date" id="dato" name="dato" lang="nb"
                       value="<?= h($_POST['dato'] ?? date('Y-m-d')) ?>" required>
            </div>
            <div class="felt">
                <label for="starttid">Starttid</label>
                <input type="time" id="starttid" name="starttid" lang="nb"
                       value="<?= h($_POST['starttid'] ?? '') ?>">
            </div>
            <div class="felt">
                <label for="sluttid">Sluttid</label>
                <input type="time" id="sluttid" name="sluttid" lang="nb"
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
            <div style="position:relative">
                <input type="text" id="nytt_sted" name="nytt_sted" autocomplete="off"
                       value="<?= h($_POST['nytt_sted'] ?? '') ?>"
                       placeholder="Begynn å skrive stedsnavn...">
                <input type="hidden" id="nytt_sted_adresse" name="nytt_sted_adresse"
                       value="<?= h($_POST['nytt_sted_adresse'] ?? '') ?>">
                <ul id="nominatim-forslag" style="display:none;position:absolute;top:100%;left:0;right:0;z-index:100;
                    list-style:none;margin:0;padding:0;background:#fff;border:1px solid var(--gra-200);
                    border-radius:var(--radius-s);box-shadow:0 4px 12px rgba(0,0,0,0.1);max-height:220px;overflow-y:auto"></ul>
            </div>
            <div class="hint">Lagres automatisk. Søket bruker OpenStreetMap/Nominatim.</div>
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
    </div>
</div>

<script>
document.getElementById('sted_id').addEventListener('change', function() {
    document.getElementById('nytt-sted-felt').style.display = this.value === '-1' ? '' : 'none';
    if (this.value !== '-1') document.getElementById('nytt_sted').value = '';
});
if (document.getElementById('sted_id').value === '-1') {
    document.getElementById('nytt-sted-felt').style.display = '';
}

// Nominatim autocomplete for nytt sted
(function() {
    const inp    = document.getElementById('nytt_sted');
    const adresse = document.getElementById('nytt_sted_adresse');
    const liste  = document.getElementById('nominatim-forslag');
    if (!inp) return;

    let timer = null;

    inp.addEventListener('input', function() {
        adresse.value = '';
        clearTimeout(timer);
        const q = this.value.trim();
        if (q.length < 3) { liste.style.display = 'none'; liste.innerHTML = ''; return; }
        timer = setTimeout(() => sokNominatim(q), 350);
    });

    async function sokNominatim(q) {
        try {
            const url = 'https://nominatim.openstreetmap.org/search?q=' + encodeURIComponent(q)
                + '&format=json&limit=5&countrycodes=no&accept-language=no';
            const res  = await fetch(url, { headers: { 'Accept-Language': 'no' } });
            const data = await res.json();
            visForslag(data);
        } catch(e) {}
    }

    function visForslag(data) {
        liste.innerHTML = '';
        if (!data.length) { liste.style.display = 'none'; return; }
        data.forEach(r => {
            const li   = document.createElement('li');
            const navn = r.display_name.split(',')[0].trim();
            li.textContent = r.display_name;
            li.style.cssText = 'padding:0.6rem 0.75rem;cursor:pointer;font-size:0.875rem;border-bottom:1px solid var(--gra-100)';
            li.addEventListener('mouseenter', () => li.style.background = 'var(--gra-50)');
            li.addEventListener('mouseleave', () => li.style.background = '');
            li.addEventListener('mousedown', e => {
                e.preventDefault();
                inp.value     = navn;
                adresse.value = r.display_name;
                liste.style.display = 'none';
                liste.innerHTML = '';
            });
            liste.appendChild(li);
        });
        liste.style.display = '';
    }

    document.addEventListener('click', e => {
        if (!inp.contains(e.target)) { liste.style.display = 'none'; }
    });
})();

// Auto-sett sluttid = starttid + 60 min når starttid settes
document.getElementById('starttid').addEventListener('change', function () {
    var sluttid = document.getElementById('sluttid');
    if (!this.value || sluttid.value) return;
    var deler = this.value.split(':');
    var totMin = parseInt(deler[0]) * 60 + parseInt(deler[1]) + 60;
    var hh = Math.floor(totMin / 60) % 24;
    var mm = totMin % 60;
    sluttid.value = String(hh).padStart(2, '0') + ':' + String(mm).padStart(2, '0');
});
</script>

<?php require __DIR__ . '/../../../includes/footer.php'; ?>
