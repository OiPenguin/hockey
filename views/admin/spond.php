<?php
declare(strict_types=1);
krev_rolle(2);

require_once __DIR__ . '/../../includes/spond.php';

$pdo    = db();
$lag_id = aktiv_lag_id();
$feil   = [];
$ok     = [];

$handling = $_POST['handling'] ?? '';

// ── Lagre innstillinger ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $handling === 'innstillinger') {
    csrf_verifiser();
    $epost   = trim($_POST['spond_epost']   ?? '');
    $passord = trim($_POST['spond_passord'] ?? '');
    if ($epost)   innstilling_sett('spond_epost',   $epost);
    if ($passord) innstilling_sett('spond_passord', $passord);
    flash_sett('ok', 'Spond-innstillinger lagret.');
    redirect('admin/spond');
}

// ── Test tilkobling ───────────────────────────────────────────────────────────
$grupper    = [];
$test_ok    = false;
$test_feil  = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $handling === 'test') {
    csrf_verifiser();
    $epost   = innstilling('spond_epost', '');
    $passord = innstilling('spond_passord', '');
    if (!$epost || !$passord) {
        $feil[] = 'Fyll inn Spond e-post og passord først.';
    } else {
        $klient = new SpondKlient();
        if ($klient->loggInn($epost, $passord)) {
            $grupper   = $klient->hentGrupper();
            $test_ok   = true;
        } else {
            $feil[] = 'Innlogging feilet. Sjekk e-post og passord.';
        }
    }
}

