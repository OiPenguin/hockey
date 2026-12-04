<?php
declare(strict_types=1);

if (er_innlogget()) {
    redirect('admin');
}

$feil = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    $epost   = strtolower(trim($_POST['epost']   ?? ''));
    $passord = $_POST['passord'] ?? '';

    if (!$epost || !$passord) {
        $feil[] = 'Fyll inn e-postadresse og passord.';
    } else {
        $stmt = db()->prepare('SELECT * FROM brukere WHERE epost = ? AND aktiv = 1 LIMIT 1');
        $stmt->execute([$epost]);
        $bruker = $stmt->fetch();

        if ($bruker && password_verify($passord, $bruker['passord_hash'])) {
            logg_inn_bruker($bruker);
            $redir = $_GET['redir'] ?? '';
            // Sikker redirect: kun interne URL-er
            if ($redir && str_starts_with($redir, APP_BASE)) {
                header('Location: ' . $redir);
            } else {
                redirect('admin');
            }
            exit;
        } else {
            $feil[] = 'Feil e-postadresse eller passord.';
        }
    }
}

$sitenavn = innstilling('sitenavn', 'Hockey-app');
?>
<!DOCTYPE html>
<html lang="nb">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Logg inn – <?= h($sitenavn) ?></title>
    <link rel="stylesheet" href="<?= url('public/css/main.css') ?>?v=<?= APP_VERSION ?>">
    <?php
    $p = innstilling('farge_primaer', '#1a5276');
    $a = innstilling('farge_aksent',  '#e74c3c');
    $b = innstilling('farge_bakgrunn','#f4f6f8');
    ?>
    <style>:root { --farge-primaer: <?= h($p) ?>; --farge-aksent: <?= h($a) ?>; --farge-bakgrunn: <?= h($b) ?>; }</style>
</head>
<body>
<main class="hoved-innhold logg-inn-side">
    <div class="logg-inn-kort">
        <div class="logg-inn-kort__tittel"><?= h($sitenavn) ?></div>
        <div class="logg-inn-kort__undertittel">Logg inn for å fortsette</div>

        <?php if (!empty($feil)): ?>
            <div class="melding melding--feil"><?= h($feil[0]) ?></div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <?= csrf_felt() ?>
            <div class="felt">
                <label for="epost">E-postadresse</label>
                <input type="email" id="epost" name="epost"
                       value="<?= h($_POST['epost'] ?? '') ?>"
                       autocomplete="username" required autofocus>
            </div>
            <div class="felt">
                <label for="passord">Passord</label>
                <input type="password" id="passord" name="passord"
                       autocomplete="current-password" required>
            </div>
            <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                Logg inn
            </button>
        </form>
    </div>
</main>
<script src="<?= url('public/js/main.js') ?>?v=<?= APP_VERSION ?>"></script>
</body>
</html>
