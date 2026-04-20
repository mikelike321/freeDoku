<?php
/**
 * IT-JOURNAL - Knowledge Base (Multi-Client Ready + Responsive)
 */
declare(strict_types=1);
session_start();

// --- CONFIG ---
ini_set('display_errors', '0');
error_reporting(0);

$configPath = __DIR__ . "/../config.php";
if (!file_exists($configPath)) {
    // Fallback, falls config fehlt (Standard-Name)
    $config = [
        'user' => 'admin', 'pass' => 'admin', 
        'data_dir' => 'pub/data', 'upload_dir' => 'pub/uploads', 
        'data_file' => 'pub/data/entries.json', 
        'app_title' => 'Knowledge Base' // Fallback Titel
    ];
} else {
    $config = require_once($configPath);
}

// --- DATA HELPERS ---
function getEntries(string $file): array {
    if (!file_exists($file)) return [];
    $data = json_decode(file_get_contents($file), true) ?? [];
    usort($data, fn($a, $b) => ($b['updated_at'] ?? '') <=> ($a['updated_at'] ?? ''));
    return $data;
}

function saveEntries(string $file, array $data): void {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

// --- TREE HELPER ---
function buildTree(array $entries): array {
    $tree = [];
    foreach ($entries as $e) {
        $folderPath = $e['folder'] ?? 'Allgemein';
        if (trim($folderPath) === '') $folderPath = 'Allgemein';
        
        $parts = array_map('trim', explode('/', $folderPath));
        $current = &$tree;
        
        foreach ($parts as $part) {
            if (!isset($current[$part])) {
                $current[$part] = ['__files' => [], '__subs' => []];
            }
            $lastNode = &$current[$part];
            $current = &$current[$part]['__subs'];
        }
        $lastNode['__files'][] = $e;
    }
    sortTree($tree);
    return $tree;
}

function sortTree(array &$tree): void {
    ksort($tree);
    foreach ($tree as &$node) {
        if (!empty($node['__subs'])) {
            sortTree($node['__subs']);
        }
    }
}

// Rekursive Render-Funktion
function renderTreeHtml($tree, $activeId, $level = 0, $parentPath = '') {
    foreach ($tree as $folderName => $node) {
        $currentPath = ($parentPath ? $parentPath . '-' : '') . str_replace(' ', '_', $folderName);
        
        $isOpen = false;
        foreach ($node['__files'] as $f) { if ($f['id'] === $activeId) $isOpen = true; }
        if (!$isOpen && empty($activeId) && $folderName === 'Allgemein') $isOpen = true;

        $openAttr = $isOpen ? "open" : "";
        echo "<details {$openAttr} data-path='" . htmlspecialchars($currentPath) . "' style='padding-left:" . ($level * 10) . "px'>";
        echo "<summary>" . htmlspecialchars($folderName) . "</summary>";
        
        foreach ($node['__files'] as $file) {
            $activeClass = ($file['id'] === $activeId) ? 'active' : '';
            echo "<a href='?action=view&id={$file['id']}' class='entry-item {$activeClass}'>";
            echo htmlspecialchars($file['title']);
            echo "</a>";
        }
        
        if (!empty($node['__subs'])) {
            renderTreeHtml($node['__subs'], $activeId, $level + 1, $currentPath);
        }
        
        echo "</details>";
    }
}

// --- AUTH ---
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit;
}
if (isset($_POST['login'])) {
    if ($_POST['u'] === $config['user'] && $_POST['p'] === $config['pass']) {
        $_SESSION['admin'] = true;
        $_SESSION['user'] = $_POST['u'];
        header("Location: index.php");
        exit;
    }
    $login_error = "Ungültige Zugangsdaten.";
}
$is_admin = $_SESSION['admin'] ?? false;
$current_user = $_SESSION['user'] ?? 'Guest';

// --- SETUP ---
foreach ([$config['data_dir'], $config['upload_dir']] as $dir) {
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
}

// --- ACTIONS ---
$action = $_GET['action'] ?? 'list';

if ($action === 'upload') {
    header('Content-Type: application/json');
    if (!$is_admin) {
        echo json_encode(['error' => 'Nicht eingeloggt']);
        exit;
    }
    if (empty($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        $errCode = $_FILES['image']['error'] ?? -1;
        echo json_encode(['error' => 'Upload fehlgeschlagen (PHP-Fehler ' . $errCode . ')']);
        exit;
    }
    $file = $_FILES['image'];
    if ($file['size'] > 5 * 1024 * 1024) {
        echo json_encode(['error' => 'Datei zu groß (max. 5 MB)']);
        exit;
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
        echo json_encode(['error' => 'Ungültiges Format (erlaubt: jpg, png, gif, webp)']);
        exit;
    }
    $uploadDir = rtrim($config['upload_dir'], '/\\');
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }
    $name = uniqid('img_') . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . DIRECTORY_SEPARATOR . $name)) {
        echo json_encode(['error' => 'Datei konnte nicht gespeichert werden (Schreibrechte?)']);
        exit;
    }
    // Relativer Pfad zu index.php — funktioniert unabhängig vom Installationspfad
    echo json_encode(['data' => ['filePath' => 'uploads/' . $name]]);
    exit;
}

