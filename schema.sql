-- =============================================================
-- Kilernkarten Generator – Datenbankschema v1.1
-- MariaDB / MySQL
-- =============================================================
-- mysql -u kilernkarten -p kilernkarten < schema.sql
-- =============================================================

USE kilernkarten;

-- ---- Benutzer ------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id           INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    username     VARCHAR(64)   NOT NULL,
    password     VARCHAR(255)  NOT NULL,   -- bcrypt hash
    display_name VARCHAR(128)  DEFAULT NULL,
    is_admin     TINYINT(1)    DEFAULT 0,
    is_active    TINYINT(1)    DEFAULT 1,
    created_at   TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    last_login   TIMESTAMP     NULL,
    UNIQUE KEY uq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---- KI-Konfiguration (global, nur Admin) -------------------
CREATE TABLE IF NOT EXISTS ai_config (
    id         INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    provider   VARCHAR(64)   NOT NULL DEFAULT 'mistral',
    api_key    VARCHAR(512)  DEFAULT NULL,
    model      VARCHAR(128)  DEFAULT 'mistral-small-latest',
    base_url   VARCHAR(512)  DEFAULT NULL,
    updated_at TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Eine Zeile vorbelegen
INSERT IGNORE INTO ai_config (id, provider, model) VALUES (1, 'mistral', 'mistral-small-latest');

-- ---- Sessions ------------------------------------------------
CREATE TABLE IF NOT EXISTS sessions (
    id         INT UNSIGNED     AUTO_INCREMENT PRIMARY KEY,
    session_id VARCHAR(128)     NOT NULL,
    user_id    INT UNSIGNED     DEFAULT NULL,
    created_at TIMESTAMP        DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_session (session_id),
    KEY fk_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---- Kartensets ----------------------------------------------
CREATE TABLE IF NOT EXISTS card_sets (
    id           INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED  DEFAULT NULL,
    title        VARCHAR(255)  NOT NULL DEFAULT 'Kartenset',
    type         ENUM('anki','quizlet') NOT NULL DEFAULT 'anki',
    ai_provider  VARCHAR(64)   NOT NULL DEFAULT 'mistral',
    cards        JSON          NOT NULL,
    source_files TEXT          DEFAULT NULL,
    created_at   TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user (user_id),
    KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
