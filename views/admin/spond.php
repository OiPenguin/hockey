<?php
declare(strict_types=1);
krev_rolle(2);

require_once __DIR__ . '/../../includes/spond.php';

$pdo    = db();
$lag_id = aktiv_lag_id();
$feil   = [];

// Kryptering av Spond-passord – AES-256-CBC, nøkkel fra APP_SECRET
function spond_krypter(string $klartekst): string
{
    $nokkel = substr(hash('sha256', APP_SECRET . 'spond'), 0, 32);
    $iv     = random_bytes(16);
    $krypt  = openssl_encrypt($klartekst, 'aes-256-cbc', $nokkel, OPENSSL_RAW_DATA, $iv);
    return base64_encode($iv) . ':' . base64_encode($krypt);
}

function spond_dekrypter(string $lagret): string
{
    // Støtter både kryptert (IV:CIPHER) og legacy klartekst
    if (!str_contains($lagret, ':')) return $lagret;
    [$iv_b64, $krypt_b64] = explode(':', $lagret, 2);
    $iv    = base64_decode($iv_b64);
    $krypt = base64_decode($krypt_b64);
    if (!$iv || !$krypt) return '';
    $nokkel = substr(hash('sha256', APP_SECRET . 'spond'), 0, 32);
    $klar   = openssl_decrypt($krypt, 'aes-256-cbc', $nokkel, OPENSSL_RAW_DATA, $iv);
    return $klar !== false ? $klar : '';
}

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

// ── Hent og dekrypter lagrede kredensials ─────────────────────────────────────
$lagret_epost    = innstilling('spond_epost', '');
$lagret_passord  = spond_dekrypter(innstilling('spond_passord_krypt',
                       innstilling('spond_passord', '')));  // bakoverkompatibilitet

// ── Test tilkobling ───────────────────────────────────────────────────────────
$grupper    = [];
$test_ok    = false;
$test_debug = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $handling === 'test') {
    csrf_verifiser();
    if (!$lagret_epost || !$lagret_passord) {
        $feil[] = 'Fyll inn Spond e-post og passord først.';
    } else {
        $klient = new SpondKlient();
        if ($klient->loggInn($lagret_epost, $lagret_passord)) {
            $grupper = $klient->hentGrupper();
            $test_ok = true;
        } else {
            $feil[] = 'Innlogging feilet (HTTP ' . $klient->sisteHttpKode . ').';
            $test_debug = 'cURL-feil: ' . ($klient->sisteFeil ?: '(ingen)')
                . "\nSvar: " . substr($klient->sisteRaaSvar, 0, 500);
        }
    }
}

// ── Importer gruppe-medlemmer ─────────────────────────────────────────────────
$import_resultat = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $handling === 'importer') {
    csrf_verifiser();
    $gruppe_id = trim($_POST['gruppe_id'] ?? '');
    if (!$gruppe_id || !$lagret_epost || !$lagret_passord) {
        $feil[] = 'Gruppe-ID og Spond-innlogging kreves.';
    } else {
        $klient = new SpondKlient();
        if (!$klient->loggInn($lagret_epost, $lagret_passord)) {
            $feil[] = 'Spond-innlogging feilet.';
        } else {
            $medlemmer = $klient->hentMedlemmer($gruppe_id);
            $ny = $oppdatert = $hoppet_over = 0;

            foreach ($medlemmer as $m) {
                $fornavn   = trim($m['firstName']   ?? $m['profile']['firstName']   ?? '');
                $etternavn = trim($m['lastName']    ?? $m['profile']['lastName']    ?? '');
                $m_epost   = trim($m['email']       ?? $m['profile']['email']       ?? '');
                $telefon   = trim($m['phoneNumber'] ?? $m['profile']['phoneNumber'] ?? '');

                if (!$fornavn && !$etternavn) { $hoppet_over++; continue; }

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
                    if ($m_epost || $telefon) {
                        $pdo->prepare(
                            'UPDATE spillere SET
                             epost   = COALESCE(NULLIF(?,\'\'), epost),
                             telefon = COALESCE(NULLIF(?,\'\'), telefon)
                             WHERE id = ?'
                        )->execute([$m_epost, $telefon, $eksist]);
                    }
                    $oppdatert++;
                } else {
                    $pdo->prepare(
                        'INSERT INTO spillere (fornavn, etternavn, epost, telefon) VALUES (?,?,?,?)'
                    )->execute([$fornavn, $etternavn, $m_epost ?: null, $telefon ?: null]);
                    $spiller_id = (int)$pdo->lastInsertId();

                    $pdo->prepare(
                        "INSERT OR IGNORE INTO lag_spillere (lag_id, spiller_id, spillerstatus)
                         VALUES (?, ?, 'lag')"
                    )->execute([$lag_id, $spiller_id]);
                    $ny++;
                }
            }

            $import_resultat = compact('ny', 'oppdatert', 'hoppet_over');
        }
    }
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
            </div>

            <?php foreach ($feil as $f): ?>
                <div class="varsel varsel--feil"><?= h($f) ?></div>
            <?php endforeach; ?>

            <?php if ($import_resultat): ?>
                <div class="varsel varsel--ok">
                    <?= $import_resultat['ny'] ?> nye spillere lagt til,
                    <?= $import_resultat['oppdatert'] ?> oppdatert,
                    <?= $import_resultat['hoppet_over'] ?> hoppet over (uten navn).
                </div>
            <?php endif; ?>

            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Om Spond-integrasjonen</div>
                <p style="margin:0.5rem 0 0;font-size:0.9rem;color:var(--gra-700)">
                    Henter gruppemedlemmer og oppmøtelister fra Spond.
                    Bruker Spondʼs uoffisielle API – kan slutte å fungere ved
                    oppdateringer fra Spond.
                </p>
            </div>

            <!-- Spond-konto -->
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Spond-konto</div>
                <p style="margin:0.4rem 0 0.75rem;font-size:0.85rem;color:var(--gra-600)">
                    Passordet lagres kryptert (AES-256) i databasen og kan ikke leses
                    tilbake herfra. Andre admins kan ikke se det.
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

            <!-- Test tilkobling -->
            <div class="kort" style="margin-bottom:1.5rem">
                <div class="kort__tittel">Test tilkobling</div>
                <form method="POST" action="<?= url('admin/spond') ?>" style="margin-top:0.75rem">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="test">
                    <button type="submit" class="knapp knapp--sekunder"
                            <?= !$lagret_epost ? 'disabled' : '' ?>>
                        Koble til og hent grupper
                    </button>
                </form>

                <?php if ($test_debug): ?>
                    <pre style="margin-top:0.75rem;font-size:0.75rem;background:#f4f4f4;padding:0.75rem;border-radius:4px;white-space:pre-wrap;word-break:break-all"><?= h($test_debug) ?></pre>
                <?php endif; ?>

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
                <form method="POST" action="<?= url('admin/spond') ?>"
                      style="display:flex;gap:0.5rem;flex-wrap:wrap">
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
