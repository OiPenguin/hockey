<?php
declare(strict_types=1);
// Nødmigrering: kjøres direkte uten innlogging for å fikse bootstrap-deadlock.
// Slett etter at migreringen er kjørt og appen fungerer.

if (!file_exists(dirname(__DIR__) . '/config.php')) { die('Ikke installert.'); }
require_once dirname(__DIR__) . '/config.php';

$forventet = substr(hash('sha256', APP_SECRET . 'migrate_emergency'), 0, 20);
if (!hash_equals($forventet, $_GET['t'] ?? '')) {
    http_response_code(403); die('Ugyldig token.');
}

header('Content-Type: text/plain; charset=utf-8');

$db_fil = dirname(__DIR__) . '/data/hockey.sqlite';
if (!file_exists($db_fil)) { die("Finner ikke databasefil: $db_fil"); }

$db = new SQLite3($db_fil);
$db->enableExceptions(true);
$db->exec('PRAGMA foreign_keys = OFF');
$db->exec('PRAGMA journal_mode = WAL');

$kjort = [];
$feil  = [];

$run = function(string $navn, string $sql) use ($db, &$kjort, &$feil): bool {
    try {
        $db->exec($sql);
        $kjort[] = "OK: $navn";
        return true;
    } catch (Exception $e) {
        $feil[] = "FEIL $navn: " . $e->getMessage();
        return false;
    }
};

$finnes = function(string $tabell) use ($db): bool {
    $r = $db->querySingle("SELECT name FROM sqlite_master WHERE type='table' AND name='$tabell'");
    return $r !== null;
};

$kolonne_finnes = function(string $tabell, string $kolonne) use ($db): bool {
    $res = $db->query("PRAGMA table_info($tabell)");
    while ($rad = $res->fetchArray(SQLITE3_ASSOC)) {
        if ($rad['name'] === $kolonne) return true;
    }
    return false;
};

echo date('d.m.Y H:i:s') . " – Nødmigrering\n";
echo "DB: $db_fil\n\n";

// Nåværende db_versjon
$db_versjon = (int)($db->querySingle("SELECT verdi FROM innstillinger WHERE nokkel='db_versjon' LIMIT 1") ?? 1);
echo "Nåværende db_versjon: $db_versjon\n\n";

// --- Migrering 0.2.0 (versjon 20) ---
if ($db_versjon < 20) {
    $run('innlogging_tokens', "CREATE TABLE IF NOT EXISTS innlogging_tokens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        bruker_id INTEGER NOT NULL REFERENCES brukere(id) ON DELETE CASCADE,
        token TEXT NOT NULL UNIQUE,
        utloper TEXT NOT NULL,
        opprettet TEXT NOT NULL DEFAULT (datetime('now','localtime'))
    )");
    $run('passord_tokens', "CREATE TABLE IF NOT EXISTS passord_tokens (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        bruker_id INTEGER NOT NULL REFERENCES brukere(id) ON DELETE CASCADE,
        token TEXT NOT NULL,
        type TEXT NOT NULL DEFAULT 'reset' CHECK(type IN ('reset','otp','totp')),
        utloper TEXT NOT NULL,
        brukt INTEGER NOT NULL DEFAULT 0,
        opprettet TEXT NOT NULL DEFAULT (datetime('now','localtime'))
    )");
    $db->exec("INSERT OR REPLACE INTO innstillinger (nokkel,verdi) VALUES ('db_versjon','20')");
    $db_versjon = 20;
    echo "Migrering 0.2.0 ferdig.\n";
}

// --- Migrering 0.3.0 (versjon 30) ---
if ($db_versjon < 30) {
    $db->exec("INSERT OR REPLACE INTO innstillinger (nokkel,verdi) VALUES ('db_versjon','30')");
    $db_versjon = 30;
    echo "Migrering 0.3.0 ferdig (ingen SQL).\n";
}

