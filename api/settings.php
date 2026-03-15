<?php
/**
 * Admin-Einstellungen: KI-Konfiguration + Benutzer verwalten
 *
 * GET  /api/settings.php?action=get_ai       → aktuelle KI-Config (ohne Key)
 * POST /api/settings.php { action: save_ai, provider, api_key, model, base_url }
 * POST /api/settings.php { action: create_user, username, password, display_name, is_admin }
 * GET  /api/settings.php?action=list_users
 * POST /api/settings.php { action: delete_user, id }
 * POST /api/settings.php { action: change_password, old_password, new_password }
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

require_login();

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $body['action'] ?? ($_GET['action'] ?? '');

switch ($action) {

    // ---- KI-Config laden (ohne API-Key im Klartext) ----------
    case 'get_ai':
        require_admin();
        $row = db()->query("SELECT provider, model, base_url, LENGTH(api_key) > 0 AS has_key FROM ai_config LIMIT 1")->fetch();
        echo json_encode($row ?: ['provider' => 'mistral', 'model' => DEFAULT_AI_MODEL, 'has_key' => false]);
        break;

    // ---- KI-Config speichern ---------------------------------
    case 'save_ai':
        require_admin();
        $provider = strtolower(trim($body['provider'] ?? 'mistral'));
        $apiKey   = trim($body['api_key'] ?? '');
        $model    = trim($body['model']   ?? '');
        $baseUrl  = trim($body['base_url'] ?? '');

        if (empty($model)) {
            $model = match($provider) {
                'openai'  => DEFAULT_MODEL_OPENAI,
                'claude'  => DEFAULT_MODEL_CLAUDE,
                'ollama'  => DEFAULT_MODEL_OLLAMA,
                default   => DEFAULT_MODEL_MISTRAL,
            };
        }

        $pdo = db();
        // Wenn kein neuer Key eingegeben, alten behalten
        if (!empty($apiKey)) {
            $pdo->prepare("UPDATE ai_config SET provider=?, api_key=?, model=?, base_url=? WHERE id=1")
                ->execute([$provider, $apiKey, $model, $baseUrl]);
        } else {
            $pdo->prepare("UPDATE ai_config SET provider=?, model=?, base_url=? WHERE id=1")
                ->execute([$provider, $model, $baseUrl]);
        }

        echo json_encode(['ok' => true]);
        break;

    // ---- Benutzer auflisten ----------------------------------
    case 'list_users':
        require_admin();
        $rows = db()->query("SELECT id, username, display_name, is_admin, is_active, last_login, created_at FROM users ORDER BY id")->fetchAll();
        echo json_encode(['users' => $rows]);
        break;

    // ---- Benutzer erstellen ----------------------------------
    case 'create_user':
        require_admin();
        $username    = trim($body['username']     ?? '');
        $password    = $body['password']           ?? '';
        $displayName = trim($body['display_name'] ?? '');
        $isAdmin     = !empty($body['is_admin']) ? 1 : 0;

        if (strlen($username) < 2) { echo json_encode(['error' => 'Benutzername zu kurz.']); exit; }
        if (strlen($password) < 6) { echo json_encode(['error' => 'Passwort min. 6 Zeichen.']); exit; }

        try {
            db()->prepare("INSERT INTO users (username, password, display_name, is_admin) VALUES (?,?,?,?)")
               ->execute([$username, password_hash($password, PASSWORD_BCRYPT), $displayName ?: $username, $isAdmin]);
            echo json_encode(['ok' => true, 'id' => (int)db()->lastInsertId()]);
        } catch (PDOException $e) {
            echo json_encode(['error' => 'Benutzername bereits vergeben.']);
        }
        break;

    // ---- Benutzer löschen ------------------------------------
    case 'delete_user':
        require_admin();
        $id = (int)($body['id'] ?? 0);
        if ($id === (int)$_SESSION['user_id']) { echo json_encode(['error' => 'Eigenen Account nicht löschbar.']); exit; }
        db()->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
        echo json_encode(['ok' => true]);
        break;

    // ---- Eigenes Passwort ändern -----------------------------
    case 'change_password':
        $oldPw = $body['old_password'] ?? '';
        $newPw = $body['new_password'] ?? '';
        if (strlen($newPw) < 6) { echo json_encode(['error' => 'Neues Passwort min. 6 Zeichen.']); exit; }

        $user = db()->prepare("SELECT password FROM users WHERE id = ?")->execute([$_SESSION['user_id']]);
        $user = db()->query("SELECT password FROM users WHERE id = " . (int)$_SESSION['user_id'])->fetch();

        if (!$user || !password_verify($oldPw, $user['password'])) {
            echo json_encode(['error' => 'Altes Passwort falsch.']); exit;
        }
        db()->prepare("UPDATE users SET password = ? WHERE id = ?")
            ->execute([password_hash($newPw, PASSWORD_BCRYPT), $_SESSION['user_id']]);
        echo json_encode(['ok' => true]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Unbekannte Aktion.']);
}
