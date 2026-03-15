/**
 * Kilernkarten Generator – Frontend
 * Kein API-Key im Client – alles läuft serverseitig.
 */

/* ============================================================
   State
   ============================================================ */
const state = {
  files: [],
  cards: [],
  mode:  'anki',
  generating: false,
};

/* ============================================================
   DOM helpers
   ============================================================ */
const $  = (s, ctx = document) => ctx.querySelector(s);
const $$ = (s, ctx = document) => [...ctx.querySelectorAll(s)];

/* ============================================================
   Init
   ============================================================ */
document.addEventListener('DOMContentLoaded', () => {
  initDropZone();
  initModeToggle();
  initGenerateBtn();
  initCollapsibles();
  loadHistory();
  loadSavedPrefs();
});

/* ============================================================
   Drop Zone & File Handling
   ============================================================ */
function initDropZone() {
  const zone  = $('#drop-zone');
  const input = $('#file-input');
  zone.addEventListener('click', () => input.click());
  zone.addEventListener('dragover',  e => { e.preventDefault(); zone.classList.add('dragover'); });
  zone.addEventListener('dragleave', () => zone.classList.remove('dragover'));
  zone.addEventListener('drop', e => { e.preventDefault(); zone.classList.remove('dragover'); handleFiles(e.dataTransfer.files); });
  input.addEventListener('change', () => { handleFiles(input.files); input.value = ''; });
}

async function handleFiles(fileList) {
  const allowedExt = ['.pdf', '.md', '.markdown', '.txt'];
  for (const file of fileList) {
    const ext = '.' + file.name.split('.').pop().toLowerCase();
    if (!allowedExt.includes(ext)) { showToast(`"${file.name}" – nicht unterstützt (PDF, MD, TXT)`, 'warning'); continue; }
    if (file.size > 20 * 1024 * 1024) { showToast(`"${file.name}" – zu groß (max 20 MB)`, 'warning'); continue; }
    if (state.files.find(f => f.name === file.name && f.size === file.size)) continue;

    const entry = { file, name: file.name, size: file.size, text: '', status: 'processing' };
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
      if (ext === 'md' || ext === 'markdown') entry.text = markdownToPlain(entry.text);
    }
    entry.status = 'done';
  } catch (err) {
    entry.status = 'error';
    entry.statusMsg = err.message || 'Fehler';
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
  if (typeof pdfjsLib === 'undefined') throw new Error('PDF.js nicht geladen.');
  const buf = await file.arrayBuffer();
  const pdf = await pdfjsLib.getDocument({ data: buf }).promise;
  let text = '';
  for (let i = 1; i <= pdf.numPages; i++) {
    const page = await pdf.getPage(i);
    const c    = await page.getTextContent();
    text += c.items.map(x => x.str).join(' ') + '\n';
  }
  return text.trim();
}

