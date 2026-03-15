# 🎓 Kilernkarten Generator

PDFs, Markdown und Textdateien hochladen → KI erstellt **Anki**- oder **Quizlet**-Kartensets.

## Features

- **Multi-AI**: Mistral AI (inkl. Free Tier), OpenAI, Anthropic Claude, Ollama, beliebige OpenAI-kompatible API
- **Formate**: PDF (client-seitig via PDF.js), Markdown, TXT
- **Export**: Anki-Import (.txt), Quizlet-Import (.txt), CSV
- **Verlauf**: Gespeicherte Sets per MariaDB (optional)
- **Läuft auf Shared Hosting**: Reines PHP, kein Composer nötig

---

## Einrichtung auf hosttech (Shared Hosting)

### 1. Dateien hochladen

Lade alle Dateien per FTP/SFTP in dein Web-Verzeichnis:
```
public_html/kilernkarten/   ← oder direkt in public_html/
```

### 2. MariaDB einrichten (optional, für Verlauf)

Im hosttech-Control-Panel:
1. **Datenbank erstellen**: `kilernkarten`
2. **Benutzer erstellen** mit Passwort
3. **Rechte vergeben**: Alle Rechte auf `kilernkarten`

Schema importieren:
```bash
mysql -u kilernkarten -p kilernkarten < schema.sql
```
Oder im phpMyAdmin die `schema.sql` importieren.

### 3. Konfiguration

```bash
cp config.local.php.example config.local.php
```

`config.local.php` bearbeiten:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'kilernkarten');
define('DB_USER', 'kilernkarten');
define('DB_PASS', 'DEIN_PASSWORT');
```

### 4. Ordner-Berechtigungen

```bash
chmod 755 uploads/
```

### 5. App öffnen

```
https://deine-domain.ch/kilernkarten/
```

---

## KI-Anbieter konfigurieren

### Mistral AI (empfohlen, Free Tier verfügbar)

1. Account bei [console.mistral.ai](https://console.mistral.ai/) erstellen
2. API-Key generieren (Free Tier: `mistral-small-latest`)
3. Im UI: Provider = **Mistral AI**, Key eintragen

### OpenAI

Provider = **OpenAI**, Key von [platform.openai.com](https://platform.openai.com/)

### Anthropic Claude

Provider = **Claude**, Key von [console.anthropic.com](https://console.anthropic.com/)

### Ollama (lokal)

Provider = **Ollama**, Base URL = `http://localhost:11434/v1`, kein Key nötig

### Custom (z.B. LM Studio, OpenRouter, etc.)

Provider = **Custom**, Base URL = deine API-URL, Key falls nötig

---

## Anki-Import

1. Datei herunterladen (`.txt`)
2. Anki öffnen → **Datei > Importieren**
3. Trennzeichen: Tabulator, Felder: Vorderseite / Rückseite

## Quizlet-Import

1. Quizlet öffnen → Neues Lernset erstellen
2. Unten: **Importieren**
3. Datei-Inhalt einfügen oder direkt aus Zwischenablage
4. Einstellungen: Tab zwischen Begriff/Definition, Zeilenumbruch zwischen Karten

---

## Anforderungen

- PHP 7.4+ (empfohlen: PHP 8.1+)
- PHP-Erweiterungen: `curl`, `json`, `pdo`, `pdo_mysql`
- MariaDB 10.3+ (optional)
- Apache mit mod_rewrite (für .htaccess)
