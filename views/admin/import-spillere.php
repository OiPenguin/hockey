<?php
declare(strict_types=1);
krev_rolle(2);

$pdo    = db();
$feil   = [];
$ok     = [];
$forhan = [];

$forventet_kolonner = [
    'fornavn', 'etternavn', 'visningsnavn', 'epost', 'telefon',
    'posisjon1', 'posisjon2', 'posisjon3', 'nivaa',
    'medspiller1', 'medspiller2', 'spillerstatus'
];

$posisjon_map = [
    'keeper'       => 'keeper',
    'k'            => 'keeper',
    'back'         => 'venstre_back',
    'venstre back' => 'venstre_back',
    'venstre_back' => 'venstre_back',
    'høyre back'   => 'hoeyre_back',
    'hoeyre back'  => 'hoeyre_back',
    'hoeyre_back'  => 'hoeyre_back',
    'wing'         => 'venstre_wing',
    'ving'         => 'venstre_wing',
    'venstre wing' => 'venstre_wing',
    'venstre ving' => 'venstre_wing',
    'venstre_wing' => 'venstre_wing',
    'høyre wing'   => 'hoeyre_wing',
    'høyre ving'   => 'hoeyre_wing',
    'hoeyre wing'  => 'hoeyre_wing',
    'hoeyre ving'  => 'hoeyre_wing',
    'hoeyre_wing'  => 'hoeyre_wing',
    'senter'       => 'senter',
    's'            => 'senter',
    'c'            => 'senter',
];

function normaliser_posisjon(string $input): ?string {
    global $posisjon_map;
    $k = mb_strtolower(trim($input));
    return $posisjon_map[$k] ?? null;
}

