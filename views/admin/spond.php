<?php
declare(strict_types=1);
krev_rolle(2);

require_once __DIR__ . '/../../includes/spond.php';

$pdo    = db();
$lag_id = aktiv_lag_id();
$feil   = [];

$handling = $_POST['handling'] ?? '';

// ── Lagre innstillinger ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $handling === 'innstillinger') {
    csrf_verifiser();
    $epost   = trim($_POST['spond_epost']   ?? '');
    $passord = trim($_POST['spond_passord'] ?? '');
    if ($epost)   innstilling_sett('spond_epost',         $epost);
    if ($passord) innstilling_sett('spond_passord_krypt', spond_krypter($passord));
    flash_sett('ok', 'Spond-innstillinger lagret.');
    redirect('admin/spond');
}

// ── Lagre gruppe-kobling ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $handling === 'gruppe') {
    csrf_verifiser();
    $gid = trim($_POST['spond_gruppe_id'] ?? '');
    innstilling_sett('spond_gruppe_id', $gid);
    // Lagre undergruppe-mappings
    $map = [];
    foreach ($_POST['ugmap'] ?? [] as $uid => $status) {
        if ($status && $status !== '–') $map[$uid] = $status;
    }
    innstilling_sett('spond_subgruppe_map', json_encode($map));
    flash_sett('ok', 'Gruppe-kobling lagret.');
    redirect('admin/spond');
}

// ── Test tilkobling ───────────────────────────────────────────────────────────
$grupper    = [];
$test_ok    = false;
$test_debug = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $handling === 'test') {
    csrf_verifiser();
    $klient = spond_klient_innlogget();
    if (!$klient) {
        $epost   = innstilling('spond_epost', '');
        $passord = spond_dekrypter(innstilling('spond_passord_krypt', ''));
        if (!$epost || !$passord) {
            $feil[] = 'Fyll inn Spond e-post og passord først.';
        } else {
            $k2 = new SpondKlient();
            $k2->loggInn($epost, $passord);
            $feil[] = 'Innlogging feilet (HTTP ' . $k2->sisteHttpKode . ').';
            $test_debug = 'cURL-feil: ' . ($k2->sisteFeil ?: '(ingen)')
                . "\nSvar: " . substr($k2->sisteRaaSvar, 0, 500);
        }
    } else {
        $grupper = $klient->hentGrupper();
        $test_ok = true;
    }
}

