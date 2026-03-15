<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';
require_admin();
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin – <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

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
      <div class="avatar"><?= strtoupper(substr($_SESSION['display_name'], 0, 1)) ?></div>
      <span><?= htmlspecialchars($_SESSION['display_name']) ?></span>
      <a href="index.php" class="btn btn-outline btn-sm">App</a>
      <button class="btn btn-outline btn-sm" onclick="logout()">Abmelden</button>
    </div>
  </nav>

  <h1 style="font-size:1.4rem;font-weight:800;margin-bottom:1.5rem">⚙️ Administration</h1>

  <div class="grid-2">

    <!-- KI-Konfiguration -->
    <div>
      <div class="panel">
        <div class="panel-title">🤖 KI-Konfiguration</div>

        <div class="form-group">
          <label>Provider</label>
          <select id="ai-provider">
            <option value="mistral">Mistral AI</option>
            <option value="openai">OpenAI</option>
            <option value="claude">Anthropic Claude</option>
            <option value="groq">Groq</option>
            <option value="ollama">Ollama (lokal)</option>
            <option value="custom">Custom (OpenAI-kompatibel)</option>
          </select>
        </div>

        <div class="form-group" id="ai-key-group">
          <label>API-Key <span id="ai-key-status" class="text-muted text-sm"></span></label>
          <input type="password" id="ai-key" placeholder="Leer lassen = bestehender Key bleibt">
        </div>

        <div class="form-group">
          <label>Modell</label>
          <input type="text" id="ai-model" placeholder="z.B. mistral-small-latest">
        </div>

        <div class="form-group" id="ai-url-group" style="display:none">
          <label>Base URL</label>
          <input type="text" id="ai-url" placeholder="http://localhost:11434/v1">
        </div>

        <div style="display:flex;gap:.6rem;flex-wrap:wrap">
          <button class="btn btn-primary" onclick="saveAiConfig()">💾 Speichern</button>
          <button class="btn btn-outline btn-sm" onclick="testAiConfig()">🧪 Testen</button>
        </div>
        <div id="ai-msg" class="mt-1 text-sm" style="display:none"></div>
      </div>

      <!-- Passwort ändern -->
      <div class="panel">
        <div class="panel-title">🔑 Mein Passwort ändern</div>
        <div class="form-group">
          <label>Altes Passwort</label>
          <input type="password" id="pw-old">
        </div>
        <div class="form-group">
          <label>Neues Passwort</label>
          <input type="password" id="pw-new" placeholder="Mindestens 6 Zeichen">
        </div>
        <button class="btn btn-outline" onclick="changePassword()">Passwort ändern</button>
        <div id="pw-msg" class="mt-1 text-sm" style="display:none"></div>
      </div>
    </div>

    <!-- Benutzerverwaltung -->
    <div>
      <div class="panel">
        <div class="panel-title">👥 Benutzer</div>

        <div id="users-table-wrap">
          <p class="text-muted text-sm">Lade…</p>
        </div>

        <hr>
        <div class="panel-title" style="font-size:.875rem">Neuer Benutzer</div>
        <div class="form-row">
          <div class="form-group">
            <label>Benutzername</label>
            <input type="text" id="nu-username" placeholder="username">
          </div>
          <div class="form-group">
            <label>Anzeigename</label>
            <input type="text" id="nu-display" placeholder="Vorname">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Passwort</label>
            <input type="password" id="nu-password" placeholder="Min. 6 Zeichen">
          </div>
          <div class="form-group">
            <label>Rolle</label>
            <select id="nu-admin">
              <option value="0">Benutzer</option>
              <option value="1">Admin</option>
            </select>
          </div>
        </div>
        <button class="btn btn-success btn-sm" onclick="createUser()">+ Benutzer erstellen</button>
        <div id="nu-msg" class="mt-1 text-sm" style="display:none"></div>
      </div>
    </div>

  </div>
</div>

<div id="toast-container"></div>

<script>
// ---- Init ----
document.addEventListener('DOMContentLoaded', () => {
  loadAiConfig();
  loadUsers();
  document.getElementById('ai-provider').addEventListener('change', updateAiUI);
});

// ---- KI Config ----
async function loadAiConfig() {
  const res  = await fetch('api/settings.php?action=get_ai');
  const data = await res.json();
  document.getElementById('ai-provider').value = data.provider || 'mistral';
  document.getElementById('ai-model').value    = data.model    || '';
  document.getElementById('ai-url').value      = data.base_url || '';
  document.getElementById('ai-key-status').textContent = data.has_key ? '(Key gespeichert)' : '(kein Key)';
  updateAiUI();
}

function updateAiUI() {
  const p = document.getElementById('ai-provider').value;
  document.getElementById('ai-key-group').style.display = p === 'ollama' ? 'none' : 'block';
  document.getElementById('ai-url-group').style.display = (p === 'ollama' || p === 'custom') ? 'block' : 'none';
}

