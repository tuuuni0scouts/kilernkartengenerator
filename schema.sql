-- =============================================================
-- Kilernkarten Generator – Datenbankschema
-- MariaDB / MySQL
-- =============================================================
-- Einrichten:
--   CREATE DATABASE kilernkarten CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
--   CREATE USER 'kilernkarten'@'localhost' IDENTIFIED BY 'DEIN_PASSWORT';
--   GRANT ALL ON kilernkarten.* TO 'kilernkarten'@'localhost';
--   mysql -u kilernkarten -p kilernkarten < schema.sql
-- =============================================================

USE kilernkarten;

CREATE TABLE IF NOT EXISTS sessions (
    id         INT UNSIGNED     AUTO_INCREMENT PRIMARY KEY,
    session_id VARCHAR(128)     NOT NULL,
    created_at TIMESTAMP        DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_session (session_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS card_sets (
    id           INT UNSIGNED  AUTO_INCREMENT PRIMARY KEY,
    session_id   VARCHAR(128)  NOT NULL,
    title        VARCHAR(255)  NOT NULL DEFAULT 'Kartenset',
    type         ENUM('anki','quizlet') NOT NULL DEFAULT 'anki',
    ai_provider  VARCHAR(64)   NOT NULL DEFAULT 'mistral',
    cards        JSON          NOT NULL,
    source_files TEXT          DEFAULT NULL,
    created_at   TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    KEY idx_session (session_id),
    KEY idx_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