// --- Migrering 0.4.0 (versjon 40) ---
if ($db_versjon < 40) {
    if (!$kolonne_finnes('spillere', 'spillerstatus')) {
        $db->exec('PRAGMA foreign_keys = OFF');
        $run('spillere_ny', "CREATE TABLE spillere_ny (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            fornavn TEXT NOT NULL, etternavn TEXT NOT NULL, visningsnavn TEXT DEFAULT NULL,
            epost TEXT DEFAULT NULL, telefon TEXT DEFAULT NULL,
            posisjon1 TEXT DEFAULT NULL, posisjon2 TEXT DEFAULT NULL, posisjon3 TEXT DEFAULT NULL,
            nivaa INTEGER NOT NULL DEFAULT 5,
            foretrukket_medspiller1 INTEGER DEFAULT NULL, foretrukket_medspiller2 INTEGER DEFAULT NULL,
            spillerstatus TEXT NOT NULL DEFAULT 'lag' CHECK(spillerstatus IN ('lag','gjest','passiv','lagledelse')),
            bruker_id INTEGER DEFAULT NULL REFERENCES brukere(id) ON DELETE SET NULL,
            bilde TEXT DEFAULT NULL, notat TEXT DEFAULT NULL,
            aktiv INTEGER NOT NULL DEFAULT 1,
            opprettet TEXT NOT NULL DEFAULT (datetime('now','localtime')),
            endret TEXT NOT NULL DEFAULT (datetime('now','localtime'))
        )");
        $run('kopier spillere', "INSERT INTO spillere_ny
            SELECT id,fornavn,etternavn,visningsnavn,epost,telefon,posisjon1,posisjon2,posisjon3,
                   nivaa,foretrukket_medspiller1,foretrukket_medspiller2,'lag',NULL,bilde,notat,aktiv,opprettet,endret
            FROM spillere");
        $run('erstatt spillere', 'DROP TABLE spillere');
        $run('rename spillere', 'ALTER TABLE spillere_ny RENAME TO spillere');
        $run('trigger spillere_endret', "CREATE TRIGGER spillere_endret AFTER UPDATE ON spillere FOR EACH ROW
            BEGIN UPDATE spillere SET endret = datetime('now','localtime') WHERE id = NEW.id; END");
    } else {
        $kjort[] = 'spillerstatus-kolonne finnes allerede';
    }
    $db->exec("INSERT OR REPLACE INTO innstillinger (nokkel,verdi) VALUES ('db_versjon','40')");
    $db_versjon = 40;
    echo "Migrering 0.4.0 ferdig.\n";
}

// --- Migrering 1.0.0 (versjon 100) ---
if ($db_versjon < 100) {
    $db->exec('PRAGMA foreign_keys = OFF');

    if (!$finnes('lag')) {
        $run('lag-tabell', "CREATE TABLE lag (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT NOT NULL UNIQUE, navn TEXT NOT NULL,
            aktiv INTEGER NOT NULL DEFAULT 1,
            opprettet TEXT NOT NULL DEFAULT (datetime('now','localtime'))
        )");
        $run('lag rad 1', "INSERT OR IGNORE INTO lag (id,slug,navn) VALUES (1,'furusetveteran','Furuset-veteraner')");
    } else {
        $kjort[] = 'lag-tabell finnes allerede';
    }

    if (!$kolonne_finnes('brukere', 'lag_id')) {
        $run('brukere.lag_id', 'ALTER TABLE brukere ADD COLUMN lag_id INTEGER DEFAULT NULL');
    }
    if (!$kolonne_finnes('spillere', 'lag_id')) {
        $run('spillere.lag_id', 'ALTER TABLE spillere ADD COLUMN lag_id INTEGER NOT NULL DEFAULT 1');
    }
    if (!$kolonne_finnes('treninger', 'lag_id')) {
        $run('treninger.lag_id', 'ALTER TABLE treninger ADD COLUMN lag_id INTEGER NOT NULL DEFAULT 1');
    }

    // Steder: rekonstruer med ny UNIQUE-constraint
    $run('steder drop', 'DROP TABLE IF EXISTS steder');
    $run('steder ny', "CREATE TABLE steder (
        id INTEGER PRIMARY KEY AUTOINCREMENT, lag_id INTEGER DEFAULT NULL,
        navn TEXT NOT NULL, adresse TEXT DEFAULT NULL, aktiv INTEGER NOT NULL DEFAULT 1,
        UNIQUE(lag_id,navn)
    )");

    // Innstillinger: ny struktur med lag_id
    $run('innstillinger_ny', "CREATE TABLE IF NOT EXISTS innstillinger_ny (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        lag_id INTEGER NOT NULL DEFAULT 1, nokkel TEXT NOT NULL, verdi TEXT DEFAULT NULL,
        UNIQUE(lag_id,nokkel)
    )");
    $run('kopier innstillinger', "INSERT OR IGNORE INTO innstillinger_ny (lag_id,nokkel,verdi) SELECT 1,nokkel,verdi FROM innstillinger");
    $run('drop innstillinger', 'DROP TABLE innstillinger');
    $run('rename innstillinger', 'ALTER TABLE innstillinger_ny RENAME TO innstillinger');

    $run('standardinnstillinger', "INSERT OR IGNORE INTO innstillinger (lag_id,nokkel,verdi) VALUES
        (1,'sitenavn','Furuset-veteraner'),(1,'slogan',''),(1,'farge_primaer','#1a5276'),
        (1,'farge_aksent','#e74c3c'),(1,'farge_bakgrunn','#f4f6f8'),
        (1,'lag_a_navn','Lag A'),(1,'lag_b_navn','Lag B'),(1,'modul_rekker','1'),(1,'installert','1')");
    $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id,nokkel,verdi) VALUES (1,'db_versjon','100')");
    $db_versjon = 100;
    echo "Migrering 1.0.0 ferdig.\n";
}

// --- Migrering 1.0.1 (versjon 101) ---
if ($db_versjon < 101) {
    $db->exec('PRAGMA foreign_keys = OFF');

    if (!$finnes('lag_spillere')) {
        $run('lag_spillere', "CREATE TABLE lag_spillere (
            id                      INTEGER PRIMARY KEY AUTOINCREMENT,
            lag_id                  INTEGER NOT NULL REFERENCES lag(id) ON DELETE CASCADE,
            spiller_id              INTEGER NOT NULL REFERENCES spillere(id) ON DELETE CASCADE,
            bruker_id               INTEGER DEFAULT NULL REFERENCES brukere(id) ON DELETE SET NULL,
            nivaa                   INTEGER NOT NULL DEFAULT 5,
            posisjon1               TEXT    DEFAULT NULL,
            posisjon2               TEXT    DEFAULT NULL,
            posisjon3               TEXT    DEFAULT NULL,
            spillerstatus           TEXT    NOT NULL DEFAULT 'lag'
                                    CHECK(spillerstatus IN ('lag','gjest','passiv','lagledelse')),
            foretrukket_medspiller1 INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
            foretrukket_medspiller2 INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
            aktiv                   INTEGER NOT NULL DEFAULT 1,
            opprettet               TEXT    NOT NULL DEFAULT (datetime('now', 'localtime')),
            endret                  TEXT    NOT NULL DEFAULT (datetime('now', 'localtime')),
            UNIQUE(lag_id, spiller_id)
        )");
    } else {
        $kjort[] = 'lag_spillere finnes allerede';
    }

    // Flytt per-lag-data fra spillere → lag_spillere (bare om spillere har lag_id)
    if ($kolonne_finnes('spillere', 'lag_id')) {
        $run('kopier til lag_spillere', "INSERT OR IGNORE INTO lag_spillere
            (lag_id, spiller_id, bruker_id, nivaa, posisjon1, posisjon2, posisjon3,
             spillerstatus, foretrukket_medspiller1, foretrukket_medspiller2, aktiv)
            SELECT lag_id, id, bruker_id, nivaa, posisjon1, posisjon2, posisjon3,
                   spillerstatus, foretrukket_medspiller1, foretrukket_medspiller2, aktiv
            FROM spillere
            WHERE lag_id IS NOT NULL");

        // Bygg ny global spillere-tabell
        $run('spillere_global', "CREATE TABLE spillere_global (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            fornavn      TEXT    NOT NULL,
            etternavn    TEXT    NOT NULL,
            visningsnavn TEXT    DEFAULT NULL,
            epost        TEXT    DEFAULT NULL,
            telefon      TEXT    DEFAULT NULL,
            bilde        TEXT    DEFAULT NULL,
            notat        TEXT    DEFAULT NULL,
            aktiv        INTEGER NOT NULL DEFAULT 1,
            opprettet    TEXT    NOT NULL DEFAULT (datetime('now', 'localtime')),
            endret       TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
        )");
        $run('kopier spillere global', "INSERT INTO spillere_global
            (id, fornavn, etternavn, visningsnavn, epost, telefon, bilde, notat, aktiv, opprettet, endret)
            SELECT id, fornavn, etternavn, visningsnavn, epost, telefon, bilde, notat, aktiv, opprettet, endret
            FROM spillere");
        $run('drop spillere', 'DROP TABLE spillere');
        $run('rename spillere_global', 'ALTER TABLE spillere_global RENAME TO spillere');
        $run('trigger spillere_endret', "CREATE TRIGGER spillere_endret AFTER UPDATE ON spillere FOR EACH ROW
            BEGIN UPDATE spillere SET endret = datetime('now', 'localtime') WHERE id = NEW.id; END");
    } else {
        $kjort[] = 'spillere har ikke lag_id – hopper over dataflytting';
    }

    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES (1,'db_versjon','101')");
    $db_versjon = 101;
    echo "Migrering 1.0.1 ferdig.\n";
}

// --- Migrering 1.1.0 (versjon 110) ---
if ($db_versjon < 110) {
    if (!$finnes('treningsresultat')) {
        $run('treningsresultat', "CREATE TABLE treningsresultat (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            trening_id  INTEGER NOT NULL UNIQUE REFERENCES treninger(id) ON DELETE CASCADE,
            lag_a_maal  INTEGER NOT NULL DEFAULT 0,
            lag_b_maal  INTEGER NOT NULL DEFAULT 0,
            registrert  TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
        )");
    } else {
        $kjort[] = 'treningsresultat finnes allerede';
    }
    $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES (1,'db_versjon','110')");
    $db_versjon = 110;
    echo "Migrering 1.1.0 ferdig.\n";
}

// --- Migrering 1.1.1 (versjon 111) ---
if ($db_versjon < 111) {
    if (!$kolonne_finnes('spillere', 'adresse')) {
        $run('spillere.adresse', "ALTER TABLE spillere ADD COLUMN adresse TEXT DEFAULT NULL");
    } else {
        $kjort[] = 'spillere.adresse finnes allerede';
    }
    $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES (1,'db_versjon','111')");
    $db_versjon = 111;
    echo "Migrering 1.1.1 ferdig.\n";
}

// --- Migrering 1.2.0 (versjon 120) ---
if ($db_versjon < 120) {
    if (!$kolonne_finnes('treninger', 'type')) {
        $run('treninger.type', "ALTER TABLE treninger ADD COLUMN type TEXT NOT NULL DEFAULT 'trening'");
    } else {
        $kjort[] = 'treninger.type finnes allerede';
    }
    if (!$kolonne_finnes('treninger', 'motstander')) {
        $run('treninger.motstander', "ALTER TABLE treninger ADD COLUMN motstander TEXT DEFAULT NULL");
    } else {
        $kjort[] = 'treninger.motstander finnes allerede';
    }
    if (!$finnes('kamp_mal')) {
        $run('kamp_mal', "CREATE TABLE kamp_mal (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            trening_id INTEGER NOT NULL REFERENCES treninger(id) ON DELETE CASCADE,
            spiller_id INTEGER NOT NULL REFERENCES spillere(id) ON DELETE CASCADE,
            assist1_id INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
            assist2_id INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
            periode INTEGER DEFAULT NULL,
            opprettet TEXT NOT NULL DEFAULT (datetime('now','localtime'))
        )");
    } else {
        $kjort[] = 'kamp_mal finnes allerede';
    }
    $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES (1,'db_versjon','120')");
    $db_versjon = 120;
    echo "Migrering 1.2.0 ferdig.\n";
}

// --- Migrering 1.3.0 (versjon 130) ---
if ($db_versjon < 130) {
    if (!$kolonne_finnes('spillere', 'spond_id')) {
        $run('spillere.spond_id', "ALTER TABLE spillere ADD COLUMN spond_id TEXT DEFAULT NULL");
    } else {
        $kjort[] = 'spillere.spond_id finnes allerede';
    }
    $run('idx_spillere_spond_id', "CREATE INDEX IF NOT EXISTS idx_spillere_spond_id ON spillere(spond_id)");
    $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES (1,'db_versjon','130')");
    $db_versjon = 130;
    echo "Migrering 1.3.0 ferdig.\n";
}

// --- Migrering 1.4.0 (versjon 140) ---
if ($db_versjon < 140) {
    if (!$kolonne_finnes('treninger', 'spond_event_id')) {
        $run('treninger.spond_event_id', "ALTER TABLE treninger ADD COLUMN spond_event_id TEXT DEFAULT NULL");
    } else {
        $kjort[] = 'treninger.spond_event_id finnes allerede';
    }
    $run('idx_treninger_spond_event', "CREATE UNIQUE INDEX IF NOT EXISTS idx_treninger_spond_event ON treninger(lag_id, spond_event_id) WHERE spond_event_id IS NOT NULL");
    $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES (1,'db_versjon','140')");
    $db_versjon = 140;
    echo "Migrering 1.4.0 ferdig.\n";
}

// --- Migrering 1.5.0 (versjon 150) ---
if ($db_versjon < 150) {
    if (!$finnes('sesonger')) {
        $run('sesonger', "CREATE TABLE sesonger (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            lag_id     INTEGER NOT NULL REFERENCES lag(id) ON DELETE CASCADE,
            navn       TEXT    NOT NULL,
            start_dato TEXT    NOT NULL,
            slutt_dato TEXT    NOT NULL,
            aktiv      INTEGER NOT NULL DEFAULT 0,
            opprettet  TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
        )");
        $run('idx_sesonger_lag', "CREATE INDEX IF NOT EXISTS idx_sesonger_lag ON sesonger(lag_id)");
        // Seed 2026/27 for alle lag
        $lag_rs = $db->query('SELECT id FROM lag WHERE aktiv = 1');
        while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
            $db->exec("INSERT OR IGNORE INTO sesonger (lag_id, navn, start_dato, slutt_dato, aktiv) VALUES ({$lr['id']}, '2026/27', '2026-08-01', '2027-05-31', 1)");
        }
    } else {
        $kjort[] = 'sesonger finnes allerede';
    }
    // db_versjon for alle lag
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '150')");
    }
    $db_versjon = 150;
    echo "Migrering 1.5.0 ferdig.\n";
}

// --- Migrering 1.5.1 (versjon 151) ---
if ($db_versjon < 151) {
    if (!$finnes('sidevisninger')) {
        $run('sidevisninger', "CREATE TABLE sidevisninger (
            id        INTEGER PRIMARY KEY AUTOINCREMENT,
            lag_id    INTEGER,
            bruker_id INTEGER,
            rute      TEXT NOT NULL,
            tidspunkt TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
        )");
        $run('idx_sidevisninger_lag', "CREATE INDEX IF NOT EXISTS idx_sidevisninger_lag ON sidevisninger(lag_id, tidspunkt)");
        $run('idx_sidevisninger_tid', "CREATE INDEX IF NOT EXISTS idx_sidevisninger_tid ON sidevisninger(tidspunkt)");
    } else {
        $kjort[] = 'sidevisninger finnes allerede';
    }
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '151')");
    }
    $db_versjon = 151;
    echo "Migrering 1.5.1 ferdig.\n";
}

