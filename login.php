<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/db.php';

// Bereits eingeloggt → direkt weiter
if (is_logged_in()) {
    header('Location: index.php');
    exit;
}

// Noch kein Admin angelegt → Setup
if (db_available()) {
    $count = (int)db()->query("SELECT COUNT(*) FROM users")->fetchColumn();
    if ($count === 0) {
        header('Location: setup.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login – <?= APP_NAME ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    .error-msg { color: var(--danger); font-size: .85rem; margin-top: .75rem; text-align: center; display: none; }
    .input-wrap { position: relative; }
    .pw-toggle {
      position: absolute; right: .75rem; top: 50%; transform: translateY(-50%);
      background: none; border: none; color: var(--text-muted); cursor: pointer;
      font-size: 1rem; padding: 0; line-height: 1;
    }
  </style>
</head>
<body>

<!-- Animated Background -->
<div class="bg-canvas">
  <div class="grid-overlay"></div>
  <div class="bg-orb bg-orb-1"></div>
  <div class="bg-orb bg-orb-2"></div>
</div>

<div class="login-wrap">
  <div class="login-card">

    <div class="login-logo">
      <span class="logo-icon">🎓</span>
      <h1><?= APP_NAME ?></h1>
      <p>Mit deinem Account einloggen</p>
    </div>

    <form id="login-form" autocomplete="on">
      <div class="form-group">
        <label for="username">Benutzername</label>
        <input type="text" id="username" name="username" placeholder="benutzername"
               autocomplete="username" autofocus required>
      </div>

      <div class="form-group">
        <label for="password">Passwort</label>
        <div class="input-wrap">
          <input type="password" id="password" name="password" placeholder="••••••••"
                 autocomplete="current-password" required>
          <button type="button" class="pw-toggle" id="pw-toggle" title="Passwort anzeigen">👁</button>
        </div>
      </div>

      <div class="error-msg" id="error-msg"></div>

      <div class="mt-2">
        <button type="submit" class="btn btn-primary btn-block" id="login-btn">
          Einloggen
        </button>
      </div>
    </form>

    <p class="text-muted text-sm mt-2" style="text-align:center">
      Noch kein Account? Wende dich an den Administrator.
    </p>

  </div>
</div>

<script>
document.getElementById('pw-toggle').addEventListener('click', function() {
  const pw = document.getElementById('password');
  pw.type = pw.type === 'password' ? 'text' : 'password';
});

document.getElementById('login-form').addEventListener('submit', async function(e) {
  e.preventDefault();
  const btn = document.getElementById('login-btn');
  const err = document.getElementById('error-msg');
  const username = document.getElementById('username').value.trim();
  const password = document.getElementById('password').value;

  btn.disabled = true;
  btn.innerHTML = '<span class="spinner"></span> Einloggen…';
  err.style.display = 'none';

  try {
    const res  = await fetch('api/auth.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'login', username, password }),
    });
    const data = await res.json();

    if (data.ok) {
      window.location.href = 'index.php';
    } else {
      err.textContent = data.error || 'Login fehlgeschlagen.';
      err.style.display = 'block';
      btn.disabled = false;
      btn.textContent = 'Einloggen';
    }
  } catch (ex) {
    err.textContent = 'Verbindungsfehler.';
    err.style.display = 'block';
    btn.disabled = false;
    btn.textContent = 'Einloggen';
  }
});
</script>
</body>
</html>
