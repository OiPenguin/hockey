<?php
declare(strict_types=1);

if (er_innlogget()) {
    redirect('rekker');
}

$feil = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    $epost    = strtolower(trim($_POST['epost']   ?? ''));
    $passord  = $_POST['passord'] ?? '';
    $husk_meg = !empty($_POST['husk_meg']);

    // Rate limiting: maks 5 mislykkede forsøk per 15 min per IP
    $rl_nokkel = 'innlogging_rl_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $rl        = $_SESSION[$rl_nokkel] ?? ['ant' => 0, 'siden' => time()];
    if (time() - $rl['siden'] > 900) $rl = ['ant' => 0, 'siden' => time()];

    if ($rl['ant'] >= 5) {
        $feil[] = t('for_mange_forsok');
    } elseif (!$epost || !$passord) {
        $feil[] = t('fyll_inn_epost_passord');
    } else {
        $stmt = db()->prepare('SELECT * FROM brukere WHERE epost = ? AND aktiv = 1 LIMIT 1');
        $stmt->execute([$epost]);
        $bruker = $stmt->fetch();

        if ($bruker && password_verify($passord, $bruker['passord_hash'])) {
            unset($_SESSION[$rl_nokkel]);
            // TOTP-sjekk for superadmin (feltet finnes etter migrasjon 1.7.4)
            if (!empty($bruker['totp_aktiv'] ?? null) && (int)$bruker['rolle'] === 3) {
                $_SESSION['totp_ventende'] = [
                    'bruker_id' => (int)$bruker['id'],
                    'husk_meg'  => $husk_meg,
                ];
                redirect('bekreft-totp');
                exit;
            }
            logg_inn_bruker($bruker);
            if ($husk_meg) {
                husket_innlogging_sett((int)$bruker['id']);
            }
            // Flerlag: send til lagvelger hvis bruker har flere lag og intet er valgt
            if (!$_SESSION['bruker_lag_id'] && count($_SESSION['bruker_lag_ids'] ?? []) > 1) {
                redirect('velg-lag');
            }
            $redir = $_GET['redir'] ?? '';
            if ($redir && str_starts_with($redir, APP_BASE)) {
                header('Location: ' . $redir);
            } else {
                redirect(har_rolle(2) ? 'rekker' : '');
            }
            exit;
        } else {
            $rl['ant']++;
            $_SESSION[$rl_nokkel] = $rl;
            $feil[] = t('innlogging_feil');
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
    <title><?= h(t('logg_inn')) ?> – <?= h($sitenavn) ?></title>
    <link rel="stylesheet" href="<?= asset_url('public/css/main.css') ?>?v=<?= APP_VERSION ?>">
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
        <div class="logg-inn-kort__undertittel"><?= h(t('logg_inn_fortsett')) ?></div>

        <?php if (!empty($feil)): ?>
            <div class="melding melding--feil"><?= h($feil[0]) ?></div>
        <?php endif; ?>

        <a href="<?= url('registrer') ?>" class="knapp knapp--primaer knapp--stor" style="width:100%;display:block;text-align:center;text-decoration:none;margin-bottom:0.25rem">
            <?= h(t('registrer_deg')) ?>
        </a>
        <p style="color:var(--gra-500);font-size:0.8rem;text-align:center;margin:0 0 1.5rem">
            <?= h(t('registrer_deg_hint')) ?>
        </p>

        <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:1.25rem">
            <div style="flex:1;height:1px;background:var(--gra-200)"></div>
            <span style="color:var(--gra-400);font-size:0.8rem"><?= h(t('allerede_registrert')) ?></span>
            <div style="flex:1;height:1px;background:var(--gra-200)"></div>
        </div>

        <form method="POST" novalidate>
            <?= csrf_felt() ?>
            <div class="felt">
                <label for="epost"><?= h(t('epost')) ?></label>
                <input type="email" id="epost" name="epost"
                       value="<?= h($_POST['epost'] ?? '') ?>"
                       autocomplete="username" required>
            </div>
            <div class="felt">
                <label for="passord"><?= h(t('passord')) ?></label>
                <div class="passord-wrapper">
                    <input type="password" id="passord" name="passord"
                           autocomplete="current-password" required>
                    <?= passord_toggle_knapp('passord') ?>
                </div>
            </div>
            <div class="felt felt--rad">
                <label class="husk-meg-etikett">
                    <input type="checkbox" name="husk_meg" value="1">
                    <?= h(t('husk_meg_dager', ['dager' => REM_DAGER])) ?>
                </label>
            </div>
            <button type="submit" class="knapp knapp--sekunder knapp--stor" style="width:100%">
                <?= h(t('logg_inn')) ?>
            </button>
        </form>

        <div class="logg-inn-lenker">
            <a href="<?= url('glemt-passord') ?>"><?= h(t('glemt_passord')) ?></a>
            <span>·</span>
            <a href="<?= url('engangskode') ?>"><?= h(t('logg_inn_med_engangskode')) ?></a>
        </div>
    </div>
</main>
<script src="<?= asset_url('public/js/main.js') ?>?v=<?= APP_VERSION ?>"></script>
</body>
</html>