// --- Migrering 1.5.2 (versjon 152) ---
if ($db_versjon < 152) {
    if (!$kolonne_finnes('treninger', 'spond_rekker_message_id')) {
        $run('treninger.spond_rekker_message_id', "ALTER TABLE treninger ADD COLUMN spond_rekker_message_id TEXT DEFAULT NULL");
    } else {
        $kjort[] = 'treninger.spond_rekker_message_id finnes allerede';
    }
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '152')");
    }
    $db_versjon = 152;
    echo "Migrering 1.5.2 ferdig.\n";
}

// --- Migrering 1.6.0 (versjon 160) ---
if ($db_versjon < 160) {
    if (!$finnes('rekkers_historikk')) {
        $run('rekkers_historikk', "CREATE TABLE rekkers_historikk (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            lag_id     INTEGER NOT NULL,
            trening_id INTEGER NOT NULL,
            spiller_id INTEGER NOT NULL,
            team_nr    INTEGER NOT NULL,
            opprettet  TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
            UNIQUE(lag_id, trening_id, spiller_id)
        )");
        $run('idx_rekk_hist_lag', "CREATE INDEX IF NOT EXISTS idx_rekk_hist_lag ON rekkers_historikk(lag_id, spiller_id)");
    } else {
        $kjort[] = 'rekkers_historikk finnes allerede';
    }
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '160')");
    }
    $db_versjon = 160;
    echo "Migrering 1.6.0 ferdig.\n";
}