if ($action === 'save' && $is_admin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $entries = getEntries($config['data_file']);
    $id = !empty($_POST['id']) ? $_POST['id'] : uniqid();
    
    $folder = trim($_POST['folder'] ?? '');
    if ($folder === '') $folder = 'Allgemein';

    $newEntry = [
        'id' => $id,
        'title' => htmlspecialchars($_POST['title']),
        'folder' => htmlspecialchars($folder),
        'content' => $_POST['content'],
        'tags' => array_filter(array_map('trim', explode(',', $_POST['tags']))),
        'updated_at' => date('Y-m-d H:i:s'),
        'updated_by' => $current_user
    ];

    $found = false;
    foreach ($entries as &$e) {
        if ($e['id'] === $id) {
            $newEntry['created_at'] = $e['created_at'];
            $newEntry['created_by'] = $e['created_by'];
            $e = array_merge($e, $newEntry);
            $found = true;
            break;
        }
    }
    if (!$found) {
        $newEntry['created_at'] = date('Y-m-d H:i:s');
        $newEntry['created_by'] = $current_user;
        $entries[] = $newEntry;
    }
    saveEntries($config['data_file'], $entries);
    header("Location: index.php?action=view&id=$id");
    exit;
}

if ($action === 'delete' && $is_admin && isset($_GET['id'])) {
    $entries = array_filter(getEntries($config['data_file']), fn($e) => $e['id'] !== $_GET['id']);
    saveEntries($config['data_file'], array_values($entries));
    header("Location: index.php");
    exit;
}

$entries = getEntries($config['data_file']);
$entry = null;
if (isset($_GET['id'])) {
    foreach ($entries as $e) { if ($e['id'] === $_GET['id']) $entry = $e; }
}

$treeData = buildTree($entries);
$allFolderPaths = array_unique(array_map(fn($e) => $e['folder'] ?? 'Allgemein', $entries));
sort($allFolderPaths);

