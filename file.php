<?php
require_once __DIR__ . '/config/database.php';
require_login();

$rel = $_GET['path'] ?? '';
$rel = str_replace(['\\', '..'], '', $rel);
$rel = ltrim($rel, '/');

if (!$rel || !preg_match('/^(foto|logo|dokumen)\/[a-zA-Z0-9_.\-]+$/', $rel)) {
    http_response_code(404);
    exit('Berkas tidak ditemukan.');
}

$fullPath = BASE_UPLOAD_DIR . '/' . $rel;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Berkas tidak ada.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($fullPath) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
if (isset($_GET['download'])) {
    header('Content-Disposition: attachment; filename="' . basename($fullPath) . '"');
}
readfile($fullPath);