// --- Migrering 1.8.5 (versjon 185) ---
if ($db_versjon < 185) {
    if (!$kolonne_finnes('brukere', 'velkommen_vist')) {
        $run('brukere.velkommen_vist', 'ALTER TABLE brukere ADD COLUMN velkommen_vist INTEGER NOT NULL DEFAULT 1');
    } else {
        $kjort[] = 'brukere.velkommen_vist finnes allerede';
    }
    $lag_rs = $db->query('SELECT id FROM lag WHERE aktiv = 1');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR IGNORE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'modul_spond', '1')");
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '185')");
    }
    $db_versjon = 185;
    echo "Migrering 1.8.5 ferdig.\n";
}

// --- Migrering 1.8.7 (versjon 187) ---
if ($db_versjon < 187) {
    if (!$kolonne_finnes('kampsekretariat_utvisninger', 'grunn')) {
        $run('kampsekretariat_utvisninger.grunn', "ALTER TABLE kampsekretariat_utvisninger ADD COLUMN grunn TEXT NOT NULL DEFAULT ''");
    } else {
        $kjort[] = 'kampsekretariat_utvisninger.grunn finnes allerede';
    }
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '187')");
    }
    $db_versjon = 187;
    echo "Migrering 1.8.7 ferdig.\n";
}

