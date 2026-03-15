/**
 * Kilernkarten Generator – Frontend
 * PDF-Extraktion via PDF.js (CDN), Markdown via marked.js (CDN)
 */

/* ============================================================
   State
   ============================================================ */
const state = {
  files: [],           // { file, name, size, type, text, status }
  cards: [],           // generierte Karten
  mode: 'anki',        // 'anki' | 'quizlet'
  generating: false,
};

/* ============================================================
   DOM-Refs
   ============================================================ */
const $  = (s, ctx = document) => ctx.querySelector(s);
const $$ = (s, ctx = document) => [...ctx.querySelectorAll(s)];

/* ============================================================
   Init
   ============================================================ */
document.addEventListener('DOMContentLoaded', () => {
  initDropZone();
  initModeToggle();
  initProviderSelect();
  initGenerateBtn();
  initCollapsibles();
  initTabs();
  loadHistory();
  loadSavedSettings();
});

/* ============================================================
   Drop Zone & File Handling
   ============================================================ */
function initDropZone() {
  const zone   = $('#drop-zone');
  const input  = $('#file-input');

  zone.addEventListener('click', () => input.click());

  zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('dragover'); });
  zone.addEventListener('dragleave', () => zone.classList.remove('dragover'));
  zone.addEventListener('drop', e => {
    e.preventDefault();
    zone.classList.remove('dragover');
    handleFiles(e.dataTransfer.files);
  });

  input.addEventListener('change', () => { handleFiles(input.files); input.value = ''; });
}

async function handleFiles(fileList) {
  const allowed = ['application/pdf', 'text/markdown', 'text/plain', 'text/x-markdown'];
  const allowedExt = ['.pdf', '.md', '.markdown', '.txt'];

  for (const file of fileList) {
    const ext = '.' + file.name.split('.').pop().toLowerCase();
    if (!allowed.includes(file.type) && !allowedExt.includes(ext)) {
      showToast(`"${file.name}" – nicht unterstütztes Format (PDF, MD, TXT)`, 'warning');
      continue;
    }
    if (file.size > 20 * 1024 * 1024) {
      showToast(`"${file.name}" – zu groß (max 20 MB)`, 'warning');
      continue;
    }
    // Duplikat?
    if (state.files.find(f => f.name === file.name && f.size === file.size)) continue;

    const entry = { file, name: file.name, size: file.size, type: file.type || 'text/plain', text: '', status: 'processing' };
    state.files.push(entry);
    renderFileList();
    await extractText(entry);
    renderFileList();
  }
}

async function extractText(entry) {
  const ext = entry.name.split('.').pop().toLowerCase();
  try {
    if (ext === 'pdf') {
      entry.text = await extractPdf(entry.file);
    } else {
      entry.text = await readAsText(entry.file);
      // Markdown → plaintext für KI-Verarbeitung
      if (ext === 'md' || ext === 'markdown') {
        entry.text = markdownToPlain(entry.text);
      }
    }
    entry.status = 'done';
  } catch (err) {
    entry.status = 'error';
    entry.statusMsg = err.message || 'Fehler beim Lesen';
    console.error('extractText', entry.name, err);
  }
}

function readAsText(file) {
  return new Promise((res, rej) => {
    const r = new FileReader();
    r.onload  = e => res(e.target.result);
    r.onerror = () => rej(new Error('Lesefehler'));
    r.readAsText(file, 'UTF-8');
  });
}

async function extractPdf(file) {
  if (typeof pdfjsLib === 'undefined') {
    throw new Error('PDF.js nicht geladen');
  }
  const arrayBuffer = await file.arrayBuffer();
  const pdf  = await pdfjsLib.getDocument({ data: arrayBuffer }).promise;
  let text = '';
  for (let i = 1; i <= pdf.numPages; i++) {
    const page    = await pdf.getPage(i);
    const content = await page.getTextContent();
    text += content.items.map(item => item.str).join(' ') + '\n';
  }
  return text.trim();
}

