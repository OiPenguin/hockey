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
    flash_sett('info', t('totp_allerede_oppsatt'));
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
        $feil[] = t('ugyldig_foresporsel');
    } elseif ($handling === 'bekreft') {
        $kode = preg_replace('/\s+/', '', $_POST['totp_kode'] ?? '');
        if (!preg_match('/^\d{6}$/', $kode)) {
            $feil[] = t('totp_kode_6_siffer');
        } elseif (!totp_verifiser($temp_secret, $kode)) {
            $feil[] = t('totp_kode_feil_tid');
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
            flash_sett('ok', t('totp_aktivert_velkommen'));
            redirect('admin');
        } else {
            flash_sett('ok', t('totp_aktivert'));
            redirect('min-profil');
        }
    }
}

$fase     = $_SESSION['totp_oppsett_fase'][$bruker_id] ?? 'qr';
$otpauth  = totp_otpauth_uri($temp_secret, $bruker['epost'], innstilling('sitenavn', 'Hockey-app'));
$sidetittel = t('aktiver_totp_btn');
require __DIR__ . '/../includes/header.php';
?>
<div class="side-innhold">
    <div class="logg-inn-kort" style="max-width:480px;margin:3rem auto">

        <?php if ($fase === 'backup'): ?>
        <h1 class="sidetopp__tittel" style="margin-bottom:0.5rem"><?= h(t('totp_lagre_backup_tittel')) ?></h1>
        <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
            <?= t('totp_backup_advarsel') ?>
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
                    <?= h(t('totp_lagret_bekreft')) ?>
                </label>
            </div>
            <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                <?= h(t('totp_fullfor_aktiver')) ?>
            </button>
        </form>

        <?php else: ?>
        <h1 class="sidetopp__tittel" style="margin-bottom:0.5rem"><?= h(t('aktiver_totp_btn')) ?></h1>
        <p style="color:var(--gra-600);font-size:0.9rem;margin-bottom:1.25rem">
            <?= t('totp_skann_qr_hint') ?>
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
            <summary style="cursor:pointer;color:var(--farge-primaer);user-select:none"><?= h(t('totp_manuell_kode')) ?></summary>
            <div style="margin-top:0.75rem;background:var(--gra-100);border-radius:var(--radius-s);padding:0.75rem 1rem">
                <div style="font-size:0.8rem;color:var(--gra-500);margin-bottom:0.375rem"><?= h(t('totp_nokkel_base32')) ?></div>
                <code style="font-size:0.9375rem;letter-spacing:0.1em;word-break:break-all"><?= h(chunk_split($temp_secret, 4, ' ')) ?></code>
            </div>
        </details>

        <form method="POST">
            <?= csrf_felt() ?>
            <input type="hidden" name="handling" value="bekreft">
            <div class="felt">
                <label for="totp_kode"><?= h(t('totp_bekreft_kode_label')) ?></label>
                <input type="text" id="totp_kode" name="totp_kode"
                       inputmode="numeric" pattern="\d{6}" maxlength="6"
                       autocomplete="one-time-code"
                       placeholder="000000"
                       style="font-size:1.5rem;letter-spacing:0.3em;text-align:center"
                       autofocus required>
            </div>
            <button type="submit" class="knapp knapp--primaer knapp--stor" style="width:100%">
                <?= h(t('totp_bekreft_aktiver_btn')) ?>
            </button>
        </form>

        <?php if (!$via_innlogging): ?>
        <div style="text-align:center;margin-top:1rem;font-size:0.875rem">
            <a href="<?= url('min-profil') ?>">← <?= h(t('avbryt')) ?></a>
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
