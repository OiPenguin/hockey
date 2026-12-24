<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/totp.php';

// Tilgang: enten allerede innlogget superadmin, eller via innloggingsflyt med setup-flagg
$via_innlogging = !empty($_SESSION['totp_ventende']['bruker_id'])
               && !empty($_SESSION['totp_ventende']['setup']);
$via_admin      = er_innlogget() && har_rolle(3);

if (!$via_innlogging && !$via_admin) {
    redirect('logg-inn');
}

$bruker_id = $via_innlogging
    ? (int)$_SESSION['totp_ventende']['bruker_id']
    : (int)($_SESSION['bruker']['id'] ?? 0);

$b = db()->prepare('SELECT navn, epost, totp_secret FROM brukere WHERE id = ? LIMIT 1');
$b->execute([$bruker_id]);
$bruker = $b->fetch();

if (!$bruker) {
    unset($_SESSION['totp_ventende']);
    redirect('logg-inn');
}

// Allerede satt opp og via_admin uten tving-flagg → vis info og send tilbake
if (!empty($bruker['totp_secret']) && $via_admin && ($_GET['retur'] ?? '') !== 'tving') {
    flash_sett('info', 'Tofaktorautentisering er allerede satt opp. Bruk «Generer nye backup-koder» for å starte på nytt.');
    redirect('min-profil');
}

$feil = [];
$fase = $_SESSION['totp_oppsett_fase'][$bruker_id] ?? 'qr';

if (empty($_SESSION['totp_oppsett_secret'][$bruker_id])) {
    $_SESSION['totp_oppsett_secret'][$bruker_id] = totp_generer_secret();
}
$temp_secret = $_SESSION['totp_oppsett_secret'][$bruker_id];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $handling = $_POST['handling'] ?? '';

    if (!csrf_valider()) {
        $feil[] = 'Ugyldig forespørsel. Prøv igjen.';
    } elseif ($handling === 'bekreft') {
        $kode = preg_replace('/\s+/', '', $_POST['totp_kode'] ?? '');
        if (!preg_match('/^\d{6}$/', $kode)) {
            $feil[] = 'Skriv inn den 6-sifrede koden fra appen.';
        } elseif (!totp_verifiser($temp_secret, $kode)) {
            $feil[] = 'Feil kode. Kontroller at telefonen har riktig tid og prøv igjen.';
        } else {
            $backup_koder  = totp_generer_backup_koder();
            $backup_hashes = json_encode(array_map('totp_hash_backup', $backup_koder));
            db()->prepare('UPDATE brukere SET totp_secret = ?, totp_aktiv = 1, totp_backup_koder = ? WHERE id = ?')
               ->execute([$temp_secret, $backup_hashes, $bruker_id]);
            $_SESSION['totp_oppsett_backup'][$bruker_id] = $backup_koder;
            $_SESSION['totp_oppsett_fase'][$bruker_id]   = 'backup';
            redirect('totp-oppsett');
        }
    } elseif ($handling === 'fullfor') {
        unset(
            $_SESSION['totp_oppsett_secret'][$bruker_id],
            $_SESSION['totp_oppsett_fase'][$bruker_id],
            $_SESSION['totp_oppsett_backup'][$bruker_id]
        );

        if ($via_innlogging) {
            $data = $_SESSION['totp_ventende'];
            unset($_SESSION['totp_ventende']);
            $fb = db()->prepare('SELECT * FROM brukere WHERE id = ? AND aktiv = 1 LIMIT 1');
            $fb->execute([$bruker_id]);
            $fb = $fb->fetch();
            logg_inn_bruker($fb);
            if ($data['husk_meg'] ?? false) {
                husket_innlogging_sett($bruker_id);
            }
            flash_sett('ok', 'Tofaktorautentisering er aktivert. Velkommen!');
            redirect('admin');
        } else {
            flash_sett('ok', 'Tofaktorautentisering er aktivert.');
            redirect('min-profil');
        }
    }
}