function markdownToPlain(md) {
  // Einfaches Markdown → Plain Text (Überschriften, Fettschrift etc. behalten)
  return md
    .replace(/```[\s\S]*?```/g, '')     // Code-Blöcke weg
    .replace(/`[^`]*`/g, '')            // Inline-Code weg
    .replace(/!\[.*?\]\(.*?\)/g, '')    // Bilder weg
    .replace(/\[([^\]]+)\]\([^)]+\)/g, '$1') // Links → Text
    .replace(/[*_]{1,3}([^*_]+)[*_]{1,3}/g, '$1') // Bold/Italic → Text
    .replace(/^#+\s+/gm, '')            // Überschrift-Rauten weg
    .replace(/^[-*+]\s+/gm, '• ')      // Listen
    .replace(/^\d+\.\s+/gm, '')
    .trim();
}

function renderFileList() {
  const list = $('#file-list');
  list.innerHTML = '';
  if (state.files.length === 0) return;

  state.files.forEach((f, i) => {
    const icons = { pdf: '📄', md: '📝', markdown: '📝', txt: '📃' };
    const ext   = f.name.split('.').pop().toLowerCase();
    const icon  = icons[ext] || '📎';
    const chars = f.text ? ` • ${f.text.length.toLocaleString()} Zeichen` : '';
    const statusText = { processing: '⏳ Lese...', done: '✅ Bereit', error: '❌ ' + (f.statusMsg || 'Fehler') };

    const li = document.createElement('li');
    li.className = `file-item ${f.status}`;
    li.innerHTML = `
      <span class="file-icon">${icon}</span>
      <span class="file-name" title="${esc(f.name)}">${esc(f.name)}</span>
      <span class="file-size">${formatBytes(f.size)}${chars}</span>
      <span class="file-status">${statusText[f.status] || ''}</span>
      <button class="remove-btn" data-i="${i}" title="Entfernen">✕</button>
    `;
    list.appendChild(li);
  });

  list.querySelectorAll('.remove-btn').forEach(btn => {
    btn.addEventListener('click', e => {
      e.stopPropagation();
      state.files.splice(+btn.dataset.i, 1);
      renderFileList();
    });
  });

  updateCharCounter();
}

function updateCharCounter() {
  const total = state.files.reduce((s, f) => s + (f.text?.length || 0), 0);
  const max   = 60000;
  const el    = $('#char-counter');
  if (el) {
    el.textContent = `${total.toLocaleString()} / ${max.toLocaleString()} Zeichen`;
    el.style.color = total > max ? 'var(--danger)' : 'var(--text-muted)';
  }
}

/* ============================================================
   Mode Toggle (Anki / Quizlet)
   ============================================================ */
function initModeToggle() {
  $$('.mode-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      state.mode = btn.dataset.mode;
      $$('.mode-btn').forEach(b => b.classList.toggle('active', b === btn));
    });
  });
}

/* ============================================================
   Provider Select
   ============================================================ */
function initProviderSelect() {
  const sel = $('#provider-select');
  if (!sel) return;
  sel.addEventListener('change', () => updateProviderUI(sel.value));
  updateProviderUI(sel.value);
}

function updateProviderUI(provider) {
  const baseUrlGroup = $('#base-url-group');
  const apiKeyGroup  = $('#api-key-group');
  const modelInput   = $('#model-input');

  const defaults = {
    openai:  'gpt-4o-mini',
    mistral: 'mistral-small-latest',
    claude:  'claude-haiku-4-5-20251001',
    ollama:  'llama3.2',
    custom:  '',
  };

  if (modelInput && !modelInput.dataset.userEdited) {
    modelInput.value = defaults[provider] || '';
  }

  if (baseUrlGroup) {
    baseUrlGroup.style.display = (provider === 'ollama' || provider === 'custom') ? 'block' : 'none';
  }

  if (apiKeyGroup) {
    const noKey = provider === 'ollama';
    apiKeyGroup.style.display = noKey ? 'none' : 'block';
  }
}

/* ============================================================
   Collapsibles & Tabs
   ============================================================ */
function initCollapsibles() {
  $$('.collapsible-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const target = document.getElementById(btn.dataset.target);
      if (!target) return;
      target.classList.toggle('open');
      const arrow = btn.querySelector('.arrow');
      if (arrow) arrow.textContent = target.classList.contains('open') ? '▲' : '▼';
    });
  });
}

function initTabs() {
  $$('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const group = btn.closest('.tabs').dataset.group;
      $$(`[data-group="${group}"] .tab-btn`).forEach(b => b.classList.toggle('active', b === btn));
      $$(`[data-tab-group="${group}"] .tab-content`).forEach(c => {
        c.classList.toggle('active', c.dataset.tab === btn.dataset.tab);
      });
    });
  });
}

/* ============================================================
   Generate
   ============================================================ */
function initGenerateBtn() {
  $('#generate-btn').addEventListener('click', generate);
}

async function generate() {
  if (state.generating) return;

  const readyFiles = state.files.filter(f => f.status === 'done' && f.text);
  if (readyFiles.length === 0) {
    showToast('Bitte zuerst mindestens eine Datei hochladen.', 'warning');
    return;
  }

  const allText = readyFiles.map(f => `=== ${f.name} ===\n${f.text}`).join('\n\n');
  const apiKey  = $('#api-key-input')?.value.trim() || '';
  const provider = $('#provider-select')?.value || 'mistral';
  const model   = $('#model-input')?.value.trim() || '';
  const baseUrl = $('#base-url-input')?.value.trim() || '';
  const language = $('#language-select')?.value || 'auto';
  const cardCount = parseInt($('#card-count-input')?.value || '0', 10);
  const title   = $('#set-title-input')?.value.trim() || readyFiles.map(f => f.name).join(', ');

  saveSettings({ provider, model, baseUrl, language });

  setGenerating(true);

  try {
    const res = await fetch('api/process.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        text:   allText,
        mode:   state.mode,
        language,
        card_count: cardCount,
        provider,
        api_key:  apiKey,
        model,
        base_url: baseUrl,
        source_files: readyFiles.map(f => f.name),
        title,
      }),
    });

    const data = await res.json();

    if (!res.ok || data.error) {
      throw new Error(data.error || `HTTP ${res.status}`);
    }

    state.cards = data.cards;
    renderResults(data);
    showToast(`${data.count} Karten erfolgreich generiert!`, 'success');
    loadHistory();

  } catch (err) {
    showToast('Fehler: ' + err.message, 'error');
    console.error(err);
  } finally {
    setGenerating(false);
  }
}

function setGenerating(on) {
  state.generating = on;
  const btn   = $('#generate-btn');
  const bar   = $('#progress-bar');
  btn.disabled = on;
  btn.innerHTML = on
    ? '<span class="spinner"></span> Karten werden generiert...'
    : '✨ Karten generieren';
  if (bar) {
    bar.style.width = on ? '66%' : '100%';
    if (!on) setTimeout(() => { bar.style.width = '0%'; }, 800);
  }
}

/* ============================================================
   Render Results
   ============================================================ */
function renderResults(data) {
  const section = $('#result-section');
  section.style.display = 'block';
  section.scrollIntoView({ behavior: 'smooth', block: 'start' });

  // Meta-Badges
  $('#result-count').textContent = `${data.count} Karten`;
  $('#result-mode').textContent  = data.mode === 'anki' ? 'Anki' : 'Quizlet';
  $('#result-provider').textContent = data.provider + (data.model ? ` / ${data.model}` : '');

  // Anki-View
  const ankiView    = $('#anki-cards-view');
  const quizletView = $('#quizlet-table-view');

  if (data.mode === 'anki') {
    ankiView?.style && (ankiView.style.display = 'block');
    quizletView?.style && (quizletView.style.display = 'none');
    renderAnkiCards(data.cards);
  } else {
    ankiView?.style && (ankiView.style.display = 'none');
    quizletView?.style && (quizletView.style.display = 'block');
    renderQuizletTable(data.cards);
  }

  // Download-Buttons verknüpfen
  $('#download-anki-btn')?.addEventListener('click', () => downloadAnki(data.cards, data.mode));
  $('#download-quizlet-btn')?.addEventListener('click', () => downloadQuizlet(data.cards));
  $('#download-csv-btn')?.addEventListener('click', () => downloadCsv(data.cards));
  $('#copy-quizlet-btn')?.addEventListener('click', () => copyQuizlet(data.cards));
}

function renderAnkiCards(cards) {
  const container = $('#cards-container');
  if (!container) return;
  container.innerHTML = cards.map((c, i) => `
    <div class="card-item">
      <div class="card-front">
        <div class="card-num">#${i + 1}</div>
        ${esc(c.front)}
      </div>
      <div class="card-back">${esc(c.back)}</div>
    </div>
  `).join('');
}

function renderQuizletTable(cards) {
  const table = $('#quizlet-table');
  if (!table) return;
  const rows = cards.map((c, i) => `
    <tr>
      <td style="color:var(--text-muted);width:40px">${i + 1}</td>
      <td style="font-weight:600">${esc(c.front)}</td>
      <td>${esc(c.back)}</td>
    </tr>
  `).join('');
  table.innerHTML = `
    <thead><tr><th>#</th><th>Begriff / Frage</th><th>Definition / Antwort</th></tr></thead>
    <tbody>${rows}</tbody>
  `;
}

/* ============================================================
   Downloads
   ============================================================ */
/** Anki-Import-Datei (.txt, Tab-getrennt) */
function downloadAnki(cards, mode) {
  const sep  = '\t';
  const lines = mode === 'anki'
    ? cards.map(c => `${csvEsc(c.front, sep)}${sep}${csvEsc(c.back, sep)}`)
    : cards.map(c => `${csvEsc(c.front, sep)}${sep}${csvEsc(c.back, sep)}`);

  const content = '#separator:Tab\n#html:false\n' + lines.join('\n');
  triggerDownload(content, 'text/plain', 'anki-import.txt');
  showToast('Anki-Datei heruntergeladen. In Anki: Datei > Importieren.', 'success');
}

/** Quizlet-Import-Datei (Tab zwischen Begriff/Definition, Zeilenumbruch zwischen Karten) */
function downloadQuizlet(cards) {
  const lines = cards.map(c => `${c.front}\t${c.back}`);
  triggerDownload(lines.join('\n'), 'text/plain', 'quizlet-import.txt');
  showToast('Quizlet-Datei heruntergeladen. In Quizlet: Set erstellen > Importieren.', 'success');
}

/** Universelles CSV */
function downloadCsv(cards) {
  const rows  = ['"Vorderseite","Rückseite"'];
  rows.push(...cards.map(c => `"${c.front.replace(/"/g, '""')}","${c.back.replace(/"/g, '""')}"`));
  triggerDownload(rows.join('\n'), 'text/csv;charset=utf-8', 'karten.csv');
}

/** In Zwischenablage kopieren (Quizlet-Format) */
function copyQuizlet(cards) {
  const text = cards.map(c => `${c.front}\t${c.back}`).join('\n');
  navigator.clipboard.writeText(text).then(() => {
    showToast('In Zwischenablage kopiert! Füge es direkt in Quizlet ein.', 'success');
  }).catch(() => {
    showToast('Kopieren fehlgeschlagen – bitte manuell kopieren.', 'error');
  });
}

function triggerDownload(content, mime, filename) {
  const blob = new Blob(['\ufeff' + content], { type: mime }); // BOM für UTF-8
  const url  = URL.createObjectURL(blob);
  const a    = document.createElement('a');
  a.href = url; a.download = filename; a.click();
  URL.revokeObjectURL(url);
}

function csvEsc(str, sep) {
  return str.includes(sep) || str.includes('\n') ? `"${str.replace(/"/g, '""')}"` : str;
}

