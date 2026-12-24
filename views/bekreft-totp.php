<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/totp.php';

if (empty($_SESSION['totp_ventende']['bruker_id'])) {
    redirect('logg-inn');
}

$data      = $_SESSION['totp_ventende'];
$bruker_id = (int)$data['bruker_id'];
$feil      = [];

$b = db()->prepare('SELECT * FROM brukere WHERE id = ? AND aktiv = 1 LIMIT 1');
$b->execute([$bruker_id]);
$bruker = $b->fetch();

if (!$bruker || empty($bruker['totp_secret'])) {
    unset($_SESSION['totp_ventende']);
    redirect('logg-inn');
}

$epost_deler = explode('@', $bruker['epost']);
$epost_vis   = mb_substr($epost_deler[0], 0, 1) . '***@' . ($epost_deler[1] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    // Rate limiting: maks 5 forsøk per TOTP-sesjon
    $rl_nokkel = 'totp_forsok_' . md5($bruker['epost']);
    $forsok    = ($_SESSION[$rl_nokkel] ?? 0);

    if ($forsok >= 5) {
        unset($_SESSION['totp_ventende'], $_SESSION[$rl_nokkel]);
        flash_sett('feil', 'For mange feil forsøk. Logg inn på nytt.');
        redirect('logg-inn');
    }

    $kode_input = preg_replace('/[\s\-]/', '', strtoupper($_POST['totp_kode'] ?? ''));
    $ok = false;

    if (preg_match('/^\d{6}$/', $kode_input)) {
        $ok = totp_verifiser($bruker['totp_secret'], $kode_input);
    } elseif (preg_match('/^[A-Z2-9]{8}$/', $kode_input)) {
        $hashes   = json_decode($bruker['totp_backup_koder'] ?? '[]', true) ?: [];
        $ny_liste = totp_verifiser_backup($kode_input, $hashes);
        if ($ny_liste !== null) {
            db()->prepare('UPDATE brukere SET totp_backup_koder = ? WHERE id = ?')
               ->execute([json_encode($ny_liste), $bruker_id]);
            $ok = true;
            if (count($ny_liste) <= 2) {
                flash_sett('adv', 'Du har ' . count($ny_liste) . ' backup-kode(r) igjen. Generer nye under Min profil.');
            }
        }
    }

    if (!$ok) {
        $_SESSION[$rl_nokkel] = $forsok + 1;
        $feil[] = 'Feil kode. Sjekk at telefonen har riktig tid, eller bruk en backup-kode.';
    } else {
        unset($_SESSION['totp_ventende'], $_SESSION[$rl_nokkel]);
        logg_inn_bruker($bruker);
        if ($data['husk_meg'] ?? false) {
            husket_innlogging_sett($bruker_id);
        }
        $redir = $_GET['redir'] ?? '';
        if ($redir && str_starts_with($redir, APP_BASE)) {
            header('Location: ' . $redir);
        } else {
            redirect(har_rolle(2) ? 'admin' : '');
        }
        exit;
    }
}

$sitenavn   = innstilling('sitenavn', 'Hockey-app');
$sidetittel = 'Bekreft innlogging';
?>
<!DOCTYPE html>
<html lang="nb">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Bekreft innlogging – <?= h($sitenavn) ?></title>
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
        <div class="logg-inn-kort__undertittel">Bekreft innlogging</div>

        <?php if (!empty($feil)): ?>
            <div class="melding melding--feil"><?= h($feil[0]) ?></div>
        <?php endif; ?>

        <p style="font-size:0.875rem;color:var(--gra-600);margin-bottom:1rem">
            Skriv inn koden fra autentiserings-appen for
            <strong><?= h($epost_vis) ?></strong>.
        </p>

        <form method="POST" novalidate>
            <?= csrf_felt() ?>
            <div class="felt">
                <label for="totp_kode">Engangskode</label>
                <input type="text" id="totp_kode" name="totp_kode"
                       inputmode="text" maxlength="9"
                       autocomplete="one-time-code"
                       placeholder="000000"
                       style="font-size:1.5rem;letter-spacing:0.3em;text-align:center"
                       autofocus required>
            </div>

            <details style="margin-bottom:1rem;font-size:0.875rem">
                <summary style="cursor:pointer;color:var(--farge-primaer);user-select:none">Har du ikke tilgang til appen?</summary>
                <div style="margin-top:0.75rem;background:var(--gra-100);border-radius:var(--radius-s);padding:0.75rem;color:var(--gra-700);font-size:0.875rem;line-height:1.6">
                    Skriv inn en av backup-kodene du fikk da du satte opp tofaktorautentisering, f.eks. <code>ABCDEFGH</code>.
                    Hver kode kan kun brukes én gang.
                </div>
            </details>

            <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                Bekreft
            </button>
        </form>

        <div class="logg-inn-lenker">
            <a href="<?= url('logg-inn') ?>">← Tilbake</a>
        </div>
    </div>
</main>
<script src="<?= asset_url('public/js/main.js') ?>?v=<?= APP_VERSION ?>"></script>
</body>
</html>
