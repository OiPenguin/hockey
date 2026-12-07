-- Hockey-app installasjonsscript
-- Versjon 1.0.0 (SQLite, multilag)
-- Trygt å kjøre på nytt (idempotent)

PRAGMA foreign_keys = ON;
PRAGMA journal_mode = WAL;

-- Lag (hockey-team – ett per slug)
CREATE TABLE IF NOT EXISTS lag (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    slug      TEXT    NOT NULL UNIQUE,
    navn      TEXT    NOT NULL,
    aktiv     INTEGER NOT NULL DEFAULT 1,
    opprettet TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
);

INSERT OR IGNORE INTO lag (id, slug, navn) VALUES (1, 'furusetveteran', 'Furuset-veteraner');

-- Brukere (admin/superadmin-logins)
-- lag_id NULL = superadmin (kan se alle lag)
CREATE TABLE IF NOT EXISTS brukere (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    lag_id       INTEGER DEFAULT NULL REFERENCES lag(id) ON DELETE SET NULL,
    navn         TEXT    NOT NULL,
    epost        TEXT    NOT NULL UNIQUE,
    passord_hash TEXT    NOT NULL,
    rolle        INTEGER NOT NULL DEFAULT 2,
    aktiv        INTEGER NOT NULL DEFAULT 1,
    opprettet    TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
);

-- Spillere
CREATE TABLE IF NOT EXISTS spillere (
    id                      INTEGER PRIMARY KEY AUTOINCREMENT,
    lag_id                  INTEGER NOT NULL DEFAULT 1 REFERENCES lag(id) ON DELETE CASCADE,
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
);

CREATE TRIGGER IF NOT EXISTS spillere_endret
    AFTER UPDATE ON spillere
    FOR EACH ROW
BEGIN
    UPDATE spillere SET endret = datetime('now', 'localtime') WHERE id = NEW.id;
END;

-- Treningssteder (lag_id NULL = delt/globalt sted)
CREATE TABLE IF NOT EXISTS steder (
    id      INTEGER PRIMARY KEY AUTOINCREMENT,
    lag_id  INTEGER DEFAULT NULL REFERENCES lag(id) ON DELETE SET NULL,
    navn    TEXT    NOT NULL,
    adresse TEXT    DEFAULT NULL,
    aktiv   INTEGER NOT NULL DEFAULT 1,
    UNIQUE(lag_id, navn)
);

-- Treningsøkter
CREATE TABLE IF NOT EXISTS treninger (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    lag_id       INTEGER NOT NULL DEFAULT 1 REFERENCES lag(id) ON DELETE CASCADE,
    dato         TEXT    NOT NULL,
    starttid     TEXT    DEFAULT NULL,
    sluttid      TEXT    DEFAULT NULL,
    sted_id      INTEGER DEFAULT NULL REFERENCES steder(id) ON DELETE SET NULL,
    kommentar    TEXT    DEFAULT NULL,
    opprettet_av INTEGER DEFAULT NULL REFERENCES brukere(id) ON DELETE SET NULL,
    opprettet    TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
);

-- Deltakelse per trening
CREATE TABLE IF NOT EXISTS deltakelse (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    trening_id INTEGER NOT NULL REFERENCES treninger(id) ON DELETE CASCADE,
    spiller_id INTEGER NOT NULL REFERENCES spillere(id)  ON DELETE CASCADE,
    opprettet  TEXT    NOT NULL DEFAULT (datetime('now', 'localtime')),
    UNIQUE(trening_id, spiller_id)
);

-- Rekker (lagoppstilling per trening)
-- lag_id her = 1 (Lag A) eller 2 (Lag B) innad i treningsøkten – ikke FK til lag-tabellen
CREATE TABLE IF NOT EXISTS rekker (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    trening_id   INTEGER NOT NULL REFERENCES treninger(id) ON DELETE CASCADE,
    lag_id       INTEGER NOT NULL,
    lag_navn     TEXT    NOT NULL DEFAULT '',
    rekke_nr     INTEGER NOT NULL,
    keeper       INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
    venstre_back INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
    hoeyre_back  INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
    venstre_wing INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
    senter       INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
    hoeyre_wing  INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
    opprettet    TEXT    NOT NULL DEFAULT (datetime('now', 'localtime')),
    endret       TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
);

CREATE TRIGGER IF NOT EXISTS rekker_endret
    AFTER UPDATE ON rekker
    FOR EACH ROW
BEGIN
    UPDATE rekker SET endret = datetime('now', 'localtime') WHERE id = NEW.id;
END;

-- Systeminnstillinger (nøkkel/verdi per lag)
CREATE TABLE IF NOT EXISTS innstillinger (
    id     INTEGER PRIMARY KEY AUTOINCREMENT,
    lag_id INTEGER NOT NULL DEFAULT 1,
    nokkel TEXT    NOT NULL,
    verdi  TEXT    DEFAULT NULL,
    UNIQUE(lag_id, nokkel)
);

-- Husket innlogging (90 dager, per enhet)
CREATE TABLE IF NOT EXISTS innlogging_tokens (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    bruker_id INTEGER NOT NULL REFERENCES brukere(id) ON DELETE CASCADE,
    token     TEXT    NOT NULL UNIQUE,
    utloper   TEXT    NOT NULL,
    opprettet TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
);

-- Passord-tokens (reset og engangskode)
CREATE TABLE IF NOT EXISTS passord_tokens (
    id        INTEGER PRIMARY KEY AUTOINCREMENT,
    bruker_id INTEGER NOT NULL REFERENCES brukere(id) ON DELETE CASCADE,
    token     TEXT    NOT NULL,
    type      TEXT    NOT NULL DEFAULT 'reset' CHECK(type IN ('reset','otp','totp')),
    utloper   TEXT    NOT NULL,
    brukt     INTEGER NOT NULL DEFAULT 0,
    opprettet TEXT    NOT NULL DEFAULT (datetime('now', 'localtime'))
);

-- Standard innstillinger for lag 1
INSERT OR IGNORE INTO innstillinger (lag_id, nokkel, verdi) VALUES
    (1, 'sitenavn',       'Furuset-veteraner'),
    (1, 'slogan',         ''),
    (1, 'farge_primaer',  '#1a5276'),
    (1, 'farge_aksent',   '#e74c3c'),
    (1, 'farge_bakgrunn', '#f4f6f8'),
    (1, 'lag_a_navn',     'Lag A'),
    (1, 'lag_b_navn',     'Lag B'),
    (1, 'modul_rekker',   '1'),
    (1, 'installert',     '1'),
    (1, 'db_versjon',     '100');