// --- Migrering 1.9.9 (versjon 199) ---
if ($db_versjon < 199) {
    $run('ks_keeper_kamper', "CREATE TABLE IF NOT EXISTS ks_keeper_kamper (
        id               INTEGER PRIMARY KEY AUTOINCREMENT,
        kamp_id          INTEGER NOT NULL REFERENCES kampsekretariat_kamper(id) ON DELETE CASCADE,
        spiller_id       INTEGER NOT NULL REFERENCES spillere(id) ON DELETE CASCADE,
        lag              TEXT    NOT NULL DEFAULT 'hjemme',
        tel_vinn_tap     INTEGER NOT NULL DEFAULT 1,
        tel_baklengsmaal INTEGER NOT NULL DEFAULT 1,
        opprettet        TEXT    NOT NULL DEFAULT (datetime('now', 'localtime')),
        UNIQUE(kamp_id, lag)
    )");
    $run('idx_ks_keeper_kamp', "CREATE INDEX IF NOT EXISTS idx_ks_keeper_kamp ON ks_keeper_kamper (kamp_id)");
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '199')");
    }
    $db_versjon = 199;
    echo "Migrering 1.9.9 ferdig.\n";
}

// --- Migrering 1.9.10 (versjon 1910) ---
if ($db_versjon < 1910) {
    if (!$kolonne_finnes('treninger', 'spond_start_message_id')) {
        $run('treninger.spond_start_message_id', "ALTER TABLE treninger ADD COLUMN spond_start_message_id TEXT DEFAULT NULL");
    } else {
        $kjort[] = 'treninger.spond_start_message_id finnes allerede';
    }
    if (!$kolonne_finnes('treninger', 'spond_slutt_message_id')) {
        $run('treninger.spond_slutt_message_id', "ALTER TABLE treninger ADD COLUMN spond_slutt_message_id TEXT DEFAULT NULL");
    } else {
        $kjort[] = 'treninger.spond_slutt_message_id finnes allerede';
    }
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '1910')");
    }
    $db_versjon = 1910;
    echo "Migrering 1.9.10 ferdig.\n";
}

