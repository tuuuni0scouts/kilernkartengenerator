<?php
/**
 * Auth-Endpunkt
 * POST /api/auth.php  { "action": "login"|"logout", "username": "", "password": "" }
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $body['action'] ?? ($_POST['action'] ?? '');

switch ($action) {

    case 'login':
        $username = trim($body['username'] ?? '');
        $password = $body['password'] ?? '';

        if (empty($username) || empty($password)) {
            http_response_code(400);
            echo json_encode(['error' => 'Benutzername und Passwort erforderlich.']);
            exit;
        }

        if (!db_available()) {
            http_response_code(503);
            echo json_encode(['error' => 'Datenbank nicht erreichbar. Bitte Setup prüfen.']);
            exit;
        }

        $stmt = db()->prepare('SELECT * FROM users WHERE username = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Falscher Benutzername oder Passwort.']);
            exit;
        }

        // Login speichern
        $_SESSION['user_id']      = $user['id'];
        $_SESSION['username']     = $user['username'];
        $_SESSION['display_name'] = $user['display_name'] ?: $user['username'];
        $_SESSION['is_admin']     = (bool)$user['is_admin'];

        db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);

        echo json_encode([
            'ok'           => true,
            'display_name' => $_SESSION['display_name'],
            'is_admin'     => $_SESSION['is_admin'],
        ]);
        break;

    case 'logout':
        session_destroy();
        echo json_encode(['ok' => true]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Unbekannte Aktion.']);
}