// ── Importer gruppe-medlemmer ─────────────────────────────────────────────────
$import_resultat = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $handling === 'importer') {
    csrf_verifiser();
    $gruppe_id = trim($_POST['gruppe_id'] ?? '');
    $epost     = innstilling('spond_epost', '');
    $passord   = innstilling('spond_passord', '');

    if (!$gruppe_id || !$epost || !$passord) {
        $feil[] = 'Gruppe-ID og Spond-innlogging kreves.';
    } else {
        $klient = new SpondKlient();
        if (!$klient->loggInn($epost, $passord)) {
            $feil[] = 'Spond-innlogging feilet.';
        } else {
            $medlemmer = $klient->hentMedlemmer($gruppe_id);
            $ny = $oppdatert = $hoppet_over = 0;

            foreach ($medlemmer as $m) {
                $fornavn    = trim($m['firstName'] ?? $m['profile']['firstName'] ?? '');
                $etternavn  = trim($m['lastName']  ?? $m['profile']['lastName']  ?? '');
                $m_epost    = trim($m['email']     ?? $m['profile']['email']     ?? '');
                $telefon    = trim($m['phoneNumber'] ?? $m['profile']['phoneNumber'] ?? '');

                if (!$fornavn && !$etternavn) { $hoppet_over++; continue; }

                // Sjekk om spilleren allerede finnes (global, på e-post eller navn)
                $eksist = null;
                if ($m_epost) {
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
                    // Oppdater kontaktinfo om vi har ny
                    if ($m_epost || $telefon) {
                        $pdo->prepare('UPDATE spillere SET epost=COALESCE(NULLIF(?,\'\'),epost), telefon=COALESCE(NULLIF(?,\'\'),telefon) WHERE id=?')
                            ->execute([$m_epost, $telefon, $eksist]);
                    }
                    $oppdatert++;
                } else {
                    // Opprett ny global spiller
                    $pdo->prepare(
                        'INSERT INTO spillere (fornavn, etternavn, epost, telefon) VALUES (?,?,?,?)'
                    )->execute([$fornavn, $etternavn, $m_epost ?: null, $telefon ?: null]);
                    $spiller_id = (int)$pdo->lastInsertId();

                    // Knytt til laget
                    $pdo->prepare(
                        'INSERT OR IGNORE INTO lag_spillere (lag_id, spiller_id, spillerstatus)
                         VALUES (?, ?, \'lag\')'
                    )->execute([$lag_id, $spiller_id]);
                    $ny++;
                }
            }

            $import_resultat = compact('ny', 'oppdatert', 'hoppet_over');
            if ($ny || $oppdatert) {
                flash_sett('ok', "$ny nye spillere lagt til, $oppdatert oppdatert fra Spond.");
            }
        }
    }
}

$lagret_epost = innstilling('spond_epost', '');

$sidetittel = 'Spond-integrasjon';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Spond-integrasjon</h1>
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

            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Om Spond-integrasjonen</div>
                <p style="margin:0.5rem 0 0;font-size:0.9rem;color:var(--gra-700)">
                    Henter gruppemedlemmer og oppmøtelister fra Spond.
                    Bruker Spondʼs uoffisielle API — kan slutte å fungere ved
                    oppdateringer fra Spond.
                </p>
            </div>

            <!-- Innstillinger -->
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Spond-konto</div>
                <form method="POST" action="<?= url('admin/spond') ?>">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="innstillinger">
                    <div style="display:grid;gap:0.75rem;margin-top:0.75rem;max-width:400px">
                        <div>
                            <label class="skjema__etikett">E-post</label>
                            <input type="email" name="spond_epost" class="skjema__felt"
                                   value="<?= h($lagret_epost) ?>" autocomplete="off">
                        </div>
                        <div>
                            <label class="skjema__etikett">Passord</label>
                            <input type="password" name="spond_passord" class="skjema__felt"
                                   placeholder="<?= $lagret_epost ? '(lagret — skriv for å endre)' : '' ?>"
                                   autocomplete="new-password">
                        </div>
                        <button type="submit" class="knapp knapp--primaer" style="width:fit-content">Lagre</button>
                    </div>
                </form>
            </div>

            <!-- Test tilkobling -->
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Test tilkobling</div>
                <form method="POST" action="<?= url('admin/spond') ?>" style="margin-top:0.75rem">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="test">
                    <button type="submit" class="knapp knapp--sekunder">Koble til og hent grupper</button>
                </form>

                <?php if ($test_ok): ?>
                    <div style="margin-top:1rem">
                        <p style="color:var(--farge-ok,#27ae60);font-size:0.9rem;margin-bottom:0.5rem">
                            ✓ Innlogget. <?= count($grupper) ?> gruppe(r) funnet.
                        </p>
                        <?php if ($grupper): ?>
                        <table class="tabell" style="max-width:600px">
                            <thead>
                                <tr><th>Gruppenavn</th><th>Medl.</th><th>ID</th><th></th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($grupper as $g): ?>
                                <tr>
                                    <td><?= h($g['name'] ?? '–') ?></td>
                                    <td><?= count($g['members'] ?? []) ?></td>
                                    <td style="font-size:0.75rem;color:var(--gra-500)"><?= h($g['id'] ?? '') ?></td>
                                    <td>
                                        <form method="POST" action="<?= url('admin/spond') ?>" style="display:inline">
                                            <?= csrf_felt() ?>
                                            <input type="hidden" name="handling" value="importer">
                                            <input type="hidden" name="gruppe_id" value="<?= h($g['id'] ?? '') ?>">
                                            <button type="submit" class="knapp knapp--liten knapp--primaer">
                                                Importer spillere
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Manuell import med gruppe-ID -->
            <div class="kort">
                <div class="kort__tittel">Importer gruppe manuelt</div>
                <p style="margin:0.5rem 0 0.75rem;font-size:0.85rem;color:var(--gra-600)">
                    Lim inn gruppe-ID fra Spond (vises i URL eller i testtabellen over).
                </p>
                <form method="POST" action="<?= url('admin/spond') ?>" style="display:flex;gap:0.5rem;flex-wrap:wrap">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="importer">
                    <input type="text" name="gruppe_id" class="skjema__felt"
                           placeholder="Spond gruppe-ID" style="width:320px">
                    <button type="submit" class="knapp knapp--primaer">Importer</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