function markdownToPlain(md) {
  return md
    .replace(/```[\s\S]*?```/g, '')
    .replace(/`[^`]*`/g, '')
    .replace(/!\[.*?\]\(.*?\)/g, '')
    .replace(/\[([^\]]+)\]\([^)]+\)/g, '$1')
    .replace(/[*_]{1,3}([^*_]+)[*_]{1,3}/g, '$1')
    .replace(/^#+\s+/gm, '')
    .replace(/^[-*+]\s+/gm, '• ')
    .replace(/^\d+\.\s+/gm, '')
    .trim();
}

function renderFileList() {
  const list = $('#file-list');
  list.innerHTML = '';
  if (!state.files.length) return;
  const icons = { pdf: '📄', md: '📝', markdown: '📝', txt: '📃' };
  state.files.forEach((f, i) => {
    const ext  = f.name.split('.').pop().toLowerCase();
    const chars = f.text ? ` · ${f.text.length.toLocaleString()} Z.` : '';
    const statusMap = { processing: '⏳', done: '✅', error: '❌ ' + (f.statusMsg || '') };
    const li = document.createElement('li');
    li.className = `file-item ${f.status}`;
    li.innerHTML = `
      <span>${icons[ext] || '📎'}</span>
      <span class="file-name" title="${esc(f.name)}">${esc(f.name)}</span>
      <span class="file-size">${formatBytes(f.size)}${chars}</span>
      <span class="file-status">${statusMap[f.status] || ''}</span>
      <button class="remove-btn" data-i="${i}">✕</button>`;
    list.appendChild(li);
  });
  list.querySelectorAll('.remove-btn').forEach(btn => {
    btn.addEventListener('click', e => { e.stopPropagation(); state.files.splice(+btn.dataset.i, 1); renderFileList(); });
  });
  updateCharCounter();
}

function updateCharCounter() {
  const total = state.files.reduce((s, f) => s + (f.text?.length || 0), 0);
  const el = $('#char-counter');
  if (!el) return;
  el.textContent = `${total.toLocaleString()} / 60.000 Zeichen`;
  el.style.color = total > 60000 ? 'var(--danger)' : 'var(--text-muted)';
}

/* ============================================================
   Mode Toggle
   ============================================================ */
function initModeToggle() {
  $$('.mode-btn').forEach(btn => btn.addEventListener('click', () => {
    state.mode = btn.dataset.mode;
    $$('.mode-btn').forEach(b => b.classList.toggle('active', b === btn));
  }));
}

/* ============================================================
   Collapsibles
   ============================================================ */
function initCollapsibles() {
  $$('.collapsible-btn').forEach(btn => btn.addEventListener('click', () => {
    const t = document.getElementById(btn.dataset.target);
    if (!t) return;
    t.classList.toggle('open');
    const a = btn.querySelector('.arrow');
    if (a) a.textContent = t.classList.contains('open') ? '▲' : '▼';
  }));
}

/* ============================================================
   Generate
   ============================================================ */
function initGenerateBtn() {
  $('#generate-btn').addEventListener('click', generate);
}

async function generate() {
  if (state.generating) return;

  const ready = state.files.filter(f => f.status === 'done' && f.text);
  if (!ready.length) { showToast('Bitte zuerst eine Datei hochladen.', 'warning'); return; }

  const allText   = ready.map(f => `=== ${f.name} ===\n${f.text}`).join('\n\n');
  const language  = $('#language-select')?.value   || 'auto';
  const cardCount = parseInt($('#card-count-input')?.value || '0', 10);
  const title     = $('#set-title-input')?.value.trim() || ready.map(f => f.name).join(', ');

  savePrefs({ language });
  setGenerating(true);

  try {
    const res  = await fetch('api/process.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        text:         allText,
        mode:         state.mode,
        language,
        card_count:   cardCount,
        title,
        source_files: ready.map(f => f.name),
      }),
    });

    const data = await res.json();
    if (!res.ok || data.error) throw new Error(data.error || `HTTP ${res.status}`);

    state.cards = data.cards;
    renderResults(data);
    showToast(`${data.count} Karten generiert!`, 'success');
    loadHistory();

  } catch (err) {
    showToast('Fehler: ' + err.message, 'error');
  } finally {
    setGenerating(false);
  }
}

function setGenerating(on) {
  state.generating = on;
  const btn = $('#generate-btn');
  const bar = $('#progress-bar');
  btn.disabled  = on;
  btn.innerHTML = on ? '<span class="spinner"></span> Karten werden generiert…' : '✨ Karten generieren';
  if (bar) {
    bar.style.width = on ? '70%' : '100%';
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

  $('#result-count').textContent    = `${data.count} Karten`;
  $('#result-mode').textContent     = data.mode === 'anki' ? 'Anki' : 'Quizlet';
  $('#result-provider').textContent = (data.provider || '') + (data.model ? ` / ${data.model}` : '');

  const ankiView    = $('#anki-cards-view');
  const quizletView = $('#quizlet-table-view');

  if (data.mode === 'anki') {
    ankiView.style.display    = 'block';
    quizletView.style.display = 'none';
    renderAnkiCards(data.cards);
  } else {
    ankiView.style.display    = 'none';
    quizletView.style.display = 'block';
    renderQuizletTable(data.cards);
  }

  // Download-Buttons (neu binden um Dopplungen zu vermeiden)
  const rebind = (id, fn) => {
    const el = $(id);
    if (!el) return;
    const clone = el.cloneNode(true);
    el.parentNode.replaceChild(clone, el);
    clone.addEventListener('click', fn);
  };
  rebind('#download-anki-btn',   () => downloadAnki(data.cards, data.mode));
  rebind('#download-quizlet-btn',() => downloadQuizlet(data.cards));
  rebind('#download-csv-btn',    () => downloadCsv(data.cards));
  rebind('#copy-quizlet-btn',    () => copyQuizlet(data.cards));
}

function renderAnkiCards(cards) {
  const c = $('#cards-container');
  if (!c) return;
  c.innerHTML = cards.map((card, i) => `
    <div class="card-item">
      <div class="card-front"><div class="card-num">#${i + 1}</div>${esc(card.front)}</div>
      <div class="card-back">${esc(card.back)}</div>
    </div>`).join('');
}

function renderQuizletTable(cards) {
  const t = $('#quizlet-table');
  if (!t) return;
  t.innerHTML = `
    <thead><tr><th>#</th><th>Begriff / Frage</th><th>Definition / Antwort</th></tr></thead>
    <tbody>${cards.map((c, i) => `
      <tr>
        <td style="color:var(--text-muted);width:36px">${i+1}</td>
        <td style="font-weight:600">${esc(c.front)}</td>
        <td>${esc(c.back)}</td>
      </tr>`).join('')}
    </tbody>`;
}

/* ============================================================
   Downloads
   ============================================================ */
function downloadAnki(cards) {
  const lines = ['#separator:Tab', '#html:false', ...cards.map(c => `${tabEsc(c.front)}\t${tabEsc(c.back)}`)];
  triggerDownload(lines.join('\n'), 'text/plain', 'anki-import.txt');
  showToast('Anki-Datei bereit. In Anki: Datei → Importieren.', 'success');
}
function downloadQuizlet(cards) {
  triggerDownload(cards.map(c => `${c.front}\t${c.back}`).join('\n'), 'text/plain', 'quizlet-import.txt');
  showToast('Quizlet-Datei bereit.', 'success');
}
function downloadCsv(cards) {
  const rows = ['"Vorderseite","Rückseite"', ...cards.map(c => `"${c.front.replace(/"/g,'""')}","${c.back.replace(/"/g,'""')}"`)]
  triggerDownload(rows.join('\n'), 'text/csv;charset=utf-8', 'karten.csv');
}
function copyQuizlet(cards) {
  navigator.clipboard.writeText(cards.map(c => `${c.front}\t${c.back}`).join('\n'))
    .then(() => showToast('In Zwischenablage kopiert! Direkt in Quizlet einfügen.', 'success'))
    .catch(() => showToast('Kopieren fehlgeschlagen.', 'error'));
}

function tabEsc(s) { return s.includes('\t') ? `"${s}"` : s; }

function triggerDownload(content, mime, filename) {
  const blob = new Blob(['\ufeff' + content], { type: mime });
  const url  = URL.createObjectURL(blob);
  const a    = Object.assign(document.createElement('a'), { href: url, download: filename });
  a.click();
  URL.revokeObjectURL(url);
}

/* ============================================================
   History
   ============================================================ */
async function loadHistory() {
  const container = $('#history-list');
  if (!container) return;
  try {
    const res  = await fetch('api/history.php');
    if (!res.ok) { container.innerHTML = '<p class="text-muted text-sm">Verlauf nicht verfügbar.</p>'; return; }
    const data = await res.json();

    if (!data.sets?.length) {
      container.innerHTML = '<p class="text-muted text-sm">Noch keine gespeicherten Sets.</p>';
      return;
    }
    container.innerHTML = data.sets.map(s => `
      <div class="history-item">
        <div style="flex:1;min-width:0">
          <div class="hi-title">${esc(s.title)}</div>
          <div class="hi-meta">${s.type.toUpperCase()} · ${s.card_count} Karten · ${s.ai_provider} · ${formatDate(s.created_at)}</div>
          ${s.source_files ? `<div class="hi-meta" style="opacity:.7">${esc(s.source_files)}</div>` : ''}
        </div>
        <button class="btn btn-outline btn-sm" onclick="loadSet(${s.id})">Laden</button>
        <button class="btn btn-danger btn-sm" onclick="deleteSet(${s.id})">✕</button>
      </div>`).join('');
  } catch (e) {
    container.innerHTML = '<p class="text-muted text-sm">Verlauf nicht verfügbar.</p>';
  }
}

async function loadSet(id) {
  try {
    const res  = await fetch(`api/history.php?id=${id}`);
    const data = await res.json();
    if (data.error) throw new Error(data.error);
    state.cards = data.cards;
    state.mode  = data.type;
    $$('.mode-btn').forEach(b => b.classList.toggle('active', b.dataset.mode === data.type));
    renderResults({ cards: data.cards, count: data.cards.length, mode: data.type, provider: data.ai_provider });
    showToast('Set geladen: ' + data.title, 'success');
    $('#result-section')?.scrollIntoView({ behavior: 'smooth' });
  } catch (e) {
    showToast('Fehler: ' + e.message, 'error');
  }
}

async function deleteSet(id) {
  if (!confirm('Set wirklich löschen?')) return;
  const res  = await fetch(`api/history.php?id=${id}`, { method: 'DELETE' });
  const data = await res.json();
  if (data.deleted) { loadHistory(); showToast('Set gelöscht.', 'success'); }
}

/* ============================================================
   Auth
   ============================================================ */
async function logout() {
  await fetch('api/auth.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ action: 'logout' }),
  });
  window.location.href = 'login.php';
}

/* ============================================================
   Preferences (localStorage)
   ============================================================ */
function savePrefs(obj) {
  try { localStorage.setItem('kg_prefs', JSON.stringify({ ...getPrefs(), ...obj })); } catch {}
}
function getPrefs() {
  try { return JSON.parse(localStorage.getItem('kg_prefs') || '{}'); } catch { return {}; }
}
function loadSavedPrefs() {
  const p = getPrefs();
  if (p.language && $('#language-select')) $('#language-select').value = p.language;
}

/* ============================================================
   Toast
   ============================================================ */
function showToast(msg, type = 'info') {
  const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
  const el    = Object.assign(document.createElement('div'), { className: `toast ${type}` });
  el.innerHTML = `<span>${icons[type]||''}</span><span>${esc(msg)}</span>`;
  $('#toast-container').appendChild(el);
  setTimeout(() => el.remove(), 4500);
}

/* ============================================================
   Helpers
   ============================================================ */
function esc(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function formatBytes(b) {
  if (b < 1024)    return b + ' B';
  if (b < 1024**2) return (b/1024).toFixed(1) + ' KB';
  return (b/1024**2).toFixed(1) + ' MB';
}
function formatDate(s) {
  try { return new Date(s).toLocaleDateString('de-CH', { day:'2-digit', month:'2-digit', year:'numeric', hour:'2-digit', minute:'2-digit' }); }
  catch { return s; }
}
