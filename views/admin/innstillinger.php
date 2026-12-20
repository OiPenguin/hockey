<?php
declare(strict_types=1);
krev_rolle(3);

$pdo  = db();
$feil = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['handling'] ?? '', ['vedlikehold-aktiver', 'vedlikehold-deaktiver'])) {
    csrf_verifiser();
    $fil = __DIR__ . '/../../data/.maintenance';
    if ($_POST['handling'] === 'vedlikehold-aktiver') {
        file_put_contents($fil, date('c'));
    } else {
        if (file_exists($fil)) unlink($fil);
    }
    redirect('admin/innstillinger');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'generer_cron_token') {
    csrf_verifiser();
    $nytt_token = bin2hex(random_bytes(16));
    innstilling_sett('cron_token', $nytt_token);
    flash_sett('ok', 'Nytt cron-token generert. Oppdater eventuelle cron-job.org-oppgaver med den nye URL-en.');
    redirect('admin/innstillinger');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['handling'] ?? '') === 'opcache') {
    csrf_verifiser();
    if (function_exists('opcache_reset')) {
        opcache_reset();
        flash_sett('ok', 'OPcache tømt. Alle PHP-filer leses nå fra disk.');
    } else {
        flash_sett('feil', 'opcache_reset() er ikke tilgjengelig på denne serveren.');
    }
    redirect('admin/innstillinger');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifiser();

    $felter = [
        'sitenavn'       => trim($_POST['sitenavn']       ?? ''),
        'slogan'         => trim($_POST['slogan']         ?? ''),
        'farge_primaer'  => trim($_POST['farge_primaer']  ?? '#1a5276'),
        'farge_aksent'   => trim($_POST['farge_aksent']   ?? '#e74c3c'),
        'farge_bakgrunn' => trim($_POST['farge_bakgrunn'] ?? '#f4f6f8'),
        'lag_a_navn'     => trim($_POST['lag_a_navn']     ?? 'Lag A'),
        'lag_b_navn'     => trim($_POST['lag_b_navn']     ?? 'Lag B'),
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
        flash_sett('ok', 'Innstillinger lagret.');
        redirect('admin/innstillinger');
    }
}

$vedlikehold_aktiv = file_exists(__DIR__ . '/../../data/.maintenance');

$sidetittel = 'Innstillinger';
require __DIR__ . '/../../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">
        <?php require __DIR__ . '/sidemeny.php'; ?>
        <div>
            <h1>Innstillinger</h1>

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

            <?php if (!empty($feil)): ?>
                <div class="melding melding--feil">
                    <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="kort">
                <?= csrf_felt() ?>

                <h2>Nettsted</h2>
                <div class="felt">
                    <label for="sitenavn">Sitenavn *</label>
                    <input type="text" id="sitenavn" name="sitenavn"
                           value="<?= h($_POST['sitenavn'] ?? innstilling('sitenavn', 'Hockey-app')) ?>">
                    <div class="hint">Vises i toppmeny, nettleserfane og footer.</div>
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

            <?php
            $cron_token = innstilling('cron_token', '');
            $lag_slug   = aktiv_lag()['slug'] ?? '';
            $base_url   = rtrim(APP_URL, '/') . '/' . $lag_slug;
            ?>
            <div class="kort" style="margin-top:var(--gap-l)">
                <h2 style="font-size:1rem;font-weight:600;margin-bottom:0.5rem">Automatisering (cron)</h2>
                <p style="font-size:0.9rem;color:var(--gra-600);margin-bottom:1rem">
                    Generer et token for å aktivere automatisk Spond-import og rekke-generering via cron-job.org.
                </p>
                <?php if ($cron_token): ?>
                <div class="felt" style="margin-bottom:1rem">
                    <label>Spond auto-import (Spond → treninger)</label>
                    <div style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap">
                        <input type="text" readonly
                               value="<?= h("{$base_url}/api/spond-cron?token={$cron_token}") ?>"
                               style="flex:1 1 320px;font-family:var(--font-mono);font-size:0.78rem;background:var(--gra-50)"
                               onclick="this.select()">
                        <button type="button" class="knapp knapp--sekunder knapp--liten"
                                onclick="navigator.clipboard.writeText(this.previousElementSibling.value).then(()=>{this.textContent='✓ Kopiert';setTimeout(()=>{this.textContent='Kopier'},2000)})">Kopier</button>
                    </div>
                    <div class="hint">Kjøres daglig, f.eks. kl. 07:00. Importerer Spond-hendelser automatisk som treninger.</div>
                </div>
                <div class="felt" style="margin-bottom:1rem">
                    <label>Automatisk rekke-generering</label>
                    <div style="display:flex;gap:0.5rem;align-items:center;flex-wrap:wrap">
                        <input type="text" readonly
                               value="<?= h("{$base_url}/api/rekker-cron?token={$cron_token}&timer_forut=1") ?>"
                               style="flex:1 1 320px;font-family:var(--font-mono);font-size:0.78rem;background:var(--gra-50)"
                               onclick="this.select()">
                        <button type="button" class="knapp knapp--sekunder knapp--liten"
                                onclick="navigator.clipboard.writeText(this.previousElementSibling.value).then(()=>{this.textContent='✓ Kopiert';setTimeout(()=>{this.textContent='Kopier'},2000)})">Kopier</button>
                    </div>
                    <div class="hint">Kjøres hvert minutt eller hvert kvarter. Genererer rekker for treninger som starter innen <code>timer_forut</code> timer (her: 1 time). Bruk f.eks. <code>timer_forut=24</code> for én dag i forveien.</div>
                </div>
                <?php else: ?>
                <p style="color:var(--gra-500);font-size:0.875rem;margin-bottom:1rem">Ingen cron-token generert ennå.</p>
                <?php endif; ?>
                <form method="POST" style="display:inline">
                    <?= csrf_felt() ?>
                    <input type="hidden" name="handling" value="generer_cron_token">
                    <button type="submit" class="knapp knapp--sekunder"
                            onclick="return confirm('<?= $cron_token ? 'Generere nytt token? Eksisterende cron-job.org-oppgaver slutter å virke og må oppdateres.' : 'Generer cron-token?' ?>')">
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
        </div>
    </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