/* ============================================================
   History
   ============================================================ */
async function loadHistory() {
  const container = $('#history-list');
  if (!container) return;

  try {
    const res  = await fetch('api/history.php');
    if (!res.ok) { container.innerHTML = '<p class="text-muted">Verlauf nicht verfügbar.</p>'; return; }
    const data = await res.json();

    if (!data.sets?.length) {
      container.innerHTML = '<p class="text-muted" style="font-size:.85rem">Noch keine gespeicherten Sets.</p>';
      return;
    }

    container.innerHTML = data.sets.map(s => `
      <div class="history-item" data-id="${s.id}">
        <div>
          <div class="hi-title">${esc(s.title)}</div>
          <div class="hi-meta">${s.type.toUpperCase()} • ${s.card_count} Karten • ${s.ai_provider} • ${formatDate(s.created_at)}</div>
          ${s.source_files ? `<div class="hi-meta">${esc(s.source_files)}</div>` : ''}
        </div>
        <button class="btn btn-outline btn-sm" onclick="loadSet(${s.id})">Laden</button>
        <button class="btn btn-danger btn-sm" onclick="deleteSet(${s.id}, this)">✕</button>
      </div>
    `).join('');

  } catch (e) {
    container.innerHTML = '<p class="text-muted">Verlauf nicht verfügbar.</p>';
  }
}