// --- Migrering 1.9.26 (versjon 1926) ---
if ($db_versjon < 1926) {
    if (!$kolonne_finnes('treninger', 'avlyst')) {
        $run('treninger.avlyst', "ALTER TABLE treninger ADD COLUMN avlyst INTEGER NOT NULL DEFAULT 0");
    } else {
        $kjort[] = 'treninger.avlyst finnes allerede';
    }
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '1926')");
    }
    $db_versjon = 1926;
    echo "Migrering 1.9.26 ferdig.\n";
}

// --- Migrering 1.9.47 (versjon 1947) ---
if ($db_versjon < 1947) {
    $cols_rs = $db->query("PRAGMA table_info(kampsekretariat_utvisninger)");
    $col_names = [];
    while ($c = $cols_rs->fetchArray(SQLITE3_ASSOC)) { $col_names[] = $c['name']; }
    if (!in_array('opphevet', $col_names)) {
        $db->exec("ALTER TABLE kampsekretariat_utvisninger ADD COLUMN opphevet INTEGER NOT NULL DEFAULT 0");
        echo "Lagt til: kampsekretariat_utvisninger.opphevet\n";
    }
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '1947')");
    }
    $db_versjon = 1947;
    echo "Migrering 1.9.47 ferdig.\n";
}