// ── Importer gruppe-medlemmer ─────────────────────────────────────────────────
$import_resultat = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $handling === 'importer') {
    csrf_verifiser();
    $gruppe_id = trim($_POST['gruppe_id'] ?? '');
    $klient    = spond_klient_innlogget();
    if (!$gruppe_id || !$klient) {
        $feil[] = !$klient ? 'Spond-innlogging feilet.' : 'Gruppe-ID mangler.';
    } else {
        $gruppe    = $klient->hentGruppeDetaljer($gruppe_id);
        $medlemmer = $gruppe['members'] ?? [];
        $ny = $oppdatert = $hoppet_over = 0;

        foreach ($medlemmer as $m) {
            $fornavn   = trim($m['profile']['firstName'] ?? $m['firstName'] ?? '');
            $etternavn = trim($m['profile']['lastName']  ?? $m['lastName']  ?? '');
            $m_epost   = trim($m['profile']['email']     ?? $m['email']     ?? '');
            $telefon   = trim($m['profile']['phoneNumber'] ?? $m['phoneNumber'] ?? '');
            $spond_id  = $m['profile']['id'] ?? $m['id'] ?? null;

            if (!$fornavn && !$etternavn) { $hoppet_over++; continue; }

            $eksist = null;
            if ($spond_id) {
                $s = $pdo->prepare('SELECT id FROM spillere WHERE spond_id = ? AND aktiv = 1');
                $s->execute([$spond_id]);
                $eksist = $s->fetchColumn() ?: null;
            }
            if (!$eksist && $m_epost) {
                $s = $pdo->prepare('SELECT id FROM spillere WHERE epost = ? AND aktiv = 1');
                $s->execute([$m_epost]);
                $eksist = $s->fetchColumn() ?: null;
            }
            if (!$eksist) {
                $s = $pdo->prepare(
                    'SELECT s.id FROM spillere s
                     JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
                     WHERE s.fornavn = ? AND s.etternavn = ? AND s.aktiv = 1'
                );
                $s->execute([$lag_id, $fornavn, $etternavn]);
                $eksist = $s->fetchColumn() ?: null;
            }

            if ($eksist) {
                $pdo->prepare(
                    'UPDATE spillere SET
                     epost    = COALESCE(NULLIF(?,\'\'), epost),
                     telefon  = COALESCE(NULLIF(?,\'\'), telefon),
                     spond_id = COALESCE(spond_id, ?)
                     WHERE id = ?'
                )->execute([$m_epost, $telefon, $spond_id, $eksist]);
                $oppdatert++;
            } else {
                $pdo->prepare(
                    'INSERT INTO spillere (fornavn, etternavn, epost, telefon, spond_id)
                     VALUES (?,?,?,?,?)'
                )->execute([$fornavn, $etternavn, $m_epost ?: null, $telefon ?: null, $spond_id]);
                $spiller_id = (int)$pdo->lastInsertId();

                // Utled spillerstatus fra undergruppe-mapping
                $ugmap     = json_decode(innstilling('spond_subgruppe_map', '{}'), true) ?? [];
                $ug_ids    = $m['subGroupIds'] ?? [];
                $status    = 'lag';
                foreach ($ug_ids as $ugid) {
                    if (isset($ugmap[$ugid])) { $status = $ugmap[$ugid]; break; }
                }

                // Auto-koble til bruker ved e-postmatch
                $auto_bruker_id = null;
                if ($m_epost) {
                    $bq = $pdo->prepare('SELECT id FROM brukere WHERE epost = ? AND lag_id = ? AND aktiv = 1 LIMIT 1');
                    $bq->execute([$m_epost, $lag_id]);
                    $auto_bruker_id = $bq->fetchColumn() ?: null;
                }

                $pdo->prepare(
                    "INSERT OR IGNORE INTO lag_spillere (lag_id, spiller_id, spillerstatus, bruker_id)
                     VALUES (?, ?, ?, ?)"
                )->execute([$lag_id, $spiller_id, $status, $auto_bruker_id]);
                $ny++;
            }
        }
        $import_resultat = compact('ny', 'oppdatert', 'hoppet_over');
    }
}

$lagret_epost    = innstilling('spond_epost', '');
$lagret_gruppe   = innstilling('spond_gruppe_id', '');
$lagret_ugmap    = json_decode(innstilling('spond_subgruppe_map', '{}'), true) ?? [];

// Last undergrupper for konfigurert gruppe (trenger innlogging)
$konfig_gruppe   = null;
if ($lagret_gruppe) {
    $k = spond_klient_innlogget();
    if ($k) $konfig_gruppe = $k->hentGruppeDetaljer($lagret_gruppe);
}

$sidetittel = 'Spond-integrasjon';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Spond-integrasjon</h1>
                <?php if ($lagret_gruppe): ?>
                    <a href="<?= url('admin/spond-sync') ?>" class="knapp knapp--primaer">Synkroniser spillere</a>
                <?php endif; ?>
            </div>

            <?php foreach ($feil as $f): ?>
                <div class="varsel varsel--feil"><?= h($f) ?></div>
            <?php endforeach; ?>

            <?php if ($import_resultat): ?>
                <div class="varsel varsel--ok">
                    <?= $import_resultat['ny'] ?> nye spillere lagt til,
                    <?= $import_resultat['oppdatert'] ?> oppdatert,
                    <?= $import_resultat['hoppet_over'] ?> hoppet over.
                </div>
            <?php endif; ?>

            <!-- Spond-konto -->
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Spond-konto</div>
                <p style="margin:0.4rem 0 0.75rem;font-size:0.85rem;color:var(--gra-600)">
                    Passordet lagres kryptert (AES-256). Andre admins kan ikke lese det.
                </p>
                <form method="POST" action="<?= url('admin/spond') ?>">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="innstillinger">
                    <div style="display:grid;gap:0.75rem;max-width:400px">
                        <div>
                            <label class="skjema__etikett">E-post</label>
                            <input type="email" name="spond_epost" class="skjema__felt"
                                   value="<?= h($lagret_epost) ?>" autocomplete="off">
                        </div>
                        <div>
                            <label class="skjema__etikett">Passord</label>
                            <div style="display:flex;gap:0.4rem">
                                <input type="password" name="spond_passord" id="spond-passord"
                                       class="skjema__felt" style="flex:1"
                                       placeholder="<?= $lagret_epost ? '(kryptert lagret – skriv for å endre)' : '' ?>"
                                       autocomplete="new-password">
                                <button type="button" class="knapp knapp--sekunder"
                                        onclick="var f=document.getElementById('spond-passord');f.type=f.type==='password'?'text':'password';this.textContent=f.type==='password'?'Vis':'Skjul'"
                                        style="white-space:nowrap;min-width:52px">Vis</button>
                            </div>
                        </div>
                        <button type="submit" class="knapp knapp--primaer" style="width:fit-content">Lagre</button>
                    </div>
                </form>
            </div>

            <!-- Gruppe-kobling -->
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Lag-kobling</div>
                <p style="margin:0.4rem 0 0.75rem;font-size:0.85rem;color:var(--gra-600)">
                    Velg hvilken Spond-gruppe som er master for dette laget.
                    Undergrupper kan mappes til spillerstatus.
                </p>
                <form method="POST" action="<?= url('admin/spond') ?>">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="gruppe">
                    <div style="display:grid;gap:0.75rem;max-width:500px">
                        <div>
                            <label class="skjema__etikett">Spond gruppe-ID</label>
                            <input type="text" name="spond_gruppe_id" class="skjema__felt"
                                   value="<?= h($lagret_gruppe) ?>"
                                   placeholder="F.eks. E2917165CF4E47609987D675A4C1B577">
                            <span style="font-size:0.8rem;color:var(--gra-500)">
                                ID vises i testtabellen nedenfor
                            </span>
                        </div>

                        <?php if ($konfig_gruppe && !empty($konfig_gruppe['subGroups'])): ?>
                            <div>
                                <div class="skjema__etikett" style="margin-bottom:0.4rem">Undergruppe → spillerstatus</div>
                                <table class="tabell" style="max-width:450px">
                                    <thead><tr><th>Undergruppe</th><th>Status i appen</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($konfig_gruppe['subGroups'] as $ug): ?>
                                        <tr>
                                            <td><?= h($ug['name'] ?? $ug['id']) ?></td>
                                            <td>
                                                <select name="ugmap[<?= h($ug['id']) ?>]" class="hurtig-select">
                                                    <?php
                                                    $cur = $lagret_ugmap[$ug['id']] ?? '';
                                                    foreach (['–' => '–','lag'=>'Lag','gjest'=>'Gjest','passiv'=>'Passiv','lagledelse'=>'Lagledelse'] as $v => $l):
                                                    ?>
                                                        <option value="<?= h($v) ?>" <?= $cur === $v ? 'selected' : '' ?>><?= h($l) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>

                        <button type="submit" class="knapp knapp--primaer" style="width:fit-content">Lagre kobling</button>
                    </div>
                </form>
            </div>

            <!-- Test tilkobling -->
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Test tilkobling og importer</div>
                <div style="display:flex;gap:0.5rem;flex-wrap:wrap;margin-top:0.75rem;align-items:center">
                <form method="POST" action="<?= url('admin/spond') ?>">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="test">
                    <button type="submit" class="knapp knapp--sekunder" <?= !$lagret_epost ? 'disabled' : '' ?>>
                        Koble til og hent grupper
                    </button>
                </form>
                <a href="<?= url('admin/spond-aktiviteter') ?>" class="knapp knapp--sekunder" <?= !$lagret_epost ? 'style="pointer-events:none;opacity:0.4"' : '' ?>>
                    Kommende aktiviteter →
                </a>
                </div>

                <?php if ($test_debug): ?>
                    <pre style="margin-top:0.75rem;font-size:0.75rem;background:#f4f4f4;padding:0.75rem;border-radius:4px;white-space:pre-wrap;word-break:break-all"><?= h($test_debug) ?></pre>
                <?php endif; ?>

                <?php if ($test_ok): ?>
                    <div style="margin-top:1rem">
                        <p style="color:var(--farge-ok,#27ae60);font-size:0.9rem;margin-bottom:0.5rem">
                            ✓ Innlogget. <?= count($grupper) ?> gruppe(r) funnet.
                        </p>
                        <table class="tabell" style="max-width:650px">
                            <thead><tr><th>Gruppenavn</th><th>Medl.</th><th>ID</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($grupper as $g): ?>
                                <tr <?= ($g['id'] ?? '') === $lagret_gruppe ? 'style="background:var(--farge-primaer-lys,#eaf3fb)"' : '' ?>>
                                    <td><?= h($g['name'] ?? '–') ?></td>
                                    <td><?= count($g['members'] ?? []) ?></td>
                                    <td style="font-size:0.75rem;color:var(--gra-500)"><?= h($g['id'] ?? '') ?></td>
                                    <td>
                                        <form method="POST" action="<?= url('admin/spond') ?>" style="display:inline">
                                            <?= csrf_felt() ?>
                                            <input type="hidden" name="handling" value="importer">
                                            <input type="hidden" name="gruppe_id" value="<?= h($g['id'] ?? '') ?>">
                                            <button type="submit" class="knapp knapp--liten knapp--primaer">Importer</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
