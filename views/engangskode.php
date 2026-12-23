<?php
declare(strict_types=1);

if (er_innlogget()) redirect('admin');

require_once __DIR__ . '/../includes/epost.php';

$steg  = $_GET['steg'] ?? 'be-om-kode';
$feil  = [];
$sendt = false;

// Steg 1: Be om kode
if ($steg === 'be-om-kode' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $epost = strtolower(trim($_POST['epost'] ?? ''));

    if (!filter_var($epost, FILTER_VALIDATE_EMAIL)) {
        $feil[] = 'Ugyldig e-postadresse.';
    } else {
        // Rate limiting: maks 3 OTP-forespørsler per 10 min per IP
        $rl_nokkel = 'otp_send_rl_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
        $rl        = $_SESSION[$rl_nokkel] ?? ['ant' => 0, 'siden' => time()];
        if (time() - $rl['siden'] > 600) $rl = ['ant' => 0, 'siden' => time()];

        $bruker = db()->prepare('SELECT id, navn, epost FROM brukere WHERE epost = ? AND aktiv = 1 LIMIT 1');
        $bruker->execute([$epost]);
        $b = $bruker->fetch();

        if ($b && $rl['ant'] < 3) {
            $rl['ant']++;
            $_SESSION[$rl_nokkel] = $rl;
            $kode = passord_token_opprett((int)$b['id'], 'otp');
            $app  = innstilling('sitenavn', 'Hockey-app');

            $tekst = "Hei {$b['navn']},\n\nDin engangskode for {$app}:\n\n{$kode}\n\nKoden er gyldig i 10 minutter.\n\nHvis du ikke ba om dette, kan du ignorere denne e-posten.";
            $html  = "<h2 style=\"color:#1a5276\">Engangskode for {$app}</h2>
<p>Hei <strong>" . htmlspecialchars($b['navn']) . "</strong>,</p>
<p>Din engangskode er:</p>
<p style=\"font-size:2.5rem;font-weight:700;letter-spacing:0.4em;color:#1a5276;margin:1.5rem 0;font-family:monospace\">{$kode}</p>
<p style=\"color:#888;font-size:0.875em\">Koden er gyldig i 10 minutter.</p>";

            send_epost($b['epost'], "Engangskode – {$app}", $tekst, $html);
        }
        // Vis alltid samme melding
        $_SESSION['otp_epost'] = $epost;
        header('Location: ' . url('engangskode') . '?steg=skriv-inn-kode');
        exit;
    }
}

// Steg 2: Skriv inn kode
if ($steg === 'skriv-inn-kode' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();
    $kode  = trim($_POST['kode'] ?? '');
    $epost = $_SESSION['otp_epost'] ?? '';

    // Maks 5 forsøk per OTP-sesjon
    $forsok_nokkel = 'otp_forsok_' . md5($epost ?: '');
    $forsok_ant    = ($_SESSION[$forsok_nokkel] ?? 0);

    if (!$kode) {
        $feil[] = 'Skriv inn engangskoden du mottok på e-post.';
    } elseif (!$epost) {
        $feil[] = 'Sesjonen er utløpt. Prøv igjen.';
        $steg = 'be-om-kode';
    } elseif ($forsok_ant >= 5) {
        $feil[] = 'For mange feil forsøk. Be om ny engangskode.';
        unset($_SESSION['otp_epost'], $_SESSION[$forsok_nokkel]);
        $steg = 'be-om-kode';
    } else {
        // Finn bruker
        $bruker = db()->prepare('SELECT id FROM brukere WHERE epost = ? AND aktiv = 1 LIMIT 1');
        $bruker->execute([$epost]);
        $b = $bruker->fetch();

        if ($b) {
            $token_rad = passord_token_hent($kode, 'otp');
            if ($token_rad && (int)$token_rad['bruker_id'] === (int)$b['id']) {
                passord_token_bruk((int)$token_rad['id']);
                unset($_SESSION['otp_epost'], $_SESSION[$forsok_nokkel]);
                // Hent full brukerrad
                $full = db()->prepare('SELECT * FROM brukere WHERE id = ? LIMIT 1');
                $full->execute([$b['id']]);
                logg_inn_bruker($full->fetch());
                redirect(har_rolle(2) ? 'admin' : '');
            }
        }
        $_SESSION[$forsok_nokkel] = $forsok_ant + 1;
        $feil[] = 'Ugyldig eller utløpt kode.';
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
    <title>Engangskode – <?= h($sitenavn) ?></title>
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
        <div class="logg-inn-kort__undertittel">Logg inn med engangskode</div>

        <?php if (!empty($feil)): ?>
            <div class="melding melding--feil"><?= h($feil[0]) ?></div>
        <?php endif; ?>

        <?php if ($steg === 'be-om-kode'): ?>
            <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
                Skriv inn e-postadressen din, så sender vi en 6-sifret engangskode som er gyldig i 10 minutter.
            </p>
            <form method="POST" action="<?= url('engangskode') ?>?steg=be-om-kode" novalidate>
                <?= csrf_felt() ?>
                <div class="felt">
                    <label for="epost">E-postadresse</label>
                    <input type="email" id="epost" name="epost"
                           value="<?= h($_POST['epost'] ?? '') ?>"
                           autocomplete="email" required autofocus>
                </div>
                <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                    Send engangskode
                </button>
            </form>

        <?php else: ?>
            <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
                En 6-sifret kode er sendt til <?= h($_SESSION['otp_epost'] ?? '') ?>.
                Skriv inn koden nedenfor.
            </p>
            <form method="POST" action="<?= url('engangskode') ?>?steg=skriv-inn-kode" novalidate>
                <?= csrf_felt() ?>
                <div class="felt">
                    <label for="kode">Engangskode</label>
                    <input type="text" id="kode" name="kode"
                           inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                           autocomplete="one-time-code" required autofocus
                           style="font-size:1.5rem;letter-spacing:0.3em;text-align:center">
                    <div class="felt__hint">6-sifret kode fra e-posten</div>
                </div>
                <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                    Logg inn
                </button>
            </form>
            <div class="logg-inn-lenker">
                <a href="<?= url('engangskode') ?>">← Send ny kode</a>
            </div>
        <?php endif; ?>

        <div class="logg-inn-lenker">
            <a href="<?= url('logg-inn') ?>">← Tilbake til innlogging</a>
        </div>
    </div>
</main>
</body>
</html>
