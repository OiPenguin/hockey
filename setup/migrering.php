<?php
declare(strict_types=1);

// Kjøres via nettleser for å oppdatere databaseskjema etter versjonsbumper.
// Kun superadmin har tilgang.

if (!file_exists(dirname(__DIR__) . '/config.php')) {
    die('Applikasjonen er ikke installert ennå.');
}

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/version.php';
require_once dirname(__DIR__) . '/includes/funksjoner.php';

sesjon_start_sikker();
krev_rolle(3);

// Definer alle migreringer her — aldri slett gamle
$migreringer = [
    '0.2.0' => [
        'Husket innlogging (90 dager) + passord-tokens (reset/engangskode)',
        function(Sqlite3Db $pdo): void {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS innlogging_tokens (
                    id        INTEGER PRIMARY KEY AUTOINCREMENT,
                    bruker_id INTEGER NOT NULL REFERENCES brukere(id) ON DELETE CASCADE,
                    token     TEXT    NOT NULL UNIQUE,
                    utloper   TEXT    NOT NULL,
                    opprettet TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
                )
            ");
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS passord_tokens (
                    id        INTEGER PRIMARY KEY AUTOINCREMENT,
                    bruker_id INTEGER NOT NULL REFERENCES brukere(id) ON DELETE CASCADE,
                    token     TEXT    NOT NULL,
                    type      TEXT    NOT NULL DEFAULT 'reset' CHECK(type IN ('reset','otp','totp')),
                    utloper   TEXT    NOT NULL,
                    brukt     INTEGER NOT NULL DEFAULT 0,
                    opprettet TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
                )
            ");
        }
    ],
    '0.3.0' => [
        'SQLite-migrering: ingen skjemaendringer (tabeller opprettet fra install.sql)',
        function(Sqlite3Db $pdo): void {
            // Sikrer at db_versjon er satt til 3
        }
    ],
];

$pdo       = db();
$db_versjon = (int)innstilling('db_versjon', '1');
$kjort     = [];
$feil      = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valider()) {
    foreach ($migreringer as $versjon => $data) {
        [$beskrivelse, $sql] = $data;
        $nr = (int)str_replace('.', '', $versjon);
        if ($nr <= $db_versjon) continue;
        try {
            if (is_callable($sql)) {
                $sql($pdo);
            } else {
                $pdo->exec($sql);
            }
            innstilling_sett('db_versjon', (string)$nr);
            $kjort[] = "v{$versjon}: {$beskrivelse}";
        } catch (Exception $e) {
            $feil[] = "v{$versjon} feilet: " . $e->getMessage();
            break;
        }
    }
    if (empty($kjort) && empty($feil)) {
        $kjort[] = 'Ingen nye migreringer å kjøre.';
    }
}

$sidetittel = 'Databasemigrering';
require __DIR__ . '/../includes/header.php';
?>
<div class="side-innhold">
    <h1>Databasemigrering</h1>
    <p>Gjeldende DB-versjon: <strong><?= h(innstilling('db_versjon', '1')) ?></strong> &nbsp;|&nbsp; App-versjon: <strong><?= h(APP_VERSION) ?></strong></p>

    <?php if (!empty($feil)): ?>
        <div class="melding melding--feil">
            <?php foreach ($feil as $f): ?><p><?= h($f) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($kjort)): ?>
        <div class="melding melding--ok">
            <?php foreach ($kjort as $k): ?><p><?= h($k) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <h2 style="margin-top:1.5rem">Tilgjengelige migreringer</h2>
    <?php if (empty($migreringer)): ?>
        <p>Ingen migreringer definert ennå.</p>
    <?php else: ?>
        <ul>
            <?php foreach ($migreringer as $versjon => [$beskrivelse, $sql]): ?>
                <?php $nr = (int)str_replace('.', '', $versjon); ?>
                <li style="margin-bottom:0.5rem">
                    <strong>v<?= h($versjon) ?></strong> – <?= h($beskrivelse) ?>
                    <?= $nr <= $db_versjon ? ' <span style="color:#1a7a4a">✔ Kjørt</span>' : ' <span style="color:#e74c3c">Ikke kjørt</span>' ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="POST" style="margin-top:1.5rem">
        <?= csrf_felt() ?>
        <button class="knapp" type="submit">Kjør nye migreringer</button>
    </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
