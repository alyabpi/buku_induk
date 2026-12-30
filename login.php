<?php
require_once __DIR__ . '/config/database.php';
if (current_user()) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare("SELECT * FROM pengguna WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && (int)$user['is_active'] === 1 && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        unset($user['password_hash']);
        $_SESSION['user'] = $user;
        if ($user['lembaga_id']) {
            $_SESSION['active_lembaga_id'] = (int)$user['lembaga_id'];
        }
        db()->prepare("UPDATE pengguna SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
        log_aktivitas('LOGIN', 'Autentikasi', 'Pengguna berhasil masuk ke sistem');
        header('Location: index.php');
        exit;
    } else {
        $error = 'Username atau kata sandi salah, atau akun dinonaktifkan.';
    }
}

$appName = get_app_setting('nama_aplikasi', 'E-BUKU INDUK DIGITAL');
$appTagline = get_app_setting('tagline', 'Sistem Administrasi Buku Induk Peserta Didik Terpadu');

// Ambil logo Mapansa / lembaga dari Profil Lembaga secara aman
$lembagaLogin = db()->query("SELECT nama_lembaga, logo FROM lembaga ORDER BY id ASC LIMIT 1")->fetch();
$loginLogoDataUri = '';
if (!empty($lembagaLogin['logo'])) {
    $rel = str_replace(['\\', '..'], '', ltrim((string)$lembagaLogin['logo'], '/'));
    $full = BASE_UPLOAD_DIR . '/' . $rel;
    if (preg_match('/^logo\/[a-zA-Z0-9_.\-]+$/', $rel) && is_file($full)) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($full) ?: 'image/png';
        $loginLogoDataUri = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($full));
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - <?= e($appName) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body class="login-body">
    <div class="login-card glass-card">
        <div class="login-brand">
            <?php if ($loginLogoDataUri): ?>
                <div style="margin:0 auto 14px;text-align:center;">
                    <img src="<?= $loginLogoDataUri ?>" alt="Logo Lembaga" style="height:82px;width:auto;max-width:120px;object-fit:contain;filter:drop-shadow(0 6px 14px rgba(15,23,42,0.15));">
                </div>
            <?php else: ?>
                <div class="brand-icon"><i class="fa-solid fa-book-open-reader"></i></div>
            <?php endif; ?>
            <h1><?= e($appName) ?></h1>
            <p><?= e($appTagline) ?></p>
            <?php if (!empty($lembagaLogin['nama_lembaga'])): ?>
                <div style="margin-top:6px;font-size:12px;font-weight:700;color:var(--accent);">
                    <?= e($lembagaLogin['nama_lembaga']) ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($error): ?>
            <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= e($error) ?></div>
        <?php endif; ?>
        <form method="POST" autocomplete="off">
            <?= csrf_field() ?>
            <div class="form-group">
                <label>Username</label>
                <div class="input-icon">
                    <i class="fa-solid fa-user"></i>
                    <input type="text" name="username" required autofocus placeholder="Masukkan username">
                </div>
            </div>
            <div class="form-group">
                <label>Kata Sandi</label>
                <div class="input-icon">
                    <i class="fa-solid fa-lock"></i>
                    <input type="password" name="password" required placeholder="Masukkan kata sandi">
                </div>
            </div>
            <button type="submit" class="btn btn-primary btn-block">
                <i class="fa-solid fa-right-to-bracket"></i> Masuk ke Sistem
            </button>
        </form>
        <div class="login-footer">
            <small>Akun default instalasi awal: <code>admin</code> / <code>admin123</code></small>
        </div>
    </div>
</body>
</html>