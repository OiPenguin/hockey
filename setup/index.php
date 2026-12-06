<?php
declare(strict_types=1);

// Blokker tilgang etter ferdig installasjon
if (file_exists(__DIR__ . '/setup.lock')) {
    http_response_code(403);
    die('Installasjonen er allerede gjennomført. Slett setup/setup.lock for å kjøre på nytt.');
}

session_start();

define('SETUP_VERSJON', '0.3.0');

$steg = (int)($_POST['steg'] ?? 1);
$feil = [];

// ─── Hjelpefunksjoner ────────────────────────────────────────────────────────

function kjor_sql_sqlite(SQLite3 $db, string $sql_fil): bool {
    $sql = file_get_contents($sql_fil);
    if ($sql === false) return false;
    $linjer = explode("\n", $sql);
    $ren = '';
    foreach ($linjer as $linje) {
        $trimmet = ltrim($linje);
        if (str_starts_with($trimmet, '--')) continue;
        $ren .= $linje . "\n";
    }
    $setninger = preg_split('/;\s*(?:\r?\n|$)/m', $ren);
    try {
        foreach ($setninger as $s) {
            $s = trim($s);
            if ($s !== '') $db->exec($s);
        }
        return true;
    } catch (Exception $e) {
        error_log('install.sql feil: ' . $e->getMessage());
        return false;
    }
}

function skriv_config(string $db_sti): bool {
    $rot    = dirname(__DIR__);
    $secret = bin2hex(random_bytes(32));
    $innhold = "<?php\n"
        . "// Generert av installasjonsveileder " . date('d.m.Y H:i') . "\n"
        . "// Ikke commit denne filen til git!\n\n"
        . "define('DB_PATH',    " . var_export($db_sti, true) . ");\n"
        . "define('APP_URL',    'https://lak.kvisle.no/hockey');\n"
        . "define('APP_BASE',   '/hockey');\n"
        . "define('APP_SECRET', " . var_export($secret, true) . ");\n"
        . "define('SESJON_NAVN', 'HOCKEY_SID');\n"
        . "define('DEBUG_MODUS', false);\n\n"
        . "date_default_timezone_set('Europe/Oslo');\n";
    return file_put_contents($rot . '/config.php', $innhold) !== false;
}

// ─── POST-håndtering ─────────────────────────────────────────────────────────

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($steg === 2) {
        $navn     = trim($_POST['navn']    ?? '');
        $epost    = strtolower(trim($_POST['epost'] ?? ''));
        $passord  = $_POST['passord']      ?? '';
        $passord2 = $_POST['passord2']     ?? '';
        $sitenavn = trim($_POST['sitenavn'] ?? 'Hockey-app');

        if (!$navn)                                       $feil[] = 'Navn er påkrevd.';
        if (!filter_var($epost, FILTER_VALIDATE_EMAIL))   $feil[] = 'Ugyldig e-postadresse.';
        if (strlen($passord) < 10)                        $feil[] = 'Passordet må være minst 10 tegn.';
        if ($passord !== $passord2)                       $feil[] = 'Passordene er ikke like.';
        if (!$sitenavn)                                   $feil[] = 'Sitenavn er påkrevd.';

        if (empty($feil)) {
            $rot    = dirname(__DIR__);
            $db_sti = $rot . '/data/hockey.sqlite';

            // Opprett data/-mappen om nødvendig
            if (!is_dir($rot . '/data')) {
                if (!mkdir($rot . '/data', 0755, true)) {
                    $feil[] = 'Klarte ikke opprette data/-mappen. Sjekk skriverettigheter.';
                }
            }

            if (empty($feil) && !is_writable($rot . '/data')) {
                $feil[] = 'data/-mappen er ikke skrivbar.';
            }

            if (empty($feil)) {
                try {
                    $db = new SQLite3($db_sti);
                    $db->enableExceptions(true);
                    $db->exec('PRAGMA foreign_keys = ON');
                    $db->exec('PRAGMA journal_mode = WAL');
                } catch (Exception $e) {
                    $feil[] = 'Klarte ikke opprette SQLite-databasen: ' . $e->getMessage();
                }
            }

            if (empty($feil)) {
                if (!kjor_sql_sqlite($db, __DIR__ . '/install.sql')) {
                    $feil[] = 'Klarte ikke opprette databasetabeller. Sjekk at install.sql finnes og er korrekt.';
                }
            }

            if (empty($feil)) {
                $hash = password_hash($passord, PASSWORD_BCRYPT);
                try {
                    $stmt = $db->prepare(
                        'INSERT INTO brukere (navn, epost, passord_hash, rolle) VALUES (?, ?, ?, 3)
                         ON CONFLICT(epost) DO UPDATE SET navn = excluded.navn, passord_hash = excluded.passord_hash, rolle = 3'
                    );
                    $stmt->bindValue(1, $navn, SQLITE3_TEXT);
                    $stmt->bindValue(2, $epost, SQLITE3_TEXT);
                    $stmt->bindValue(3, $hash, SQLITE3_TEXT);
                    $stmt->execute();

                    $stmt2 = $db->prepare(
                        "INSERT INTO innstillinger (nokkel, verdi) VALUES ('sitenavn', ?)
                         ON CONFLICT(nokkel) DO UPDATE SET verdi = excluded.verdi"
                    );
                    $stmt2->bindValue(1, $sitenavn, SQLITE3_TEXT);
                    $stmt2->execute();
                } catch (Exception $e) {
                    $feil[] = 'Klarte ikke opprette bruker: ' . $e->getMessage();
                }
            }

            if (empty($feil)) {
                if (!skriv_config($db_sti)) {
                    $feil[] = 'Klarte ikke skrive config.php. Sjekk at rotmappen er skrivbar.';
                }
            }

            if (empty($feil)) {
                file_put_contents(__DIR__ . '/setup.lock', date('Y-m-d H:i:s'));
                session_destroy();
                $steg = 3;
            }
        }
    }
}