if (file_exists('parsedown.php')) {
    require_once 'parsedown.php';
    $pd = new class extends Parsedown {
        public function text($text) {
            $mathTokens = [];
            $text = preg_replace_callback('/(\$\$[\s\S]*?\$\$)/', function($m) use (&$mathTokens) {
                $id = '@@MATHBLOCK' . count($mathTokens) . '@@';
                $mathTokens[$id] = $m[1];
                return "\n\n$id\n\n";
            }, $text);
            $text = preg_replace_callback('/(\$(?!\s)[^$\n]+?(?<!\s)\$)/', function($m) use (&$mathTokens) {
                $id = '@@MATHINLINE' . count($mathTokens) . '@@';
                $mathTokens[$id] = $m[1];
                return $id;
            }, $text);
            $html = parent::text($text);
            return strtr($html, $mathTokens);
        }
    };
} else {
    $pd = new class { function text($t) { return "<pre>".htmlspecialchars($t)."</pre>"; } };
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($config['app_title']) ?></title>
    
    <link rel="icon" href="favicon.ico" type="image/x-icon">
    
    <!-- Fonts (lokal) -->
    <link rel="stylesheet" href="assets/css/google-fonts.css">
    <!-- Editor & Markdown (lokal) -->
    <link rel="stylesheet" href="assets/css/easymde.min.css">
    <link rel="stylesheet" href="assets/css/github-markdown.min.css">
    <!-- Code Highlighting (lokal) -->
    <link rel="stylesheet" href="assets/css/prism-tomorrow.min.css">
    <!-- Math Support KaTeX (lokal) -->
    <link rel="stylesheet" href="assets/css/katex.min.css">

    <style>
        :root { 
            --bg-body: #ffffff; --bg-sidebar: #f8f9fc; --border-color: #e2e8f0;
            --text-main: #0f172a; --text-muted: #64748b;
            --primary: #3b82f6; --primary-hover: #2563eb; --danger: #ef4444;
            --header-height: 60px; --sidebar-width: 300px;
        }
        
        * { box-sizing: border-box; }
        
        body { 
            font-family: 'Inter', sans-serif; 
            margin: 0; 
            background: var(--bg-body); 
            color: var(--text-main); 
        }
        
        /* ========== SIDEBAR ========== */
        aside { 
            position: fixed; 
            top: 0; 
            left: 0; 
            bottom: 0; 
            width: var(--sidebar-width); 
            background: var(--bg-sidebar); 
            border-right: 1px solid var(--border-color); 
            display: flex; 
            flex-direction: column; 
            z-index: 100;
            transition: transform 0.3s ease;
        }
        
        aside.mobile-hidden {
            transform: translateX(-100%);
        }
        
        .sidebar-header { 
            height: var(--header-height); 
            padding: 0 20px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            border-bottom: 1px solid var(--border-color); 
            background: var(--bg-sidebar); 
        }
        
        .logo { 
            font-weight: 700; 
            font-size: 16px; 
            white-space: nowrap; 
            overflow: hidden; 
            text-overflow: ellipsis; 
            max-width: 180px; 
        }
        
        .search-box { padding: 15px 20px; }
        .search-box input { 
            width: 100%; 
            padding: 8px 12px; 
            border-radius: 6px; 
            border: 1px solid var(--border-color); 
            box-sizing: border-box; 
            font-family: inherit; 
        }
        .search-box input:focus { 
            border-color: var(--primary); 
            outline: none; 
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2); 
        }
        
        .entry-list { 
            flex: 1; 
            overflow-y: auto; 
            padding: 0 10px 20px 10px; 
        }
        
        .sidebar-footer { 
            padding: 15px 20px; 
            border-top: 1px solid var(--border-color); 
            font-size: 12px; 
            color: var(--text-muted); 
        }

        /* Tree Structure */
        details { margin-bottom: 2px; }
        summary { 
            padding: 6px 10px; 
            cursor: pointer; 
            font-weight: 600; 
            font-size: 13px; 
            color: var(--text-muted); 
            list-style: none; 
            border-radius: 6px; 
            display: flex; 
            align-items: center; 
            user-select: none; 
        }
        summary:hover { background: rgba(0,0,0,0.03); color: var(--text-main); }
        summary::-webkit-details-marker { display: none; }
        summary::before { 
            content: "▸"; 
            display: inline-block; 
            width: 18px; 
            color: #94a3b8; 
            font-size:11px; 
            transition: transform 0.1s; 
        }
        details[open] > summary::before { transform: rotate(90deg); }
        details[open] > summary { color: var(--text-main); }

        .entry-item { 
            display: block; 
            padding: 5px 10px 5px 28px; 
            text-decoration: none; 
            color: var(--text-main); 
            font-size: 13.5px; 
            border-radius: 6px; 
            margin-bottom: 1px; 
        }
        .entry-item:hover { 
            background: #fff; 
            box-shadow: 0 1px 2px rgba(0,0,0,0.05); 
        }
        .entry-item.active { 
            background: #fff; 
            color: var(--primary); 
            font-weight: 500; 
            box-shadow: 0 1px 2px rgba(0,0,0,0.05); 
            border-left: 3px solid var(--primary); 
            padding-left: 25px; 
        }

        /* ========== MAIN CONTENT ========== */
        main { 
            margin-left: var(--sidebar-width); 
            min-height: 100vh; 
            background: #fff; 
            position: relative; 
            z-index: 10; 
            transition: margin-left 0.3s ease;
        }
        
        .content-container { 
            max-width: 900px; 
            margin: 0 auto; 
            padding: 40px; 
        }
        
        .sticky-header { 
            position: sticky; 
            top: 0; 
            z-index: 50; 
            background: #fff; 
            border-bottom: 1px solid var(--border-color); 
            padding: 0 40px; 
            height: var(--header-height); 
            display: flex; 
            align-items: center; 
            justify-content: space-between; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.02); 
        }
        
        /* Mobile Menu Toggle */
        .mobile-menu-toggle {
            display: none;
            background: var(--primary);
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 18px;
            margin-right: 10px;
        }
        
        .mobile-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 90;
        }
        
        .mobile-overlay.active {
            display: block;
        }
        
        /* Editor Fullscreen Fix */
        .CodeMirror-fullscreen, .editor-preview-side { 
            z-index: 99999 !important; 
            background: #fff !important; 
        }
        .editor-toolbar.fullscreen { z-index: 99999 !important; }

        /* Buttons */
        .btn { 
            padding: 6px 14px; 
            border-radius: 6px; 
            border: 1px solid var(--border-color); 
            cursor: pointer; 
            text-decoration: none; 
            font-size: 13px; 
            font-weight: 500; 
            background: #fff; 
            color: var(--text-main); 
            display: inline-flex; 
            align-items: center; 
            white-space: nowrap;
        }
        .btn:hover { background: #f8fafc; }
        .btn-primary { 
            background: var(--primary); 
            color: #fff; 
            border-color: transparent; 
        }
        .btn-primary:hover { background: var(--primary-hover); }
        .btn-danger { 
            color: var(--danger); 
            background: #fef2f2; 
            border-color: #fee2e2; 
        }
        
        /* Form Inputs */
        .title-input { 
            width: 100%; 
            font-size: 22px; 
            font-weight: 700; 
            border: none; 
            outline: none; 
        }
        .meta-input { 
            width: 100%; 
            padding: 8px 12px; 
            border: 1px solid var(--border-color); 
            border-radius: 6px; 
            font-size: 13px; 
            box-sizing: border-box; 
            font-family: inherit; 
        }

        /* Markdown Rendering */
        .markdown-body { 
            font-size: 16px; 
            line-height: 1.7; 
            color: #334155; 
        }
        .markdown-body pre { 
            background: #1e293b !important; 
            border-radius: 8px; 
            padding: 15px !important; 
            color: #e2e8f0; 
        }
        .markdown-body code { 
            font-family: 'JetBrains Mono', monospace !important; 
            font-size: 14px; 
        }
        
        /* Math Rendering */
        .katex { font-size: 1.1em; }
        .katex-display { overflow-x: auto; overflow-y: hidden; }

        /* Copy Button for Code Blocks */
        .code-wrapper { position: relative; }
        .copy-btn {
            position: absolute; top: 8px; right: 8px;
            background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.2);
            color: #94a3b8; border-radius: 4px; padding: 3px 9px;
            font-size: 11px; cursor: pointer; font-family: 'Inter', sans-serif;
            opacity: 0; transition: opacity 0.15s;
        }
        .code-wrapper:hover .copy-btn { opacity: 1; }
        .copy-btn.copied { color: #4ade80; border-color: #4ade80; }
        
        .tag-pill { 
            display: inline-block; 
            font-size: 11px; 
            padding: 2px 8px; 
            background: #eff6ff; 
            color: var(--primary); 
            border-radius: 12px; 
            margin-right: 5px; 
        }
        
        /* ========== RESPONSIVE ========== */
        @media (max-width: 768px) {
            aside {
                width: 280px;
                transform: translateX(-100%);
            }
            
            aside.mobile-visible {
                transform: translateX(0);
            }
            
            main {
                margin-left: 0;
            }
            
            .mobile-menu-toggle {
                display: inline-block;
            }
            
            .sticky-header {
                padding: 0 15px;
                flex-wrap: wrap;
            }
            
            .sticky-header > div:first-child {
                flex: 1;
                min-width: 0;
            }
            
            .content-container {
                padding: 20px 15px;
            }
            
            .title-input {
                font-size: 18px;
            }
            
            .logo {
                font-size: 14px;
                max-width: 140px;
            }
            
            .btn {
                padding: 6px 10px;
                font-size: 12px;
            }
        }
        
        @media (max-width: 480px) {
            .sticky-header {
                height: auto;
                min-height: var(--header-height);
                padding: 10px;
            }
            
            .markdown-body {
                font-size: 14px;
            }
            
            .markdown-body pre {
                font-size: 12px;
            }
        }
    </style>
</head>
<body>

<!-- Mobile Overlay -->
<div class="mobile-overlay" id="mobileOverlay"></div>

<aside id="sidebar">
    <div class="sidebar-header">
        <div class="logo" title="<?= htmlspecialchars($config['app_title']) ?>">
            <?= htmlspecialchars($config['app_title']) ?>
        </div>
        <?php if ($is_admin): ?>
            <a href="?action=edit" class="btn btn-primary" style="font-size:18px; padding: 2px 10px;">+</a>
        <?php else: ?>
            <a href="?action=login" class="btn">Login</a>
        <?php endif; ?>
    </div>
    <div class="search-box">
        <input type="text" id="srch" placeholder="Suchen..." autocomplete="off">
    </div>
    <div class="entry-list" id="entryList">
        <?php renderTreeHtml($treeData, $entry['id'] ?? ''); ?>
    </div>
    <?php if ($is_admin): ?>
        <div class="sidebar-footer">
            User: <?= htmlspecialchars($current_user) ?> &bull; <a href="?logout=1" style="color:inherit;">Logout</a>
        </div>
    <?php endif; ?>
</aside>

<main>
    <?php if ($action === 'login'): ?>
        <div style="display:flex; justify-content:center; align-items:center; min-height:80vh; padding: 20px;">
            <form method="POST" style="width:100%; max-width:300px; padding:30px; border:1px solid var(--border-color); border-radius:12px; background: #fff; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);">
                <h2 style="margin-top:0; font-size: 20px; margin-bottom:20px;">Anmelden</h2>
                <?php if (isset($login_error)): ?><div style="color:#ef4444; font-size:13px; margin-bottom:15px;"><?= $login_error ?></div><?php endif; ?>
                <div style="margin-bottom:15px;"><label>Benutzer</label><input type="text" name="u" class="meta-input" required></div>
                <div style="margin-bottom:20px;"><label>Passwort</label><input type="password" name="p" class="meta-input" required></div>
                <button type="submit" name="login" class="btn btn-primary" style="width:100%; justify-content:center;">Login</button>
            </form>
        </div>

    <?php elseif ($action === 'edit' && $is_admin):
        $curr = $entry ?: ['id' => '', 'title' => '', 'content' => '', 'tags' => [], 'folder' => 'Allgemein'];
        $currTags = is_array($curr['tags']) ? implode(', ', $curr['tags']) : '';
        $currFolder = $curr['folder'] ?? 'Allgemein';
        ?>
        <form action="?action=save" method="POST" id="editForm">
            <input type="hidden" name="id" value="<?= $curr['id'] ?>">
            
            <div class="sticky-header">
                <button type="button" class="mobile-menu-toggle" id="mobileMenuBtn">☰</button>
                <div style="flex:1; margin-right: 20px; min-width: 0;">
                    <input type="text" name="title" class="title-input" value="<?= htmlspecialchars($curr['title']) ?>" placeholder="Titel..." required autofocus>
                </div>
                <div style="display:flex; gap:10px;">
                    <a href="index.php<?= $curr['id'] ? '?action=view&id='.$curr['id'] : '' ?>" class="btn">Cancel</a>
                    <button type="submit" class="btn btn-primary" title="Strg+S">Save</button>
                </div>
            </div>

            <div style="padding: 20px 15px; display: flex; flex-wrap: wrap; gap: 15px; background: #fff; border-bottom: 1px solid var(--border-color);">
                <div style="flex: 1; min-width: 200px;">
                    <label style="font-size:11px; font-weight:600; text-transform:uppercase; color:var(--text-muted); display:block; margin-bottom:5px;">Ordner / Pfad</label>
                    <input type="text" name="folder" list="folder-list" class="meta-input" value="<?= htmlspecialchars($currFolder) ?>" placeholder="z.B. Linux / Server / Config">
                    <datalist id="folder-list">
                        <?php foreach($allFolderPaths as $fName): ?>
                            <option value="<?= htmlspecialchars($fName) ?>">
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div style="flex: 1; min-width: 200px;">
                    <label style="font-size:11px; font-weight:600; text-transform:uppercase; color:var(--text-muted); display:block; margin-bottom:5px;">Tags</label>
                    <input type="text" name="tags" value="<?= htmlspecialchars($currTags) ?>" class="meta-input" placeholder="Tag1, Tag2...">
                </div>
            </div>
            
            <div style="padding: 0 15px; margin-bottom: 50px;">
                <textarea id="editor" name="content"><?= $curr['content'] ?></textarea>
            </div>
        </form>

    <?php elseif ($action === 'view' && $entry): ?>
        
        <div class="sticky-header">
            <button type="button" class="mobile-menu-toggle" id="mobileMenuBtn">☰</button>
            <div style="flex: 1; min-width: 0;">
                <div style="font-size:11px; text-transform:uppercase; color:var(--primary); font-weight:600; letter-spacing:0.5px; margin-bottom:4px;">
                    <?= str_replace('/', ' / ', htmlspecialchars($entry['folder'] ?? 'Allgemein')) ?>
                </div>
                <h1 style="font-size:22px; font-weight:700; margin:0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?= htmlspecialchars($entry['title']) ?></h1>
            </div>
            <?php if ($is_admin): ?>
                <div style="display:flex; gap:8px;">
                    <a href="?action=edit&id=<?= $entry['id'] ?>" class="btn">Edit</a>
                    <a href="?action=delete&id=<?= $entry['id'] ?>" class="btn btn-danger" onclick="return confirm('Löschen?')">Delete</a>
                </div>
            <?php endif; ?>
        </div>

        <div class="content-container">
            <?php if(!empty($entry['tags'])): ?>
                <div style="margin-bottom:20px;">
                    <?php foreach ($entry['tags'] as $t): ?><span class="tag-pill"><?= htmlspecialchars($t) ?></span><?php endforeach; ?>
                </div>
            <?php endif; ?>

            <article class="markdown-body" id="markdownContent">
                <?= $pd->text($entry['content']) ?>
            </article>

            <div style="margin-top: 60px; padding-top: 20px; border-top: 1px solid var(--border-color); color: var(--text-muted); font-size: 12px; display:flex; flex-wrap: wrap; gap: 15px; justify-content:space-between;">
                <span>ID: <span style="font-family:'JetBrains Mono'"><?= $entry['id'] ?></span></span>
                <span>Aktualisiert: <?= date('d.m.Y H:i', strtotime($entry['updated_at'])) ?></span>
            </div>
        </div>

    <?php else: ?>
        <div class="sticky-header" style="justify-content: flex-start;">
            <button type="button" class="mobile-menu-toggle" id="mobileMenuBtn">☰</button>
        </div>
        <div style="display:flex; flex-direction:column; align-items:center; justify-content:center; min-height:70vh; color:#94a3b8; padding: 20px; text-align: center;">
            <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.93a2 2 0 0 1-1.66-.9l-.82-1.2A2 2 0 0 0 7.93 2H4a2 2 0 0 0-2 2v13c0 1.1.9 2 2 2Z"/></svg>
            <p style="margin-top:20px; font-weight:500;">Wähle einen Eintrag aus der Struktur.</p>
        </div>
    <?php endif; ?>
</main>

<!-- Scripts (lokal) -->
<script src="assets/js/easymde.min.js"></script>
<script src="assets/js/prism.min.js"></script>
<script src="assets/js/prism-php.min.js"></script>
<script src="assets/js/prism-bash.min.js"></script>
<script src="assets/js/prism-json.min.js"></script>
<script src="assets/js/prism-yaml.min.js"></script>

<!-- KaTeX for Math Rendering (lokal) -->
<script defer src="assets/js/katex.min.js"></script>
<script defer src="assets/js/auto-render.min.js"></script>

<script>
    // ========== MOBILE MENU ==========
    const sidebar = document.getElementById('sidebar');
    const mobileOverlay = document.getElementById('mobileOverlay');
    const mobileMenuBtns = document.querySelectorAll('#mobileMenuBtn');
    
    function toggleMobileSidebar() {
        sidebar.classList.toggle('mobile-visible');
        mobileOverlay.classList.toggle('active');
    }
    
    mobileMenuBtns.forEach(btn => {
        btn.addEventListener('click', toggleMobileSidebar);
    });
    
    mobileOverlay.addEventListener('click', toggleMobileSidebar);
    
    // Close sidebar on link click (mobile)
    document.querySelectorAll('.entry-item').forEach(link => {
        link.addEventListener('click', () => {
            if (window.innerWidth <= 768) {
                sidebar.classList.remove('mobile-visible');
                mobileOverlay.classList.remove('active');
            }
        });
    });

    // ========== EDITOR ==========
    if (document.getElementById('editor')) {

        // Verstecktes File-Input für Bild-Upload
        const imgFileInput = document.createElement('input');
        imgFileInput.type = 'file';
        imgFileInput.accept = 'image/jpeg,image/png,image/gif,image/webp';
        imgFileInput.style.display = 'none';
        document.body.appendChild(imgFileInput);

        const easyMDE = new EasyMDE({
            element: document.getElementById('editor'),
            spellChecker: false,
            minHeight: "450px",
            status: false,
            sideBySideFullscreen: false,
            toolbar: [
                "bold", "italic", "heading", "|",
                "code", "quote", "unordered-list", "ordered-list", "|",
                "link",
                {
                    name: "upload-image",
                    action: function() { imgFileInput.click(); },
                    className: "fa fa-image",
                    title: "Bild hochladen"
                },
                "table", "|",
                "preview", "side-by-side", "fullscreen"
            ],
            previewRender: function(plainText, preview) {
                let mathTokens = {};
                let counter = 0;
                let text = plainText;
                text = text.replace(/(\$\$[\s\S]*?\$\$)/g, function(match) {
                    let id = '@@MATHBLOCK' + (counter++) + '@@';
                    mathTokens[id] = match;
                    return '\n\n' + id + '\n\n';
                });
                text = text.replace(/(\$(?!\s)[^$\n]+?(?<!\s)\$)/g, function(match) {
                    let id = '@@MATHINLINE' + (counter++) + '@@';
                    mathTokens[id] = match;
                    return id;
                });
                
                let html = this.parent.markdown(text);
                
                for (let id in mathTokens) {
                    html = html.replace(id, mathTokens[id]);
                }
                
                setTimeout(function() {
                    if (typeof renderMathInElement !== 'undefined') {
                        renderMathInElement(preview, {
                            delimiters: [
                                {left: '$$', right: '$$', display: true},
                                {left: '$', right: '$', display: false},
                                {left: '\\(', right: '\\)', display: false},
                                {left: '\\[', right: '\\]', display: true}
                            ],
                            throwOnError: false
                        });
                    }
                }, 10);
                
                return html;
            }
        });
        
        // Größen-Picker Modal
        function showSizePicker(filePath, fileName) {
            return new Promise(resolve => {
                const overlay = document.createElement('div');
                overlay.style.cssText = 'position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.45);z-index:99998;display:flex;align-items:center;justify-content:center;';

                const modal = document.createElement('div');
                modal.style.cssText = 'background:#fff;border-radius:12px;padding:24px;z-index:99999;box-shadow:0 20px 60px rgba(0,0,0,0.25);width:340px;max-width:90vw;';
                modal.innerHTML = `
                    <p style="margin:0 0 12px;font-weight:600;font-size:14px;">Bildgröße wählen</p>
                    <img src="${filePath}" style="max-width:100%;max-height:140px;border-radius:6px;margin-bottom:16px;display:block;object-fit:contain;border:1px solid #e2e8f0;">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:10px;">
                        <button data-mode="original" style="padding:8px;border:1px solid #e2e8f0;border-radius:6px;cursor:pointer;background:#f8fafc;font-size:13px;font-family:inherit;">Original</button>
                        <button data-mode="25"       style="padding:8px;border:1px solid #e2e8f0;border-radius:6px;cursor:pointer;background:#f8fafc;font-size:13px;font-family:inherit;">Klein (25%)</button>
                        <button data-mode="50"       style="padding:8px;border:1px solid #e2e8f0;border-radius:6px;cursor:pointer;background:#f8fafc;font-size:13px;font-family:inherit;">Mittel (50%)</button>
                        <button data-mode="75"       style="padding:8px;border:1px solid #e2e8f0;border-radius:6px;cursor:pointer;background:#f8fafc;font-size:13px;font-family:inherit;">Groß (75%)</button>
                    </div>
                    <div style="display:flex;gap:8px;">
                        <input id="imgCustomPx" type="number" min="10" max="2000" placeholder="Breite in px (z.B. 400)"
                            style="flex:1;padding:7px 10px;border:1px solid #e2e8f0;border-radius:6px;font-size:13px;font-family:inherit;">
                        <button data-mode="px" style="padding:8px 12px;border:1px solid #3b82f6;border-radius:6px;cursor:pointer;background:#3b82f6;color:#fff;font-size:13px;font-family:inherit;">px</button>
                    </div>
                    <p style="margin:10px 0 0;font-size:11px;color:#94a3b8;">ESC oder außerhalb klicken = Original</p>
                `;

                overlay.appendChild(modal);
                document.body.appendChild(overlay);

                function finish(markdown) {
                    document.body.removeChild(overlay);
                    resolve(markdown);
                }

                modal.querySelectorAll('button[data-mode]').forEach(btn => {
                    btn.addEventListener('click', () => {
                        const mode = btn.dataset.mode;
                        if (mode === 'original') {
                            finish(`![${fileName}](${filePath})`);
                        } else if (mode === 'px') {
                            const w = document.getElementById('imgCustomPx').value;
                            finish(w ? `<img src="${filePath}" width="${w}" alt="${fileName}">` : `![${fileName}](${filePath})`);
                        } else {
                            finish(`<img src="${filePath}" style="width:${mode}%" alt="${fileName}">`);
                        }
                    });
                });

                overlay.addEventListener('click', e => { if (e.target === overlay) finish(`![${fileName}](${filePath})`); });
                document.addEventListener('keydown', function esc(e) {
                    if (e.key === 'Escape') { document.removeEventListener('keydown', esc); finish(`![${fileName}](${filePath})`); }
                });
            });
        }

        // Bild-Upload Handler
        imgFileInput.addEventListener('change', function() {
            const file = this.files[0];
            if (!file) return;
            this.value = '';

            const placeholder = `\n<!-- uploading: ${file.name} -->\n`;
            easyMDE.codemirror.replaceSelection(placeholder);

            const formData = new FormData();
            formData.append('image', file);

            fetch('index.php?action=upload', { method: 'POST', body: formData })
                .then(r => r.json())
                .then(async data => {
                    if (data.data && data.data.filePath) {
                        const markdown = await showSizePicker(data.data.filePath, file.name);
                        easyMDE.value(easyMDE.value().replace(placeholder, '\n' + markdown + '\n'));
                    } else {
                        easyMDE.value(easyMDE.value().replace(placeholder, ''));
                        alert('Upload fehlgeschlagen: ' + (data.error || 'Unbekannter Fehler'));
                    }
                })
                .catch(() => {
                    easyMDE.value(easyMDE.value().replace(placeholder, ''));
                    alert('Netzwerk-Fehler beim Upload');
                });
        });

        // Ctrl+S to save
        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                document.getElementById('editForm').submit();
            }
        });
    }

    // ========== SEARCH ==========
    const searchInput = document.getElementById('srch');
    if (searchInput) {
        searchInput.oninput = (e) => {
            const val = e.target.value.toLowerCase();
            const list = document.getElementById('entryList');
            
            if(val.length > 0) {
                list.querySelectorAll('details').forEach(d => d.open = true);
                list.querySelectorAll('.entry-item').forEach(el => {
                    const text = el.innerText.toLowerCase();
                    if(text.includes(val)) {
                        el.style.display = 'block';
                        let parent = el.parentElement;
                        while(parent && parent !== list) {
                            if(parent.tagName === 'DETAILS') parent.open = true;
                            parent.style.display = 'block';
                            parent = parent.parentElement;
                        }
                    } else {
                        el.style.display = 'none';
                    }
                });
                
                list.querySelectorAll('details').forEach(d => {
                    const visibleChildren = Array.from(d.querySelectorAll('.entry-item')).some(c => c.style.display === 'block');
                    const visibleSubFolders = Array.from(d.querySelectorAll('details')).some(c => c.style.display !== 'none');
                    if(!visibleChildren && !visibleSubFolders) d.style.display = 'none';
                    else d.style.display = 'block';
                });

            } else {
                list.querySelectorAll('details').forEach(d => {
                    d.style.display = 'block';
                    d.open = false; 
                });
                list.querySelectorAll('.entry-item').forEach(el => el.style.display = 'block');
                restoreOpenFolders(); 
            }
        };
    }

    // ========== FOLDER STATE PERSISTENCE ==========
    let isRestoring = false; 

    function saveOpenFolders() {
        if (isRestoring) return;
        if (searchInput && searchInput.value.length > 0) return;

        const openPaths = [];
        document.querySelectorAll('#entryList details[open]').forEach(d => {
            const path = d.getAttribute('data-path');
            if(path) openPaths.push(path);
        });
        localStorage.setItem('kb_open_folders', JSON.stringify(openPaths));
    }

    function restoreOpenFolders() {
        isRestoring = true; 
        try {
            const stored = localStorage.getItem('kb_open_folders');
            if (stored) {
                const openPaths = JSON.parse(stored);
                openPaths.forEach(path => {
                    const el = document.querySelector(`details[data-path="${CSS.escape(path)}"]`); 
                    if(el) el.open = true;
                });
            }
        } catch(e) {
            console.error("Load Error", e);
        }
        setTimeout(() => { isRestoring = false; }, 200);
    }

    // ========== MATH RENDERING (KaTeX) ==========
    function renderMath() {
        const content = document.getElementById('markdownContent');
        if (content && typeof renderMathInElement !== 'undefined') {
            renderMathInElement(content, {
                delimiters: [
                    {left: '$$', right: '$$', display: true},
                    {left: '$', right: '$', display: false},
                    {left: '\\(', right: '\\)', display: false},
                    {left: '\\[', right: '\\]', display: true}
                ],
                throwOnError: false
            });
        }
    }

    // ========== INIT ==========
    // ========== COPY BUTTONS ==========
    function initCopyButtons() {
        document.querySelectorAll('.markdown-body pre').forEach(pre => {
            if (pre.closest('.code-wrapper')) return;
            const wrapper = document.createElement('div');
            wrapper.className = 'code-wrapper';
            pre.parentNode.insertBefore(wrapper, pre);
            wrapper.appendChild(pre);
            const btn = document.createElement('button');
            btn.className = 'copy-btn';
            btn.textContent = 'Copy';
            btn.addEventListener('click', () => {
                const code = pre.querySelector('code') ? pre.querySelector('code').innerText : pre.innerText;
                navigator.clipboard.writeText(code).then(() => {
                    btn.textContent = 'Kopiert!';
                    btn.classList.add('copied');
                    setTimeout(() => { btn.textContent = 'Copy'; btn.classList.remove('copied'); }, 2000);
                });
            });
            wrapper.appendChild(btn);
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        restoreOpenFolders();
        Prism.highlightAll();
        initCopyButtons();
        
        // Render math after KaTeX loads
        if (typeof renderMathInElement !== 'undefined') {
            renderMath();
        } else {
            // Wait for KaTeX to load
            const checkKatex = setInterval(() => {
                if (typeof renderMathInElement !== 'undefined') {
                    renderMath();
                    clearInterval(checkKatex);
                }
            }, 100);
        }
        
        document.querySelectorAll('details').forEach(d => {
            d.addEventListener('toggle', saveOpenFolders);
        });
    });
    
    window.addEventListener('beforeunload', () => {
        isRestoring = false; 
        saveOpenFolders();
    });
</script>
</body>
</html>
