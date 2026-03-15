<?php
/**
 * History API – gespeicherte Kartensets verwalten
 *
 * GET  /api/history.php          → Liste aller Sets der Session
 * GET  /api/history.php?id=X     → Einzelnes Set laden
 * DELETE /api/history.php?id=X   → Set löschen
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (!db_available()) {
    http_response_code(503);
    echo json_encode(['error' => 'Datenbank nicht verfügbar']);
    exit;
}

$pdo       = db();
$sessionId = session_id();
$method    = $_SERVER['REQUEST_METHOD'];
$id        = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {
    case 'GET':
        if ($id !== null) {
            // Einzelnes Set laden
            $stmt = $pdo->prepare(
                'SELECT id, title, type, ai_provider, cards, source_files, created_at
                 FROM card_sets WHERE id = ? AND session_id = ?'
            );
            $stmt->execute([$id, $sessionId]);
            $row = $stmt->fetch();

            if (!$row) {
                http_response_code(404);
                echo json_encode(['error' => 'Set nicht gefunden']);
                exit;
            }
            $row['cards'] = json_decode($row['cards'], true);
            echo json_encode($row);
        } else {
            // Liste aller Sets
            $stmt = $pdo->prepare(
                'SELECT id, title, type, ai_provider, source_files, created_at,
                        JSON_LENGTH(cards) AS card_count
                 FROM card_sets WHERE session_id = ?
                 ORDER BY created_at DESC LIMIT 50'
            );
            $stmt->execute([$sessionId]);
            echo json_encode(['sets' => $stmt->fetchAll()]);
        }
        break;

    case 'DELETE':
        if ($id === null) {
            http_response_code(400);
            echo json_encode(['error' => 'ID fehlt']);
            exit;
        }
        $stmt = $pdo->prepare('DELETE FROM card_sets WHERE id = ? AND session_id = ?');
        $stmt->execute([$id, $sessionId]);
        echo json_encode(['deleted' => $stmt->rowCount() > 0]);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Methode nicht erlaubt']);
}
