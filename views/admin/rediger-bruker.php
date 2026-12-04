<?php
declare(strict_types=1);
krev_rolle(3);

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    $navn    = trim($_POST['navn']  ?? '');
    $epost   = strtolower(trim($_POST['epost'] ?? ''));
    $rolle   = max(2, min(3, (int)($_POST['rolle'] ?? 2)));
    $aktiv   = isset($_POST['aktiv']) ? 1 : 0;
    $passord = $_POST['passord'] ?? '';

    if (!$navn)   $feil[] = 'Navn er påkrevd.';
    if (!filter_var($epost, FILTER_VALIDATE_EMAIL)) $feil[] = 'Ugyldig e-postadresse.';
    if ($er_ny && strlen($passord) < 10) $feil[] = 'Passordet må være minst 10 tegn.';
    if (!$er_ny && $passord && strlen($passord) < 10) $feil[] = 'Nytt passord må være minst 10 tegn.';

    // Duplikatkontroll
    $dup_stmt = $pdo->prepare('SELECT id FROM brukere WHERE epost = ? AND id != ?');
    $dup_stmt->execute([$epost, $id]);
    if ($dup_stmt->fetch()) $feil[] = 'En bruker med denne e-postadressen finnes allerede.';

    // Superadmin kan ikke deaktivere seg selv
    if (!$er_ny && $id === $innlogget_id && !$aktiv) {
        $feil[] = 'Du kan ikke deaktivere din egen konto.';
    }

    if (empty($feil)) {
        if ($er_ny) {
            $pdo->prepare('INSERT INTO brukere (navn, epost, passord_hash, rolle) VALUES (?, ?, ?, ?)')
                ->execute([$navn, $epost, password_hash($passord, PASSWORD_BCRYPT), $rolle]);
            flash_sett('ok', 'Bruker opprettet.');
        } else {
            if ($passord) {
                $pdo->prepare('UPDATE brukere SET navn=?, epost=?, passord_hash=?, rolle=?, aktiv=? WHERE id=?')
                    ->execute([$navn, $epost, password_hash($passord, PASSWORD_BCRYPT), $rolle, $aktiv, $id]);
            } else {
                $pdo->prepare('UPDATE brukere SET navn=?, epost=?, rolle=?, aktiv=? WHERE id=?')
                    ->execute([$navn, $epost, $rolle, $aktiv, $id]);
            }
            flash_sett('ok', 'Bruker oppdatert.');
        }
        redirect('admin/brukere');
    }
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
                    <input type="password" id="passord" name="passord" autocomplete="new-password">
                    <div class="hint">Minst 10 tegn</div>
                </div>
                <div class="felt">
                    <label for="rolle">Rolle</label>
                    <select id="rolle" name="rolle">
                        <option value="2" <?= (int)($_POST['rolle'] ?? $bruker['rolle'] ?? 2) === 2 ? 'selected' : '' ?>>Admin</option>
                        <option value="3" <?= (int)($_POST['rolle'] ?? $bruker['rolle'] ?? 2) === 3 ? 'selected' : '' ?>>Superadmin</option>
                    </select>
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
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