// --- Migrering 1.9.51 (versjon 1951) ---
if ($db_versjon < 1951) {
    $cols_rs = $db->query("PRAGMA table_info(lag_spillere)");
    $col_names = [];
    while ($c = $cols_rs->fetchArray(SQLITE3_ASSOC)) { $col_names[] = $c['name']; }
    if (!in_array('skjul_statistikk', $col_names)) {
        $db->exec("ALTER TABLE lag_spillere ADD COLUMN skjul_statistikk INTEGER NOT NULL DEFAULT 0");
        echo "Lagt til: lag_spillere.skjul_statistikk\n";
    } else {
        echo "skjul_statistikk finnes allerede\n";
    }
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '1951')");
    }
    $db_versjon = 1951;
    echo "Migrering 1.9.51 ferdig.\n";
}

// --- Migrering 1.9.45 (versjon 1945) ---
if ($db_versjon < 1945) {
    $run('spiller_posisjon_logg', "CREATE TABLE IF NOT EXISTS spiller_posisjon_logg (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        lag_id      INTEGER NOT NULL,
        spiller_id  INTEGER NOT NULL,
        trening_id  INTEGER NOT NULL,
        dato        TEXT    NOT NULL,
        posisjon    TEXT    NOT NULL,
        rekke_lag   INTEGER NOT NULL DEFAULT 1,
        rekke_nr    INTEGER NOT NULL DEFAULT 1,
        er_kamp     INTEGER NOT NULL DEFAULT 0
    )");
    $run('idx_poslogg_spiller', "CREATE INDEX IF NOT EXISTS idx_poslogg_spiller ON spiller_posisjon_logg (spiller_id, dato)");
    $run('idx_poslogg_trening', "CREATE INDEX IF NOT EXISTS idx_poslogg_trening ON spiller_posisjon_logg (trening_id)");
    // Backfill fra eksisterende rekker
    $posisjoner = ['keeper', 'venstre_back', 'hoeyre_back', 'venstre_wing', 'senter', 'hoeyre_wing'];
    $rader = $db->query("
        SELECT r.trening_id, r.lag_id AS rekke_lag, r.rekke_nr,
               r.keeper, r.venstre_back, r.hoeyre_back, r.venstre_wing, r.senter, r.hoeyre_wing,
               t.lag_id, t.dato,
               (SELECT COUNT(*) FROM kampsekretariat_kamper k WHERE k.trening_id = t.id) AS er_kamp
        FROM rekker r JOIN treninger t ON t.id = r.trening_id
    ");
    while ($r = $rader->fetchArray(SQLITE3_ASSOC)) {
        foreach ($posisjoner as $pos) {
            if (!empty($r[$pos]) && (int)$r[$pos] > 0) {
                $sp  = (int)$r[$pos]; $lid = (int)$r['lag_id'];
                $tid = (int)$r['trening_id']; $dato = $db->escapeString($r['dato']);
                $rl  = (int)$r['rekke_lag']; $rn = (int)$r['rekke_nr'];
                $ek  = (int)$r['er_kamp'] > 0 ? 1 : 0;
                $db->exec("INSERT OR IGNORE INTO spiller_posisjon_logg
                    (lag_id,spiller_id,trening_id,dato,posisjon,rekke_lag,rekke_nr,er_kamp)
                    VALUES ($lid,$sp,$tid,'$dato','$pos',$rl,$rn,$ek)");
            }
        }
    }
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '1945')");
    }
    $db_versjon = 1945;
    echo "Migrering 1.9.45 ferdig.\n";
}

