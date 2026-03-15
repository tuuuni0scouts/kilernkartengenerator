<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_login();

$user = ['display_name' => $_SESSION['display_name'] ?? 'User', 'is_admin' => is_admin()];
$aiCfg = get_ai_config();
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">

  <!-- PDF.js -->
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

<!-- Animated Background -->
<div class="bg-canvas">
  <div class="grid-overlay"></div>
  <div class="bg-orb bg-orb-1"></div>
  <div class="bg-orb bg-orb-2"></div>
</div>

<div class="app-wrapper">

  <!-- Topbar -->
  <nav class="topbar">
    <span class="topbar-brand">🎓 <?= APP_NAME ?></span>
    <div class="topbar-user">
      <div class="avatar"><?= strtoupper(substr($user['display_name'], 0, 1)) ?></div>
      <span><?= htmlspecialchars($user['display_name']) ?></span>
      <?php if ($user['is_admin']): ?>
        <a href="admin.php" class="btn btn-outline btn-sm">⚙️ Admin</a>
      <?php endif; ?>
      <button class="btn btn-ghost btn-sm" onclick="logout()" title="Abmelden">↩</button>
    </div>
  </nav>

  <!-- Hero -->
  <div class="app-header">
    <h1>Lernkarten generieren</h1>
    <p>PDFs und Notizen hochladen – KI erstellt Anki- oder Quizlet-Sets aus deinen Quellen.</p>
  </div>

  <div class="grid-2">

    <!-- ===== Linke Spalte ===== -->
    <div>

      <!-- Datei-Upload -->
      <div class="panel">
        <div class="panel-title">📂 Dateien hochladen</div>
        <div id="drop-zone">
          <span class="dz-icon">📥</span>
          <p>Dateien hierhin ziehen oder <strong>klicken</strong></p>
          <p class="mt-1" style="font-size:.78rem">PDF · Markdown (.md) · Textdateien (.txt)</p>
          <input type="file" id="file-input" multiple
                 accept=".pdf,.md,.markdown,.txt,text/plain,text/markdown,application/pdf">
        </div>
        <ul id="file-list"></ul>
        <div id="char-counter" class="mt-1">0 / 60.000 Zeichen</div>
      </div>

      <!-- Ausgabe-Format -->
      <div class="panel">
        <div class="panel-title">🃏 Ausgabe-Format</div>

        <div class="mode-toggle">
          <button class="mode-btn active" data-mode="anki">
            🗂️ Anki-Karteikarten
          </button>
          <button class="mode-btn" data-mode="quizlet">
            📋 Quizlet-Import
          </button>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label>Set-Titel</label>
            <input type="text" id="set-title-input" placeholder="z.B. Biochemie Kap. 4">
          </div>
          <div class="form-group">
            <label>Sprache</label>
            <select id="language-select">
              <option value="auto">Wie Quelltext</option>
              <option value="de">Deutsch</option>
              <option value="en">Englisch</option>
            </select>
          </div>
        </div>

        <div class="form-group">
          <label>Anzahl Karten <span class="text-muted" style="text-transform:none;font-weight:400">(0 = automatisch)</span></label>
          <input type="number" id="card-count-input" min="0" max="100" value="0">
        </div>
      </div>

      <!-- KI-Info (readonly für normale User) -->
      <div class="panel" style="padding:1rem 1.25rem">
        <div style="display:flex;align-items:center;gap:.6rem;font-size:.85rem;color:var(--text-muted)">
          <span style="font-size:1.1rem">🤖</span>
          <span>
            KI: <strong style="color:var(--text)"><?= htmlspecialchars($aiCfg['provider']) ?></strong>
            / <strong style="color:var(--text)"><?= htmlspecialchars($aiCfg['model']) ?></strong>
          </span>
          <?php if ($user['is_admin']): ?>
            <a href="admin.php" class="text-sm" style="color:var(--primary);margin-left:auto">Ändern →</a>
          <?php endif; ?>
        </div>
      </div>

      <!-- Generieren -->
      <button id="generate-btn" class="btn btn-primary">
        ✨ Karten generieren
      </button>
      <div class="progress-bar-wrap mt-1">
        <div class="progress-bar" id="progress-bar"></div>
      </div>

    </div><!-- /linke Spalte -->

    <!-- ===== Rechte Spalte ===== -->
    <div>

      <!-- Ergebnis -->
      <div class="panel" id="result-section">
        <div class="result-header">
          <div class="panel-title" style="margin-bottom:0">✅ Generierte Karten</div>
          <div class="result-meta">
            <span class="badge" id="result-count">0 Karten</span>
            <span class="badge green" id="result-mode">Anki</span>
            <span class="badge yellow" id="result-provider">–</span>
          </div>
        </div>

        <!-- Anki-Vorschau -->
        <div id="anki-cards-view">
          <div id="cards-container"></div>
        </div>

        <!-- Quizlet-Tabellenvorschau -->
        <div id="quizlet-table-view" style="display:none">
          <table id="quizlet-table"></table>
        </div>

        <hr>

        <!-- Download-Buttons -->
        <div class="btn-group">
          <button id="download-anki-btn" class="btn btn-primary btn-sm">⬇️ Anki (.txt)</button>
          <button id="download-quizlet-btn" class="btn btn-outline btn-sm">⬇️ Quizlet (.txt)</button>
          <button id="download-csv-btn" class="btn btn-outline btn-sm">⬇️ CSV</button>
          <button id="copy-quizlet-btn" class="btn btn-outline btn-sm">📋 Kopieren</button>
        </div>

        <!-- Import-Anleitung -->
        <div class="mt-2">
          <button class="collapsible-btn" data-target="import-help">
            ℹ️ Import-Anleitung <span class="arrow">▼</span>
          </button>
          <div class="collapsible-content" id="import-help">
            <div class="text-sm text-muted mt-1" style="line-height:1.9">
              <strong style="color:var(--text)">🗂️ Anki:</strong><br>
              Anki öffnen → Datei → Importieren → Trennzeichen: Tab<br><br>
              <strong style="color:var(--text)">📋 Quizlet:</strong><br>
              Set erstellen → Importieren → Tab zwischen Begriff/Def., Zeilenumbruch zwischen Karten
            </div>
          </div>
        </div>
      </div>

      <!-- Verlauf -->
      <div class="panel" id="history-panel">
        <div class="panel-title">🕘 Meine Sets</div>
        <div id="history-list">
          <p class="text-muted text-sm">Wird geladen…</p>
        </div>
      </div>

    </div><!-- /rechte Spalte -->

  </div>

  <footer style="text-align:center;color:var(--text-muted);font-size:.75rem;margin-top:2rem;padding-top:1.25rem;border-top:1px solid var(--glass-border)">
    <?= APP_NAME ?> v<?= APP_VERSION ?> · <?= htmlspecialchars($aiCfg['provider']) ?>
  </footer>

</div><!-- /app-wrapper -->

<div id="toast-container"></div>

<script>
// AI-Config aus PHP (kein API-Key!)
window.AI_PROVIDER = <?= json_encode($aiCfg['provider']) ?>;
window.AI_MODEL    = <?= json_encode($aiCfg['model']) ?>;
</script>
<script src="assets/js/app.js"></script>
</body>
</html>
