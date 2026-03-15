<?php
/**
 * History API – gespeicherte Kartensets des eingeloggten Users
 *
 * GET    /api/history.php          → Liste
 * GET    /api/history.php?id=X     → Einzelnes Set
 * DELETE /api/history.php?id=X     → Löschen
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Nicht eingeloggt.']);
    exit;
}

if (!db_available()) {
    http_response_code(503);
    echo json_encode(['error' => 'Datenbank nicht verfügbar.']);
    exit;
}

$pdo    = db();
$userId = (int)$_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'GET':
        if ($id !== null) {
            $stmt = $pdo->prepare(
                'SELECT id, title, type, ai_provider, cards, source_files, created_at
                 FROM card_sets WHERE id = ? AND user_id = ?'
            );
            $stmt->execute([$id, $userId]);
            $row = $stmt->fetch();
            if (!$row) { http_response_code(404); echo json_encode(['error' => 'Set nicht gefunden.']); exit; }
            $row['cards'] = json_decode($row['cards'], true);
            echo json_encode($row);
        } else {
            $stmt = $pdo->prepare(
                'SELECT id, title, type, ai_provider, source_files, created_at, JSON_LENGTH(cards) AS card_count
                 FROM card_sets WHERE user_id = ?
                 ORDER BY created_at DESC LIMIT 50'
            );
            $stmt->execute([$userId]);
            echo json_encode(['sets' => $stmt->fetchAll()]);
        }
        break;

    case 'DELETE':
        if (!$id) { http_response_code(400); echo json_encode(['error' => 'ID fehlt.']); exit; }
        $stmt = $pdo->prepare('DELETE FROM card_sets WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        echo json_encode(['deleted' => $stmt->rowCount() > 0]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Methode nicht erlaubt.']);
}
