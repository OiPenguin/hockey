<?php
declare(strict_types=1);

if (er_innlogget()) redirect('admin');

$token_str = trim($_GET['token'] ?? '');
$token_rad = $token_str ? passord_token_hent($token_str, 'reset') : null;
$feil      = [];
$ferdig    = false;

if (!$token_rad) {
    // Ugyldig eller utløpt token
    $token_ugyldig = true;
} else {
    $token_ugyldig = false;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_verifiser();
        $passord  = $_POST['passord']  ?? '';
        $passord2 = $_POST['passord2'] ?? '';

        if (strlen($passord) < 10)    $feil[] = 'Passordet må være minst 10 tegn.';
        if ($passord !== $passord2)   $feil[] = 'Passordene er ikke like.';

        if (empty($feil)) {
            $hash = password_hash($passord, PASSWORD_BCRYPT);
            db()->prepare('UPDATE brukere SET passord_hash = ? WHERE id = ?')
               ->execute([$hash, $token_rad['bruker_id']]);
            passord_token_bruk((int)$token_rad['id']);
            // Slett alle husket-innlogging-tokens for ekstra sikkerhet
            db()->prepare('DELETE FROM innlogging_tokens WHERE bruker_id = ?')
               ->execute([$token_rad['bruker_id']]);
            $ferdig = true;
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
    <title>Nytt passord – <?= h($sitenavn) ?></title>
    <link rel="stylesheet" href="<?= url('public/css/main.css') ?>?v=<?= APP_VERSION ?>">
    <?php
    $p  = innstilling('farge_primaer', '#1a5276');
    $a  = innstilling('farge_aksent',  '#e74c3c');
    $bg = innstilling('farge_bakgrunn','#f4f6f8');
    ?>
    <style>:root { --farge-primaer: <?= h($p) ?>; --farge-aksent: <?= h($a) ?>; --farge-bakgrunn: <?= h($bg) ?>; }</style>
</head>
<body>
<main class="hoved-innhold logg-inn-side">
    <div class="logg-inn-kort">
        <div class="logg-inn-kort__tittel"><?= h($sitenavn) ?></div>
        <div class="logg-inn-kort__undertittel">Sett nytt passord</div>

        <?php if ($token_ugyldig): ?>
            <div class="melding melding--feil">
                Lenken er ugyldig eller utløpt. Be om en ny tilbakestillingslenke.
            </div>
            <div class="logg-inn-lenker">
                <a href="<?= url('glemt-passord') ?>">← Be om ny lenke</a>
            </div>

        <?php elseif ($ferdig): ?>
            <div class="melding melding--ok">Passordet er oppdatert. Du kan nå logge inn.</div>
            <div class="logg-inn-lenker" style="margin-top:1rem">
                <a href="<?= url('logg-inn') ?>">Gå til innlogging →</a>
            </div>

        <?php else: ?>
            <?php if (!empty($feil)): ?>
                <div class="melding melding--feil"><?= h($feil[0]) ?></div>
            <?php endif; ?>
            <form method="POST" novalidate>
                <?= csrf_felt() ?>
                <input type="hidden" name="token" value="<?= h($token_str) ?>">
                <div class="felt">
                    <label for="passord">Nytt passord</label>
                    <div class="passord-wrapper">
                        <input type="password" id="passord" name="passord"
                               autocomplete="new-password" required autofocus>
                        <button type="button" class="vis-passord-knapp"
                                onclick="vekslePassord('passord', this)" aria-label="Vis passord">
                            <span class="vis-ikon">👁</span>
                        </button>
                    </div>
                    <div class="felt__hint">Minst 10 tegn</div>
                </div>
                <div class="felt">
                    <label for="passord2">Gjenta passord</label>
                    <div class="passord-wrapper">
                        <input type="password" id="passord2" name="passord2"
                               autocomplete="new-password" required>
                        <button type="button" class="vis-passord-knapp"
                                onclick="vekslePassord('passord2', this)" aria-label="Vis passord">
                            <span class="vis-ikon">👁</span>
                        </button>
                    </div>
                </div>
                <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                    Lagre nytt passord
                </button>
            </form>
        <?php endif; ?>
    </div>
</main>
<script>
function vekslePassord(id, knapp) {
    var felt = document.getElementById(id);
    if (felt.type === 'password') {
        felt.type = 'text';
        knapp.setAttribute('aria-label', 'Skjul passord');
        knapp.querySelector('.vis-ikon').textContent = '🙈';
    } else {
        felt.type = 'password';
        knapp.setAttribute('aria-label', 'Vis passord');
        knapp.querySelector('.vis-ikon').textContent = '👁';
    }
}
</script>
</body>
</html>
