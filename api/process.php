<?php
/**
 * Haupt-Endpunkt: Karten aus Text generieren
 * POST /api/process.php
 *
 * Request (JSON):
 * {
 *   "text":      "...",          // Quelltext (vom Client extrahiert)
 *   "mode":      "anki|quizlet",
 *   "language":  "de|en|auto",
 *   "card_count": 20,            // 0 = automatisch
 *   "provider":  "mistral",
 *   "api_key":   "...",
 *   "model":     "...",
 *   "base_url":  "..."           // für Ollama/Custom
 * }
 *
 * Response (JSON):
 * { "cards": [ {"front":"...","back":"..."}, ... ], "count": N, "provider": "..." }
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/ai_client.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Nur POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Nur POST erlaubt']);
    exit;
}

// Request-Body lesen
$raw  = file_get_contents('php://input');
$body = json_decode($raw, true);

if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['error' => 'Ungültiger JSON-Body']);
    exit;
}

// ---- Eingaben validieren / bereinigen --------------------------------

$text      = trim($body['text'] ?? '');
$mode      = in_array($body['mode'] ?? '', ['anki', 'quizlet']) ? $body['mode'] : 'anki';
$language  = $body['language'] ?? 'auto';
$cardCount = max(0, min(100, (int)($body['card_count'] ?? 0)));
$provider  = strtolower(trim($body['provider'] ?? DEFAULT_AI_PROVIDER));
$apiKey    = trim($body['api_key'] ?? '');
$model     = trim($body['model'] ?? '');
$baseUrl   = trim($body['base_url'] ?? '');
$sourceFiles = $body['source_files'] ?? [];
$setTitle  = trim($body['title'] ?? 'Kartenset');

if (empty($text)) {
    http_response_code(400);
    echo json_encode(['error' => 'Kein Text zum Verarbeiten. Bitte mindestens eine Datei hochladen.']);
    exit;
}

// Text kürzen
if (mb_strlen($text) > MAX_INPUT_CHARS) {
    $text = mb_substr($text, 0, MAX_INPUT_CHARS);
}

// ---- Prompts erstellen -----------------------------------------------

$langInstruction = match($language) {
    'de'    => 'Erstelle alle Karten auf DEUTSCH.',
    'en'    => 'Create all cards in ENGLISH.',
    default => 'Verwende die Sprache des Quelltexts.',
};

$countInstruction = $cardCount > 0
    ? "Erstelle genau $cardCount Karten."
    : 'Erstelle so viele Karten wie sinnvoll sind (mindestens 5, maximal 50).';

if ($mode === 'anki') {
    $systemPrompt = <<<PROMPT
Du bist ein Experte für das Erstellen von Lernkarten (Flashcards).
Deine Aufgabe ist es, aus dem bereitgestellten Lernmaterial qualitativ hochwertige Anki-Karteikarten zu erstellen.

Regeln:
- Verwende NUR Informationen aus dem bereitgestellten Quelltext.
- Jede Karte soll eine einzelne, klar abgrenzbare Information abfragen.
- "front" = Frage oder Begriff (kurz, präzise)
- "back" = Antwort oder Definition (klar, vollständig aber prägnant)
- Keine Duplikate.
- {$langInstruction}
- {$countInstruction}

Antworte AUSSCHLIESSLICH mit einem validen JSON-Array ohne Code-Blöcke:
[
  {"front": "Frage oder Begriff", "back": "Antwort oder Erklärung"},
  ...
]
PROMPT;

} else { // quizlet
    $systemPrompt = <<<PROMPT
Du bist ein Experte für das Erstellen von Quizlet-Lernsets.
Deine Aufgabe ist es, aus dem bereitgestellten Lernmaterial ein Quizlet-Lernset zu erstellen.

Regeln:
- Verwende NUR Informationen aus dem bereitgestellten Quelltext.
- "term" = Begriff oder Frage (kurz, präzise)
- "definition" = Definition oder Antwort (klar und vollständig)
- Keine Duplikate.
- {$langInstruction}
- {$countInstruction}

Antworte AUSSCHLIESSLICH mit einem validen JSON-Array ohne Code-Blöcke:
[
  {"term": "Begriff", "definition": "Definition"},
  ...
]
PROMPT;
}

$userMessage = "Hier ist das Lernmaterial, aus dem du Karten erstellen sollst:\n\n---\n$text\n---";

// ---- KI aufrufen -----------------------------------------------------

try {
    $client = new AiClient([
        'provider' => $provider,
        'api_key'  => $apiKey,
        'model'    => $model,
        'base_url' => $baseUrl,
    ]);

    $rawResponse = $client->chat($systemPrompt, $userMessage);

} catch (RuntimeException $e) {
    http_response_code(502);
    echo json_encode(['error' => 'KI-Anfrage fehlgeschlagen: ' . $e->getMessage()]);
    exit;
}

// ---- Antwort parsen --------------------------------------------------

// JSON aus Response extrahieren (manchmal kommt Markdown drum herum)
$jsonStr = extractJson($rawResponse);
$cards   = json_decode($jsonStr, true);

if (!is_array($cards) || empty($cards)) {
    http_response_code(502);
    echo json_encode([
        'error' => 'KI hat kein verwertbares JSON zurückgegeben.',
        'raw'   => substr($rawResponse, 0, 500),
    ]);
    exit;
}

// Karten normalisieren
$normalized = [];
foreach ($cards as $card) {
    if ($mode === 'anki') {
        $front = trim($card['front'] ?? $card['term'] ?? $card['question'] ?? '');
        $back  = trim($card['back']  ?? $card['definition'] ?? $card['answer'] ?? '');
    } else {
        $front = trim($card['term'] ?? $card['front'] ?? $card['question'] ?? '');
        $back  = trim($card['definition'] ?? $card['back'] ?? $card['answer'] ?? '');
    }
    if (!empty($front) && !empty($back)) {
        $normalized[] = ['front' => $front, 'back' => $back];
    }
}

if (empty($normalized)) {
    http_response_code(502);
    echo json_encode(['error' => 'Keine gültigen Karten in der KI-Antwort gefunden.']);
    exit;
}

// ---- In Datenbank speichern (optional) --------------------------------

$setId = null;
if (db_available()) {
    try {
        $pdo = db();
        $sessionId = session_id();

        // Session sicherstellen
        $pdo->prepare('INSERT IGNORE INTO sessions (session_id) VALUES (?)')
            ->execute([$sessionId]);

        $stmt = $pdo->prepare(
            'INSERT INTO card_sets (session_id, title, type, ai_provider, cards, source_files)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $sessionId,
            $setTitle ?: 'Kartenset',
            $mode,
            $provider,
            json_encode($normalized, JSON_UNESCAPED_UNICODE),
            is_array($sourceFiles) ? implode(', ', $sourceFiles) : '',
        ]);
        $setId = (int)$pdo->lastInsertId();
    } catch (PDOException $e) {
        error_log('DB save error: ' . $e->getMessage());
        // Kein fataler Fehler – App läuft weiter
    }
}

// ---- Erfolg -----------------------------------------------------------

echo json_encode([
    'cards'    => $normalized,
    'count'    => count($normalized),
    'mode'     => $mode,
    'provider' => $provider,
    'model'    => $model,
    'set_id'   => $setId,
]);

// ---- Hilfsfunktionen -------------------------------------------------

function extractJson(string $text): string {
    // Markdown Code-Blöcke entfernen
    $text = preg_replace('/```(?:json)?\s*/i', '', $text);
    $text = preg_replace('/```\s*/', '', $text);
    $text = trim($text);

    // Erstes [ ... ] finden
    $start = strpos($text, '[');
    $end   = strrpos($text, ']');

    if ($start !== false && $end !== false && $end > $start) {
        return substr($text, $start, $end - $start + 1);
    }

    return $text;
}
