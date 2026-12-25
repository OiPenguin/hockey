<?php
declare(strict_types=1);

if (er_innlogget()) redirect('admin');

$token_str = trim($_GET['token'] ?? '');
$token_rad = $token_str ? passord_token_hent($token_str, 'reset') : null;
$feil      = [];
$ferdig    = false;

if (!$token_rad) {
    $token_ugyldig = true;
} else {
    $token_ugyldig = false;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_verifiser();
        $passord  = $_POST['passord']  ?? '';
        $passord2 = $_POST['passord2'] ?? '';

        if (strlen($passord) < 10)    $feil[] = t('passord_min_10');
        if ($passord !== $passord2)   $feil[] = t('passord_ikke_like');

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
$_lang = aktiv_spraak();
?>
<!DOCTYPE html>
<html lang="<?= h($_lang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= h(t('sett_nytt_passord')) ?> – <?= h($sitenavn) ?></title>
    <link rel="stylesheet" href="<?= asset_url('public/css/main.css') ?>?v=<?= APP_VERSION ?>">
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
        <div class="logg-inn-kort__undertittel"><?= h(t('sett_nytt_passord')) ?></div>

        <?php if ($token_ugyldig): ?>
            <div class="melding melding--feil"><?= h(t('token_ugyldig')) ?></div>
            <div class="logg-inn-lenker">
                <a href="<?= url('glemt-passord') ?>"><?= h(t('be_om_ny_lenke')) ?></a>
            </div>

        <?php elseif ($ferdig): ?>
            <div class="melding melding--ok"><?= h(t('passord_oppdatert')) ?></div>
            <div class="logg-inn-lenker" style="margin-top:1rem">
                <a href="<?= url('logg-inn') ?>"><?= h(t('ga_til_innlogging')) ?></a>
            </div>

        <?php else: ?>
            <?php if (!empty($feil)): ?>
                <div class="melding melding--feil"><?= h($feil[0]) ?></div>
            <?php endif; ?>
            <form method="POST" novalidate>
                <?= csrf_felt() ?>
                <input type="hidden" name="token" value="<?= h($token_str) ?>">
                <div class="felt">
                    <label for="passord"><?= h(t('nytt_passord')) ?></label>
                    <div class="passord-wrapper">
                        <input type="password" id="passord" name="passord"
                               autocomplete="new-password" required autofocus>
                        <?= passord_toggle_knapp('passord') ?>
                    </div>
                    <div class="felt__hint"><?= h(t('passord_hint_min')) ?></div>
                </div>
                <div class="felt">
                    <label for="passord2"><?= h(t('passord_gjenta')) ?></label>
                    <div class="passord-wrapper">
                        <input type="password" id="passord2" name="passord2"
                               autocomplete="new-password" required>
                        <?= passord_toggle_knapp('passord2') ?>
                    </div>
                </div>
                <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                    <?= h(t('lagre_nytt_passord')) ?>
                </button>
            </form>
        <?php endif; ?>
    </div>
</main>
<script src="<?= asset_url('public/js/main.js') ?>?v=<?= APP_VERSION ?>"></script>
</body>
</html>
