<?php
// =============================================================
// Kilernkarten Generator – Konfiguration
// =============================================================
// Passe diese Werte in einer lokalen config.local.php an
// (wird von Git ignoriert), damit API-Keys nicht im Repo landen.
// =============================================================

define('APP_VERSION', '1.0.0');
define('APP_NAME', 'Kilernkarten Generator');

// ---- Datenbank -----------------------------------------------
define('DB_HOST', 'localhost');
define('DB_PORT', 3306);
define('DB_NAME', 'kilernkarten');
define('DB_USER', 'kilernkarten');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// ---- Upload --------------------------------------------------
define('UPLOAD_MAX_SIZE', 20 * 1024 * 1024); // 20 MB
define('UPLOAD_DIR', __DIR__ . '/uploads/');

// ---- Standard-KI-Einstellungen (können im UI überschrieben werden) --
define('DEFAULT_AI_PROVIDER', 'mistral');
define('DEFAULT_MODEL_MISTRAL', 'mistral-small-latest');
define('DEFAULT_MODEL_OPENAI', 'gpt-4o-mini');
define('DEFAULT_MODEL_CLAUDE', 'claude-haiku-4-5-20251001');
define('DEFAULT_MODEL_OLLAMA', 'llama3.2');

// ---- Sicherheit ----------------------------------------------
define('MAX_INPUT_CHARS', 60000);   // Max Zeichen pro Verarbeitungsanfrage
define('SESSION_LIFETIME', 86400);  // 24h

// Lokale Überschreibungen laden (nicht versioniert)
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

// Session starten
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'secure'   => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Zeitzone
date_default_timezone_set('Europe/Zurich');
