<?php
declare(strict_types=1);
krev_rolle(3);

require_once __DIR__ . '/../../includes/epost.php';

$pdo = db();
$id  = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$bruker = null;
if ($id) {
    $bruker = $pdo->prepare('SELECT * FROM brukere WHERE id = ?');
    $bruker->execute([$id]);
    $bruker = $bruker->fetch();
    if (!$bruker) { flash_sett('feil', 'Bruker ikke funnet.'); redirect('admin/brukere'); }
}
$er_ny   = !$id;
$innlogget_id = (int)($_SESSION['bruker_id'] ?? 0);
$feil = [];
$invitasjon_lenke = '';
$epost_sendt = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'slett' && !$er_ny) {
    csrf_verifiser();
    if ($id === $innlogget_id) {
        flash_sett('feil', 'Du kan ikke slette din egen konto.');
        redirect('admin/brukere/rediger?id=' . $id);
    }
    if ((int)($bruker['rolle'] ?? 0) >= 3) {
        flash_sett('feil', 'Superadmin-kontoer kan ikke slettes.');
        redirect('admin/brukere/rediger?id=' . $id);
    }
    // Fjern koblet spillerprofil (ikke slett spilleren, bare løsne koblingen)
    $pdo->prepare('UPDATE lag_spillere SET bruker_id = NULL WHERE bruker_id = ?')->execute([$id]);
    $pdo->prepare("DELETE FROM passord_tokens WHERE bruker_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM innlogging_tokens WHERE bruker_id = ?")->execute([$id]);
    $pdo->prepare('DELETE FROM brukere WHERE id = ?')->execute([$id]);
    flash_sett('ok', 'Brukeren er slettet.');
    redirect('admin/brukere');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    if (($_POST['handling'] ?? '') === 'inviter' && !$er_ny) {
        $token = bin2hex(random_bytes(32));
        $pdo->prepare("DELETE FROM passord_tokens WHERE bruker_id = ? AND type = 'reset'")->execute([$id]);
        $pdo->prepare("INSERT INTO passord_tokens (bruker_id, token, type, utloper) VALUES (?, ?, 'reset', datetime('now', '+7 days'))")->execute([$id, $token]);
        $invitasjon_lenke = url('nytt-passord') . '?token=' . $token;
        $app = innstilling('sitenavn', 'Hockey-app');
        $tekst = "Hei {$bruker['navn']},\n\nDu har fått tilgang til {$app} som administrator.\n\nBruk denne lenken for å sette passord og aktivere kontoen (gyldig i 7 dager):\n{$invitasjon_lenke}\n\nHvis du ikke forventet denne e-posten, kan du ignorere den.";
        $html  = "<h2 style=\"color:#1a5276\">Velkommen til " . htmlspecialchars($app) . "</h2>
<p>Hei <strong>" . htmlspecialchars($bruker['navn']) . "</strong>,</p>
<p>Du har fått tilgang til <strong>" . htmlspecialchars($app) . "</strong> som administrator.</p>
<p style=\"margin:1.5rem 0\">
  <a href=\"{$invitasjon_lenke}\" style=\"background:#1a5276;color:#fff;padding:12px 24px;text-decoration:none;border-radius:5px;display:inline-block\">
    Sett passord og logg inn
  </a>
</p>
<p style=\"color:#888;font-size:0.875em\">Lenken er gyldig i 7 dager. Hvis du ikke forventet denne e-posten, kan du ignorere den.</p>";
        $epost_sendt = send_epost($bruker['epost'], "Invitasjon til {$app}", $tekst, $html);
        // Fall through — vis skjema med lenken
    } else {

    $navn       = trim($_POST['navn']  ?? '');
    $epost      = strtolower(trim($_POST['epost'] ?? ''));
    $rolle      = max(1, min(3, (int)($_POST['rolle'] ?? 1)));
    $aktiv      = isset($_POST['aktiv']) ? 1 : 0;
    $passord    = $_POST['passord'] ?? '';
    $bruker_lag_id = (int)($_POST['lag_id'] ?? 0) ?: null;

    if (!$navn)   $feil[] = 'Navn er påkrevd.';
    if (!filter_var($epost, FILTER_VALIDATE_EMAIL)) $feil[] = 'Ugyldig e-postadresse.';
    if ($er_ny && strlen($passord) < 10) $feil[] = 'Passordet må være minst 10 tegn.';
    if (!$er_ny && $passord && strlen($passord) < 10) $feil[] = 'Nytt passord må være minst 10 tegn.';

    // Duplikatkontroll
    $dup_stmt = $pdo->prepare('SELECT id FROM brukere WHERE epost = ? AND id != ?');
    $dup_stmt->execute([$epost, $id]);
    if ($dup_stmt->fetch()) $feil[] = 'En bruker med denne e-postadressen finnes allerede.';

    // Superadmin kan ikke degradere seg selv under superadmin
    if (!$er_ny && $id === $innlogget_id && $rolle < 3) {
        $feil[] = 'Du kan ikke endre din egen rolle.';
    }
    // Superadmin kan ikke deaktivere seg selv
    if (!$er_ny && $id === $innlogget_id && !$aktiv) {
        $feil[] = 'Du kan ikke deaktivere din egen konto.';
    }

    if (empty($feil)) {
        if ($er_ny) {
            $pdo->prepare('INSERT INTO brukere (lag_id, navn, epost, passord_hash, rolle, velkommen_vist) VALUES (?, ?, ?, ?, ?, 0)')
                ->execute([$bruker_lag_id, $navn, $epost, password_hash($passord, PASSWORD_BCRYPT), $rolle]);
            $ny_bruker_id = (int)$pdo->lastInsertId();
            flash_sett('ok', 'Bruker opprettet.');
        } else {
            if ($passord) {
                $pdo->prepare('UPDATE brukere SET lag_id=?, navn=?, epost=?, passord_hash=?, rolle=?, aktiv=? WHERE id=?')
                    ->execute([$bruker_lag_id, $navn, $epost, password_hash($passord, PASSWORD_BCRYPT), $rolle, $aktiv, $id]);
            } else {
                $pdo->prepare('UPDATE brukere SET lag_id=?, navn=?, epost=?, rolle=?, aktiv=? WHERE id=?')
                    ->execute([$bruker_lag_id, $navn, $epost, $rolle, $aktiv, $id]);
            }
            $ny_bruker_id = $id;
            flash_sett('ok', 'Bruker oppdatert.');
        }

        // Auto-koble bruker til spiller ved e-postmatch innen samme lag
        if ($bruker_lag_id) {
            $match = $pdo->prepare(
                'SELECT ls.spiller_id FROM spillere s
                 JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ?
                 WHERE s.epost = ? AND s.aktiv = 1
                   AND (ls.bruker_id IS NULL OR ls.bruker_id = ?)
                 LIMIT 1'
            );
            $match->execute([$bruker_lag_id, $epost, $ny_bruker_id]);
            if ($row = $match->fetch()) {
                $pdo->prepare('UPDATE lag_spillere SET bruker_id = ? WHERE spiller_id = ? AND lag_id = ?')
                    ->execute([$ny_bruker_id, $row['spiller_id'], $bruker_lag_id]);
            }
        }

        redirect('admin/brukere');
    }
    } // end if not 'inviter'
}