?><!DOCTYPE html>
<html lang="nb">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Installasjon – Hockey-app</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: system-ui, sans-serif; background: #f4f6f8; color: #1a1a2e; padding: 2rem 1rem; }
        .oppsett { max-width: 540px; margin: 0 auto; }
        .oppsett__tittel { font-size: 1.6rem; font-weight: 700; margin-bottom: 0.25rem; color: #1a5276; }
        .oppsett__undertittel { color: #666; margin-bottom: 2rem; font-size: 0.95rem; }
        .steg-indikator { display: flex; gap: 0.5rem; margin-bottom: 2rem; }
        .steg-indikator__punkt { width: 2rem; height: 2rem; border-radius: 50%; background: #ddd; display: flex; align-items: center; justify-content: center; font-size: 0.85rem; font-weight: 600; }
        .steg-indikator__punkt--aktiv { background: #1a5276; color: #fff; }
        .steg-indikator__punkt--ferdig { background: #1a7a4a; color: #fff; }
        .kort { background: #fff; border-radius: 8px; padding: 2rem; box-shadow: 0 1px 4px rgba(0,0,0,0.08); }
        .felt { margin-bottom: 1.25rem; }
        .felt label { display: block; font-weight: 600; margin-bottom: 0.4rem; font-size: 0.9rem; }
        .felt input[type=text], .felt input[type=email], .felt input[type=password] {
            width: 100%; padding: 0.6rem 0.8rem; border: 1px solid #ccc; border-radius: 5px; font-size: 1rem; }
        .felt input:focus { outline: 2px solid #1a5276; border-color: #1a5276; }
        .felt .hint { font-size: 0.8rem; color: #888; margin-top: 0.3rem; }
        .passord-rad { display: flex; gap: 0.4rem; align-items: center; }
        .passord-rad input { flex: 1; }
        .vis-btn { background: none; border: 1px solid #ccc; border-radius: 5px; padding: 0.5rem 0.7rem; cursor: pointer; font-size: 1rem; }
        .feil-boks { background: #fdf0f0; border: 1px solid #e0a0a0; border-radius: 5px; padding: 1rem; margin-bottom: 1.5rem; color: #c0392b; }
        .feil-boks ul { margin: 0.5rem 0 0 1.2rem; }
        .knapp { display: inline-block; background: #1a5276; color: #fff; padding: 0.7rem 1.5rem; border: none; border-radius: 5px; font-size: 1rem; cursor: pointer; text-decoration: none; }
        .knapp:hover { background: #154360; }
        .knapp--gronn { background: #1a7a4a; }
        .knapp--gronn:hover { background: #145a35; }
        h2 { font-size: 1.1rem; margin-bottom: 1.25rem; color: #1a5276; }
        .sjekk-liste { list-style: none; }
        .sjekk-liste li { padding: 0.4rem 0; display: flex; gap: 0.6rem; align-items: center; }
        .ok { color: #1a7a4a; font-weight: 700; }
        .nei { color: #c0392b; font-weight: 700; }
        .ferdig-boks { text-align: center; padding: 2rem 0; }
        .ferdig-boks .ikon { font-size: 3rem; margin-bottom: 1rem; }
        .ferdig-boks p { margin: 0.5rem 0; color: #555; }
        hr { border: none; border-top: 1px solid #eee; margin: 1.25rem 0; }
    </style>
</head>
<body>
<div class="oppsett">
    <div class="oppsett__tittel">Hockey-app</div>
    <div class="oppsett__undertittel">Installasjonsveileder v<?= SETUP_VERSJON ?></div>

    <div class="steg-indikator">
        <?php for ($i = 1; $i <= 2; $i++): ?>
            <div class="steg-indikator__punkt <?= $i < $steg ? 'steg-indikator__punkt--ferdig' : ($i === $steg ? 'steg-indikator__punkt--aktiv' : '') ?>">
                <?= $i ?>
            </div>
        <?php endfor; ?>
    </div>

    <?php if (!empty($feil)): ?>
        <div class="feil-boks">
            <strong>Feil:</strong>
            <ul><?php foreach ($feil as $f): ?><li><?= htmlspecialchars($f) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <div class="kort">

        <?php if ($steg === 1): ?>
            <?php
            $rot     = dirname(__DIR__);
            $php_ok  = version_compare(PHP_VERSION, '8.0.0', '>=');
            $pdo_ok  = extension_loaded('pdo_sqlite');
            $rot_ok  = is_writable($rot);
            $data_ok = is_dir($rot . '/data') ? is_writable($rot . '/data') : is_writable($rot);
            $lock_ok = is_writable(__DIR__);
            $alt_ok  = $php_ok && $pdo_ok && $rot_ok && $lock_ok;
            ?>
            <h2>Steg 1 – Systemsjekk</h2>
            <ul class="sjekk-liste">
                <li><span class="<?= $php_ok ? 'ok' : 'nei' ?>"><?= $php_ok ? '✔' : '✘' ?></span> PHP <?= PHP_VERSION ?> (krever 8.0+)</li>
                <li><span class="<?= $pdo_ok ? 'ok' : 'nei' ?>"><?= $pdo_ok ? '✔' : '✘' ?></span> PDO SQLite-utvidelse</li>
                <li><span class="<?= $rot_ok ? 'ok' : 'nei' ?>"><?= $rot_ok ? '✔' : '✘' ?></span> Rotmappe er skrivbar (config.php)</li>
                <li><span class="<?= $data_ok ? 'ok' : 'nei' ?>"><?= $data_ok ? '✔' : '✘' ?></span> data/-mappen er tilgjengelig</li>
                <li><span class="<?= $lock_ok ? 'ok' : 'nei' ?>"><?= $lock_ok ? '✔' : '✘' ?></span> setup/-mappen er skrivbar (setup.lock)</li>
            </ul>
            <br>
            <?php if ($alt_ok): ?>
                <form method="POST">
                    <input type="hidden" name="steg" value="2">
                    <button class="knapp" type="submit">Neste →</button>
                </form>
            <?php else: ?>
                <p style="color:#c0392b">Rett opp feilene over og oppdater siden.</p>
            <?php endif; ?>

        <?php elseif ($steg === 2): ?>
            <h2>Steg 2 – Superadmin og sitenavn</h2>
            <form method="POST">
                <input type="hidden" name="steg" value="2">
                <div class="felt">
                    <label>Navn</label>
                    <input type="text" name="navn" value="<?= htmlspecialchars($_POST['navn'] ?? '') ?>" autocomplete="name">
                </div>
                <div class="felt">
                    <label>E-postadresse</label>
                    <input type="email" name="epost" value="<?= htmlspecialchars($_POST['epost'] ?? '') ?>" autocomplete="email">
                </div>
                <div class="felt">
                    <label>Passord</label>
                    <div class="passord-rad">
                        <input type="password" id="passord" name="passord" autocomplete="new-password">
                        <button type="button" class="vis-btn" onclick="vekslePassord('passord',this)" aria-label="Vis passord">&#128065;</button>
                    </div>
                    <div class="hint">Minst 10 tegn</div>
                </div>
                <div class="felt">
                    <label>Gjenta passord</label>
                    <div class="passord-rad">
                        <input type="password" id="passord2" name="passord2" autocomplete="new-password">
                        <button type="button" class="vis-btn" onclick="vekslePassord('passord2',this)" aria-label="Vis passord">&#128065;</button>
                    </div>
                </div>
                <hr>
                <div class="felt">
                    <label>Sitenavn</label>
                    <input type="text" name="sitenavn" value="<?= htmlspecialchars($_POST['sitenavn'] ?? 'Hockey-app') ?>">
                    <div class="hint">Vises i toppmeny. Kan endres fra adminpanelet.</div>
                </div>
                <button class="knapp knapp--gronn" type="submit">Installer →</button>
            </form>

        <?php elseif ($steg === 3): ?>
            <div class="ferdig-boks">
                <div class="ikon">&#127944;</div>
                <h2>Installasjon fullført!</h2>
                <p>Databasen er opprettet og superadmin-kontoen er klar.</p>
                <p>Logg inn og sett opp appen fra adminpanelet.</p>
                <br>
                <a href="/hockey/logg-inn" class="knapp knapp--gronn">Gå til innlogging →</a>
            </div>
        <?php endif; ?>

    </div>
</div>
<script>
function vekslePassord(id, knapp) {
    var felt = document.getElementById(id);
    if (felt.type === 'password') { felt.type = 'text'; knapp.innerHTML = '&#128584;'; }
    else { felt.type = 'password'; knapp.innerHTML = '&#128065;'; }
}
</script>
</body>
</html>
