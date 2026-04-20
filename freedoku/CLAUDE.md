# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

**freeDoku** is a zero-database, flat-file knowledge base / wiki built for XAMPP (PHP 8.x). All content is stored in a single JSON file. The entire application runs from one PHP file (`pub/index.php`) with no build step, no composer, no npm.

## Running the App

Serve via XAMPP — point the browser to:
```
http://localhost/<path-to-folder>/pub/index.php
```

The entry point is always `pub/index.php`. There are no build commands, no package managers, no CLI tools.

## Architecture

### Single-file design
`pub/index.php` (~950 lines) handles everything in one pass:
1. Loads config, starts session
2. Handles the current `?action=` request (upload/save/delete/login/logout) and exits early if needed
3. Loads all entries, builds the folder tree
4. Renders the full HTML page with inline CSS and inline JS

### Request routing
All routes are `?action=<name>` GET parameters handled by `if ($action === '...')` blocks at the top of `index.php` (before HTML output). Actions that write data always redirect after saving (`header("Location: ...")` + `exit`).

| action | method | what it does |
|---|---|---|
| `upload` | POST | Image upload → returns JSON `{"data":{"filePath":"uploads/name.ext"}}` |
| `save` | POST | Create or update an entry |
| `delete` | GET | Delete entry by `?id=` |
| `edit` | GET | Show EasyMDE editor form |
| `view` | GET | Show rendered entry |
| `login` | POST | Session-based auth |
| `logout` | GET | Destroy session |

### Data storage
- All entries live in `pub/data/entries.json` (configured in `config.php`)
- Each entry: `id, title, folder, content (Markdown), tags[], created_at, created_by, updated_at, updated_by`
- Folder hierarchy is **virtual** — derived at runtime from the `folder` field using `/` as separator (e.g. `"Linux / Server / SSH"`)
- `buildTree()` + `renderTreeHtml()` convert the flat entry array into nested `<details>` elements

### Config
`config.php` (one level above `pub/`) returns a plain PHP array:
```php
return [
    'user'       => '...',
    'pass'       => '...',
    'app_title'  => 'freeDoku',
    'data_dir'   => __DIR__ . '/pub/data',
    'data_file'  => __DIR__ . '/pub/data/entries.json',
    'upload_dir' => __DIR__ . '/pub/uploads',
];
```
If `config.php` is missing, `index.php` falls back to hardcoded defaults.

### Image upload
- Upload endpoint: `?action=upload` (POST, requires admin session)
- Files saved to `pub/uploads/` with `uniqid('img_')` prefix
- Returns relative path `uploads/<filename>` — intentionally relative so the URL works regardless of install path (avoids spaces/encoding issues with `$_SERVER['SCRIPT_NAME']`)
- Max 5 MB, whitelist: jpg, jpeg, png, gif, webp
- The editor shows a size-picker modal after upload; user chooses Original / 25% / 50% / 75% / custom px. Percentage sizes use `<img style="width:X%">`, custom px uses `<img width="N">` — the original file is never resampled

### Math rendering
LaTeX expressions (`$...$` inline, `$$...$$` block) are protected before Parsedown processes Markdown: they are extracted into a token map, replaced with placeholders like `@@MATHBLOCK0@@`, then restored after HTML conversion. This prevents Markdown from corrupting LaTeX syntax. KaTeX then renders the math client-side.

### Frontend libraries (all local, no CDN)
Located in `pub/assets/`:
- `css/` — EasyMDE, GitHub Markdown, Prism Tomorrow, KaTeX, Google Fonts
- `js/` — EasyMDE, Prism + plugins (php/bash/json/yaml), KaTeX + auto-render
- `fonts/` — Inter (300–700) + JetBrains Mono (400–500) as woff/woff2

### Third-party licenses
All libraries are MIT licensed except Google Fonts (OFL). License headers inside the minified files must not be removed.

## Key Constraints

- **No SQL injection surface** — no database. Only attack surface is the JSON file (written with `json_encode`, read with `json_decode`).
- **Auth is single-user** — one username/password in `config.php`. No roles, no registration.
- **Title is escaped on save** (`htmlspecialchars`) and stored encoded — decode with `html_entity_decode` if you ever need to search raw titles.
- **Content is stored raw** (unescaped Markdown) and passed through Parsedown on render — never store pre-rendered HTML.
- **`display_errors` is off** — enable temporarily in `index.php` lines 9–10 when debugging.
- **Multi-client / multi-tenant**: duplicate the entire folder, point `config.php` to a separate `data_file` per client.
