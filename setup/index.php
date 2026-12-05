<?php
declare(strict_types=1);

// MIDLERTIDIG DIAGNOSE - fjernes etter feilsøking
if (isset($_GET['diag'])) {
    echo '<pre style="font:14px monospace;padding:1rem">';
    echo 'PHP-versjon: ' . PHP_VERSION . "\n";
    echo 'PHP-bruker: ' . get_current_user() . "\n";
    echo 'posix_getpwuid: ' . (function_exists('posix_getpwuid') ? posix_getpwuid(posix_geteuid())['name'] : 'n/a') . "\n";
    echo '__DIR__: ' . __DIR__ . "\n";
    echo 'Rotmappe: ' . dirname(__DIR__) . "\n\n";
    $rot = dirname(__DIR__);
    echo 'config.php fins: ' . (file_exists($rot . '/config.php') ? 'JA' : 'NEI') . "\n";
    echo 'setup.lock fins: ' . (file_exists(__DIR__ . '/setup.lock') ? 'JA' : 'NEI') . "\n";
    echo 'db-test.php fins: ' . (file_exists($rot . '/db-test.php') ? 'JA' : 'NEI') . "\n";
    echo 'version.php innhold: ' . file_get_contents($rot . '/version.php') . "\n";
    echo "\nFiler i rotmappen:\n";
    foreach (scandir($rot) as $f) { if ($f[0] !== '.') echo "  $f\n"; }
    echo "\nMySQL-test 127.0.0.1:\n";
    try {
        $p = new PDO('mysql:host=127.0.0.1;port=3306;dbname=hockey;charset=utf8mb4','kuffokex-hockey','UMU9EGl6',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        echo "  SUKSESS\n";
    } catch (PDOException $e) { echo "  FEIL: " . $e->getMessage() . "\n"; }
    echo "\nMySQL-test localhost:\n";
    try {
        $p = new PDO('mysql:host=localhost;port=3306;dbname=hockey;charset=utf8mb4','kuffokex-hockey','UMU9EGl6',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        echo "  SUKSESS\n";
    } catch (PDOException $e) { echo "  FEIL: " . $e->getMessage() . "\n"; }
    echo '</pre>';
    exit;
}

// Blokker tilgang etter ferdig installasjon
if (file_exists(__DIR__ . '/setup.lock')) {
    http_response_code(403);
    die('Installasjonen er allerede gjennomført. Slett setup/setup.lock for å kjøre på nytt (OBS: dette er ikke anbefalt).');
}

session_start();
error_reporting(E_ALL);
ini_set('display_errors', '1');

define('SETUP_VERSJON', '0.1.0');

$steg    = (int)($_POST['steg'] ?? $_GET['steg'] ?? 1);
$feil    = [];
$melding = '';

// ─── Hjelpefunksjoner ────────────────────────────────────────────────────────

function test_db(string $host, string $port, string $navn, string $bruker, string $passord, string &$pdo_feil = ''): ?PDO {
    $hosts = [$host];
    // CageFS blokkerer av og til Unix-socket (localhost) – prøv TCP automatisk
    if ($host === 'localhost') {
        $hosts[] = '127.0.0.1';
    }
    foreach ($hosts as $h) {
        try {
            $pdo = new PDO(
                "mysql:host={$h};port={$port};dbname={$navn};charset=utf8mb4",
                $bruker,
                $passord,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
            $pdo_feil = '';
            return $pdo;
        } catch (PDOException $e) {
            $pdo_feil = "[{$h}] " . $e->getMessage();
        }
    }
    return null;
}

function kjor_sql(PDO $pdo, string $sql_fil): bool {
    $sql = file_get_contents($sql_fil);
    if ($sql === false) return false;
    // Del opp på semikolon, utfør setning for setning
    $setninger = array_filter(array_map('trim', explode(';', $sql)));
    try {
        foreach ($setninger as $s) {
            if ($s !== '') $pdo->exec($s);
        }
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

function skriv_config(array $data): bool {
    $rot    = dirname(__DIR__);
    $secret = bin2hex(random_bytes(32));
    $innhold = "<?php\n"
        . "// Generert av installasjonsveileder " . date('d.m.Y H:i') . "\n"
        . "// Ikke commit denne filen til git!\n\n"
        . "define('DB_HOST',   " . var_export($data['db_host'],   true) . ");\n"
        . "define('DB_PORT',   " . var_export($data['db_port'],   true) . ");\n"
        . "define('DB_NAME',   " . var_export($data['db_navn'],   true) . ");\n"
        . "define('DB_USER',   " . var_export($data['db_bruker'], true) . ");\n"
        . "define('DB_PASS',   " . var_export($data['db_pass'],   true) . ");\n\n"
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
        // Test databasetilkobling
        $db_host   = trim($_POST['db_host']   ?? 'localhost');
        $db_port   = trim($_POST['db_port']   ?? '3306');
        $db_navn   = trim($_POST['db_navn']   ?? '');
        $db_bruker = trim($_POST['db_bruker'] ?? '');
        $db_pass   = $_POST['db_pass'] ?? '';

        if (!$db_navn || !$db_bruker) {
            $feil[] = 'Databasenavn og brukernavn er påkrevd.';
        } else {
            $pdo_feil = '';
            $pdo = test_db($db_host, $db_port, $db_navn, $db_bruker, $db_pass, $pdo_feil);
            if (!$pdo) {
                $feil[] = 'Klarte ikke koble til databasen. Feil: ' . $pdo_feil;
            } else {
                $_SESSION['setup_db'] = compact('db_host', 'db_port', 'db_navn', 'db_bruker', 'db_pass');
                $steg = 3;
            }
        }
    }

    elseif ($steg === 3) {
        // Kjør install.sql
        if (empty($_SESSION['setup_db'])) {
            $steg = 2;
        } else {
            $d   = $_SESSION['setup_db'];
            $pdo = test_db($d['db_host'], $d['db_port'], $d['db_navn'], $d['db_bruker'], $d['db_pass']);
            if (!$pdo || !kjor_sql($pdo, __DIR__ . '/install.sql')) {
                $feil[] = 'Klarte ikke opprette databasetabeller. Sjekk at brukeren har CREATE-rettigheter.';
            } else {
                $steg = 4;
            }
        }
    }

    elseif ($steg === 4) {
        // Opprett superadmin
        $navn    = trim($_POST['navn']    ?? '');
        $epost   = strtolower(trim($_POST['epost'] ?? ''));
        $passord = $_POST['passord']      ?? '';
        $passord2 = $_POST['passord2']    ?? '';

        if (!$navn)                               $feil[] = 'Navn er påkrevd.';
        if (!filter_var($epost, FILTER_VALIDATE_EMAIL)) $feil[] = 'Ugyldig e-postadresse.';
        if (strlen($passord) < 10)                $feil[] = 'Passordet må være minst 10 tegn.';
        if ($passord !== $passord2)               $feil[] = 'Passordene er ikke like.';

        if (empty($feil)) {
            $d    = $_SESSION['setup_db'];
            $pdo  = test_db($d['db_host'], $d['db_port'], $d['db_navn'], $d['db_bruker'], $d['db_pass']);
            $hash = password_hash($passord, PASSWORD_BCRYPT);
            // Bruk eksisterende konto hvis e-posten allerede finnes
            $pdo->prepare(
                'INSERT INTO brukere (navn, epost, passord_hash, rolle) VALUES (?, ?, ?, 3)
                 ON DUPLICATE KEY UPDATE navn = VALUES(navn), passord_hash = VALUES(passord_hash), rolle = 3'
            )->execute([$navn, $epost, $hash]);
            $steg = 5;
        }
    }

    elseif ($steg === 5) {
        // Sitenavn, skriv config.php, sett setup.lock
        $sitenavn = trim($_POST['sitenavn'] ?? 'Hockey-app');
        $slogan   = trim($_POST['slogan']   ?? '');

        if (!$sitenavn) $feil[] = 'Sitenavn er påkrevd.';

        if (empty($feil)) {
            $d = $_SESSION['setup_db'];
            if (!skriv_config($d)) {
                $feil[] = 'Klarte ikke skrive config.php. Sjekk at mappen er skrivbar.';
            } else {
                // Lagre sitenavn i database
                $pdo = test_db($d['db_host'], $d['db_port'], $d['db_navn'], $d['db_bruker'], $d['db_pass']);
                $pdo->prepare("INSERT INTO innstillinger (nokkel, verdi) VALUES ('sitenavn', ?) ON DUPLICATE KEY UPDATE verdi = ?")->execute([$sitenavn, $sitenavn]);
                $pdo->prepare("INSERT INTO innstillinger (nokkel, verdi) VALUES ('slogan', ?) ON DUPLICATE KEY UPDATE verdi = ?")->execute([$slogan, $slogan]);
                // Sett setup.lock
                file_put_contents(__DIR__ . '/setup.lock', date('Y-m-d H:i:s'));
                session_destroy();
                $steg = 6;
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
        .felt input[type=text], .felt input[type=email], .felt input[type=password], .felt input[type=number] {
            width: 100%; padding: 0.6rem 0.8rem; border: 1px solid #ccc; border-radius: 5px; font-size: 1rem; }
        .felt input:focus { outline: 2px solid #1a5276; border-color: #1a5276; }
        .felt .hint { font-size: 0.8rem; color: #888; margin-top: 0.3rem; }
        .feil-boks { background: #fdf0f0; border: 1px solid #e0a0a0; border-radius: 5px; padding: 1rem; margin-bottom: 1.5rem; color: #c0392b; }
        .feil-boks ul { margin: 0.5rem 0 0 1.2rem; }
        .knapp { display: inline-block; background: #1a5276; color: #fff; padding: 0.7rem 1.5rem; border: none; border-radius: 5px; font-size: 1rem; cursor: pointer; text-decoration: none; }
        .knapp:hover { background: #154360; }
        .knapp--gronn { background: #1a7a4a; }
        .knapp--gronn:hover { background: #145a35; }
        h2 { font-size: 1.1rem; margin-bottom: 1.25rem; color: #1a5276; }
        .sjekk-liste { list-style: none; }
        .sjekk-liste li { padding: 0.4rem 0; display: flex; gap: 0.6rem; align-items: center; }
        .ok { color: #1a7a4a; }
        .nei { color: #c0392b; }
        .ferdig-boks { text-align: center; padding: 2rem 0; }
        .ferdig-boks .ikon { font-size: 3rem; margin-bottom: 1rem; }
        .ferdig-boks p { margin: 0.5rem 0; color: #555; }
    </style>
</head>
<body>
<div class="oppsett">
    <div class="oppsett__tittel">Hockey-app</div>
    <div class="oppsett__undertittel">Installasjonsveileder v<?= SETUP_VERSJON ?></div>

    <div class="steg-indikator">
        <?php for ($i = 1; $i <= 5; $i++): ?>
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
            <h2>Steg 1 – Systemsjekk</h2>
            <?php
            $php_ok  = version_compare(PHP_VERSION, '8.0.0', '>=');
            $pdo_ok  = extension_loaded('pdo_mysql');
            $cfg_ok  = is_writable(dirname(__DIR__));
            $lock_ok = is_writable(__DIR__);
            $alt_ok  = $php_ok && $pdo_ok && $cfg_ok && $lock_ok;
            ?>
            <ul class="sjekk-liste">
                <li><span class="<?= $php_ok ? 'ok' : 'nei' ?>"><?= $php_ok ? '✔' : '✘' ?></span> PHP <?= PHP_VERSION ?> (krever 8.0+)</li>
                <li><span class="<?= $pdo_ok ? 'ok' : 'nei' ?>"><?= $pdo_ok ? '✔' : '✘' ?></span> PDO MySQL-utvidelse</li>
                <li><span class="<?= $cfg_ok ? 'ok' : 'nei' ?>"><?= $cfg_ok ? '✔' : '✘' ?></span> Rotmappe er skrivbar (config.php)</li>
                <li><span class="<?= $lock_ok ? 'ok' : 'nei' ?>"><?= $lock_ok ? '✔' : '✘' ?></span> setup/-mappe er skrivbar (setup.lock)</li>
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
            <h2>Steg 2 – Databasetilkobling</h2>
            <form method="POST">
                <input type="hidden" name="steg" value="2">
                <div class="felt">
                    <label>Host</label>
                    <input type="text" name="db_host" value="<?= htmlspecialchars($_POST['db_host'] ?? 'localhost') ?>">
                </div>
                <div class="felt">
                    <label>Port</label>
                    <input type="number" name="db_port" value="<?= htmlspecialchars($_POST['db_port'] ?? '3306') ?>">
                </div>
                <div class="felt">
                    <label>Databasenavn</label>
                    <input type="text" name="db_navn" value="<?= htmlspecialchars($_POST['db_navn'] ?? '') ?>">
                </div>
                <div class="felt">
                    <label>Brukernavn</label>
                    <input type="text" name="db_bruker" value="<?= htmlspecialchars($_POST['db_bruker'] ?? '') ?>">
                </div>
                <div class="felt">
                    <label>Passord</label>
                    <div style="display:flex;gap:0.4rem;align-items:center">
                        <input type="password" id="db_pass" name="db_pass" value="" style="flex:1">
                        <button type="button" onclick="vekslePassord('db_pass',this)"
                                style="background:none;border:1px solid #ccc;border-radius:5px;padding:0.5rem 0.7rem;cursor:pointer;font-size:1rem"
                                aria-label="Vis passord">👁</button>
                    </div>
                </div>
                <button class="knapp" type="submit">Test tilkobling →</button>
            </form>

        <?php elseif ($steg === 3): ?>
            <h2>Steg 3 – Opprett databasetabeller</h2>
            <p style="margin-bottom:1.5rem;color:#555">
                Følgende tabeller opprettes: <strong>brukere, spillere, steder, treninger, deltakelse, rekker, innstillinger</strong>.
                Trygt å kjøre selv om tabellene finnes fra før.
            </p>
            <form method="POST">
                <input type="hidden" name="steg" value="3">
                <button class="knapp" type="submit">Opprett tabeller →</button>
            </form>

        <?php elseif ($steg === 4): ?>
            <h2>Steg 4 – Opprett superadmin</h2>
            <form method="POST">
                <input type="hidden" name="steg" value="4">
                <div class="felt">
                    <label>Navn</label>
                    <input type="text" name="navn" value="<?= htmlspecialchars($_POST['navn'] ?? '') ?>">
                </div>
                <div class="felt">
                    <label>E-postadresse</label>
                    <input type="email" name="epost" value="<?= htmlspecialchars($_POST['epost'] ?? '') ?>">
                </div>
                <div class="felt">
                    <label>Passord</label>
                    <div style="display:flex;gap:0.4rem;align-items:center">
                        <input type="password" id="passord" name="passord" style="flex:1">
                        <button type="button" onclick="vekslePassord('passord',this)"
                                style="background:none;border:1px solid #ccc;border-radius:5px;padding:0.5rem 0.7rem;cursor:pointer;font-size:1rem"
                                aria-label="Vis passord">👁</button>
                    </div>
                    <div class="hint">Minst 10 tegn</div>
                </div>
                <div class="felt">
                    <label>Gjenta passord</label>
                    <input type="password" name="passord2">
                </div>
                <button class="knapp" type="submit">Opprett konto →</button>
            </form>

        <?php elseif ($steg === 5): ?>
            <h2>Steg 5 – Sitenavn og slogan</h2>
            <form method="POST">
                <input type="hidden" name="steg" value="5">
                <div class="felt">
                    <label>Sitenavn</label>
                    <input type="text" name="sitenavn" value="<?= htmlspecialchars($_POST['sitenavn'] ?? 'Hockey-app') ?>">
                    <div class="hint">Vises i toppmeny og nettleserfane. Kan endres fra adminpanelet.</div>
                </div>
                <div class="felt">
                    <label>Slogan (valgfritt)</label>
                    <input type="text" name="slogan" value="<?= htmlspecialchars($_POST['slogan'] ?? '') ?>">
                    <div class="hint">Kort undertittel ved siden av logoen</div>
                </div>
                <button class="knapp knapp--gronn" type="submit">Fullfør installasjon ✔</button>
            </form>

        <?php elseif ($steg === 6): ?>
            <div class="ferdig-boks">
                <div class="ikon">🏒</div>
                <h2 style="text-align:center;margin-bottom:1rem">Installasjon fullført!</h2>
                <p>Logg inn med kontoen du opprettet.</p>
                <br>
                <a href="/hockey/logg-inn" class="knapp knapp--gronn">Gå til innlogging →</a>
            </div>
        <?php endif; ?>

    </div>
</div>
<script>
function vekslePassord(id, knapp) {
    var felt = document.getElementById(id);
    if (felt.type === 'password') { felt.type = 'text'; knapp.textContent = '🙈'; }
    else { felt.type = 'password'; knapp.textContent = '👁'; }
}
</script>
</body>
</html>
