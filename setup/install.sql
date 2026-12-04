-- Hockey-app installasjonsscript
-- Versjon 0.1.0
-- Trygt å kjøre på nytt (idempotent)

SET NAMES utf8mb4;
SET time_zone = '+01:00';

-- Brukere (admin/superadmin-logins)
CREATE TABLE IF NOT EXISTS brukere (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    navn         VARCHAR(255) NOT NULL,
    epost        VARCHAR(255) NOT NULL,
    passord_hash VARCHAR(255) NOT NULL,
    rolle        TINYINT(1)   NOT NULL DEFAULT 2,
    aktiv        TINYINT(1)   NOT NULL DEFAULT 1,
    opprettet    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unik_epost (epost)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Spillere
CREATE TABLE IF NOT EXISTS spillere (
    id                      INT AUTO_INCREMENT PRIMARY KEY,
    fornavn                 VARCHAR(100) NOT NULL,
    etternavn               VARCHAR(100) NOT NULL,
    visningsnavn            VARCHAR(100) DEFAULT NULL,
    epost                   VARCHAR(255) DEFAULT NULL,
    telefon                 VARCHAR(50)  DEFAULT NULL,
    posisjon1               VARCHAR(50)  DEFAULT NULL,
    posisjon2               VARCHAR(50)  DEFAULT NULL,
    posisjon3               VARCHAR(50)  DEFAULT NULL,
    nivaa                   TINYINT(1)   NOT NULL DEFAULT 5,
    foretrukket_medspiller1 INT          DEFAULT NULL,
    foretrukket_medspiller2 INT          DEFAULT NULL,
    spillerstatus           ENUM('lag','gjest') NOT NULL DEFAULT 'lag',
    bilde                   VARCHAR(255) DEFAULT NULL,
    notat                   TEXT         DEFAULT NULL,
    aktiv                   TINYINT(1)   NOT NULL DEFAULT 1,
    opprettet               DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    endret                  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_sp_medsp1 FOREIGN KEY (foretrukket_medspiller1) REFERENCES spillere(id) ON DELETE SET NULL,
    CONSTRAINT fk_sp_medsp2 FOREIGN KEY (foretrukket_medspiller2) REFERENCES spillere(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Treningssteder
CREATE TABLE IF NOT EXISTS steder (
    id       INT AUTO_INCREMENT PRIMARY KEY,
    navn     VARCHAR(255) NOT NULL,
    adresse  VARCHAR(255) DEFAULT NULL,
    aktiv    TINYINT(1)   NOT NULL DEFAULT 1,
    UNIQUE KEY unik_stednavn (navn)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Treningsøkter
CREATE TABLE IF NOT EXISTS treninger (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    dato         DATE        NOT NULL,
    starttid     TIME        DEFAULT NULL,
    sluttid      TIME        DEFAULT NULL,
    sted_id      INT         DEFAULT NULL,
    kommentar    TEXT        DEFAULT NULL,
    opprettet_av INT         DEFAULT NULL,
    opprettet    DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_tr_sted    FOREIGN KEY (sted_id)      REFERENCES steder(id) ON DELETE SET NULL,
    CONSTRAINT fk_tr_bruker  FOREIGN KEY (opprettet_av) REFERENCES brukere(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Deltakelse per trening
CREATE TABLE IF NOT EXISTS deltakelse (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    trening_id  INT NOT NULL,
    spiller_id  INT NOT NULL,
    opprettet   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unik_deltakelse (trening_id, spiller_id),
    CONSTRAINT fk_del_trening FOREIGN KEY (trening_id) REFERENCES treninger(id) ON DELETE CASCADE,
    CONSTRAINT fk_del_spiller FOREIGN KEY (spiller_id) REFERENCES spillere(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rekker (lagoppstilling per trening)
CREATE TABLE IF NOT EXISTS rekker (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    trening_id      INT         NOT NULL,
    lag_id          TINYINT(1)  NOT NULL,  -- 1 = lag A, 2 = lag B
    lag_navn        VARCHAR(100) NOT NULL DEFAULT '',
    rekke_nr        TINYINT(1)  NOT NULL,  -- 1 = første rekke, 2 = andre rekke
    keeper          INT         DEFAULT NULL,
    venstre_back    INT         DEFAULT NULL,
    hoeyre_back     INT         DEFAULT NULL,
    venstre_wing    INT         DEFAULT NULL,
    senter          INT         DEFAULT NULL,
    hoeyre_wing     INT         DEFAULT NULL,
    opprettet       DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    endret          DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rek_trening  FOREIGN KEY (trening_id)   REFERENCES treninger(id) ON DELETE CASCADE,
    CONSTRAINT fk_rek_keeper   FOREIGN KEY (keeper)        REFERENCES spillere(id) ON DELETE SET NULL,
    CONSTRAINT fk_rek_vb       FOREIGN KEY (venstre_back)  REFERENCES spillere(id) ON DELETE SET NULL,
    CONSTRAINT fk_rek_hb       FOREIGN KEY (hoeyre_back)   REFERENCES spillere(id) ON DELETE SET NULL,
    CONSTRAINT fk_rek_vw       FOREIGN KEY (venstre_wing)  REFERENCES spillere(id) ON DELETE SET NULL,
    CONSTRAINT fk_rek_s        FOREIGN KEY (senter)        REFERENCES spillere(id) ON DELETE SET NULL,
    CONSTRAINT fk_rek_hw       FOREIGN KEY (hoeyre_wing)   REFERENCES spillere(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Systeminnstillinger (nøkkel/verdi)
CREATE TABLE IF NOT EXISTS innstillinger (
    id       INT AUTO_INCREMENT PRIMARY KEY,
    nokkel   VARCHAR(100) NOT NULL,
    verdi    TEXT         DEFAULT NULL,
    UNIQUE KEY unik_nokkel (nokkel)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standard innstillinger
INSERT INTO innstillinger (nokkel, verdi) VALUES
    ('sitenavn',       'Hockey-app'),
    ('slogan',         ''),
    ('farge_primaer',  '#1a5276'),
    ('farge_aksent',   '#e74c3c'),
    ('farge_bakgrunn', '#f4f6f8'),
    ('lag_a_navn',     'Lag A'),
    ('lag_b_navn',     'Lag B'),
    ('modul_rekker',   '1'),
    ('installert',     '1'),
    ('db_versjon',     '1')
ON DUPLICATE KEY UPDATE nokkel = nokkel;