$fase     = $_SESSION['totp_oppsett_fase'][$bruker_id] ?? 'qr';
$otpauth  = totp_otpauth_uri($temp_secret, $bruker['epost'], innstilling('sitenavn', 'Hockey-app'));
$sidetittel = 'Aktiver tofaktorautentisering';
require __DIR__ . '/../includes/header.php';
?>
<div class="side-innhold">
    <div class="logg-inn-kort" style="max-width:480px;margin:3rem auto">

        <?php if ($fase === 'backup'): ?>
        <h1 class="sidetopp__tittel" style="margin-bottom:0.5rem">Lagre backup-koder</h1>
        <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
            Disse kodene kan brukes én gang hver hvis du mister tilgang til autentiserings-appen.
            <strong>Lagre dem et trygt sted nå – de vises bare én gang.</strong>
        </p>

        <?php $backup_koder = $_SESSION['totp_oppsett_backup'][$bruker_id] ?? []; ?>
        <div style="background:var(--gra-100);border-radius:var(--radius-m);padding:1rem 1.25rem;margin:1rem 0;font-family:var(--font-mono);font-size:0.9375rem;display:grid;grid-template-columns:1fr 1fr;gap:0.375rem 0.75rem">
            <?php foreach ($backup_koder as $bk): ?>
                <span style="color:var(--svart);letter-spacing:0.05em"><?= h($bk) ?></span>
            <?php endforeach; ?>
        </div>

        <form method="POST">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="fullfor">
            <div class="felt felt--rad" style="margin-bottom:1.25rem">
                <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer">
                    <input type="checkbox" name="bekreft_lagret" required>
                    Jeg har lagret backup-kodene
                </label>
            </div>
            <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                Fullfør og aktiver
            </button>
        </form>

        <?php else: ?>
        <h1 class="sidetopp__tittel" style="margin-bottom:0.5rem">Aktiver tofaktorautentisering</h1>
        <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
            Skann QR-koden med en autentiserings-app som
            <strong>Google Authenticator</strong>, <strong>Authy</strong> eller <strong>Microsoft Authenticator</strong>.
        </p>

        <?php if (!empty($feil)): ?>
        <div class="melding melding--feil" style="margin-bottom:var(--gap-m)">
            <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div style="text-align:center;margin:1.25rem 0">
            <div id="totp-qr" style="display:inline-block"></div>
        </div>

        <details style="margin-bottom:1rem;font-size:0.875rem">
            <summary style="cursor:pointer;color:var(--farge-primaer);user-select:none">Kan ikke skanne? Skriv inn manuelt</summary>
            <div style="margin-top:0.75rem;background:var(--gra-100);border-radius:var(--radius-s);padding:0.75rem 1rem">
                <div style="font-size:0.8rem;color:var(--gra-500);margin-bottom:0.375rem">Nøkkel (Base32)</div>
                <code style="font-size:0.9375rem;letter-spacing:0.1em;word-break:break-all"><?= h(chunk_split($temp_secret, 4, ' ')) ?></code>
            </div>
        </details>

        <form method="POST">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="bekreft">
            <div class="felt">
                <label for="totp_kode">Bekreft med kode fra appen</label>
                <input type="text" id="totp_kode" name="totp_kode"
                       inputmode="numeric" pattern="\d{6}" maxlength="6"
                       autocomplete="one-time-code"
                       placeholder="000000"
                       style="font-size:1.5rem;letter-spacing:0.3em;text-align:center"
                       autofocus required>
            </div>
            <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                Bekreft og aktiver
            </button>
        </form>

        <?php if (!$via_innlogging): ?>
        <div style="text-align:center;margin-top:1rem;font-size:0.875rem">
            <a href="<?= url('min-profil') ?>">← Avbryt</a>
        </div>
        <?php endif; ?>

        <?php endif; ?>
    </div>
</div>
<script src="<?= asset_url('public/js/qrcode.min.js') ?>?v=<?= APP_VERSION ?>"></script>
<script>
if (document.getElementById('totp-qr')) {
    new QRCode(document.getElementById('totp-qr'), {
        text: <?= json_encode($otpauth) ?>,
        width: 200, height: 200,
        colorDark: '#111827', colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
    });
}
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
