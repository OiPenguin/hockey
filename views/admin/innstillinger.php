<?php
declare(strict_types=1);
krev_rolle(2);

$pdo  = db();
$feil = [];
$logo_feil = [];
$logo_fil  = innstilling('logo_fil', '');
$logo_sti  = __DIR__ . '/../../public/img/';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && har_rolle(3) && ($_POST['handling'] ?? '') === 'lagre_globale') {
    csrf_verifiser();
    $app_navn = trim($_POST['app_navn'] ?? '');
    if ($app_navn) innstilling_global_sett('app_navn', $app_navn);
    flash_sett('ok', 'Globale innstillinger lagret.');
    redirect('admin/innstillinger');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && har_rolle(3) && in_array($_POST['handling'] ?? '', ['vedlikehold-aktiver', 'vedlikehold-deaktiver'])) {
    csrf_verifiser();
    $fil = __DIR__ . '/../../data/.maintenance';
    if ($_POST['handling'] === 'vedlikehold-aktiver') {
        file_put_contents($fil, date('c'));
    } else {
        if (file_exists($fil)) unlink($fil);
    }
    redirect('admin/innstillinger');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && har_rolle(3) && ($_POST['handling'] ?? '') === 'generer_cron_token') {
    csrf_verifiser();
    $nytt_token = bin2hex(random_bytes(16));
    innstilling_global_sett('cron_token', $nytt_token);
    flash_sett('ok', 'Nytt globalt cron-token generert. Oppdater Plesk Scheduled Tasks med de nye URL-ene.');
    redirect('admin/innstillinger');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && har_rolle(3) && ($_POST['handling'] ?? '') === 'opcache') {
    csrf_verifiser();
    if (function_exists('opcache_reset')) {
        opcache_reset();
        flash_sett('ok', 'OPcache tømt. Alle PHP-filer leses nå fra disk.');
    } else {
        flash_sett('feil', 'opcache_reset() er ikke tilgjengelig på denne serveren.');
    }
    redirect('admin/innstillinger');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['slett_logo'])) {
    csrf_verifiser();
    foreach (['png','jpg','jpeg','gif','webp','svg'] as $e) {
        @unlink($logo_sti . 'logo.' . $e);
    }
    innstilling_sett('logo_fil', '');
    flash_sett('ok', 'Logo slettet.');
    redirect('admin/innstillinger');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_FILES['logo']['name'])) {
    csrf_verifiser();
    $fil         = $_FILES['logo'];
    $ext         = strtolower(pathinfo($fil['name'], PATHINFO_EXTENSION));
    $tillatteExt = ['png','jpg','jpeg','gif','webp','svg'];
    if ($fil['error'] !== UPLOAD_ERR_OK) {
        $logo_feil[] = 'Opplastingsfeil (kode ' . $fil['error'] . ').';
    } elseif (!in_array($ext, $tillatteExt)) {
        $logo_feil[] = 'Kun PNG, JPG, GIF, WebP eller SVG er tillatt.';
    } elseif ($fil['size'] > 2 * 1024 * 1024) {
        $logo_feil[] = 'Filen er for stor (maks 2 MB).';
    } elseif ($ext === 'svg' && (function() use ($fil): bool {
        $innhold = file_get_contents($fil['tmp_name']);
        if (stripos($innhold, '<svg') === false) return false;
        if (preg_match('/<script[\s>]/i', $innhold)) return false;
        if (preg_match('/\bon\w+\s*=/i', $innhold)) return false;
        if (preg_match('/javascript:/i', $innhold)) return false;
        return true;
    })() === false) {
        $logo_feil[] = 'SVG-filen er ugyldig eller inneholder forbudt kode (script/event-handlers).';
    } elseif ($ext !== 'svg' && !getimagesize($fil['tmp_name'])) {
        $logo_feil[] = 'Filen er ikke et gyldig bilde.';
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
            $logo_feil[] = 'Klarte ikke lagre filen. Sjekk skriverettigheter på public/img/.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'lagre_innstillinger') {
    csrf_verifiser();

    $felter = [
        'sitenavn'       => trim($_POST['sitenavn']       ?? ''),
        'slogan'         => trim($_POST['slogan']         ?? ''),
        'farge_primaer'  => trim($_POST['farge_primaer']  ?? '#1a5276'),
        'farge_aksent'   => trim($_POST['farge_aksent']   ?? '#e74c3c'),
        'farge_bakgrunn' => trim($_POST['farge_bakgrunn'] ?? '#f4f6f8'),
        'lag_a_navn'     => trim($_POST['lag_a_navn']     ?? 'Lag A'),
        'lag_b_navn'     => trim($_POST['lag_b_navn']     ?? 'Lag B'),
        'hjemmebane'     => trim($_POST['hjemmebane']     ?? ''),
        'lag_spraak'     => in_array($_POST['lag_spraak'] ?? '', ['nb','en']) ? $_POST['lag_spraak'] : 'nb',
    ];

    if (!$felter['sitenavn']) $feil[] = 'Sitenavn er påkrevd.';

    // Valider hex-farger
    foreach (['farge_primaer', 'farge_aksent', 'farge_bakgrunn'] as $f) {
        if (!preg_match('/^#[0-9a-fA-F]{3,6}$/', $felter[$f])) {
            $feil[] = "Ugyldig fargekode for «{$f}». Bruk hex-format, f.eks. #1a5276.";
        }
    }

    if (empty($feil)) {
        foreach ($felter as $k => $v) {
            innstilling_sett($k, $v);
        }
        // Oppdater sesjonsspråk slik at siden umiddelbart reflekterer nytt standardspråk
        if (!($_SESSION['bruker']['spraak_tilpasset'] ?? 0)) {
            $_SESSION['bruker']['spraak'] = $felter['lag_spraak'];
        }
        flash_sett('ok', 'Innstillinger lagret.');
        redirect('admin/innstillinger');
    }
}

$vedlikehold_aktiv = file_exists(__DIR__ . '/../../data/.maintenance');
$aktiv_lag_data    = aktiv_lag();
$logo_url_now      = logo_url();

// Hent alle lag for dropdown (superadmin)
$alle_lag_liste = [];
if (har_rolle(3)) {
    $al = db()->query('SELECT id, navn, slug FROM lag WHERE aktiv = 1 ORDER BY navn');
    $alle_lag_liste = $al->fetchAll();
}

$sidetittel = 'Innstillinger';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <h1>Innstillinger</h1>

            <?php if (har_rolle(3)): ?>
            <div class="melding melding--info" style="margin-bottom:1rem;display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
                <span><?= h(t('innstillinger_for_lag', ['lag' => $aktiv_lag_data['navn'] ?? '?'])) ?></span>
                <?php if (count($alle_lag_liste) > 1): ?>
                <select style="padding:0.3rem 0.5rem;border:1px solid var(--gra-300);border-radius:4px;font-size:0.875rem"
                        onchange="location.href=this.value">
                    <?php foreach ($alle_lag_liste as $l):
                        $url = rtrim(APP_URL, '/') . '/' . h($l['slug']) . '/admin/innstillinger';
                    ?>
                    <option value="<?= $url ?>" <?= ($aktiv_lag_data['id'] ?? 0) == $l['id'] ? 'selected' : '' ?>>
                        <?= h($l['navn']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (har_rolle(3)): ?>
            <div class="kort" style="margin-bottom:var(--gap-l);border-left:4px solid <?= $vedlikehold_aktiv ? '#b91c1c' : '#15803d' ?>;">
                <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;">
                    <div>
                        <strong>Driftsstatus:</strong>
                        <?php if ($vedlikehold_aktiv): ?>
                            <span style="color:#b91c1c;font-weight:600;">På pause</span>
                            <div style="color:#666;font-size:0.8125rem;margin-top:0.25rem;">
                                Kun administratorer har tilgang. Andre brukere ser en vedlikeholdsside (HTTP 503).
                            </div>
                        <?php else: ?>
                            <span style="color:#15803d;font-weight:600;">Aktiv</span>
                            <div style="color:#666;font-size:0.8125rem;margin-top:0.25rem;">
                                Alle brukere har tilgang til tjenesten.
                            </div>
                        <?php endif; ?>
                    </div>
                    <form method="POST"
                          onsubmit="return confirm('<?= $vedlikehold_aktiv
                              ? 'Gjenåpne tjenesten for alle brukere?'
                              : 'Sett tjenesten på pause? Andre brukere mister tilgang umiddelbart.' ?>')">
                        <?= csrf_felt() ?>
                        <input type="hidden" name="handling" value="<?= $vedlikehold_aktiv ? 'vedlikehold-deaktiver' : 'vedlikehold-aktiver' ?>">
                        <button type="submit" class="knapp <?= $vedlikehold_aktiv ? 'knapp--primaer' : 'knapp--sekunder' ?>">
                            <?= $vedlikehold_aktiv ? 'Gjenåpne tjenesten' : 'Sett på pause' ?>
                        </button>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($feil)): ?>
                <div class="melding melding--feil">
                    <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="kort">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="lagre_innstillinger">

                <h2>Nettsted</h2>
                <div class="felt">
                    <label for="sitenavn">Sitenavn *</label>
                    <input type="text" id="sitenavn" name="sitenavn"
                           value="<?= h($_POST['sitenavn'] ?? innstilling('sitenavn', 'Hockey-app')) ?>">
                    <div class="hint">Vises i toppmeny og nettleserfane for dette laget.</div>
                </div>
                <div class="felt">
                    <label for="slogan">Slogan</label>
                    <input type="text" id="slogan" name="slogan"
                           value="<?= h($_POST['slogan'] ?? innstilling('slogan', '')) ?>">
                    <div class="hint">Kort undertittel som vises ved siden av logoen.</div>
                </div>

                <h2 style="margin-top:1.5rem">Lag</h2>
                <div class="felt-rad">
                    <div class="felt">
                        <label for="lag_a_navn">Lag A – navn</label>
                        <input type="text" id="lag_a_navn" name="lag_a_navn"
                               value="<?= h($_POST['lag_a_navn'] ?? innstilling('lag_a_navn', 'Lag A')) ?>">
                        <div class="hint">Brukes som standard lagnavn i rekke-editoren.</div>
                    </div>
                    <div class="felt">
                        <label for="lag_b_navn">Lag B – navn</label>
                        <input type="text" id="lag_b_navn" name="lag_b_navn"
                               value="<?= h($_POST['lag_b_navn'] ?? innstilling('lag_b_navn', 'Lag B')) ?>">
                    </div>
                    <div class="felt">
                        <label for="hjemmebane">Hjemmebane (stedsnavn)</label>
                        <input type="text" id="hjemmebane" name="hjemmebane"
                               value="<?= h($_POST['hjemmebane'] ?? innstilling('hjemmebane', '')) ?>"
                               placeholder="f.eks. Sportssenteret">
                        <div class="hint">Brukes for automatisk å gjenkjenne bortekamper ved import fra Spond. Aktiviteter på et annet sted enn dette foreslås som «kamp».</div>
                    </div>
                    <div class="felt">
                        <label for="lag_spraak">Standardspråk</label>
                        <select id="lag_spraak" name="lag_spraak">
                            <?php $cur = $_POST['lag_spraak'] ?? innstilling('lag_spraak', 'nb'); ?>
                            <option value="nb" <?= $cur === 'nb' ? 'selected' : '' ?>>Norsk bokmål</option>
                            <option value="en" <?= $cur === 'en' ? 'selected' : '' ?>>English</option>
                        </select>
                        <div class="hint">Brukes for nye brukere som ikke har valgt språk selv.</div>
                    </div>
                </div>

                <h2 style="margin-top:1.5rem">Farger</h2>
                <div class="felt-rad">
                    <?php
                    $farger = [
                        'farge_primaer'  => ['Primærfarge', '#1a5276'],
                        'farge_aksent'   => ['Aksentfarge', '#e74c3c'],
                        'farge_bakgrunn' => ['Bakgrunnsfarge', '#f4f6f8'],
                    ];
                    foreach ($farger as $key => [$etikett, $standard]): ?>
                    <div class="felt">
                        <label for="<?= $key ?>"><?= $etikett ?></label>
                        <div style="display:flex;gap:0.5rem;align-items:center">
                            <input type="color" id="<?= $key ?>_farge"
                                   value="<?= h($_POST[$key] ?? innstilling($key, $standard)) ?>"
                                   oninput="document.getElementById('<?= $key ?>').value = this.value"
                                   style="height:2.5rem;width:3rem;cursor:pointer;border:1px solid var(--gra-200);border-radius:4px">
                            <input type="text" id="<?= $key ?>" name="<?= $key ?>"
                                   value="<?= h($_POST[$key] ?? innstilling($key, $standard)) ?>"
                                   oninput="document.getElementById('<?= $key ?>_farge').value = this.value"
                                   style="width:120px">
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="knapp-rad">
                    <button type="submit" class="knapp knapp--primaer">Lagre innstillinger</button>
                </div>
            </form>

            <div class="kort" style="margin-top:var(--gap-l)">
                <h2 style="font-size:1rem;font-weight:600;margin-bottom:0.75rem">Logo</h2>
                <?php if (!empty($logo_feil)): ?>
                    <div class="melding melding--feil" style="margin-bottom:1rem">
                        <?php foreach ($logo_feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div style="margin-bottom:1rem">
                    <?php if ($logo_url_now): ?>
                        <img src="<?= h($logo_url_now) ?>" alt="Logo" class="logo-forhandsvisning">
                        <form method="POST" style="margin-top:0.75rem">
                            <?= csrf_felt() ?>
                            <button type="submit" name="slett_logo" value="1" class="knapp knapp--fare knapp--liten"
                                    data-slett-bekreft="Vil du slette logoen?">Slett logo</button>
                        </form>
                    <?php else: ?>
                        <p style="color:var(--gra-500)">Ingen logo lastet opp.</p>
                    <?php endif; ?>
                </div>
                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_felt() ?>
                    <p class="hint" style="margin-bottom:0.75rem">PNG, JPG, GIF, WebP eller SVG. Maks 2 MB. Vises i toppmeny og som favicon.</p>
                    <div class="felt">
                        <label for="logo">Velg bildefil</label>
                        <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/gif,image/webp,image/svg+xml">
                    </div>
                    <div class="knapp-rad">
                        <button type="submit" class="knapp knapp--primaer">Last opp logo</button>
                    </div>
                </form>
            </div>

            <?php if (har_rolle(3)): ?>
            <form method="POST" class="kort" style="margin-top:var(--gap-l)">
                <?= csrf_felt() ?>
                <input type="hidden" name="handling" value="lagre_globale">
                <h2 style="margin-bottom:0.75rem">App-navn (globalt)</h2>
                <div class="felt">
                    <label for="app_navn">App-navn</label>
                    <input type="text" id="app_navn" name="app_navn"
                           value="<?= h(innstilling_global('app_navn', '')) ?>">
                    <div class="hint">Vises i footer og gjelder alle lag. Uavhengig av hva det enkelte lag heter.</div>
                </div>
                <div class="knapp-rad">
                    <button type="submit" class="knapp knapp--primaer">Lagre app-navn</button>
                </div>
            </form>
            <?php endif; ?>

            <?php if (har_rolle(3)): ?>
            <?php
            $cron_token = innstilling_global('cron_token', '');
            $base_url   = rtrim(APP_URL, '/');
            ?>
            <div class="kort" style="margin-top:var(--gap-l)">
                <h2 style="font-size:1rem;font-weight:600;margin-bottom:0.5rem">Automatisering (cron) — alle lag</h2>
                <p style="font-size:0.9rem;color:var(--gra-600);margin-bottom:1rem">
                    Én global cron-jobb dekker alle lag automatisk — også lag som legges til senere. Legg URL-ene inn i Plesk Scheduled Tasks (eller cron-job.org).
                </p>
                <?php if ($cron_token): ?>
                <div class="felt" style="margin-bottom:1rem">
                    <label>Spond auto-import — alle lag (daglig kl. 07:00)</label>
                    <div style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap">
                        <input type="text" readonly
                               value="<?= h("{$base_url}/api/spond-cron?token={$cron_token}") ?>"
                               style="flex:1 1 320px;font-family:var(--font-mono);font-size:0.78rem;background:var(--gra-50)"
                               onclick="this.select()">
                        <button type="button" class="knapp knapp--sekunder knapp--liten"
                                onclick="navigator.clipboard.writeText(this.previousElementSibling.value).then(()=>{this.textContent='✓ Kopiert';setTimeout(()=>{this.textContent='Kopier'},2000)})">Kopier</button>
                    </div>
                    <div class="hint">Importerer Spond-hendelser for alle lag med Spond konfigurert. Lag uten Spond-oppsett hoppes over.</div>
                </div>
                <div class="felt" style="margin-bottom:1rem">
                    <label>Rekke-generering — alle lag (hvert kvarter)</label>
                    <div style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap">
                        <input type="text" readonly
                               value="<?= h("{$base_url}/api/rekker-cron?token={$cron_token}&timer_forut=1") ?>"
                               style="flex:1 1 320px;font-family:var(--font-mono);font-size:0.78rem;background:var(--gra-50)"
                               onclick="this.select()">
                        <button type="button" class="knapp knapp--sekunder knapp--liten"
                                onclick="navigator.clipboard.writeText(this.previousElementSibling.value).then(()=>{this.textContent='✓ Kopiert';setTimeout(()=>{this.textContent='Kopier'},2000)})">Kopier</button>
                    </div>
                    <div class="hint">Genererer rekker for treninger som starter innen <code>timer_forut</code> timer. Juster ved behov, f.eks. <code>timer_forut=24</code> for én dag i forveien.</div>
                </div>
                <?php else: ?>
                <p style="color:var(--gra-500);font-size:0.875rem;margin-bottom:1rem">Ingen cron-token generert ennå.</p>
                <?php endif; ?>
                <form method="POST" style="display:inline">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="generer_cron_token">
                    <button type="submit" class="knapp knapp--sekunder"
                            onclick="return confirm('<?= $cron_token ? 'Generere nytt token? Eksisterende cron-jobber slutter å virke og må oppdateres med ny URL.' : 'Generer cron-token?' ?>')">
                        <?= $cron_token ? 'Rull token' : 'Generer token' ?>
                    </button>
                </form>
            </div>

            <div class="kort" style="margin-top:var(--gap-l)">
                <h2 style="font-size:1rem;font-weight:600;margin-bottom:0.5rem">Serverkasse</h2>
                <p style="font-size:0.9rem;color:var(--gra-600);margin-bottom:1rem">
                    Trengs vanligvis ikke. Nye filer oppdages av seg selv etter noen sekunder. Bruk knappen bare hvis endringer likevel ikke vises.
                </p>
                <form method="POST">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="opcache">
                    <button type="submit" class="knapp knapp--sekunder">Tøm OPcache</button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
