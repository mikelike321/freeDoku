# freeDoku
Dieses System ist eine **High-Performance "Flat-File" Lösung** für technische Dokumentation. Es verzichtet bewusst auf komplexe Datenbanken zugunsten von Geschwindigkeit, Sicherheit und Portabilität.


# freeDoku

**freeDoku** ist eine schlanke, datenbankfreie Wissensdatenbank / Wiki-Software für XAMPP (PHP 8.x). Alle Inhalte werden in einer einzigen JSON-Datei gespeichert. Kein Composer, kein npm, kein Build-Schritt — einfach entpacken und loslegen.

---

## Screenshots

> Sidebar mit Ordnerstruktur · Markdown-Editor · KaTeX-Mathe-Rendering

---

## Features

- **Zero-Database** — kein MySQL, kein SQLite. Speicher ist eine lokale JSON-Datei.
- **Markdown-Editor** — EasyMDE mit Vorschau, Vollbild und Toolbar.
- **Syntax-Highlighting** — Prism.js für PHP, Bash, JSON, YAML u.v.m.
- **Mathe-Rendering** — LaTeX-Formeln inline (`$...$`) und als Block (`$$...$$`) via KaTeX.
- **Bildupload** — Drag & Drop direkt in den Editor, inkl. Größen-Picker (%, px).
- **Ordner-Hierarchie** — virtuell, per Slash-Trennung (`Linux / Server / SSH`). Kein Anlegen nötig.
- **Volltextsuche** — client-seitig, sofort ohne Server-Anfrage.
- **Tags** — pro Eintrag vergebbar und filterbar.
- **Mandantenfähig** — Ordner kopieren, `config.php` anpassen → zweite unabhängige Instanz.
- **Offline-fähig** — alle Libraries (Fonts, JS, CSS) lokal gebündelt, kein CDN nötig.
- **Backup = Copy & Paste** — der gesamte Ordner ist das vollständige Backup.

---

## Voraussetzungen

- PHP 8.x (XAMPP, WAMP, Laragon, oder jeder andere PHP-Webserver)
- Kein Composer, kein npm, keine Datenbank

---

## Installation

### 1. Herunterladen & entpacken

Lade das Repository als ZIP herunter und entpacke es in dein XAMPP `htdocs`-Verzeichnis:

```
C:\xampp\htdocs\freedoku\
```

### 2. Konfiguration anlegen

Kopiere die Beispiel-Konfiguration:

```
config.example.php  →  config.php
```

Passe `config.php` an deine Bedürfnisse an:

```php
return [
    'user'       => 'admin',         // Benutzername
    'pass'       => 'sicheres-pw',   // Passwort
    'app_title'  => 'Mein Wiki',

    'data_dir'   => __DIR__ . '/pub/data',
    'data_file'  => __DIR__ . '/pub/data/entries.json',
    'upload_dir' => __DIR__ . '/pub/uploads',
];
```

> **Wichtig:** `config.php` ist in `.gitignore` eingetragen und wird nie ins Repository committed — deine Zugangsdaten bleiben privat.

### 3. Im Browser öffnen

```
http://localhost/freedoku/pub/index.php
```

Fertig. Beim ersten Start werden die Datenordner automatisch angelegt.

---

## Ordnerstruktur

```
freedoku/
├── config.php              ← Zugangsdaten & Pfade (nicht im Repo!)
├── pub/
│   ├── index.php           ← Gesamte Anwendung (eine Datei)
│   ├── parsedown.php       ← Markdown-Parser
│   ├── favicon.ico
│   ├── data/
│   │   └── entries.json    ← Alle Einträge (nicht im Repo!)
│   ├── uploads/            ← Hochgeladene Bilder (nicht im Repo!)
│   └── assets/
│       ├── css/            ← EasyMDE, KaTeX, Prism, Fonts
│       ├── js/             ← EasyMDE, KaTeX, Prism-Plugins
│       └── fonts/          ← Inter + JetBrains Mono (lokal)
```

---

## Bedienung

| Aktion | Beschreibung |
|---|---|
| Eintrag lesen | Klick auf einen Titel in der Sidebar |
| Neuer Eintrag | Button „+ Neu" (nur als Admin) |
| Bearbeiten | Button „Bearbeiten" im Eintrag |
| Löschen | Button „Löschen" im Eintrag |
| Suche | Suchfeld oben in der Sidebar |
| Login/Logout | Button oben rechts |

### Ordner-Hierarchie

Der Ordner-Pfad wird beim Anlegen eines Eintrags frei eingegeben, z.B.:

```
Linux / Server / SSH
```

Unterordner entstehen automatisch — es gibt keine separate Ordner-Verwaltung.

### Bilder einfügen

Im Editor auf das Bild-Icon klicken → Datei auswählen → Größe wählen (Original, 25 %, 50 %, 75 % oder px). Das Bild wird in `pub/uploads/` gespeichert.

### Mathe / LaTeX

```
Inline:  $E = mc^2$
Block:   $$\sum_{i=1}^{n} i = \frac{n(n+1)}{2}$$
```

---

## Mehrere Instanzen (Mandanten)

Für ein zweites, unabhängiges Wiki einfach den gesamten Ordner kopieren und eine eigene `config.php` mit separatem `data_file`-Pfad anlegen:

```
C:\xampp\htdocs\freedoku-kunde1\
C:\xampp\htdocs\freedoku-kunde2\
```

---

## Datensicherung

Ein vollständiges Backup besteht aus zwei Dingen:

1. `config.php`
2. `pub/data/entries.json`
3. `pub/uploads/` (falls Bilder hochgeladen wurden)

Einfach kopieren — keine Datenbank-Dumps nötig.

---

## Verwendete Bibliotheken

Alle Libraries sind lokal eingebunden — kein Internet-Zugang zur Laufzeit erforderlich.

| Bibliothek | Version | Lizenz |
|---|---|---|
| [EasyMDE](https://github.com/Ionaru/easy-markdown-editor) | 2.x | MIT |
| [Parsedown](https://github.com/erusev/parsedown) | 1.7 | MIT |
| [Prism.js](https://prismjs.com/) | 1.x | MIT |
| [KaTeX](https://katex.org/) | 0.x | MIT |
| [GitHub Markdown CSS](https://github.com/sindresorhus/github-markdown-css) | — | MIT |
| Inter Font | — | OFL |
| JetBrains Mono Font | — | OFL |

---

## Lizenz

MIT License — frei nutzbar, veränderbar und weitergebebar.