async function loadSet(id) {
  try {
    const res  = await fetch(`api/history.php?id=${id}`);
    const data = await res.json();
    if (data.error) throw new Error(data.error);

    state.cards = data.cards;
    state.mode  = data.type;

    // Mode-Buttons aktualisieren
    $$('.mode-btn').forEach(b => b.classList.toggle('active', b.dataset.mode === data.type));

    renderResults({ cards: data.cards, count: data.cards.length, mode: data.type, provider: data.ai_provider });
    showToast('Set geladen: ' + data.title, 'success');

    // Zur Result-Section scrollen
    $('#result-section')?.scrollIntoView({ behavior: 'smooth' });
  } catch (e) {
    showToast('Laden fehlgeschlagen: ' + e.message, 'error');
  }
}

async function deleteSet(id, btn) {
  if (!confirm('Set wirklich löschen?')) return;
  try {
    const res  = await fetch(`api/history.php?id=${id}`, { method: 'DELETE' });
    const data = await res.json();
    if (data.deleted) { loadHistory(); showToast('Set gelöscht.', 'success'); }
  } catch (e) {
    showToast('Löschen fehlgeschlagen.', 'error');
  }
}

/* ============================================================
   Settings persistence (localStorage)
   ============================================================ */
function saveSettings(obj) {
  try { localStorage.setItem('kg_settings', JSON.stringify(obj)); } catch {}
}
function loadSavedSettings() {
  try {
    const s = JSON.parse(localStorage.getItem('kg_settings') || '{}');
    if (s.provider && $('#provider-select')) {
      $('#provider-select').value = s.provider;
      updateProviderUI(s.provider);
    }
    if (s.model    && $('#model-input'))    { $('#model-input').value    = s.model; }
    if (s.baseUrl  && $('#base-url-input')) { $('#base-url-input').value = s.baseUrl; }
    if (s.language && $('#language-select')){ $('#language-select').value = s.language; }
  } catch {}
}

/* ============================================================
   Toast Notifications
   ============================================================ */
function showToast(msg, type = 'info') {
  const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
  const container = $('#toast-container');
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  el.innerHTML = `<span>${icons[type] || ''}</span><span>${esc(msg)}</span>`;
  container.appendChild(el);
  setTimeout(() => el.remove(), 4500);
}

/* ============================================================
   Helpers
   ============================================================ */
function esc(str) {
  return String(str ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function formatBytes(bytes) {
  if (bytes < 1024)       return bytes + ' B';
  if (bytes < 1024**2)    return (bytes / 1024).toFixed(1) + ' KB';
  return (bytes / 1024**2).toFixed(1) + ' MB';
}

function formatDate(str) {
  try {
    return new Date(str).toLocaleDateString('de-CH', { day:'2-digit', month:'2-digit', year:'numeric', hour:'2-digit', minute:'2-digit' });
  } catch { return str; }
}