async function saveAiConfig() {
  const msg = document.getElementById('ai-msg');
  msg.style.display = 'none';
  const res  = await fetch('api/settings.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      action:    'save_ai',
      provider:  document.getElementById('ai-provider').value,
      api_key:   document.getElementById('ai-key').value,
      model:     document.getElementById('ai-model').value,
      base_url:  document.getElementById('ai-url').value,
    }),
  });
  const data = await res.json();
  msg.style.display = 'block';
  if (data.ok) {
    msg.style.color = 'var(--success)';
    msg.textContent = '✅ Gespeichert!';
    document.getElementById('ai-key').value = '';
    loadAiConfig();
  } else {
    msg.style.color = 'var(--danger)';
    msg.textContent = '❌ ' + (data.error || 'Fehler');
  }
}

async function testAiConfig() {
  const msg = document.getElementById('ai-msg');
  msg.style.display = 'block';
  msg.style.color = 'var(--text-muted)';
  msg.textContent = '🧪 Teste Verbindung…';
  try {
    const res  = await fetch('api/process.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ text: 'Photosynthese ist ein wichtiger biologischer Prozess.', mode: 'anki', language: 'de', card_count: 2, title: 'Test' }),
    });
    const data = await res.json();
    if (data.cards) {
      msg.style.color = 'var(--success)';
      msg.textContent = `✅ Verbindung OK! ${data.count} Testkarten generiert mit ${data.provider}/${data.model}.`;
    } else {
      msg.style.color = 'var(--danger)';
      msg.textContent = '❌ ' + (data.error || 'Kein Ergebnis');
    }
  } catch (e) {
    msg.style.color = 'var(--danger)';
    msg.textContent = '❌ Verbindungsfehler: ' + e.message;
  }
}

// ---- Users ----
async function loadUsers() {
  const wrap = document.getElementById('users-table-wrap');
  const res  = await fetch('api/settings.php?action=list_users');
  const data = await res.json();
  if (!data.users?.length) { wrap.innerHTML = '<p class="text-muted text-sm">Keine Benutzer.</p>'; return; }

  const rows = data.users.map(u => `
    <tr>
      <td><strong>${esc(u.display_name || u.username)}</strong><br><span class="text-muted" style="font-size:.75rem">@${esc(u.username)}</span></td>
      <td>${u.is_admin ? '<span class="badge">Admin</span>' : '<span style="color:var(--text-muted);font-size:.8rem">User</span>'}</td>
      <td style="font-size:.78rem;color:var(--text-muted)">${u.last_login ? u.last_login.substring(0,10) : '–'}</td>
      <td>
        ${u.id != <?= (int)$_SESSION['user_id'] ?> ? `<button class="btn btn-danger btn-sm" onclick="deleteUser(${u.id})">✕</button>` : '<span class="text-muted text-sm">Ich</span>'}
      </td>
    </tr>
  `).join('');

  wrap.innerHTML = `<table class="admin-table"><thead><tr><th>Name</th><th>Rolle</th><th>Letzter Login</th><th></th></tr></thead><tbody>${rows}</tbody></table>`;
}

async function createUser() {
  const msg = document.getElementById('nu-msg');
  msg.style.display = 'none';
  const res  = await fetch('api/settings.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      action:       'create_user',
      username:     document.getElementById('nu-username').value.trim(),
      password:     document.getElementById('nu-password').value,
      display_name: document.getElementById('nu-display').value.trim(),
      is_admin:     document.getElementById('nu-admin').value === '1',
    }),
  });
  const data = await res.json();
  msg.style.display = 'block';
  if (data.ok) {
    msg.style.color = 'var(--success)';
    msg.textContent = '✅ Benutzer erstellt!';
    document.getElementById('nu-username').value = '';
    document.getElementById('nu-password').value = '';
    document.getElementById('nu-display').value  = '';
    loadUsers();
  } else {
    msg.style.color = 'var(--danger)';
    msg.textContent = '❌ ' + (data.error || 'Fehler');
  }
}

async function deleteUser(id) {
  if (!confirm('Benutzer wirklich löschen?')) return;
  const res  = await fetch('api/settings.php', {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'delete_user', id }),
  });
  const data = await res.json();
  if (data.ok) loadUsers();
}

// ---- Passwort ----
async function changePassword() {
  const msg = document.getElementById('pw-msg');
  msg.style.display = 'none';
  const res  = await fetch('api/settings.php', {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'change_password', old_password: document.getElementById('pw-old').value, new_password: document.getElementById('pw-new').value }),
  });
  const data = await res.json();
  msg.style.display = 'block';
  if (data.ok) { msg.style.color = 'var(--success)'; msg.textContent = '✅ Passwort geändert!'; document.getElementById('pw-old').value = document.getElementById('pw-new').value = ''; }
  else         { msg.style.color = 'var(--danger)';  msg.textContent = '❌ ' + (data.error || 'Fehler'); }
}

async function logout() {
  await fetch('api/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'logout' }) });
  window.location.href = 'login.php';
}

function esc(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
</script>
</body>
</html>
