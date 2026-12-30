<?php
ob_start();

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'e_buku_induk');
define('DB_USER', 'root');
define('DB_PASS', '');
define('BASE_UPLOAD_DIR', dirname(__DIR__) . '/uploads');

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        ensure_initial_setup($pdo);
    }
    return $pdo;
}

function ensure_initial_setup(PDO $pdo): void {
    foreach (['', '/foto', '/logo', '/dokumen'] as $sub) {
        $dir = BASE_UPLOAD_DIR . $sub;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }
    $count = (int)$pdo->query("SELECT COUNT(*) FROM pengguna")->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare("INSERT INTO pengguna (lembaga_id, username, password_hash, nama_lengkap, email, role, is_active) VALUES (NULL, ?, ?, ?, ?, 'admin_utama', 1)");
        $stmt->execute([
            'admin',
            password_hash('admin123', PASSWORD_BCRYPT),
            'Administrator Utama',
            'admin@madrasah.sch.id'
        ]);
    }
}

function e($val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

function format_nisn($nisn): ?string {
    $clean = preg_replace('/\D/', '', trim((string)$nisn));
    if ($clean === '') return null;
    if (strlen($clean) < 10) {
        return str_pad($clean, 10, '0', STR_PAD_LEFT);
    }
    return $clean;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        die('Akses ditolak: Token keamanan (CSRF) tidak valid.');
    }
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function require_login(): array {
    $user = current_user();
    if (!$user) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function has_role(array $roles): bool {
    $user = current_user();
    return $user && in_array($user['role'], $roles, true);
}

function require_role(array $roles): void {
    if (!has_role($roles)) {
        http_response_code(403);
        echo '<div class="card"><div class="empty-state"><h3>Akses Terbatas</h3><p>Peran Anda tidak memiliki izin untuk mengakses atau mengubah fitur ini.</p></div></div>';
        exit;
    }
}

function active_lembaga_id(): int {
    $user = current_user();
    if (!$user) return 0;
    if ($user['role'] === 'admin_utama') {
        if (isset($_SESSION['active_lembaga_id'])) {
            return (int)$_SESSION['active_lembaga_id'];
        }
        $first = db()->query("SELECT id FROM lembaga ORDER BY id ASC LIMIT 1")->fetchColumn();
        $_SESSION['active_lembaga_id'] = (int)$first;
        return (int)$first;
    }
    return (int)$user['lembaga_id'];
}

function set_flash(string $type, string $msg): void {
    $_SESSION['flashes'][] = ['type' => $type, 'msg' => $msg];
}

function get_flashes(): array {
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return $flashes;
}

function log_aktivitas(string $aksi, string $modul, string $detail = ''): void {
    try {
        $user = current_user();
        $stmt = db()->prepare("INSERT INTO log_aktivitas (user_id, username, lembaga_id, aksi, modul, detail, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $user['id'] ?? null,
            $user['username'] ?? 'system',
            active_lembaga_id() ?: null,
            $aksi,
            $modul,
            $detail,
            $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
        ]);
    } catch (Throwable $e) {
    }
}

function get_app_setting(string $kunci, string $default = ''): string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        $rows = db()->query("SELECT kunci, nilai FROM pengaturan_aplikasi")->fetchAll();
        foreach ($rows as $r) $cache[$r['kunci']] = $r['nilai'];
    }
    return $cache[$kunci] ?? $default;
}

function handle_upload(array $file, string $subdir, array $allowedExts = ['jpg','jpeg','png','webp','pdf'], int $maxBytes = 3145728): ?string {
    if (empty($file['name']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Gagal mengunggah berkas (Kode error: ' . $file['error'] . ').');
    }
    if ($file['size'] > $maxBytes) {
        throw new RuntimeException('Ukuran berkas melebihi batas maksimal (' . round($maxBytes / 1048576, 1) . ' MB).');
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) {
        throw new RuntimeException('Format berkas tidak diizinkan. Gunakan: ' . implode(', ', $allowedExts));
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowedMimes = ['image/jpeg','image/png','image/webp','application/pdf','application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    if (!in_array($mime, $allowedMimes, true)) {
        throw new RuntimeException('Tipe MIME berkas tidak valid.');
    }
    $targetDir = BASE_UPLOAD_DIR . '/' . $subdir;
    if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);
    $filename = date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = $targetDir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Gagal menyimpan berkas ke server.');
    }
    return $subdir . '/' . $filename;
}

function get_form_fields(?int $lembaga_id = null, ?int $jenjang_id = null, bool $onlyActive = true): array {
    $sql = "SELECT * FROM form_fields WHERE 1=1";
    $params = [];
    if ($onlyActive) $sql .= " AND is_active = 1";
    if ($lembaga_id) {
        $sql .= " AND (lembaga_id IS NULL OR lembaga_id = ?)";
        $params[] = $lembaga_id;
    }
    if ($jenjang_id) {
        $sql .= " AND (jenjang_id IS NULL OR jenjang_id = ?)";
        $params[] = $jenjang_id;
    }
    $sql .= " ORDER BY urutan ASC, id ASC";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function status_badge(string $status): string {
    return match ($status) {
        'Aktif' => '<span class="badge badge-success">Aktif</span>',
        'Lulus' => '<span class="badge badge-info">Lulus</span>',
        'Mutasi Keluar' => '<span class="badge badge-warning">Mutasi Keluar</span>',
        default => '<span class="badge badge-danger">' . e($status) . '</span>',
    };
}