function parse_csv_linje(string $linje, array $header): array {
    $verdier = str_getcsv($linje, ';');
    $rad = [];
    foreach ($header as $i => $kol) {
        $rad[$kol] = trim($verdier[$i] ?? '');
    }
    return $rad;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    $handling = $_POST['handling'] ?? 'forhandsvis';

    // ── CSV/JSON fra tekstfelt ───────────────────────────────────────────────
    $inndata = trim($_POST['inndata'] ?? '');
    $format  = $_POST['format'] ?? 'csv';

    $rader = [];

    if ($format === 'json') {
        $decoded = json_decode($inndata, true);
        if (!is_array($decoded)) {
            $feil[] = 'Ugyldig JSON. Sjekk formateringen.';
        } else {
            $rader = $decoded;
        }
    } elseif ($format === 'csv') {
        $linjer = preg_split('/\r\n|\r|\n/', $inndata);
        $linjer = array_filter($linjer, fn($l) => trim($l) !== '');
        if (count($linjer) < 2) {
            $feil[] = 'CSV-data må ha minst én headerrad og én datarad.';
        } else {
            $header = array_map('trim', str_getcsv(array_shift($linjer), ';'));
            foreach ($linjer as $linje) {
                $rader[] = parse_csv_linje($linje, $header);
            }
        }
    }

    // ── Normaliser og valider rader ──────────────────────────────────────────
    if (empty($feil)) {
        foreach ($rader as $i => $rad) {
            $nr = $i + 1;
            $fornavn   = trim($rad['fornavn']   ?? $rad['Fornavn']   ?? '');
            $etternavn = trim($rad['etternavn'] ?? $rad['Etternavn'] ?? '');

            if (!$fornavn || !$etternavn) {
                $feil[] = "Rad {$nr}: Fornavn og etternavn er påkrevd.";
                continue;
            }

            $visningsnavn = trim($rad['visningsnavn'] ?? $rad['Visningsnavn'] ?? '');
            if (!$visningsnavn) {
                $visningsnavn = visningsnavn_generer($fornavn, $etternavn);
            }

            $nivaa = max(1, min(10, (int)($rad['nivaa'] ?? $rad['Nivå'] ?? $rad['Nivaa'] ?? 5)));

            $status_raw = mb_strtolower(trim($rad['spillerstatus'] ?? $rad['Spillerstatus'] ?? 'lag'));
            $spillerstatus = in_array($status_raw, ['lag','gjest','passiv','lagledelse']) ? $status_raw : 'lag';

            $forhan[] = [
                'fornavn'      => $fornavn,
                'etternavn'    => $etternavn,
                'visningsnavn' => $visningsnavn,
                'epost'        => strtolower(trim($rad['epost'] ?? $rad['E-post'] ?? '')) ?: null,
                'telefon'      => trim($rad['telefon'] ?? $rad['Telefon'] ?? $rad['Mobil'] ?? '') ?: null,
                'adresse'      => trim($rad['adresse'] ?? $rad['Adresse'] ?? '') ?: null,
                'posisjon1'    => normaliser_posisjon($rad['posisjon1'] ?? $rad['Foretrukket posisjon'] ?? ''),
                'posisjon2'    => normaliser_posisjon($rad['posisjon2'] ?? $rad['Andrevalg posisjon'] ?? ''),
                'posisjon3'    => normaliser_posisjon($rad['posisjon3'] ?? $rad['Tredjevalg posisjon'] ?? ''),
                'nivaa'        => $nivaa,
                'spillerstatus'=> $spillerstatus,
                'notat'        => trim($rad['notat'] ?? '') ?: null,
            ];
        }
    }

    // ── Faktisk import ───────────────────────────────────────────────────────
    if ($handling === 'importer' && empty($feil) && !empty($forhan)) {
        $lag_id = aktiv_lag_id();
        // Sjekk om spiller allerede er i dette laget (via lag_spillere-join)
        $stmt_sjekk = $pdo->prepare(
            'SELECT s.id FROM spillere s
             JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
             WHERE s.fornavn = ? AND s.etternavn = ? LIMIT 1'
        );
        // Sjekk om personen finnes globalt (men ikke i dette laget)
        $stmt_global_sjekk = $pdo->prepare(
            'SELECT id FROM spillere WHERE fornavn = ? AND etternavn = ? LIMIT 1'
        );
        $stmt_insert_spiller = $pdo->prepare(
            'INSERT INTO spillere (fornavn, etternavn, visningsnavn, epost, telefon, adresse, notat)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt_insert_lag_sp = $pdo->prepare(
            'INSERT OR IGNORE INTO lag_spillere
             (lag_id, spiller_id, posisjon1, posisjon2, posisjon3, nivaa, spillerstatus)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        $n_ny  = 0;
        $n_dup = 0;

        foreach ($forhan as $r) {
            // Allerede i dette laget?
            $stmt_sjekk->execute([$lag_id, $r['fornavn'], $r['etternavn']]);
            if ($stmt_sjekk->fetch()) {
                $n_dup++;
                continue;
            }
            // Finnes globalt (i annet lag)?
            $stmt_global_sjekk->execute([$r['fornavn'], $r['etternavn']]);
            $eksisterende = $stmt_global_sjekk->fetch();
            if ($eksisterende) {
                $spiller_id = $eksisterende['id'];
            } else {
                $stmt_insert_spiller->execute([
                    $r['fornavn'], $r['etternavn'], $r['visningsnavn'],
                    $r['epost'], $r['telefon'], $r['adresse'], $r['notat']
                ]);
                $spiller_id = $pdo->lastInsertId();
            }
            $stmt_insert_lag_sp->execute([
                $lag_id, $spiller_id,
                $r['posisjon1'], $r['posisjon2'], $r['posisjon3'],
                $r['nivaa'], $r['spillerstatus']
            ]);
            $n_ny++;
        }

        flash_sett('ok', "{$n_ny} spiller(e) lagt til." . ($n_dup ? " {$n_dup} duplikat(er) hoppet over." : ''));
        redirect('admin/spillere');
    }
}

$sidetittel = 'Importer spillere';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <h1>Importer spillere</h1>

            <?php if (!empty($feil)): ?>
                <div class="melding melding--feil">
                    <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($forhan) && empty($feil)): ?>
                <!-- Forhåndsvisning -->
                <div class="melding melding--info">Forhåndsvisning – <?= count($forhan) ?> spiller(e) klar til import.</div>
                <div class="tabell-wrapper" style="margin-bottom:1.5rem">
                    <table class="tabell">
                        <thead><tr>
                            <th>Navn</th><th>Visningsnavn</th><th>Status</th><th>Posisjon</th><th>Adresse</th>
                        </tr></thead>
                        <tbody>
                            <?php foreach ($forhan as $r): ?>
                            <tr>
                                <td><?= h($r['fornavn'] . ' ' . $r['etternavn']) ?></td>
                                <td><?= h($r['visningsnavn']) ?></td>
                                <td><?= h($r['spillerstatus']) ?></td>
                                <td><?= $r['posisjon1'] ? h($r['posisjon1']) : '<span style="color:var(--gra-400)">–</span>' ?></td>
                                <td style="font-size:.85rem;color:var(--gra-500)"><?= $r['adresse'] ? h($r['adresse']) : '' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <form method="POST">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="importer">
                    <input type="hidden" name="format" value="<?= h($_POST['format'] ?? 'csv') ?>">
                    <input type="hidden" name="inndata" value="<?= h($_POST['inndata'] ?? '') ?>">
                    <div class="knapp-rad">
                        <button type="submit" class="knapp knapp--primaer">Importer <?= count($forhan) ?> spiller(e)</button>
                        <a href="<?= url('admin/import') ?>" class="knapp knapp--sekunder">Avbryt</a>
                    </div>
                </form>

            <?php else: ?>
                <!-- xlsx-opplasting -->
                <div class="kort" id="xlsx-kort">
                    <div class="kort__tittel">Last opp xlsx-fil fra Spond</div>
                    <div id="xlsx-sone"
                         style="border:2px dashed var(--gra-300);border-radius:8px;padding:2rem;text-align:center;cursor:pointer;transition:border-color .2s,background .2s"
                         onclick="document.getElementById('xlsx-fil').click()">
                        <div style="font-size:2rem;margin-bottom:.5rem">📂</div>
                        <div style="color:var(--gra-500)">Dra og slipp xlsx-fil her, eller klikk for å velge</div>
                        <div style="font-size:.85rem;color:var(--gra-400);margin-top:.4rem">Eksportert fra Spond (xlsx-format)</div>
                    </div>
                    <input type="file" id="xlsx-fil" accept=".xlsx,.xls,.ods,.csv" style="display:none">
                    <div id="xlsx-status" style="margin-top:.75rem;display:none"></div>
                </div>

                <!-- Importskjema -->
                <div class="kort">
                    <form method="POST" id="csv-form">
                        <?= csrf_felt() ?>
                        <input type="hidden" name="handling" value="forhandsvis">

                        <div class="felt">
                            <label>Format</label>
                            <select name="format" id="format-valg">
                                <option value="csv" <?= ($_POST['format'] ?? '') !== 'json' ? 'selected' : '' ?>>CSV (semikolon-separert)</option>
                                <option value="json" <?= ($_POST['format'] ?? '') === 'json' ? 'selected' : '' ?>>JSON</option>
                            </select>
                        </div>

                        <div class="felt">
                            <label for="inndata">Lim inn data</label>
                            <textarea id="inndata" name="inndata" rows="12"
                                      placeholder="CSV-eksempel:&#10;fornavn;etternavn;posisjon1;nivaa;spillerstatus&#10;Ola;Nordmann;senter;7;lag&#10;Kari;Nordmann;keeper;6;lag"><?= h($_POST['inndata'] ?? '') ?></textarea>
                            <div class="hint">
                                CSV: første rad er header. Påkrevde kolonner: <code>fornavn</code> og <code>etternavn</code>.
                                Valgfritt: <code>visningsnavn, epost, telefon, posisjon1, posisjon2, posisjon3, nivaa (1–10), spillerstatus (lag/gjest)</code>
                            </div>
                        </div>

                        <button type="submit" class="knapp knapp--primaer">Forhåndsvis</button>
                    </form>
                </div>

                <div class="kort" id="spond-tekst-kort">
                    <div class="kort__tittel">Enkel tekstliste (lim inn fra Spond)</div>
                    <form method="POST" id="spond-form">
                        <?= csrf_felt() ?>
                        <input type="hidden" name="handling" value="forhandsvis">
                        <input type="hidden" name="format" value="csv">
                        <input type="hidden" id="spond-csv-output" name="inndata" value="">
                        <div class="felt">
                            <label for="spond-tekst">Lim inn navneliste (ett navn per linje: «Fornavn Etternavn»)</label>
                            <textarea id="spond-tekst" rows="10"
                                      placeholder="Ola Nordmann&#10;Kari Hansen&#10;Per Olsen"></textarea>
                            <div class="hint">Fungerer med navnelister kopiert fra Spond eller andre kilder. Alle settes til nivå 5 og spillerstatus «lag» – kan endres etterpå.</div>
                        </div>
                        <button type="button" class="knapp knapp--sekunder" onclick="konverterSpondTekst()">Konverter og forhåndsvis</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// ── xlsx-import ─────────────────────────────────────────────────────────────
