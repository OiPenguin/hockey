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
        function(HockeyDb $pdo): void {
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
        function(HockeyDb $pdo): void {
            // Sikrer at db_versjon er satt til 3
        }
    ],
    '0.4.0' => [
        'Spillerstatus utvidet (passiv/lagledelse), bruker_id-kobling, sitenavn endret',
        function(HockeyDb $pdo): void {
            $pdo->exec('PRAGMA foreign_keys = OFF');
            $pdo->exec("
                CREATE TABLE spillere_ny (
                    id                      INTEGER PRIMARY KEY AUTOINCREMENT,
                    fornavn                 TEXT    NOT NULL,
                    etternavn               TEXT    NOT NULL,
                    visningsnavn            TEXT    DEFAULT NULL,
                    epost                   TEXT    DEFAULT NULL,
                    telefon                 TEXT    DEFAULT NULL,
                    posisjon1               TEXT    DEFAULT NULL,
                    posisjon2               TEXT    DEFAULT NULL,
                    posisjon3               TEXT    DEFAULT NULL,
                    nivaa                   INTEGER NOT NULL DEFAULT 5,
                    foretrukket_medspiller1 INTEGER DEFAULT NULL,
                    foretrukket_medspiller2 INTEGER DEFAULT NULL,
                    spillerstatus           TEXT    NOT NULL DEFAULT 'lag'
                                            CHECK(spillerstatus IN ('lag','gjest','passiv','lagledelse')),
                    bruker_id               INTEGER DEFAULT NULL REFERENCES brukere(id) ON DELETE SET NULL,
                    bilde                   TEXT    DEFAULT NULL,
                    notat                   TEXT    DEFAULT NULL,
                    aktiv                   INTEGER NOT NULL DEFAULT 1,
                    opprettet               TEXT    NOT NULL DEFAULT (datetime('now', 'localtime')),
                    endret                  TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
                )
            ");
            $pdo->exec("
                INSERT INTO spillere_ny
                SELECT id, fornavn, etternavn, visningsnavn, epost, telefon,
                       posisjon1, posisjon2, posisjon3, nivaa,
                       foretrukket_medspiller1, foretrukket_medspiller2,
                       spillerstatus, NULL, bilde, notat, aktiv, opprettet, endret
                FROM spillere
            ");
            $pdo->exec('DROP TABLE spillere');
            $pdo->exec('ALTER TABLE spillere_ny RENAME TO spillere');
            $pdo->exec("
                CREATE TRIGGER spillere_endret
                    AFTER UPDATE ON spillere FOR EACH ROW
                BEGIN
                    UPDATE spillere SET endret = datetime('now', 'localtime') WHERE id = NEW.id;
                END
            ");
            $pdo->exec('PRAGMA foreign_keys = ON');
            innstilling_sett('sitenavn', 'Amatørhockeysjef');
        }
    ],
    '1.0.0' => [
        'Multilag: lag-tabell, lag_id på brukere/spillere/treninger/steder, innstillinger per lag',
        function(HockeyDb $pdo): void {
            $pdo->exec('PRAGMA foreign_keys = OFF');

            // 1. Lag-tabell
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS lag (
                    id        INTEGER PRIMARY KEY AUTOINCREMENT,
                    slug      TEXT    NOT NULL UNIQUE,
                    navn      TEXT    NOT NULL,
                    aktiv     INTEGER NOT NULL DEFAULT 1,
                    opprettet TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
                )
            ");
            $pdo->exec("INSERT OR IGNORE INTO lag (id, slug, navn) VALUES (1, 'furusetveteran', 'Furuset-veteraner')");

            // 2. lag_id på eksisterende tabeller
            try { $pdo->exec('ALTER TABLE brukere   ADD COLUMN lag_id INTEGER DEFAULT NULL'); } catch (Exception $e) {}
            try { $pdo->exec('ALTER TABLE spillere  ADD COLUMN lag_id INTEGER NOT NULL DEFAULT 1'); } catch (Exception $e) {}
            try { $pdo->exec('ALTER TABLE treninger ADD COLUMN lag_id INTEGER NOT NULL DEFAULT 1'); } catch (Exception $e) {}

            // Steder: rekonstruer med ny UNIQUE(lag_id, navn) – trygt fordi det er ingen data ennå
            $pdo->exec('DROP TABLE IF EXISTS steder');
            $pdo->exec("
                CREATE TABLE steder (
                    id      INTEGER PRIMARY KEY AUTOINCREMENT,
                    lag_id  INTEGER DEFAULT NULL,
                    navn    TEXT    NOT NULL,
                    adresse TEXT    DEFAULT NULL,
                    aktiv   INTEGER NOT NULL DEFAULT 1,
                    UNIQUE(lag_id, navn)
                )
            ");

            // 3. Innstillinger: ny tabell med (lag_id, nokkel) som composite unique
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS innstillinger_ny (
                    id     INTEGER PRIMARY KEY AUTOINCREMENT,
                    lag_id INTEGER NOT NULL DEFAULT 1,
                    nokkel TEXT    NOT NULL,
                    verdi  TEXT    DEFAULT NULL,
                    UNIQUE(lag_id, nokkel)
                )
            ");
            $pdo->exec("INSERT OR IGNORE INTO innstillinger_ny (lag_id, nokkel, verdi) SELECT 1, nokkel, verdi FROM innstillinger");
            $pdo->exec('DROP TABLE innstillinger');
            $pdo->exec('ALTER TABLE innstillinger_ny RENAME TO innstillinger');

            // 4. Legg til manglende standardinnstillinger
            $pdo->exec("
                INSERT OR IGNORE INTO innstillinger (lag_id, nokkel, verdi) VALUES
                    (1, 'sitenavn',       'Furuset-veteraner'),
                    (1, 'slogan',         ''),
                    (1, 'farge_primaer',  '#1a5276'),
                    (1, 'farge_aksent',   '#e74c3c'),
                    (1, 'farge_bakgrunn', '#f4f6f8'),
                    (1, 'lag_a_navn',     'Lag A'),
                    (1, 'lag_b_navn',     'Lag B'),
                    (1, 'modul_rekker',   '1'),
                    (1, 'installert',     '1')
            ");

            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    ],
    '1.0.1' => [
        'Globale spillere: opprett lag_spillere-tabell, flytt per-lag-data fra spillere',
        function(HockeyDb $pdo): void {
            $pdo->exec('PRAGMA foreign_keys = OFF');

            // Opprett lag_spillere
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS lag_spillere (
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
                )
            ");

            // Flytt per-lag-data fra spillere → lag_spillere
            $pdo->exec("
                INSERT OR IGNORE INTO lag_spillere
                    (lag_id, spiller_id, bruker_id, nivaa, posisjon1, posisjon2, posisjon3,
                     spillerstatus, foretrukket_medspiller1, foretrukket_medspiller2, aktiv)
                SELECT lag_id, id, bruker_id, nivaa, posisjon1, posisjon2, posisjon3,
                       spillerstatus, foretrukket_medspiller1, foretrukket_medspiller2, aktiv
                FROM spillere
                WHERE lag_id IS NOT NULL
            ");

            // Bygg ny spillere-tabell uten per-lag-kolonner
            $pdo->exec("
                CREATE TABLE spillere_global (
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
                )
            ");
            $pdo->exec("
                INSERT INTO spillere_global (id, fornavn, etternavn, visningsnavn, epost, telefon, bilde, notat, aktiv, opprettet, endret)
                SELECT id, fornavn, etternavn, visningsnavn, epost, telefon, bilde, notat, aktiv, opprettet, endret
                FROM spillere
            ");
            $pdo->exec('DROP TABLE spillere');
            $pdo->exec('ALTER TABLE spillere_global RENAME TO spillere');

            // Gjenopprett trigger
            $pdo->exec("
                CREATE TRIGGER spillere_endret AFTER UPDATE ON spillere FOR EACH ROW
                BEGIN UPDATE spillere SET endret = datetime('now', 'localtime') WHERE id = NEW.id; END
            ");

            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    ],
    '1.1.0' => [
        'Treningsresultat: tabell for å registrere målresultat per treningsøkt',
        function(HockeyDb $pdo): void {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS treningsresultat (
                    id          INTEGER PRIMARY KEY AUTOINCREMENT,
                    trening_id  INTEGER NOT NULL UNIQUE REFERENCES treninger(id) ON DELETE CASCADE,
                    lag_a_maal  INTEGER NOT NULL DEFAULT 0,
                    lag_b_maal  INTEGER NOT NULL DEFAULT 0,
                    registrert  TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
                )
            ");
        }
    ],
    '1.1.1' => [
        'Spillere: adresse-kolonne (gateadresse + postnummer + by fra Spond-import)',
        function(HockeyDb $pdo): void {
            $pdo->exec('ALTER TABLE spillere ADD COLUMN adresse TEXT DEFAULT NULL');
        }
    ],
    '1.2.0' => [
        'Kamper: type/motstander på treninger, kamp_mal-tabell for mål og assist',
        function(HockeyDb $pdo): void {
            try { $pdo->exec("ALTER TABLE treninger ADD COLUMN type TEXT NOT NULL DEFAULT 'trening'"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE treninger ADD COLUMN motstander TEXT DEFAULT NULL"); } catch (Exception $e) {}
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS kamp_mal (
                    id          INTEGER PRIMARY KEY AUTOINCREMENT,
                    trening_id  INTEGER NOT NULL REFERENCES treninger(id) ON DELETE CASCADE,
                    spiller_id  INTEGER NOT NULL REFERENCES spillere(id)  ON DELETE CASCADE,
                    assist1_id  INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
                    assist2_id  INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
                    periode     INTEGER DEFAULT NULL,
                    opprettet   TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
                )
            ");
        }
    ],
    '1.3.0' => [
        'Spond-integrasjon: spond_id-kolonne på spillere for API-kobling',
        function(HockeyDb $pdo): void {
            try { $pdo->exec("ALTER TABLE spillere ADD COLUMN spond_id TEXT DEFAULT NULL"); } catch (Exception $e) {}
            try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_spillere_spond_id ON spillere(spond_id)"); } catch (Exception $e) {}
        }
    ],
    '1.4.0' => [
        'Spond-aktiviteter: spond_event_id-kolonne på treninger for import-sporing',
        function(HockeyDb $pdo): void {
            try { $pdo->exec("ALTER TABLE treninger ADD COLUMN spond_event_id TEXT DEFAULT NULL"); } catch (Exception $e) {}
            try { $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_treninger_spond_event ON treninger(lag_id, spond_event_id) WHERE spond_event_id IS NOT NULL"); } catch (Exception $e) {}
        }
    ],
    '1.5.0' => [
        'Sesonger: sesong-tabell med start/slutt per lag, seed 2026/27',
        function(HockeyDb $pdo): void {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS sesonger (
                    id         INTEGER PRIMARY KEY AUTOINCREMENT,
                    lag_id     INTEGER NOT NULL REFERENCES lag(id) ON DELETE CASCADE,
                    navn       TEXT    NOT NULL,
                    start_dato TEXT    NOT NULL,
                    slutt_dato TEXT    NOT NULL,
                    aktiv      INTEGER NOT NULL DEFAULT 0,
                    opprettet  TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
                )
            ");
            try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sesonger_lag ON sesonger(lag_id)"); } catch (Exception $e) {}
            // Seed 2026/27-sesong for alle eksisterende aktive lag
            $lag_stmt = $pdo->prepare('SELECT id FROM lag WHERE aktiv = 1');
            $lag_stmt->execute();
            $ins = $pdo->prepare(
                'INSERT OR IGNORE INTO sesonger (lag_id, navn, start_dato, slutt_dato, aktiv)
                 VALUES (?, ?, ?, ?, 1)'
            );
            foreach ($lag_stmt->fetchAll() as $lag) {
                $ins->execute([$lag['id'], '2026/27', '2026-08-01', '2027-05-31']);
            }
        }
    ],
    '1.5.1' => [
        'Sidevisninger: logg-tabell for bruks- og besøksstatistikk',
        function(HockeyDb $pdo): void {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS sidevisninger (
                    id        INTEGER PRIMARY KEY AUTOINCREMENT,
                    lag_id    INTEGER,
                    bruker_id INTEGER,
                    rute      TEXT NOT NULL,
                    tidspunkt TEXT NOT NULL DEFAULT (datetime('now', 'localtime'))
                )
            ");
            try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sidevisninger_lag ON sidevisninger(lag_id, tidspunkt)"); } catch (Exception $e) {}
            try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_sidevisninger_tid ON sidevisninger(tidspunkt)"); } catch (Exception $e) {}
        }
    ],
    '1.5.2' => [
        'Spond-rekker-deling: spond_rekker_message_id på treninger',
        function(HockeyDb $pdo): void {
            try { $pdo->exec("ALTER TABLE treninger ADD COLUMN spond_rekker_message_id TEXT DEFAULT NULL"); } catch (Exception $e) {}
        }
    ],
    '1.6.0' => [
        'Lærende system: rekkers_historikk-tabell for lagrotasjon mellom treninger',
        function(HockeyDb $pdo): void {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS rekkers_historikk (
                    id         INTEGER PRIMARY KEY AUTOINCREMENT,
                    lag_id     INTEGER NOT NULL,
                    trening_id INTEGER NOT NULL,
                    spiller_id INTEGER NOT NULL,
                    team_nr    INTEGER NOT NULL,
                    opprettet  TEXT NOT NULL DEFAULT (datetime('now', 'localtime')),
                    UNIQUE(lag_id, trening_id, spiller_id)
                )
            ");
            try { $pdo->exec("CREATE INDEX IF NOT EXISTS idx_rekk_hist_lag ON rekkers_historikk(lag_id, spiller_id)"); } catch (Exception $e) {}
        }
    ],
    '1.7.0' => [
        'Draktnummer, brukerspråk og Kampsekretariat-modul',
        function(HockeyDb $pdo): void {
            // Draktnummer per lag per spiller
            try { $pdo->exec('ALTER TABLE lag_spillere ADD COLUMN draktnummer INTEGER DEFAULT NULL'); } catch (Exception $e) {}
            // Brukerspråk
            try { $pdo->exec("ALTER TABLE brukere ADD COLUMN spraak TEXT NOT NULL DEFAULT 'nb'"); } catch (Exception $e) {}
            // Kampsekretariat-tabeller
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS kampsekretariat_kamper (
                    id          INTEGER PRIMARY KEY AUTOINCREMENT,
                    lag_id      INTEGER NOT NULL REFERENCES lag(id) ON DELETE CASCADE,
                    motstander  TEXT    NOT NULL,
                    hjemme      INTEGER NOT NULL DEFAULT 1,
                    dato        TEXT    NOT NULL,
                    starttid    TEXT    DEFAULT NULL,
                    periode_ant INTEGER NOT NULL DEFAULT 2,
                    periode_min INTEGER NOT NULL DEFAULT 20,
                    status      TEXT    NOT NULL DEFAULT 'planlagt'
                                CHECK(status IN ('planlagt','aktiv','avsluttet')),
                    opprettet   TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
                )
            ");
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS kampsekretariat_maal (
                    id         INTEGER PRIMARY KEY AUTOINCREMENT,
                    kamp_id    INTEGER NOT NULL REFERENCES kampsekretariat_kamper(id) ON DELETE CASCADE,
                    lag        TEXT    NOT NULL CHECK(lag IN ('hjemme','borte')),
                    periode    INTEGER NOT NULL DEFAULT 1,
                    tid_sek    INTEGER NOT NULL DEFAULT 0,
                    scorer_id  INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
                    assist1_id INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
                    assist2_id INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
                    opprettet  TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
                )
            ");
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS kampsekretariat_perioder (
                    id        INTEGER PRIMARY KEY AUTOINCREMENT,
                    kamp_id   INTEGER NOT NULL REFERENCES kampsekretariat_kamper(id) ON DELETE CASCADE,
                    periode   INTEGER NOT NULL,
                    startet   TEXT    DEFAULT NULL,
                    avsluttet TEXT    DEFAULT NULL,
                    UNIQUE(kamp_id, periode)
                )
            ");
            // Aktiver kampsekretariat-modul for alle lag
            try {
                $lag_stmt = $pdo->prepare("SELECT id FROM lag WHERE aktiv = 1");
                $lag_stmt->execute();
                $ins = $pdo->prepare("INSERT OR IGNORE INTO innstillinger (lag_id, nokkel, verdi) VALUES (?, 'modul_kampsekretariat', '0')");
                while ($lag = $lag_stmt->fetch()) {
                    $ins->execute([$lag['id']]);
                }
            } catch (Exception $e) {}
        }
    ],
    '1.7.1' => [
        'Kampsekretariat: trening_id-kobling for kampregistrering under trening',
        function(HockeyDb $pdo): void {
            try {
                $pdo->exec('ALTER TABLE kampsekretariat_kamper ADD COLUMN trening_id INTEGER DEFAULT NULL REFERENCES treninger(id) ON DELETE SET NULL');
            } catch (Exception $e) {}
        }
    ],
    '1.7.2' => [
        'Standardspråk per lag (spraak_tilpasset-flagg)',
        function(HockeyDb $pdo): void {
            try {
                $pdo->exec("ALTER TABLE brukere ADD COLUMN spraak_tilpasset INTEGER NOT NULL DEFAULT 0");
            } catch (Exception $e) {}
        }
    ],
    '1.7.4' => [
        'TOTP tofaktorautentisering (valgfri) for superadmin',
        function(HockeyDb $pdo): void {
            try { $pdo->exec("ALTER TABLE brukere ADD COLUMN totp_secret TEXT DEFAULT NULL"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE brukere ADD COLUMN totp_aktiv INTEGER NOT NULL DEFAULT 0"); } catch (Exception $e) {}
            try { $pdo->exec("ALTER TABLE brukere ADD COLUMN totp_backup_koder TEXT DEFAULT NULL"); } catch (Exception $e) {}
        }
    ],
    '1.7.5' => [
        'Kampsekretariat: demo-kamp-flagg og post-kamp-redigering',
        function(HockeyDb $pdo): void {
            try { $pdo->exec("ALTER TABLE kampsekretariat_kamper ADD COLUMN er_demo INTEGER NOT NULL DEFAULT 0"); } catch (Exception $e) {}
            $pdo->exec("UPDATE kampsekretariat_kamper SET er_demo = 1 WHERE motstander = '' OR motstander = 'Intern'");
        }
    ],
    '1.7.8' => [
        'Kampsekretariat: deling_token for offentlig live-lenke og resultavtavle',
        function(HockeyDb $pdo): void {
            try { $pdo->exec('ALTER TABLE kampsekretariat_kamper ADD COLUMN deling_token TEXT DEFAULT NULL'); } catch (Exception $e) {}
            $kamper = $pdo->prepare('SELECT id FROM kampsekretariat_kamper WHERE deling_token IS NULL');
            $kamper->execute();
            $upd = $pdo->prepare('UPDATE kampsekretariat_kamper SET deling_token = ? WHERE id = ?');
            foreach ($kamper->fetchAll() as $k) {
                $upd->execute([bin2hex(random_bytes(8)), $k['id']]);
            }
        }
    ],
    '1.8.1' => [
        'Kampsekretariat: utvisningsregistrering med nedtellingsklokke',
        function(HockeyDb $pdo): void {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS kampsekretariat_utvisninger (
                    id            INTEGER PRIMARY KEY AUTOINCREMENT,
                    kamp_id       INTEGER NOT NULL REFERENCES kampsekretariat_kamper(id) ON DELETE CASCADE,
                    spiller_id    INTEGER REFERENCES spillere(id) ON DELETE SET NULL,
                    lag           TEXT    NOT NULL CHECK(lag IN ('hjemme','borte')),
                    periode       INTEGER NOT NULL DEFAULT 1,
                    tid_sek       INTEGER NOT NULL DEFAULT 0,
                    varighet_type TEXT    NOT NULL DEFAULT '2',
                    varighet_min  INTEGER NOT NULL DEFAULT 2,
                    opprettet     TEXT    NOT NULL DEFAULT (datetime('now','localtime'))
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_utv_kamp ON kampsekretariat_utvisninger(kamp_id)");
        }
    ],
    '1.8.7' => [
        'Kampsekretariat: utvisningsgrunn-felt',
        function(HockeyDb $pdo): void {
            try { $pdo->exec("ALTER TABLE kampsekretariat_utvisninger ADD COLUMN grunn TEXT NOT NULL DEFAULT ''"); } catch (\Exception $e) {}
        }
    ],
    '1.8.5' => [
        'Velkomstbanner for nye brukere og Spond-modul-toggle',
        function(HockeyDb $pdo): void {
            // Velkomstbanner: eksisterende brukere antas å ha sett det (DEFAULT 1)
            try { $pdo->exec('ALTER TABLE brukere ADD COLUMN velkommen_vist INTEGER NOT NULL DEFAULT 1'); } catch (Exception $e) {}
            // Spond aktiv som standard for alle lag
            try {
                $lag_stmt = $pdo->prepare('SELECT id FROM lag WHERE aktiv = 1');
                $lag_stmt->execute();
                $ins = $pdo->prepare("INSERT OR IGNORE INTO innstillinger (lag_id, nokkel, verdi) VALUES (?, 'modul_spond', '1')");
                while ($lag = $lag_stmt->fetch()) {
                    $ins->execute([$lag['id']]);
                }
            } catch (Exception $e) {}
        }
    ],
    '1.9.9' => [
        'Keeperstatistikk — ks_keeper_kamper-tabell',
        function(HockeyDb $pdo): void {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS ks_keeper_kamper (
                    id               INTEGER PRIMARY KEY AUTOINCREMENT,
                    kamp_id          INTEGER NOT NULL REFERENCES kampsekretariat_kamper(id) ON DELETE CASCADE,
                    spiller_id       INTEGER NOT NULL REFERENCES spillere(id) ON DELETE CASCADE,
                    lag              TEXT    NOT NULL DEFAULT 'hjemme',
                    tel_vinn_tap     INTEGER NOT NULL DEFAULT 1,
                    tel_baklengsmaal INTEGER NOT NULL DEFAULT 1,
                    opprettet        TEXT    NOT NULL DEFAULT (datetime('now', 'localtime')),
                    UNIQUE(kamp_id, lag)
                )
            ");
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_ks_keeper_kamp ON ks_keeper_kamper (kamp_id)');
        }
    ],
    '1.9.10' => [
        'Spond-kommentarer: spond_start_message_id og spond_slutt_message_id på treninger',
        function(HockeyDb $pdo): void {
            try { $pdo->exec("ALTER TABLE treninger ADD COLUMN spond_start_message_id TEXT DEFAULT NULL"); } catch (\Exception $e) {}
            try { $pdo->exec("ALTER TABLE treninger ADD COLUMN spond_slutt_message_id TEXT DEFAULT NULL"); } catch (\Exception $e) {}
        }
    ],
    '1.9.26' => [
        'Avlyste aktiviteter: avlyst-kolonne på treninger',
        function(HockeyDb $pdo): void {
            try { $pdo->exec("ALTER TABLE treninger ADD COLUMN avlyst INTEGER NOT NULL DEFAULT 0"); } catch (\Exception $e) {}
        }
    ],
    '1.9.45' => [
        'Posisjonslogg: ny tabell spiller_posisjon_logg + backfill fra rekker',
        function(HockeyDb $pdo): void {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS spiller_posisjon_logg (
                    id          INTEGER PRIMARY KEY AUTOINCREMENT,
                    lag_id      INTEGER NOT NULL,
                    spiller_id  INTEGER NOT NULL,
                    trening_id  INTEGER NOT NULL,
                    dato        TEXT    NOT NULL,
                    posisjon    TEXT    NOT NULL,
                    rekke_lag   INTEGER NOT NULL DEFAULT 1,
                    rekke_nr    INTEGER NOT NULL DEFAULT 1,
                    er_kamp     INTEGER NOT NULL DEFAULT 0
                );
                CREATE INDEX IF NOT EXISTS idx_poslogg_spiller ON spiller_posisjon_logg (spiller_id, dato);
                CREATE INDEX IF NOT EXISTS idx_poslogg_trening ON spiller_posisjon_logg (trening_id);
            ");
            // Backfill fra eksisterende rekker-data
            $posisjoner = ['keeper', 'venstre_back', 'hoeyre_back', 'venstre_wing', 'senter', 'hoeyre_wing'];
            $ins = $pdo->prepare("
                INSERT OR IGNORE INTO spiller_posisjon_logg
                    (lag_id, spiller_id, trening_id, dato, posisjon, rekke_lag, rekke_nr, er_kamp)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $rader = $pdo->query("
                SELECT r.trening_id, r.lag_id AS rekke_lag, r.rekke_nr,
                       r.keeper, r.venstre_back, r.hoeyre_back, r.venstre_wing, r.senter, r.hoeyre_wing,
                       t.lag_id, t.dato,
                       (SELECT COUNT(*) FROM kampsekretariat_kamper k WHERE k.trening_id = t.id) AS er_kamp
                FROM rekker r
                JOIN treninger t ON t.id = r.trening_id
            ")->fetchAll();
            foreach ($rader as $r) {
                foreach ($posisjoner as $pos) {
                    if ($r[$pos] !== null && $r[$pos] > 0) {
                        $ins->execute([
                            $r['lag_id'], $r[$pos], $r['trening_id'],
                            $r['dato'], $pos, $r['rekke_lag'], $r['rekke_nr'],
                            (int)$r['er_kamp'] > 0 ? 1 : 0,
                        ]);
                    }
                }
            }
        }
    ],
    '1.9.47' => [
        'Kampsekretariat: opphevet-kolonne på utvisninger',
        function(HockeyDb $pdo): void {
            $cols = array_column($pdo->query("PRAGMA table_info(kampsekretariat_utvisninger)")->fetchAll(), 'name');
            if (!in_array('opphevet', $cols)) {
                $pdo->exec("ALTER TABLE kampsekretariat_utvisninger ADD COLUMN opphevet INTEGER NOT NULL DEFAULT 0");
            }
        }
    ],
    '1.9.51' => [
        'Spillere: skjul_statistikk-flagg på lag_spillere',
        function(HockeyDb $pdo): void {
            $cols = array_column($pdo->query("PRAGMA table_info(lag_spillere)")->fetchAll(), 'name');
            if (!in_array('skjul_statistikk', $cols)) {
                $pdo->exec("ALTER TABLE lag_spillere ADD COLUMN skjul_statistikk INTEGER NOT NULL DEFAULT 0");
            }
        }
    ],
    '1.9.53' => [
        'Kampsekretariat: opprettet-kolonne for duplikatdeteksjon ved to operatører',
        function(HockeyDb $pdo): void {
            $cols = array_column($pdo->query("PRAGMA table_info(kampsekretariat_maal)")->fetchAll(), 'name');
            if (!in_array('opprettet', $cols)) {
                $pdo->exec("ALTER TABLE kampsekretariat_maal ADD COLUMN opprettet DATETIME DEFAULT (datetime('now','localtime'))");
            }
            $cols2 = array_column($pdo->query("PRAGMA table_info(kampsekretariat_utvisninger)")->fetchAll(), 'name');
            if (!in_array('opprettet', $cols2)) {
                $pdo->exec("ALTER TABLE kampsekretariat_utvisninger ADD COLUMN opprettet DATETIME DEFAULT (datetime('now','localtime'))");
            }
        }
    ],
    '1.9.60' => [
        'bruker_varsler: personlige e-postvarselinnstillinger per bruker og lag',
        function(HockeyDb $pdo): void {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS bruker_varsler (
                    bruker_id    INTEGER NOT NULL REFERENCES brukere(id) ON DELETE CASCADE,
                    varsel_type  TEXT    NOT NULL DEFAULT 'registrering',
                    lag_id       INTEGER NOT NULL,
                    aktiv        INTEGER NOT NULL DEFAULT 1,
                    PRIMARY KEY (bruker_id, varsel_type, lag_id)
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_bruker_varsler ON bruker_varsler (bruker_id, varsel_type)");
        }
    ],
];

$pdo = db();

$les_db_versjon = function() use ($pdo): int {
    $s = $pdo->prepare("SELECT MAX(CAST(verdi AS INTEGER)) FROM innstillinger WHERE nokkel = 'db_versjon'");
    $s->execute();
    return (int)($s->fetchColumn() ?: 1);
};

// PRG: hent resultater fra forrige POST-kjøring
$kjort = $_SESSION['mig_kjort'] ?? [];
$feil  = $_SESSION['mig_feil']  ?? [];
unset($_SESSION['mig_kjort'], $_SESSION['mig_feil']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valider()) {
    $db_versjon  = $les_db_versjon();
    $kjort_post  = [];
    $feil_post   = [];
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
            // Oppdater db_versjon for alle lag (skjema er felles)
            $alle_lag = $pdo->prepare("SELECT id FROM lag");
            $alle_lag->execute();
            $upd = $pdo->prepare("INSERT OR REPLACE INTO innstillinger (lag_id, nokkel, verdi) VALUES (?, 'db_versjon', ?)");
            foreach ($alle_lag->fetchAll() as $l) {
                $upd->execute([$l['id'], (string)$nr]);
            }
            $db_versjon   = $nr;
            $kjort_post[] = "v{$versjon}: {$beskrivelse}";
        } catch (Exception $e) {
            $feil_post[] = "v{$versjon} feilet: " . $e->getMessage();
            break;
        }
    }
    if (empty($kjort_post) && empty($feil_post)) {
        $kjort_post[] = 'Ingen nye migreringer å kjøre.';
    }
    $_SESSION['mig_kjort'] = $kjort_post;
    $_SESSION['mig_feil']  = $feil_post;
    redirect('admin/migrering');
}

$db_versjon = $les_db_versjon();

// Beregn antall ventende migreringer (etter eventuell kjøring)
$antall_ventende = 0;
foreach ($migreringer as $versjon => $_) {
    if ((int)str_replace('.', '', $versjon) > $db_versjon) $antall_ventende++;
}

$sidetittel = 'Databasemigrering';
require __DIR__ . '/../includes/header.php';
?>
<div class="side-innhold side-innhold--bred">
    <div class="admin-layout">

        <?php require __DIR__ . '/../views/admin/sidemeny.php'; ?>

        <div>
            <div class="sidetopp">
                <h1 class="sidetopp__tittel">Databasemigrering</h1>
                <span class="merke merke--gra">DB-versjon: <?= $db_versjon ?> &nbsp;/&nbsp; App: <?= h(APP_VERSION) ?></span>
            </div>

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

            <?php if ($antall_ventende === 0): ?>
                <div class="melding melding--ok" style="margin-bottom:var(--gap-m)">
                    Alle migreringer er kjørt. Databasen er oppdatert.
                </div>
            <?php else: ?>
                <div class="melding melding--advarsel" style="margin-bottom:var(--gap-m)">
                    <?= $antall_ventende ?> migrasjon<?= $antall_ventende > 1 ? 'er' : '' ?> venter.
                    Kjør dem nå for å oppdatere databaseskjemaet.
                </div>
            <?php endif; ?>

            <div class="kort">
                <div class="kort__tittel">Migreringsoversikt</div>
                <ul style="margin:0.5rem 0 1rem 1.5rem">
                    <?php foreach ($migreringer as $versjon => [$beskrivelse, $sql]): ?>
                        <?php $nr = (int)str_replace('.', '', $versjon); ?>
                        <?php $er_kjort = $nr <= $db_versjon; ?>
                        <li style="margin-bottom:0.4rem;<?= $er_kjort ? 'opacity:0.5' : '' ?>">
                            <div style="display:flex;align-items:baseline;gap:0.5rem;flex-wrap:wrap">
                                <span style="flex:1 1 auto"><strong>v<?= h($versjon) ?></strong> – <?= h($beskrivelse) ?></span>
                                <span style="flex-shrink:0;white-space:nowrap;color:<?= $er_kjort ? '#1a7a4a' : '#c0392b' ?>">
                                    <?= $er_kjort ? '✔ Kjørt' : '● Venter' ?>
                                </span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($antall_ventende > 0): ?>
                <form method="POST">
                    <?= csrf_felt() ?>
                    <button class="knapp knapp--primaer" type="submit">Kjør <?= $antall_ventende ?> ventende migrasjon<?= $antall_ventende > 1 ? 'er' : '' ?></button>
                </form>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
