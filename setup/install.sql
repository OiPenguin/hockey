-- Hockey-app installasjonsscript
-- Versjon 0.3.0 (SQLite)
-- Trygt å kjøre på nytt (idempotent)

PRAGMA foreign_keys = ON;
PRAGMA journal_mode = WAL;

-- Brukere (admin/superadmin-logins)
CREATE TABLE IF NOT EXISTS brukere (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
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
    fornavn                 TEXT    NOT NULL,
    etternavn               TEXT    NOT NULL,
    visningsnavn            TEXT    DEFAULT NULL,
    epost                   TEXT    DEFAULT NULL,
    telefon                 TEXT    DEFAULT NULL,
    posisjon1               TEXT    DEFAULT NULL,
    posisjon2               TEXT    DEFAULT NULL,
    posisjon3               TEXT    DEFAULT NULL,
    nivaa                   INTEGER NOT NULL DEFAULT 5,
    foretrukket_medspiller1 INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
    foretrukket_medspiller2 INTEGER DEFAULT NULL REFERENCES spillere(id) ON DELETE SET NULL,
    spillerstatus           TEXT    NOT NULL DEFAULT 'lag' CHECK(spillerstatus IN ('lag','gjest')),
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

-- Treningssteder
CREATE TABLE IF NOT EXISTS steder (
    id      INTEGER PRIMARY KEY AUTOINCREMENT,
    navn    TEXT    NOT NULL UNIQUE,
    adresse TEXT    DEFAULT NULL,
    aktiv   INTEGER NOT NULL DEFAULT 1
);

-- Treningsøkter
CREATE TABLE IF NOT EXISTS treninger (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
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

-- Systeminnstillinger (nøkkel/verdi)
CREATE TABLE IF NOT EXISTS innstillinger (
    id     INTEGER PRIMARY KEY AUTOINCREMENT,
    nokkel TEXT    NOT NULL UNIQUE,
    verdi  TEXT    DEFAULT NULL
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

-- Standard innstillinger
INSERT OR IGNORE INTO innstillinger (nokkel, verdi) VALUES
    ('sitenavn',       'Hockey-app'),
    ('slogan',         ''),
    ('farge_primaer',  '#1a5276'),
    ('farge_aksent',   '#e74c3c'),
    ('farge_bakgrunn', '#f4f6f8'),
    ('lag_a_navn',     'Lag A'),
    ('lag_b_navn',     'Lag B'),
    ('modul_rekker',   '1'),
    ('installert',     '1'),
    ('db_versjon',     '3');
