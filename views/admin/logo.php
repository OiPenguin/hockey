<?php
declare(strict_types=1);
krev_rolle(2);
// Funksjonaliteten er flettet inn i admin/innstillinger
redirect('admin/innstillinger');
$feil   = [];
$logo_fil = innstilling('logo_fil', '');
$logo_sti = __DIR__ . '/../../public/img/';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    if (isset($_POST['slett_logo'])) {
        foreach (['png','jpg','jpeg','gif','webp','svg'] as $e) {
            @unlink($logo_sti . 'logo.' . $e);
        }
        innstilling_sett('logo_fil', '');
        flash_sett('ok', 'Logo slettet.');
        redirect('admin/innstillinger');
    }

    if (!empty($_FILES['logo']['name'])) {
        $fil   = $_FILES['logo'];
        $ext   = strtolower(pathinfo($fil['name'], PATHINFO_EXTENSION));
        $tillatteExt = ['png','jpg','jpeg','gif','webp','svg'];

        if ($fil['error'] !== UPLOAD_ERR_OK) {
            $feil[] = 'Opplastingsfeil (kode ' . $fil['error'] . ').';
        } elseif (!in_array($ext, $tillatteExt)) {
            $feil[] = 'Kun PNG, JPG, GIF, WebP eller SVG er tillatt.';
        } elseif ($fil['size'] > 2 * 1024 * 1024) {
            $feil[] = 'Filen er for stor (maks 2 MB).';
        } elseif ($ext === 'svg' && (function() use ($fil): bool {
            $innhold = file_get_contents($fil['tmp_name']);
            if (stripos($innhold, '<svg') === false) return false;
            // Avvis SVG med scripts eller inline event-handlers
            if (preg_match('/<script[\s>]/i', $innhold)) return false;
            if (preg_match('/\bon\w+\s*=/i', $innhold)) return false;
            if (preg_match('/javascript:/i', $innhold)) return false;
            return true;
        })() === false) {
            $feil[] = 'SVG-filen er ugyldig eller inneholder forbudt kode (script/event-handlers).';
        } elseif ($ext !== 'svg' && !getimagesize($fil['tmp_name'])) {
            $feil[] = 'Filen er ikke et gyldig bilde.';
        } else {
            foreach ($tillatteExt as $e) {
                @unlink($logo_sti . 'logo.' . $e);
            }
            $maal = $logo_sti . 'logo.' . $ext;
            if (move_uploaded_file($fil['tmp_name'], $maal)) {
                innstilling_sett('logo_fil', 'logo.' . $ext);
                flash_sett('ok', 'Logo lastet opp.');
                redirect('admin/innstillinger');
            } else {
                $feil[] = 'Klarte ikke lagre filen. Sjekk skriverettigheter på public/img/.';
            }
        }
    }
}

$logo_url_now   = logo_url();
$aktiv_lag_data = aktiv_lag();

$alle_lag_liste = [];
if (har_rolle(3)) {
    $al = db()->query('SELECT id, navn, slug FROM lag WHERE aktiv = 1 ORDER BY navn');
    $alle_lag_liste = $al->fetchAll();
}

$sidetittel = 'Logo';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Logo</h1>
            </div>

            <?php if (har_rolle(3)): ?>
            <div class="melding melding--info" style="margin-bottom:1rem;display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
                <span><?= h(t('innstillinger_for_lag', ['lag' => $aktiv_lag_data['navn'] ?? '?'])) ?></span>
                <?php if (count($alle_lag_liste) > 1): ?>
                <select style="padding:0.3rem 0.5rem;border:1px solid var(--gra-300);border-radius:4px;font-size:0.875rem"
                        onchange="location.href=this.value">
                    <?php foreach ($alle_lag_liste as $l):
                        $url = rtrim(APP_URL, '/') . '/' . h($l['slug']) . '/admin/logo';
                    ?>
                    <option value="<?= $url ?>" <?= ($aktiv_lag_data['id'] ?? 0) == $l['id'] ? 'selected' : '' ?>>
                        <?= h($l['navn']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($feil)): ?>
                <div class="melding melding--feil">
                    <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="kort">
                <div class="kort__tittel">Nåværende logo</div>
                <?php if ($logo_url_now): ?>
                    <img src="<?= h($logo_url_now) ?>" alt="Logo" class="logo-forhandsvisning">
                    <form method="POST" style="margin-top:1rem">
                        <?= csrf_felt() ?>
                        <button type="submit" name="slett_logo" value="1" class="knapp knapp--fare knapp--liten"
                                data-slett-bekreft="Vil du slette logoen?">Slett logo</button>
                    </form>
                <?php else: ?>
                    <p style="color:var(--gra-500)">Ingen logo lastet opp.</p>
                <?php endif; ?>
            </div>

            <div class="kort" style="margin-top:1.5rem">
                <div class="kort__tittel">Last opp ny logo</div>
                <p class="hint" style="margin-bottom:1rem">PNG, JPG, GIF, WebP eller SVG. Maks 2 MB. Logoen vises i toppmeny og brukes som favicon.</p>
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_felt() ?>
                    <div class="felt">
                        <label for="logo">Velg bildefil</label>
                        <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/gif,image/webp,image/svg+xml">
                    </div>
                    <div class="knapp-rad">
                        <button type="submit" class="knapp knapp--primaer">Last opp logo</button>
                    </div>
                </form>
            </div>

        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
