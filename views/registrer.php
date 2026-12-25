<?php
declare(strict_types=1);

if (er_innlogget()) redirect('');

$lag_id   = aktiv_lag_id();
$sitenavn = innstilling('sitenavn', 'Hockey-app');
$steg     = $_GET['steg'] ?? 'epost';
$feil     = [];

if ($steg === 'epost' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $epost = strtolower(trim($_POST['epost'] ?? ''));

    if (!filter_var($epost, FILTER_VALIDATE_EMAIL)) {
        $feil[] = 'Ugyldig e-postadresse.';
    } else {
        $stmt = db()->prepare(
            'SELECT s.id, s.fornavn, s.etternavn
             FROM spillere s
             JOIN lag_spillere ls ON ls.spiller_id = s.id AND ls.lag_id = ? AND ls.aktiv = 1
             WHERE s.epost = ? AND s.aktiv = 1
             LIMIT 1'
        );
        $stmt->execute([$lag_id, $epost]);
        $spiller = $stmt->fetch();

        if (!$spiller) {
            $feil[] = 'E-postadressen er ikke i spillerlisten for dette laget. Kontakt administrator.';
        } else {
            $eks = db()->prepare('SELECT id FROM brukere WHERE epost = ? LIMIT 1');
            $eks->execute([$epost]);
            if ($eks->fetch()) {
                $feil[] = 'En konto med denne e-postadressen finnes allerede. Prøv å logge inn eller tilbakestill passordet.';
            } else {
                $_SESSION['reg_spiller_id'] = (int)$spiller['id'];
                $_SESSION['reg_epost']      = $epost;
                $_SESSION['reg_lag_id']     = $lag_id;
                header('Location: ' . url('registrer') . '?steg=passord');
                exit;
            }
        }
    }
}

if ($steg === 'passord' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $spiller_id = (int)($_SESSION['reg_spiller_id'] ?? 0);
    $reg_epost  = $_SESSION['reg_epost'] ?? '';
    $reg_lag_id = (int)($_SESSION['reg_lag_id'] ?? 0);

    if (!$spiller_id || !$reg_epost || $reg_lag_id !== $lag_id) {
        $steg   = 'epost';
        $feil[] = 'Sesjonen er utløpt. Prøv igjen.';
    } else {
        $navn  = trim($_POST['navn'] ?? '');
        $pass1 = $_POST['passord'] ?? '';
        $pass2 = $_POST['passord2'] ?? '';

        if (!$navn)              $feil[] = 'Naam er påkrevd.';
        if (strlen($pass1) < 10) $feil[] = 'Passordet må være minst 10 tegn.';
        if ($pass1 !== $pass2)   $feil[] = 'De to passordene er ikke like.';

        if (empty($feil)) {
            db()->prepare(
                'INSERT INTO brukere (navn, epost, passord_hash, rolle, lag_id, aktiv)
                 VALUES (?, ?, ?, 1, ?, 1)'
            )->execute([$navn, $reg_epost, password_hash($pass1, PASSWORD_BCRYPT), $lag_id]);

            $bruker_id = (int)db()->lastInsertId();

            db()->prepare(
                'UPDATE lag_spillere SET bruker_id = ? WHERE spiller_id = ? AND lag_id = ? AND bruker_id IS NULL'
            )->execute([$bruker_id, $spiller_id, $lag_id]);

            unset($_SESSION['reg_spiller_id'], $_SESSION['reg_epost'], $_SESSION['reg_lag_id']);

            $bst = db()->prepare('SELECT * FROM brukere WHERE id = ? LIMIT 1');
            $bst->execute([$bruker_id]);
            logg_inn_bruker($bst->fetch());

            flash_sett('ok', 'Velkommen! Kontoen din er opprettet.');
            redirect('');
        }
    }
}

$reg_spiller = null;
if ($steg === 'passord') {
    $sp_id = (int)($_SESSION['reg_spiller_id'] ?? 0);
    if ($sp_id) {
        $sp = db()->prepare('SELECT fornavn, etternavn FROM spillere WHERE id = ? LIMIT 1');
        $sp->execute([$sp_id]);
        $reg_spiller = $sp->fetch() ?: null;
    }
    if (!$reg_spiller) $steg = 'epost';
}

$p  = innstilling('farge_primaer', '#1a5276');
$a  = innstilling('farge_aksent',  '#e74c3c');
$bg = innstilling('farge_bakgrunn', '#f4f6f8');
?>
<!DOCTYPE html>
<html lang="nb">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Registrer deg – <?= h($sitenavn) ?></title>
    <link rel="stylesheet" href="<?= asset_url('public/css/main.css') ?>?v=<?= APP_VERSION ?>">
    <style>:root { --farge-primaer: <?= h($p) ?>; --farge-aksent: <?= h($a) ?>; --farge-bakgrunn: <?= h($bg) ?>; }</style>
</head>
<body>
<main class="hoved-innhold logg-inn-side">
    <div class="logg-inn-kort">
        <div class="logg-inn-kort__tittel"><?= h($sitenavn) ?></div>
        <div class="logg-inn-kort__undertittel">Registrer deg</div>

        <?php if (!empty($feil)): ?>
            <div class="melding melding--feil"><?= h($feil[0]) ?></div>
        <?php endif; ?>

        <?php if ($steg === 'epost'): ?>
            <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
                Skriv inn e-postadressen som er registrert i spillerlisten for dette laget.
            </p>
            <form method="POST" action="<?= url('registrer') ?>?steg=epost" novalidate>
                <?= csrf_felt() ?>
                <div class="felt">
                    <label for="epost">E-postadresse</label>
                    <input type="email" id="epost" name="epost"
                           value="<?= h($_POST['epost'] ?? '') ?>"
                           autocomplete="email" required autofocus>
                </div>
                <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                    Neste
                </button>
            </form>

        <?php else: ?>
            <?php $forslag = $reg_spiller ? trim($reg_spiller['fornavn'] . ' ' . $reg_spiller['etternavn']) : '' ?>
            <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
                Kontoen opprettes for <?= h($_SESSION['reg_epost'] ?? '') ?>.
            </p>
            <form method="POST" action="<?= url('registrer') ?>?steg=passord" novalidate>
                <?= csrf_felt() ?>
                <div class="felt">
                    <label for="navn">Naam som vises i appen</label>
                    <input type="text" id="navn" name="navn"
                           value="<?= h($_POST['navn'] ?? $forslag) ?>"
                           autocomplete="name" required autofocus>
                </div>
                <div class="felt">
                    <label for="passord">Velg passord <span class="hint">(minst 10 tegn)</span></label>
                    <div class="passord-wrapper">
                        <input type="password" id="passord" name="passord"
                               autocomplete="new-password" required>
                        <?= passord_toggle_knapp('passord') ?>
                    </div>
                </div>
                <div class="felt">
                    <label for="passord2">Gjenta passord</label>
                    <div class="passord-wrapper">
                        <input type="password" id="passord2" name="passord2"
                               autocomplete="new-password" required>
                        <?= passord_toggle_knapp('passord2') ?>
                    </div>
                </div>
                <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                    Opprett konto
                </button>
            </form>
            <div class="logg-inn-lenker">
                <a href="<?= url('registrer') ?>">← Skriv inn en annen e-post</a>
            </div>
        <?php endif; ?>

        <div class="logg-inn-lenker">
            <a href="<?= url('logg-inn') ?>">← Tilbake til innlogging</a>
        </div>
    </div>
</main>
<script src="<?= asset_url('public/js/main.js') ?>?v=<?= APP_VERSION ?>"></script>
</body>
</html>
