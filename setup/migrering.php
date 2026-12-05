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
        function(PDO $pdo): void {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS innlogging_tokens (
                    id        INT AUTO_INCREMENT PRIMARY KEY,
                    bruker_id INT NOT NULL,
                    token     VARCHAR(128) NOT NULL,
                    opprettet DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    utloper   DATETIME NOT NULL,
                    UNIQUE KEY unik_token (token),
                    KEY idx_bruker (bruker_id),
                    CONSTRAINT fk_it_bruker FOREIGN KEY (bruker_id) REFERENCES brukere(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS passord_tokens (
                    id        INT AUTO_INCREMENT PRIMARY KEY,
                    bruker_id INT NOT NULL,
                    token     VARCHAR(128) NOT NULL,
                    type      ENUM('reset','otp') NOT NULL DEFAULT 'reset',
                    utloper   DATETIME NOT NULL,
                    brukt     TINYINT(1) NOT NULL DEFAULT 0,
                    opprettet DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY unik_token (token),
                    KEY idx_bruker (bruker_id),
                    CONSTRAINT fk_pt_bruker FOREIGN KEY (bruker_id) REFERENCES brukere(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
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
        } catch (PDOException $e) {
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
