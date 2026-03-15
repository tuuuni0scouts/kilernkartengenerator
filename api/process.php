<?php
/**
 * Karten aus Text generieren
 * POST /api/process.php
 *
 * Body (JSON):
 * { "text": "...", "mode": "anki|quizlet", "language": "de|en|auto",
 *   "card_count": 20, "title": "..." }
 *
 * API-Key kommt IMMER vom Server (ai_config-Tabelle / config.php) –
 * nie vom Client!
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/ai_client.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Auth prüfen (außer beim Admin-Test aus admin.php)
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Nicht eingeloggt.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Nur POST erlaubt.']);
    exit;
}

$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) {
    http_response_code(400);
    echo json_encode(['error' => 'Ungültiger JSON-Body.']);
    exit;
}

// ---- Eingaben ------------------------------------------------
$text       = trim($body['text']        ?? '');
$mode       = in_array($body['mode'] ?? '', ['anki','quizlet']) ? $body['mode'] : 'anki';
$language   = $body['language']         ?? 'auto';
$cardCount  = max(0, min(100, (int)($body['card_count'] ?? 0)));
$title      = trim($body['title']       ?? 'Kartenset');
$sourceFiles = $body['source_files']    ?? [];

if (empty($text)) {
    http_response_code(400);
    echo json_encode(['error' => 'Kein Text. Bitte mindestens eine Datei hochladen.']);
    exit;
}
if (mb_strlen($text) > MAX_INPUT_CHARS) {
    $text = mb_substr($text, 0, MAX_INPUT_CHARS);
}

// ---- KI-Config vom Server holen (kein Key vom Client!) -------
$aiCfg   = get_ai_config();
$provider = $aiCfg['provider'];
$apiKey   = $aiCfg['apiKey'];
$model    = $aiCfg['model'];
$baseUrl  = $aiCfg['baseUrl'];

// Groq-Support (OpenAI-kompatibel)
if ($provider === 'groq' && empty($baseUrl)) {
    $baseUrl = 'https://api.groq.com/openai/v1';
}

if (empty($apiKey) && $provider !== 'ollama') {
    http_response_code(503);
    echo json_encode(['error' => 'Kein API-Key konfiguriert. Bitte Admin kontaktieren.']);
    exit;
}

// ---- Prompts -------------------------------------------------
$langInstruction = match($language) {
    'de'    => 'Erstelle alle Karten auf DEUTSCH.',
    'en'    => 'Create all cards in ENGLISH.',
    default => 'Verwende dieselbe Sprache wie der Quelltext.',
};
$countInstruction = $cardCount > 0
    ? "Erstelle genau $cardCount Karten."
    : 'Erstelle so viele Karten wie sinnvoll (mind. 5, max. 50).';

if ($mode === 'anki') {
    $systemPrompt = <<<PROMPT
Du bist Experte für Anki-Lernkarten.
Erstelle aus dem folgenden Lernmaterial hochwertige Karteikarten.

Regeln:
- Nur Informationen aus dem Quelltext verwenden.
- "front" = Frage oder Begriff (kurz, präzise)
- "back" = Antwort oder Definition (klar und vollständig)
- Keine Duplikate.
- {$langInstruction}
- {$countInstruction}

Antworte NUR mit einem JSON-Array, ohne Code-Blöcke:
[{"front":"...","back":"..."},...]
PROMPT;
} else {
    $systemPrompt = <<<PROMPT
Du bist Experte für Quizlet-Lernsets.
Erstelle aus dem folgenden Lernmaterial ein Quizlet-Lernset.

Regeln:
- Nur Informationen aus dem Quelltext verwenden.
- "term" = Begriff oder Frage (kurz, präzise)
- "definition" = Definition oder Antwort
- Keine Duplikate.
- {$langInstruction}
- {$countInstruction}

Antworte NUR mit einem JSON-Array, ohne Code-Blöcke:
[{"term":"...","definition":"..."},...]
PROMPT;
}

$userMessage = "Lernmaterial:\n\n---\n$text\n---";

// ---- KI aufrufen ---------------------------------------------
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

// ---- Antwort parsen ------------------------------------------
$jsonStr = extractJson($rawResponse);
$cards   = json_decode($jsonStr, true);

if (!is_array($cards) || empty($cards)) {
    http_response_code(502);
    echo json_encode(['error' => 'Kein verwertbares JSON von der KI.', 'raw' => substr($rawResponse, 0, 400)]);
    exit;
}

$normalized = [];
foreach ($cards as $card) {
    $front = trim($card['front'] ?? $card['term'] ?? $card['question'] ?? '');
    $back  = trim($card['back']  ?? $card['definition'] ?? $card['answer'] ?? '');
    if (!empty($front) && !empty($back)) {
        $normalized[] = ['front' => $front, 'back' => $back];
    }
}

if (empty($normalized)) {
    http_response_code(502);
    echo json_encode(['error' => 'Keine gültigen Karten in der KI-Antwort.']);
    exit;
}

// ---- In DB speichern -----------------------------------------
$setId = null;
if (db_available()) {
    try {
        db()->prepare(
            'INSERT INTO card_sets (user_id, title, type, ai_provider, cards, source_files) VALUES (?,?,?,?,?,?)'
        )->execute([
            $_SESSION['user_id'],
            $title ?: 'Kartenset',
            $mode,
            $provider,
            json_encode($normalized, JSON_UNESCAPED_UNICODE),
            is_array($sourceFiles) ? implode(', ', $sourceFiles) : '',
        ]);
        $setId = (int)db()->lastInsertId();
    } catch (PDOException $e) {
        error_log('DB save error: ' . $e->getMessage());
    }
}

echo json_encode([
    'cards'    => $normalized,
    'count'    => count($normalized),
    'mode'     => $mode,
    'provider' => $provider,
    'model'    => $model,
    'set_id'   => $setId,
]);

function extractJson(string $text): string {
    $text  = preg_replace('/```(?:json)?\s*/i', '', $text);
    $text  = preg_replace('/```\s*/', '', $text);
    $text  = trim($text);
    $start = strpos($text, '[');
    $end   = strrpos($text, ']');
    if ($start !== false && $end !== false && $end > $start) {
        return substr($text, $start, $end - $start + 1);
    }
    return $text;
}
