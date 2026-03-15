<?php
/**
 * Ersteinrichtung – läuft nur wenn noch kein User existiert.
 * Erstellt Admin-Account + trägt KI-Config ein.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';

// Wenn schon User vorhanden → Login
if (db_available()) {
    $count = (int)db()->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($count > 0) {
        header('Location: login.php');
        exit;
    }
} else {
    $dbError = true;
}

$step  = isset($_GET['step']) ? (int)$_GET['step'] : 1;
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Einrichtung – <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    .setup-step { display: none; }
    .setup-step.active { display: block; }
    .provider-cards { display: grid; grid-template-columns: 1fr 1fr; gap: .6rem; margin-bottom: 1rem; }
    .provider-card {
      border: 2px solid var(--glass-border);
      border-radius: var(--radius-sm);
      padding: .9rem;
      cursor: pointer;
      transition: all var(--transition);
      text-align: center;
    }
    .provider-card:hover    { border-color: var(--primary); }
    .provider-card.selected { border-color: var(--primary); background: rgba(99,102,241,.12); }
    .provider-card .pc-icon { font-size: 1.5rem; display: block; margin-bottom: .3rem; }
    .provider-card .pc-name { font-size: .85rem; font-weight: 600; }
    .provider-card .pc-note { font-size: .72rem; color: var(--text-muted); margin-top: .15rem; }
    .step-indicator { display: flex; gap: .4rem; justify-content: center; margin-bottom: 1.5rem; }
    .step-dot {
      width: 8px; height: 8px; border-radius: 50%;
      background: rgba(255,255,255,.15);
      transition: background var(--transition);
    }
    .step-dot.active { background: var(--primary); }
    .step-dot.done   { background: var(--success); }
    .error-msg { color: var(--danger); font-size: .85rem; margin-top: .6rem; display: none; }
    .free-badge {
      display: inline-flex; align-items: center; gap: .25rem;
      background: rgba(16,185,129,.15); color: var(--success);
      border: 1px solid rgba(16,185,129,.3); border-radius: 999px;
      padding: .15rem .55rem; font-size: .72rem; font-weight: 600;
    }
  </style>
</head>
<body>

<div class="bg-canvas">
  <div class="grid-overlay"></div>
  <div class="bg-orb bg-orb-1"></div>
  <div class="bg-orb bg-orb-2"></div>
</div>

<div class="login-wrap">
  <div class="login-card" style="max-width:480px">

    <div class="login-logo">
      <span class="logo-icon">⚙️</span>
      <h1>Ersteinrichtung</h1>
      <p>Einmal einrichten, danach einfach einloggen.</p>
    </div>

    <div class="step-indicator">
      <div class="step-dot active" id="dot-1"></div>
      <div class="step-dot" id="dot-2"></div>
      <div class="step-dot" id="dot-3"></div>
    </div>

    <?php if (!empty($dbError)): ?>
    <div style="background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.3);border-radius:var(--radius-sm);padding:1rem;font-size:.875rem;color:var(--danger)">
      ⚠️ Datenbank nicht erreichbar. Bitte zuerst <code>config.local.php</code> einrichten und das Schema importieren.<br>
      <a href="README.md" target="_blank" style="color:var(--primary)">Setup-Anleitung →</a>
    </div>
    <?php else: ?>

    <!-- Schritt 1: Admin-Account -->
    <div class="setup-step active" id="step-1">
      <h2 style="font-size:1rem;font-weight:700;margin-bottom:1rem">👤 Admin-Account erstellen</h2>
      <div class="form-group">
        <label>Benutzername</label>
        <input type="text" id="s1-username" placeholder="admin" autocomplete="off">
      </div>
      <div class="form-group">
        <label>Anzeigename (optional)</label>
        <input type="text" id="s1-display" placeholder="Dein Name">
      </div>
      <div class="form-group">
        <label>Passwort</label>
        <input type="password" id="s1-password" placeholder="Mindestens 6 Zeichen" autocomplete="new-password">
      </div>
      <div class="form-group">
        <label>Passwort bestätigen</label>
        <input type="password" id="s1-password2" placeholder="Passwort wiederholen">
      </div>
      <div class="error-msg" id="err-1"></div>
      <div class="mt-2">
        <button class="btn btn-primary btn-block" onclick="nextStep(1)">Weiter →</button>
      </div>
    </div>

    <!-- Schritt 2: KI-Provider wählen -->
    <div class="setup-step" id="step-2">
      <h2 style="font-size:1rem;font-weight:700;margin-bottom:.75rem">🤖 KI-Provider wählen</h2>
      <p class="text-muted text-sm" style="margin-bottom:1rem">
        Wähle deinen KI-Anbieter. Mistral und Groq haben einen kostenlosen API-Key.
      </p>

      <div class="provider-cards">
        <div class="provider-card selected" data-provider="mistral" onclick="selectProvider(this)">
          <span class="pc-icon">🌪️</span>
          <div class="pc-name">Mistral AI</div>
          <div class="pc-note"><span class="free-badge">✓ Gratis Key</span></div>
        </div>
        <div class="provider-card" data-provider="openai" onclick="selectProvider(this)">
          <span class="pc-icon">⚡</span>
          <div class="pc-name">OpenAI</div>
          <div class="pc-note">GPT-4o, GPT-4o-mini</div>
        </div>
        <div class="provider-card" data-provider="claude" onclick="selectProvider(this)">
          <span class="pc-icon">🟠</span>
          <div class="pc-name">Claude</div>
          <div class="pc-note">Anthropic</div>
        </div>
        <div class="provider-card" data-provider="groq" onclick="selectProvider(this)">
          <span class="pc-icon">🚀</span>
          <div class="pc-name">Groq</div>
          <div class="pc-note"><span class="free-badge">✓ Gratis Key</span></div>
        </div>
        <div class="provider-card" data-provider="ollama" onclick="selectProvider(this)">
          <span class="pc-icon">🦙</span>
          <div class="pc-name">Ollama</div>
          <div class="pc-note">Lokal, kein Key</div>
        </div>
        <div class="provider-card" data-provider="custom" onclick="selectProvider(this)">
          <span class="pc-icon">🔧</span>
          <div class="pc-name">Custom API</div>
          <div class="pc-note">OpenAI-kompatibel</div>
        </div>
      </div>

      <div class="form-group" id="s2-key-group">
        <label>API-Key <a id="s2-key-link" href="https://console.mistral.ai/" target="_blank" style="color:var(--primary);font-size:.75rem;text-transform:none;letter-spacing:0">Kostenlos holen →</a></label>
        <input type="password" id="s2-apikey" placeholder="Deinen API-Key eintragen">
      </div>

      <div class="form-group" id="s2-model-group">
        <label>Modell</label>
        <input type="text" id="s2-model" value="mistral-small-latest">
      </div>

      <div class="form-group" id="s2-url-group" style="display:none">
        <label>Base URL</label>
        <input type="text" id="s2-url" placeholder="http://localhost:11434/v1">
      </div>

      <div class="error-msg" id="err-2"></div>
      <div class="mt-2" style="display:flex;gap:.6rem">
        <button class="btn btn-outline" onclick="goStep(1)">← Zurück</button>
        <button class="btn btn-primary" style="flex:1" onclick="nextStep(2)">Weiter →</button>
      </div>
    </div>

    <!-- Schritt 3: Fertig -->
    <div class="setup-step" id="step-3">
      <div style="text-align:center;padding:1rem 0">
        <div style="font-size:3rem;margin-bottom:1rem">🎉</div>
        <h2 style="font-size:1.1rem;font-weight:700;margin-bottom:.75rem">Einrichtung abgeschlossen!</h2>
        <p class="text-muted text-sm" style="margin-bottom:1.5rem">
          Du kannst dich jetzt einloggen und Kartensets generieren.
        </p>
        <a href="login.php" class="btn btn-primary btn-block">Jetzt einloggen →</a>
      </div>
    </div>

    <?php endif; ?>

  </div>
</div>

<script>
let setupData = { username: '', display: '', password: '', provider: 'mistral', apiKey: '', model: '', baseUrl: '' };

const providerDefaults = {
  mistral: { model: 'mistral-small-latest', keyLink: 'https://console.mistral.ai/', keyPlaceholder: 'API-Key von console.mistral.ai' },
  openai:  { model: 'gpt-4o-mini',           keyLink: 'https://platform.openai.com/api-keys', keyPlaceholder: 'sk-...' },
  claude:  { model: 'claude-haiku-4-5-20251001', keyLink: 'https://console.anthropic.com/', keyPlaceholder: 'sk-ant-...' },
  groq:    { model: 'llama-3.3-70b-versatile', keyLink: 'https://console.groq.com/keys', keyPlaceholder: 'gsk_...' },
  ollama:  { model: 'llama3.2',               keyLink: '',                              keyPlaceholder: 'Kein Key nötig' },
  custom:  { model: '',                        keyLink: '',                              keyPlaceholder: 'API-Key (falls nötig)' },
};

function selectProvider(el) {
  document.querySelectorAll('.provider-card').forEach(c => c.classList.remove('selected'));
  el.classList.add('selected');
  const p = el.dataset.provider;
  setupData.provider = p;
  const d = providerDefaults[p];

  document.getElementById('s2-model').value = d.model;
  document.getElementById('s2-apikey').placeholder = d.keyPlaceholder;

  const keyGroup = document.getElementById('s2-key-group');
  const urlGroup = document.getElementById('s2-url-group');
  const keyLink  = document.getElementById('s2-key-link');

  keyGroup.style.display = (p === 'ollama') ? 'none' : 'block';
  urlGroup.style.display = (p === 'ollama' || p === 'custom') ? 'block' : 'none';
  if (d.keyLink) { keyLink.href = d.keyLink; keyLink.style.display = 'inline'; }
  else           { keyLink.style.display = 'none'; }
}

function goStep(n) {
  document.querySelectorAll('.setup-step').forEach((s, i) => s.classList.toggle('active', i === n - 1));
  document.querySelectorAll('.step-dot').forEach((d, i) => {
    d.classList.toggle('active', i === n - 1);
    d.classList.toggle('done', i < n - 1);
  });
}

async function nextStep(current) {
  const err = document.getElementById('err-' + current);
  err.style.display = 'none';

  if (current === 1) {
    const u  = document.getElementById('s1-username').value.trim();
    const d  = document.getElementById('s1-display').value.trim();
    const p  = document.getElementById('s1-password').value;
    const p2 = document.getElementById('s1-password2').value;
    if (u.length < 2) { err.textContent = 'Benutzername mind. 2 Zeichen.'; err.style.display = 'block'; return; }
    if (p.length < 6) { err.textContent = 'Passwort mind. 6 Zeichen.'; err.style.display = 'block'; return; }
    if (p !== p2)     { err.textContent = 'Passwörter stimmen nicht überein.'; err.style.display = 'block'; return; }
    setupData.username = u; setupData.display = d; setupData.password = p;
    goStep(2);

  } else if (current === 2) {
    setupData.apiKey  = document.getElementById('s2-apikey').value.trim();
    setupData.model   = document.getElementById('s2-model').value.trim();
    setupData.baseUrl = document.getElementById('s2-url').value.trim();

    if (setupData.provider !== 'ollama' && !setupData.apiKey) {
      err.textContent = 'Bitte API-Key eintragen.'; err.style.display = 'block'; return;
    }

    // Setup absenden
    try {
      const res  = await fetch('api/setup_init.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(setupData),
      });
      const data = await res.json();
      if (data.ok) { goStep(3); }
      else         { err.textContent = data.error || 'Fehler beim Einrichten.'; err.style.display = 'block'; }
    } catch (e) {
      err.textContent = 'Verbindungsfehler.'; err.style.display = 'block';
    }
  }
}
</script>
</body>
</html>
