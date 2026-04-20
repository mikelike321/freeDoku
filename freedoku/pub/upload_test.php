<?php
// Temporäres Debug-Script — nach dem Test löschen!
echo "<h2>Upload-Debug</h2>";
echo "<p>upload_max_filesize: " . ini_get('upload_max_filesize') . "</p>";
echo "<p>post_max_size: " . ini_get('post_max_size') . "</p>";
echo "<p>file_uploads: " . ini_get('file_uploads') . "</p>";

$uploadDir = __DIR__ . '/uploads';
echo "<p>Upload-Ordner existiert: " . (is_dir($uploadDir) ? 'JA' : 'NEIN') . "</p>";
echo "<p>Schreibbar: " . (is_writable($uploadDir) ? 'JA' : 'NEIN') . "</p>";

$files = glob($uploadDir . '/*');
echo "<h3>Dateien im uploads-Ordner:</h3><ul>";
foreach ($files as $f) {
    $name = basename($f);
    echo "<li><a href='uploads/$name' target='_blank'>$name</a> — <img src='uploads/$name' style='max-height:60px; vertical-align:middle'></li>";
}
echo "</ul>";

echo "<h3>Test-Upload:</h3>";
echo '<form method="POST" enctype="multipart/form-data">';
echo '<input type="file" name="image"><br><br>';
echo '<button type="submit">Hochladen</button>';
echo '</form>';

if (!empty($_FILES['image'])) {
    $file = $_FILES['image'];
    echo "<h3>Ergebnis:</h3><pre>" . print_r($file, true) . "</pre>";
    if ($file['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $name = uniqid('test_') . '.' . $ext;
        $dest = $uploadDir . DIRECTORY_SEPARATOR . $name;
        $ok = move_uploaded_file($file['tmp_name'], $dest);
        echo "<p>Gespeichert: " . ($ok ? "<b>JA</b> → <a href='uploads/$name' target='_blank'>uploads/$name</a>" : "<b>NEIN</b>") . "</p>";
        if ($ok) echo "<img src='uploads/$name' style='max-width:300px'>";
    } else {
        echo "<p style='color:red'>PHP Upload-Fehler: " . $file['error'] . "</p>";
    }
}
