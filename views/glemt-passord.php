<?php
declare(strict_types=1);

if (er_innlogget()) redirect('admin');

require_once __DIR__ . '/../includes/epost.php';

$sendt = false;
$feil  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $epost = strtolower(trim($_POST['epost'] ?? ''));

    if (!filter_var($epost, FILTER_VALIDATE_EMAIL)) {
        $feil[] = t('ugyldig_epost');
    } else {
        $bruker = db()->prepare('SELECT id, navn, epost FROM brukere WHERE epost = ? AND aktiv = 1 LIMIT 1');
        $bruker->execute([$epost]);
        $b = $bruker->fetch();

        if ($b) {
            $token = passord_token_opprett((int)$b['id'], 'reset');
            $lenke = url('nytt-passord') . '?token=' . $token;
            $app   = innstilling('sitenavn', 'Hockey-app');

            $tekst = "Hei {$b['navn']},\n\nDu har bedt om å tilbakestille passordet ditt i {$app}.\n\nBruk denne lenken (gyldig 30 minutter):\n{$lenke}\n\nHvis du ikke ba om dette, kan du ignorere denne meldingen.";
            $html  = "<h2 style=\"color:#1a5276\">Tilbakestill passord</h2>
<p>Hei <strong>" . htmlspecialchars($b['navn']) . "</strong>,</p>
<p>Du har bedt om å tilbakestille passordet ditt i <strong>" . htmlspecialchars($app) . "</strong>.</p>
<p style=\"margin:1.5rem 0\">
  <a href=\"{$lenke}\" style=\"background:#1a5276;color:#fff;padding:12px 24px;text-decoration:none;border-radius:5px;display:inline-block\">
    Sett nytt passord
  </a>
</p>
<p style=\"color:#888;font-size:0.875em\">Lenken er gyldig i 30 minutter. Hvis du ikke ba om dette, kan du ignorere denne e-posten.</p>";

            send_epost($b['epost'], "Tilbakestill passord – {$app}", $tekst, $html);
        }
        // Vis alltid samme melding (ikke avslør om e-posten finnes)
        $sendt = true;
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
    <title><?= h(t('tilbakestill_passord')) ?> – <?= h($sitenavn) ?></title>
    <link rel="stylesheet" href="<?= asset_url('public/css/main.css') ?>?v=<?= APP_VERSION ?>">
    <?php
    $p = innstilling('farge_primaer', '#1a5276');
    $a = innstilling('farge_aksent',  '#e74c3c');
    $b2 = innstilling('farge_bakgrunn','#f4f6f8');
    ?>
    <style>:root { --farge-primaer: <?= h($p) ?>; --farge-aksent: <?= h($a) ?>; --farge-bakgrunn: <?= h($b2) ?>; }</style>
</head>
<body>
<main class="hoved-innhold logg-inn-side">
    <div class="logg-inn-kort">
        <div class="logg-inn-kort__tittel"><?= h($sitenavn) ?></div>
        <div class="logg-inn-kort__undertittel"><?= h(t('tilbakestill_passord')) ?></div>

        <?php if (!empty($feil)): ?>
            <div class="melding melding--feil"><?= h($feil[0]) ?></div>
        <?php endif; ?>

        <?php if ($sendt): ?>
            <div class="melding melding--ok"><?= h(t('tilbakestill_passord_sendt')) ?></div>
            <div class="logg-inn-lenker">
                <a href="<?= url('logg-inn') ?>"><?= h(t('tilbake_til_innlogging')) ?></a>
            </div>
        <?php else: ?>
            <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
                <?= h(t('skriv_inn_epost_reset')) ?>
            </p>
            <form method="POST" novalidate>
                <?= csrf_felt() ?>
                <div class="felt">
                    <label for="epost"><?= h(t('epost')) ?></label>
                    <input type="email" id="epost" name="epost"
                           value="<?= h($_POST['epost'] ?? '') ?>"
                           autocomplete="email" required autofocus>
                </div>
                <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                    <?= h(t('send_tilbakestillingslenke')) ?>
                </button>
            </form>
            <div class="logg-inn-lenker">
                <a href="<?= url('logg-inn') ?>"><?= h(t('tilbake_til_innlogging')) ?></a>
            </div>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
