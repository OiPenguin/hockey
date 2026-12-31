<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/epost.php';

if (er_innlogget()) redirect('');

$lag_id   = aktiv_lag_id();
$sitenavn = innstilling('sitenavn', 'Hockey-app');
$steg     = $_GET['steg'] ?? 'epost';
$feil     = [];

if ($steg === 'epost' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $epost = strtolower(trim($_POST['epost'] ?? ''));

    // Rate limiting: maks 5 registreringsforsøk per 15 min per IP
    $rl_nokkel = 'reg_rl_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $rl        = $_SESSION[$rl_nokkel] ?? ['ant' => 0, 'siden' => time()];
    if (time() - $rl['siden'] > 900) $rl = ['ant' => 0, 'siden' => time()];
    if ($rl['ant'] >= 5) {
        $feil[] = t('for_mange_forsok');
    } elseif (!filter_var($epost, FILTER_VALIDATE_EMAIL)) {
        $feil[] = t('ugyldig_epost');
    } else {
        $rl['ant']++;
        $_SESSION[$rl_nokkel] = $rl;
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
            $feil[] = t('epost_ikke_registrert');
        } else {
            $eks = db()->prepare('SELECT id FROM brukere WHERE epost = ? LIMIT 1');
            $eks->execute([$epost]);
            if ($eks->fetch()) {
                $feil[] = t('konto_finnes_allerede');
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
        $feil[] = t('sesjon_utlopt_registrer');
    } else {
        $navn  = trim($_POST['navn'] ?? '');
        $pass1 = $_POST['passord'] ?? '';
        $pass2 = $_POST['passord2'] ?? '';

        if (!$navn)              $feil[] = t('navn_paakrevd');
        if (strlen($pass1) < 10) $feil[] = t('passord_min_tegn');
        if ($pass1 !== $pass2)   $feil[] = t('passord_mismatch');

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

            // E-postvarsel til adminene for laget
            try {
                $lag_stmt = db()->prepare('SELECT navn FROM lag WHERE id = ? LIMIT 1');
                $lag_stmt->execute([$lag_id]);
                $lag_navn_mail = $lag_stmt->fetchColumn() ?: 'ukjent lag';

                $app_mail = innstilling('sitenavn', 'Hockey-app');
                $admin_url = rtrim(APP_URL, '/') . '/' . aktiv_lag()['slug'] . '/admin/brukere';

                $emne = "Ny bruker registrert – {$app_mail}";
                $tekst = "En ny bruker har registrert seg på {$app_mail}:\n\n"
                       . "Navn:    {$navn}\n"
                       . "E-post:  {$reg_epost}\n"
                       . "Lag:     {$lag_navn_mail}\n\n"
                       . "Administrer brukere: {$admin_url}";
                $html  = "<p>En ny bruker har registrert seg på <strong>" . htmlspecialchars($app_mail) . "</strong>:</p>"
                       . "<table style='border-collapse:collapse;margin:1rem 0'>"
                       . "<tr><td style='padding:0.3rem 0.8rem 0.3rem 0;color:#555'>Navn:</td><td><strong>" . htmlspecialchars($navn) . "</strong></td></tr>"
                       . "<tr><td style='padding:0.3rem 0.8rem 0.3rem 0;color:#555'>E-post:</td><td>" . htmlspecialchars($reg_epost) . "</td></tr>"
                       . "<tr><td style='padding:0.3rem 0.8rem 0.3rem 0;color:#555'>Lag:</td><td>" . htmlspecialchars($lag_navn_mail) . "</td></tr>"
                       . "</table>"
                       . "<p><a href='" . htmlspecialchars($admin_url) . "' style='background:#1a5276;color:white;padding:0.6rem 1.2rem;border-radius:4px;text-decoration:none'>Administrer brukere</a></p>";

                $admins_stmt = db()->prepare(
                    'SELECT id, epost FROM brukere
                     WHERE aktiv = 1 AND epost IS NOT NULL AND epost != ""
                     AND ((lag_id = ? AND rolle >= 2) OR (rolle >= 3 AND lag_id IS NULL))'
                );
                $admins_stmt->execute([$lag_id]);
                foreach ($admins_stmt->fetchAll() as $adm) {
                    $vav = db()->prepare(
                        "SELECT aktiv FROM bruker_varsler WHERE bruker_id = ? AND varsel_type = 'registrering' AND lag_id = ?"
                    );
                    $vav->execute([$adm['id'], $lag_id]);
                    $vav_rad = $vav->fetch();
                    if ($vav_rad && (int)$vav_rad['aktiv'] === 0) continue;
                    send_epost($adm['epost'], $emne, $tekst, $html);
                }
            } catch (Exception $_e) {
                // E-post er ikke kritisk — ikke blokker registreringen
            }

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
$_lang = aktiv_spraak();
?>
<!DOCTYPE html>
<html lang="<?= h($_lang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title><?= h(t('registrer_tittel')) ?> – <?= h($sitenavn) ?></title>
    <link rel="stylesheet" href="<?= asset_url('public/css/main.css') ?>?v=<?= APP_VERSION ?>">
    <style>:root { --farge-primaer: <?= h($p) ?>; --farge-aksent: <?= h($a) ?>; --farge-bakgrunn: <?= h($bg) ?>; }</style>
</head>
<body>
<main class="hoved-innhold logg-inn-side">
    <div class="logg-inn-kort">
        <div class="logg-inn-kort__tittel"><?= h($sitenavn) ?></div>
        <div class="logg-inn-kort__undertittel"><?= h(t('registrer_tittel')) ?></div>

        <?php if (!empty($feil)): ?>
            <div class="melding melding--feil"><?= h($feil[0]) ?></div>
        <?php endif; ?>

        <?php if ($steg === 'epost'): ?>
            <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
                <?= h(t('registrer_epost_hint')) ?>
            </p>
            <form method="POST" action="<?= url('registrer') ?>?steg=epost" novalidate>
                <?= csrf_felt() ?>
                <div class="felt">
                    <label for="epost"><?= h(t('epost')) ?></label>
                    <input type="email" id="epost" name="epost"
                           value="<?= h($_POST['epost'] ?? '') ?>"
                           autocomplete="email" required autofocus>
                </div>
                <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                    <?= h(t('neste')) ?>
                </button>
            </form>

        <?php else: ?>
            <?php $forslag = $reg_spiller ? trim($reg_spiller['fornavn'] . ' ' . $reg_spiller['etternavn']) : '' ?>
            <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
                <?= h(t('konto_opprettes_for', ['epost' => $_SESSION['reg_epost'] ?? ''])) ?>
            </p>
            <form method="POST" action="<?= url('registrer') ?>?steg=passord" novalidate>
                <?= csrf_felt() ?>
                <div class="felt">
                    <label for="navn"><?= h(t('navn_i_appen')) ?></label>
                    <input type="text" id="navn" name="navn"
                           value="<?= h($_POST['navn'] ?? $forslag) ?>"
                           autocomplete="name" required autofocus>
                </div>
                <div class="felt">
                    <label for="passord"><?= h(t('velg_passord')) ?> <span class="hint">(<?= h(t('passord_hint')) ?>)</span></label>
                    <div class="passord-wrapper">
                        <input type="password" id="passord" name="passord"
                               autocomplete="new-password" required>
                        <?= passord_toggle_knapp('passord') ?>
                    </div>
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
                    <?= h(t('opprett_konto')) ?>
                </button>
            </form>
            <div class="logg-inn-lenker">
                <a href="<?= url('registrer') ?>"><?= h(t('skriv_annen_epost')) ?></a>
            </div>
        <?php endif; ?>

        <div class="logg-inn-lenker">
            <a href="<?= url('logg-inn') ?>"><?= h(t('tilbake_til_innlogging')) ?></a>
        </div>
    </div>
</main>
<script src="<?= asset_url('public/js/main.js') ?>?v=<?= APP_VERSION ?>"></script>
</body>
</html>
