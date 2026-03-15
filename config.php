<?php
// =============================================================
// Kilernkarten Generator – Konfiguration
// =============================================================
// Passe diese Werte in config.local.php an (nicht im Repo).
// =============================================================

define('APP_VERSION', '1.1.0');
define('APP_NAME', 'Kilernkarten Generator');

// ---- Datenbank -----------------------------------------------
define('DB_HOST', 'localhost');
define('DB_PORT', 3306);
define('DB_NAME', 'kilernkarten');
define('DB_USER', 'kilernkarten');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// ---- Upload --------------------------------------------------
define('UPLOAD_MAX_SIZE', 20 * 1024 * 1024);
define('UPLOAD_DIR', __DIR__ . '/uploads/');

// ---- KI-Konfiguration (serverseitig, kein API-Key im UI) -----
// Provider: mistral | openai | claude | ollama | custom
define('DEFAULT_AI_PROVIDER', 'mistral');
define('DEFAULT_AI_API_KEY',  '');          // ← hier deinen Key eintragen (oder in config.local.php)
define('DEFAULT_AI_MODEL',    'mistral-small-latest');
define('DEFAULT_AI_BASE_URL', '');          // nur für ollama/custom nötig

// ---- Modell-Defaults -----------------------------------------
define('DEFAULT_MODEL_MISTRAL', 'mistral-small-latest');
define('DEFAULT_MODEL_OPENAI',  'gpt-4o-mini');
define('DEFAULT_MODEL_CLAUDE',  'claude-haiku-4-5-20251001');
define('DEFAULT_MODEL_OLLAMA',  'llama3.2');

// ---- Sicherheit ----------------------------------------------
define('MAX_INPUT_CHARS', 60000);
define('SESSION_LIFETIME', 86400 * 7);  // 7 Tage

// ---- Admin-Account (Ersteinrichtung) -------------------------
// Nach dem ersten Login über setup.php werden diese Werte ignoriert.
define('SETUP_SECRET', 'setup1234');   // ← Einrichtungs-Passwort, danach ändern!

// Lokale Überschreibungen (nicht versioniert)
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

// Session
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

date_default_timezone_set('Europe/Zurich');

// ---- Auth-Helper ---------------------------------------------
function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

function require_login(): void {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function is_admin(): bool {
    return !empty($_SESSION['is_admin']);
}

function require_admin(): void {
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        exit('Kein Zugriff.');
    }
}

// ---- KI-Config aus Session/DB holen --------------------------
function get_ai_config(): array {
    // Serverseitig gespeichert (DB oder config.local.php)
    $provider = $_SESSION['ai_provider'] ?? DEFAULT_AI_PROVIDER;
    $apiKey   = $_SESSION['ai_api_key']  ?? DEFAULT_AI_API_KEY;
    $model    = $_SESSION['ai_model']    ?? DEFAULT_AI_MODEL;
    $baseUrl  = $_SESSION['ai_base_url'] ?? DEFAULT_AI_BASE_URL;

    // Aus DB laden falls vorhanden
    if (db_available()) {
        try {
            $row = db()->query("SELECT * FROM ai_config LIMIT 1")->fetch();
            if ($row) {
                $provider = $row['provider'] ?: $provider;
                $apiKey   = $row['api_key']  ?: $apiKey;
                $model    = $row['model']    ?: $model;
                $baseUrl  = $row['base_url'] ?: $baseUrl;
            }
        } catch (Exception $e) {}
    }

    return compact('provider', 'apiKey', 'model', 'baseUrl');
}
