<?php
require_once __DIR__ . '/config.php';

$dbOk = false;
if (defined('DB_NAME') && !empty(DB_NAME)) {
    require_once __DIR__ . '/includes/db.php';
    $dbOk = db_available();
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= APP_NAME ?></title>

  <!-- Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">

  <!-- PDF.js (client-seitige PDF-Extraktion) -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
  <script>
    if (typeof pdfjsLib !== 'undefined') {
      pdfjsLib.GlobalWorkerOptions.workerSrc =
        'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }
  </script>

  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div class="app-wrapper">

  <!-- ===== Header ===== -->
  <header class="app-header">
    <h1>🎓 Kilernkarten Generator</h1>
    <p>Lade deine Notizen hoch – die KI erstellt Anki- oder Quizlet-Kartensets daraus.</p>
  </header>

  <!-- ===== Main Grid ===== -->
  <div class="grid-2">

    <!-- ===== Linke Spalte: Upload + Einstellungen ===== -->
    <div>

      <!-- Datei-Upload -->
      <div class="panel">
        <div class="panel-title"><span class="icon">📂</span> Dateien hochladen</div>

        <div id="drop-zone">
          <div class="dz-icon">📥</div>
          <p>Dateien hierhin ziehen oder <strong>klicken zum Auswählen</strong></p>
          <p class="mt-1" style="font-size:.8rem">PDF, Markdown (.md), Textdateien (.txt) · max. 20 MB pro Datei</p>
          <input type="file" id="file-input" multiple accept=".pdf,.md,.markdown,.txt,text/plain,text/markdown,application/pdf">
        </div>

        <ul id="file-list"></ul>
        <div id="char-counter" class="mt-1">0 / 60.000 Zeichen</div>
      </div>

      <!-- Ausgabe-Modus -->
      <div class="panel">
        <div class="panel-title"><span class="icon">🃏</span> Ausgabe-Format</div>

        <div class="mode-toggle">
          <button class="mode-btn active" data-mode="anki">
            🗂️ Anki-Karteikarten
          </button>
          <button class="mode-btn" data-mode="quizlet">
            📋 Quizlet-Import
          </button>
        </div>

        <div class="form-group">
          <label for="set-title-input">Set-Titel (optional)</label>
          <input type="text" id="set-title-input" placeholder="z.B. Biochemie Kapitel 4">
        </div>

        <div class="form-row">
          <div class="form-group">
            <label for="language-select">Sprache</label>
            <select id="language-select">
              <option value="auto">Automatisch (wie Quelltext)</option>
              <option value="de">Deutsch</option>
              <option value="en">Englisch</option>
            </select>
          </div>
          <div class="form-group">
            <label for="card-count-input">Anzahl Karten</label>
            <input type="number" id="card-count-input" min="0" max="100" value="0" placeholder="0 = auto">
          </div>
        </div>
      </div>

      <!-- KI-Konfiguration -->
      <div class="panel">
        <div class="panel-title">
          <span class="icon">🤖</span> KI-Konfiguration
          <button class="collapsible-btn" data-target="ai-advanced" style="margin-left:auto">
            Erweitert <span class="arrow">▼</span>
          </button>
        </div>

        <div class="form-group">
          <label for="provider-select">KI-Anbieter</label>
          <select id="provider-select">
            <option value="mistral">Mistral AI (inkl. Free Tier)</option>
            <option value="openai">OpenAI (GPT)</option>
            <option value="claude">Anthropic Claude</option>
            <option value="ollama">Ollama (lokal)</option>
            <option value="custom">Custom (OpenAI-kompatibel)</option>
          </select>
        </div>

        <div class="form-group" id="api-key-group">
          <label for="api-key-input">API-Key</label>
          <input type="password" id="api-key-input" placeholder="sk-..." autocomplete="off">
          <small class="text-muted" style="font-size:.78rem;margin-top:.3rem;display:block">
            🔒 Wird nur lokal im Browser verwendet. Nicht gespeichert.
            <a href="https://console.mistral.ai/" target="_blank" style="color:var(--primary)">Mistral Free Key holen →</a>
          </small>
        </div>

        <div class="collapsible-content" id="ai-advanced">
          <div class="form-group">
            <label for="model-input">Modell</label>
            <input type="text" id="model-input" placeholder="z.B. mistral-small-latest">
          </div>

          <div class="form-group" id="base-url-group" style="display:none">
            <label for="base-url-input">Base URL</label>
            <input type="text" id="base-url-input" placeholder="http://localhost:11434/v1">
          </div>
        </div>
      </div>

      <!-- Generieren-Button -->
      <button id="generate-btn" class="btn btn-primary">
        ✨ Karten generieren
      </button>
      <div class="progress-bar-wrap mt-1">
        <div class="progress-bar" id="progress-bar"></div>
      </div>

    </div><!-- /linke Spalte -->

    <!-- ===== Rechte Spalte: Ergebnis + Verlauf ===== -->
    <div>

      <!-- Ergebnis -->
      <div class="panel" id="result-section">
        <div class="result-header">
          <div class="panel-title" style="margin-bottom:0"><span class="icon">✅</span> Generierte Karten</div>
          <div class="result-meta">
            <span class="badge" id="result-count">0 Karten</span>
            <span class="badge green" id="result-mode">Anki</span>
            <span class="badge yellow" id="result-provider">–</span>
          </div>
        </div>

        <!-- Anki Vorschau -->
        <div id="anki-cards-view">
          <div id="cards-container"></div>
        </div>

        <!-- Quizlet Tabellen-Vorschau -->
        <div id="quizlet-table-view" style="display:none; overflow-x:auto; max-height:500px; overflow-y:auto">
          <table id="quizlet-table"></table>
        </div>

        <!-- Download-Buttons -->
        <hr>
        <div class="btn-group">
          <button id="download-anki-btn" class="btn btn-primary btn-sm">
            ⬇️ Anki importieren (.txt)
          </button>
          <button id="download-quizlet-btn" class="btn btn-outline btn-sm">
            ⬇️ Quizlet-Datei (.txt)
          </button>
          <button id="download-csv-btn" class="btn btn-outline btn-sm">
            ⬇️ CSV
          </button>
          <button id="copy-quizlet-btn" class="btn btn-outline btn-sm">
            📋 In Zwischenablage (Quizlet)
          </button>
        </div>

        <!-- Anleitung -->
        <div class="mt-2">
          <button class="collapsible-btn" data-target="import-help">
            ℹ️ Import-Anleitung <span class="arrow">▼</span>
          </button>
          <div class="collapsible-content" id="import-help">
            <div style="font-size:.85rem;color:var(--text-muted);margin-top:.75rem;line-height:1.8">
              <strong style="color:var(--text)">🗂️ Anki:</strong><br>
              1. Datei herunterladen (.txt)<br>
              2. Anki öffnen → <em>Datei > Importieren</em><br>
              3. Trennzeichen: Tabulator, Felder: Vorderseite / Rückseite<br><br>

              <strong style="color:var(--text)">📋 Quizlet:</strong><br>
              1. Quizlet öffnen → Neues Lernset<br>
              2. Unten links: <em>Importieren</em><br>
              3. Datei einfügen oder direkt aus Zwischenablage einfügen<br>
              4. Trennzeichen: Tab (zwischen Begriff/Def.), Zeilenumbruch (zwischen Karten)
            </div>
          </div>
        </div>
      </div>

      <!-- Verlauf -->
      <?php if ($dbOk): ?>
      <div class="panel">
        <div class="panel-title"><span class="icon">🕘</span> Meine gespeicherten Sets</div>
        <div id="history-list">
          <p class="text-muted" style="font-size:.85rem">Wird geladen…</p>
        </div>
      </div>
      <?php else: ?>
      <div class="panel">
        <div class="panel-title"><span class="icon">🕘</span> Verlauf</div>
        <p class="text-muted" style="font-size:.85rem">
          Verlauf nicht verfügbar (Datenbankverbindung nicht konfiguriert).<br>
          Richte MariaDB ein und passe <code>config.local.php</code> an.
        </p>
      </div>
      <?php endif; ?>

    </div><!-- /rechte Spalte -->

  </div><!-- /grid-2 -->

  <!-- Footer -->
  <footer style="text-align:center;color:var(--text-muted);font-size:.78rem;margin-top:2rem;padding-top:1.5rem;border-top:1px solid var(--border)">
    <?= APP_NAME ?> v<?= APP_VERSION ?> · Unterstützt Mistral AI, OpenAI, Claude, Ollama und jede OpenAI-kompatible API
  </footer>

</div><!-- /app-wrapper -->

<!-- Toast Container -->
<div id="toast-container"></div>

<script src="assets/js/app.js"></script>
</body>
</html>