// Finn koblet spiller (hvis denne brukeren er koblet til en spillerprofil)
$koblet_spiller = null;
if (!$er_ny) {
    $ks = $pdo->prepare('SELECT s.id, s.fornavn, s.etternavn FROM lag_spillere ls JOIN spillere s ON s.id = ls.spiller_id WHERE ls.bruker_id = ? LIMIT 1');
    $ks->execute([$id]);
    $koblet_spiller = $ks->fetch();
}

$sidetittel = $er_ny ? 'Ny bruker' : 'Rediger bruker';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <h1><?= $er_ny ? 'Ny adminbruker' : 'Rediger bruker' ?></h1>

            <?php if (!empty($feil)): ?>
                <div class="melding melding--feil">
                    <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="kort">
                <?= csrf_felt() ?>
                <div class="felt">
                    <label for="navn">Navn *</label>
                    <input type="text" id="navn" name="navn" value="<?= h($_POST['navn'] ?? $bruker['navn'] ?? '') ?>" required>
                </div>
                <div class="felt">
                    <label for="epost">E-post *</label>
                    <input type="email" id="epost" name="epost" value="<?= h($_POST['epost'] ?? $bruker['epost'] ?? '') ?>" required>
                </div>
                <div class="felt">
                    <label for="passord"><?= $er_ny ? 'Passord *' : 'Nytt passord (la stå tomt for å beholde)' ?></label>
                    <div class="passord-wrapper">
                        <input type="password" id="passord" name="passord" autocomplete="new-password">
                        <?= passord_toggle_knapp('passord') ?>
                    </div>
                    <div class="hint">Minst 10 tegn</div>
                </div>
                <div class="felt">
                    <label for="rolle">Rolle</label>
                    <select id="rolle" name="rolle">
                        <option value="1" <?= (int)($_POST['rolle'] ?? $bruker['rolle'] ?? 1) === 1 ? 'selected' : '' ?>>Bruker</option>
                        <option value="2" <?= (int)($_POST['rolle'] ?? $bruker['rolle'] ?? 1) === 2 ? 'selected' : '' ?>>Admin</option>
                        <option value="3" <?= (int)($_POST['rolle'] ?? $bruker['rolle'] ?? 1) === 3 ? 'selected' : '' ?>>Superadmin</option>
                    </select>
                </div>
                <?php $alle_lag = $pdo->query('SELECT id, navn FROM lag WHERE aktiv = 1 ORDER BY navn')->fetchAll(); ?>
                <div class="felt">
                    <label for="lag_id">Tilhører lag</label>
                    <select id="lag_id" name="lag_id">
                        <option value="">– Superadmin (alle lag) –</option>
                        <?php foreach ($alle_lag as $l): ?>
                            <option value="<?= $l['id'] ?>" <?= (int)($_POST['lag_id'] ?? $bruker['lag_id'] ?? 0) === $l['id'] ? 'selected' : '' ?>>
                                <?= h($l['navn']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="hint">Superadmin trenger ikke lag. Admin og bruker må knyttes til et lag.</div>
                </div>
                <?php if (!$er_ny): ?>
                <div class="felt">
                    <label style="display:inline-flex;align-items:center;gap:0.5rem;font-weight:600">
                        <input type="checkbox" name="aktiv" <?= ($bruker['aktiv'] ?? 1) ? 'checked' : '' ?>>
                        Aktiv konto
                    </label>
                </div>
                <?php endif; ?>
                <div class="knapp-rad">
                    <button type="submit" class="knapp knapp--primaer"><?= $er_ny ? 'Opprett bruker' : 'Lagre endringer' ?></button>
                    <a href="<?= url('admin/brukere') ?>" class="knapp knapp--sekunder">Avbryt</a>
                </div>
            </form>

            <?php if (!$er_ny): ?>
            <div class="kort" style="margin-top:1.5rem">
                <div class="kort__tittel">Invitasjonslenke</div>
                <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1rem">
                    Generer en lenke brukeren bruker til å sette sitt eget passord. Gyldig i 7 dager.
                </p>
                <?php if ($invitasjon_lenke): ?>
                    <div class="melding melding--ok" style="margin-bottom:0.75rem">
                        <?php if ($epost_sendt): ?>
                            E-post sendt til <?= h($bruker['epost']) ?>. Del gjerne lenken direkte også:
                        <?php else: ?>
                            Lenke klar – del den med brukeren (e-post ble ikke sendt):
                        <?php endif; ?>
                    </div>
                    <div style="display:flex;gap:0.5rem;align-items:stretch;margin-bottom:1rem">
                        <input type="text" id="invitasjon-url" value="<?= h($invitasjon_lenke) ?>"
                               readonly style="font-family:var(--font-mono);font-size:0.78rem;flex:1;padding:0.5rem 0.75rem;border:1px solid var(--gra-200);border-radius:var(--radius-s)">
                        <button type="button" class="knapp knapp--sekunder knapp--liten"
                                onclick="navigator.clipboard.writeText(document.getElementById('invitasjon-url').value);this.textContent='Kopiert!'">
                            Kopier
                        </button>
                    </div>
                <?php endif; ?>
                <form method="POST">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="inviter">
                    <button type="submit" class="knapp knapp--sekunder">
                        Generer ny invitasjonslenke
                    </button>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($koblet_spiller): ?>
            <div class="kort" style="margin-top:1.5rem">
                <div class="kort__tittel">Spillerprofil</div>
                <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1rem">
                    Denne brukeren er koblet til en spillerprofil. Posisjoner, nivå og andre lagdata redigeres der.
                </p>
                <a href="<?= url('admin/spillere/rediger') ?>?id=<?= $koblet_spiller['id'] ?>" class="knapp knapp--sekunder">
                    Rediger spillerprofil for <?= h($koblet_spiller['fornavn'] . ' ' . $koblet_spiller['etternavn']) ?> →
                </a>
            </div>
            <?php endif; ?>

            <?php if (!$er_ny && $id !== $innlogget_id && (int)($bruker['rolle'] ?? 0) < 3): ?>
            <div class="kort" style="margin-top:1.5rem;border-left:4px solid var(--farge-fare, #c0392b)">
                <div class="kort__tittel" style="color:var(--farge-fare,#c0392b)">Faresone</div>
                <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1rem">
                    Sletting er permanent. Brukerkontoen fjernes, men spillerprofilen beholdes.
                </p>
                <form method="POST" onsubmit="return confirm('Slette brukeren <?= h(addslashes($bruker['navn'])) ?>? Dette kan ikke angres.')">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="slett">
                    <button type="submit" class="knapp knapp--fare">Slett bruker</button>
                </form>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