// --- Migrering 1.9.53 (versjon 1953) ---
if ($db_versjon < 1953) {
    $cols_rs = $db->query("PRAGMA table_info(kampsekretariat_maal)");
    $col_names = [];
    while ($c = $cols_rs->fetchArray(SQLITE3_ASSOC)) { $col_names[] = $c['name']; }
    if (!in_array('opprettet', $col_names)) {
        $db->exec("ALTER TABLE kampsekretariat_maal ADD COLUMN opprettet DATETIME DEFAULT (datetime('now','localtime'))");
        echo "Lagt til: kampsekretariat_maal.opprettet\n";
    } else {
        echo "kampsekretariat_maal.opprettet finnes allerede\n";
    }
    $cols_rs2 = $db->query("PRAGMA table_info(kampsekretariat_utvisninger)");
    $col_names2 = [];
    while ($c = $cols_rs2->fetchArray(SQLITE3_ASSOC)) { $col_names2[] = $c['name']; }
    if (!in_array('opprettet', $col_names2)) {
        $db->exec("ALTER TABLE kampsekretariat_utvisninger ADD COLUMN opprettet DATETIME DEFAULT (datetime('now','localtime'))");
        echo "Lagt til: kampsekretariat_utvisninger.opprettet\n";
    } else {
        echo "kampsekretariat_utvisninger.opprettet finnes allerede\n";
    }
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '1953')");
    }
    $db_versjon = 1953;
    echo "Migrering 1.9.53 ferdig.\n";
}

// --- Migrering 1.9.60 (versjon 1960) ---
if ($db_versjon < 1960) {
    $run('bruker_varsler', "CREATE TABLE IF NOT EXISTS bruker_varsler (
        bruker_id    INTEGER NOT NULL REFERENCES brukere(id) ON DELETE CASCADE,
        varsel_type  TEXT    NOT NULL DEFAULT 'registrering',
        lag_id       INTEGER NOT NULL,
        aktiv        INTEGER NOT NULL DEFAULT 1,
        PRIMARY KEY (bruker_id, varsel_type, lag_id)
    )");
    $run('idx_bruker_varsler', "CREATE INDEX IF NOT EXISTS idx_bruker_varsler ON bruker_varsler (bruker_id, varsel_type)");
    $lag_rs = $db->query('SELECT id FROM lag');
    while ($lr = $lag_rs->fetchArray(SQLITE3_ASSOC)) {
        $db->exec("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES ({$lr['id']}, 'db_versjon', '1960')");
    }
    $db_versjon = 1960;
    echo "Migrering 1.9.60 ferdig.\n";
}

$db->exec('PRAGMA foreign_keys = ON');
$db->close();

echo "\n--- Resultat ---\n";
foreach ($kjort as $k) echo "$k\n";
if ($feil) {
    echo "\nFEIL:\n";
    foreach ($feil as $f) echo "$f\n";
}
echo "\nNy db_versjon: $db_versjon\n";
echo "Test: https://lak.kvisle.no/hockey/\n";
