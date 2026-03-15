<?php
/**
 * Ersteinrichtung ausführen – nur wenn noch kein User existiert.
 * POST: { username, display, password, provider, apiKey, model, baseUrl }
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

if (!db_available()) {
    http_response_code(503);
    echo json_encode(['error' => 'Datenbank nicht verfügbar.']);
    exit;
}

$pdo = db();

// Sicherheitscheck: nur wenn noch kein User existiert
$count = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
if ($count > 0) {
    http_response_code(403);
    echo json_encode(['error' => 'Setup bereits abgeschlossen.']);
    exit;
}

$body    = json_decode(file_get_contents('php://input'), true) ?? [];
$username = trim($body['username'] ?? '');
$display  = trim($body['display']  ?? '') ?: $username;
$password = $body['password'] ?? '';
$provider = strtolower(trim($body['provider'] ?? 'mistral'));
$apiKey   = trim($body['apiKey']   ?? '');
$model    = trim($body['model']    ?? '');
$baseUrl  = trim($body['baseUrl']  ?? '');

if (strlen($username) < 2 || strlen($password) < 6) {
    echo json_encode(['error' => 'Ungültige Eingaben.']);
    exit;
}

// Modell-Default
if (empty($model)) {
    $model = match($provider) {
        'openai'  => 'gpt-4o-mini',
        'claude'  => 'claude-haiku-4-5-20251001',
        'groq'    => 'llama-3.3-70b-versatile',
        'ollama'  => 'llama3.2',
        default   => 'mistral-small-latest',
    };
}

try {
    // Admin-User erstellen
    $pdo->prepare(
        "INSERT INTO users (username, password, display_name, is_admin) VALUES (?,?,?,1)"
    )->execute([$username, password_hash($password, PASSWORD_BCRYPT), $display]);

    // KI-Config speichern
    $pdo->prepare(
        "INSERT INTO ai_config (id, provider, api_key, model, base_url) VALUES (1,?,?,?,?)
         ON DUPLICATE KEY UPDATE provider=VALUES(provider), api_key=VALUES(api_key),
         model=VALUES(model), base_url=VALUES(base_url)"
    )->execute([$provider, $apiKey, $model, $baseUrl]);

    echo json_encode(['ok' => true]);

} catch (PDOException $e) {
    error_log('setup_init: ' . $e->getMessage());
    echo json_encode(['error' => 'Datenbankfehler: ' . $e->getMessage()]);
}