(function() {
    var sone = document.getElementById('xlsx-sone');
    var filinput = document.getElementById('xlsx-fil');
    var status = document.getElementById('xlsx-status');
    if (!sone) return;

    function visStatus(melding, feil) {
        status.style.display = 'block';
        status.style.color = feil ? '#c0392b' : '#1a7a4a';
        status.textContent = melding;
    }

    sone.addEventListener('dragover', function(e) {
        e.preventDefault();
        sone.style.borderColor = 'var(--farge-primaer)';
        sone.style.background = 'var(--farge-primaer-lys)';
    });
    sone.addEventListener('dragleave', function() {
        sone.style.borderColor = 'var(--gra-300)';
        sone.style.background = '';
    });
    sone.addEventListener('drop', function(e) {
        e.preventDefault();
        sone.style.borderColor = 'var(--gra-300)';
        sone.style.background = '';
        var fil = e.dataTransfer.files[0];
        if (fil) behandleFil(fil);
    });
    filinput.addEventListener('change', function() {
        if (this.files[0]) behandleFil(this.files[0]);
    });

    function behandleFil(fil) {
        visStatus('Leser fil…', false);
        if (typeof XLSX === 'undefined') {
            var s = document.createElement('script');
            s.src = 'https://cdn.sheetjs.com/xlsx-0.20.3/package/dist/xlsx.full.min.js';
            s.onload = function() { parseXlsx(fil); };
            s.onerror = function() { visStatus('Kunne ikke laste xlsx-bibliotek. Sjekk internettforbindelsen.', true); };
            document.head.appendChild(s);
        } else {
            parseXlsx(fil);
        }
    }

    function parseXlsx(fil) {
        var reader = new FileReader();
        reader.onload = function(e) {
            try {
                var wb = XLSX.read(new Uint8Array(e.target.result), { type: 'array' });
                var ws = wb.Sheets[wb.SheetNames[0]];
                var rader = XLSX.utils.sheet_to_json(ws, { header: 1, defval: '' });
                rader = normaliserSpond(rader);
                if (rader.length < 2) { visStatus('Fant ingen data i filen.', true); return; }
                var csv = raderTilCsv(rader);
                var inndata = document.getElementById('inndata');
                var formatValg = document.getElementById('format-valg');
                inndata.value = csv;
                if (formatValg) formatValg.value = 'csv';
                visStatus('✔ ' + (rader.length - 1) + ' rader lest fra «' + fil.name + '». Forhåndsvisning under.', false);
                document.getElementById('csv-form').submit();
            } catch (err) {
                visStatus('Feil ved lesing av fil: ' + err.message, true);
            }
        };
        reader.readAsArrayBuffer(fil);
    }

    // Spond eksporterer «Navn» som én kolonne, gruppemedlemskap som X-flagg,
    // «Mobil», adressefelter og «Målvakt». Konverterer til importformat.
    function normaliserSpond(rader) {
        if (rader.length < 2) return rader;
        var header = rader[0].map(function(h) { return String(h || '').trim(); });

        var navnIdx    = header.indexOf('Navn');
        var fornavnIdx = header.indexOf('Fornavn');

        // Allerede i riktig format – send as-is
        if (navnIdx === -1 || fornavnIdx !== -1) return rader;

        // Gruppekolonner = alle kolonner FØR «Navn»
        var gjestKolonner = [];
        for (var j = 0; j < navnIdx; j++) {
            if (header[j].toLowerCase().indexOf('gjest') !== -1) {
                gjestKolonner.push(j);
            }
        }

        var epostIdx       = header.indexOf('E-post');
        if (epostIdx === -1) epostIdx = header.indexOf('Epost');
        var mobilIdx       = header.indexOf('Mobil');
        var telefonIdx     = header.indexOf('Telefon');
        var keeperIdx      = header.indexOf('Målvakt');
        var gateadresseIdx = header.indexOf('Gateadresse');
        var postnummerIdx  = header.indexOf('Postnummer');
        var byIdx          = header.indexOf('By');

        var nyRader = [['fornavn', 'etternavn', 'epost', 'telefon', 'posisjon1', 'spillerstatus', 'adresse']];

        for (var i = 1; i < rader.length; i++) {
            var rad  = rader[i];
            var navn = String(rad[navnIdx] || '').trim();
            if (!navn) continue;

            var deler     = navn.split(/\s+/);
            var etternavn = deler.pop() || '';
            var fornavn   = deler.join(' ');

            var epost   = epostIdx  !== -1 ? String(rad[epostIdx]  || '').trim() : '';
            var telefon = mobilIdx  !== -1 ? String(rad[mobilIdx]  || '').trim() :
                          telefonIdx !== -1 ? String(rad[telefonIdx] || '').trim() : '';

            var posisjon = keeperIdx !== -1 &&
                           String(rad[keeperIdx] || '').trim().toLowerCase() === 'x'
                           ? 'keeper' : '';

            var erGjest = gjestKolonner.some(function(idx) {
                return String(rad[idx] || '').trim().toLowerCase() === 'x';
            });
            var status = erGjest ? 'gjest' : 'lag';

            var adresseDeler = [];
            if (gateadresseIdx !== -1) {
                var ga = String(rad[gateadresseIdx] || '').trim();
                if (ga) adresseDeler.push(ga);
            }
            var pnr = postnummerIdx !== -1 ? String(rad[postnummerIdx] || '').trim() : '';
            var by  = byIdx !== -1 ? String(rad[byIdx] || '').trim() : '';
            var pnrBy = [pnr, by].filter(Boolean).join(' ');
            if (pnrBy) adresseDeler.push(pnrBy);
            var adresse = adresseDeler.join(', ');

            nyRader.push([fornavn, etternavn, epost, telefon, posisjon, status, adresse]);
        }
        return nyRader;
    }

    function raderTilCsv(rader) {
        return rader.map(function(rad) {
            return rad.map(function(celle) {
                var s = (celle === null || celle === undefined) ? '' : String(celle).trim();
                if (s.indexOf(';') !== -1 || s.indexOf('"') !== -1 || s.indexOf('\n') !== -1) {
                    s = '"' + s.replace(/"/g, '""') + '"';
                }
                return s;
            }).join(';');
        }).join('\n');
    }
})();

// ── Spond tekstliste ────────────────────────────────────────────────────────
function konverterSpondTekst() {
    const tekst = document.getElementById('spond-tekst').value.trim();
    if (!tekst) return;
    const linjer = tekst.split(/\r?\n/).filter(l => l.trim());
    let csv = 'fornavn;etternavn;nivaa;spillerstatus\n';
    linjer.forEach(linje => {
        const deler = linje.trim().split(/\s+/);
        if (deler.length < 2) return;
        const fornavn   = deler[0];
        const etternavn = deler.slice(1).join(' ');
        csv += `${fornavn};${etternavn};5;lag\n`;
    });
    document.getElementById('spond-csv-output').value = csv;
    document.getElementById('spond-form').submit();
}
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
