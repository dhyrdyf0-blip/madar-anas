CREATE TABLE IF NOT EXISTS content (
    kind ENUM('programs', 'services') NOT NULL,
    id TEXT NOT NULL CHECK (CHAR_LENGTH(id) > 0),
    id_hash BINARY(32) GENERATED ALWAYS AS (UNHEX(SHA2(id, 256))) STORED,
    title TEXT NOT NULL CHECK (CHAR_LENGTH(TRIM(title)) > 0),
    category TEXT NOT NULL,
    description TEXT NOT NULL CHECK (CHAR_LENGTH(TRIM(description)) > 0),
    published TINYINT NOT NULL CHECK (published IN (0, 1)),
    position INT UNSIGNED NOT NULL,
    UNIQUE KEY content_identity (kind, id_hash),
    KEY content_order (kind, position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin;

CREATE TABLE IF NOT EXISTS contact_settings (
    id TINYINT PRIMARY KEY CHECK (id = 1),
    email TEXT NOT NULL,
    instagram TEXT NOT NULL,
    address TEXT NOT NULL,
    whatsapp TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS madar_schema (
    id TINYINT PRIMARY KEY CHECK (id = 1),
    version SMALLINT UNSIGNED NOT NULL
) ENGINE=InnoDB;
