<?php
require_once __DIR__ . '/config/database.php';
$user = require_login();

// Switch Lembaga aktif khusus Admin Utama
if (isset($_GET['switch_lembaga']) && has_role(['admin_utama'])) {
    $_SESSION['active_lembaga_id'] = (int)$_GET['switch_lembaga'];
    header('Location: index.php?page=' . urlencode($_GET['page'] ?? 'dashboard'));
    exit;
}

$page = $_GET['page'] ?? 'dashboard';
$allowedPages = [
    'dashboard' => 'Dashboard',
    'lembaga' => 'Profil Lembaga',
    'jenjang' => 'Pengaturan Jenjang',
    'kelas' => 'Pengaturan Kelas',
    'siswa' => 'Data Peserta Didik',
    'buku_induk' => 'Buku Induk Siswa',
    'nilai_mapel' => 'Nilai & Mata Pelajaran',
    'orang_tua' => 'Data Orang Tua dan Wali',
    'riwayat_pendidikan' => 'Riwayat Pendidikan',
    'kenaikan_kelas' => 'Kenaikan Kelas',
    'mutasi' => 'Mutasi Siswa',
    'kelulusan' => 'Kelulusan',
    'impor' => 'Impor Data Excel',
    'ekspor' => 'Ekspor Data',
    'cetak_buku_induk' => 'Cetak Buku Induk',
    'form_builder' => 'Pengaturan Formulir',
    'format_buku_induk' => 'Pengaturan Format Buku Induk',
    'pengguna' => 'Manajemen Pengguna',
    'backup' => 'Backup & Restore Database',
    'pengaturan_aplikasi' => 'Pengaturan Aplikasi',
];

if (!isset($allowedPages[$page])) $page = 'dashboard';

$lembagaId = active_lembaga_id();
$lembagaList = db()->query("SELECT id, nama_lembaga, logo FROM lembaga ORDER BY nama_lembaga ASC")->fetchAll();
$activeLembaga = null;
foreach ($lembagaList as $l) {
    if ((int)$l['id'] === $lembagaId) $activeLembaga = $l;
}
$appName = get_app_setting('nama_aplikasi', 'BUKU INDUK MAPANSA');
$appTagline = get_app_setting('tagline', 'Multi-Jenjang & Dinamis');
$tahunPelajaran = get_app_setting('tahun_ajaran_default', '2026/2027');
$defaultTheme = get_app_setting('tema_default', 'light');
$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="id" data-default-theme="<?= e($defaultTheme) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($allowedPages[$page]) ?> - <?= e($appName) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="https://cdn.sheetjs.com/xlsx-0.20.2/package/dist/xlsx.full.min.js"></script>
</head>
<body>
<div class="loading-overlay" id="loadingOverlay"><i class="fa-solid fa-spinner fa-spin"></i> Memproses data...</div>

<div class="app-layout">
    <aside class="sidebar" id="sidebar">
<div class="sidebar-header">
    <div class="sidebar-logo" style="<?= !empty($activeLembaga['logo']) ? 'background:transparent;padding:0;overflow:hidden;' : '' ?>">
        <?php if (!empty($activeLembaga['logo'])): ?>
            <img src="file.php?path=<?= urlencode($activeLembaga['logo']) ?>" alt="Logo" style="width:100%;height:100%;object-fit:contain;border-radius:8px;">
        <?php else: ?>
            <i class="fa-solid fa-book-open-reader"></i>
        <?php endif; ?>
    </div>
    <div class="sidebar-title">
        <h2><?= e($appName) ?></h2>
        <span><?= e($appTagline) ?></span>
    </div>
</div>

        <nav class="sidebar-nav">
            <div class="nav-section">Utama</div>
            <a href="?page=dashboard" class="nav-item <?= $page === 'dashboard' ? 'active' : '' ?>"><i class="fa-solid fa-chart-pie"></i> Dashboard</a>

            <div class="nav-section">Kelembagaan</div>
            <a href="?page=lembaga" class="nav-item <?= $page === 'lembaga' ? 'active' : '' ?>"><i class="fa-solid fa-school"></i> Profil Lembaga</a>
            <a href="?page=jenjang" class="nav-item <?= $page === 'jenjang' ? 'active' : '' ?>"><i class="fa-solid fa-layer-group"></i> Pengaturan Jenjang</a>
            <a href="?page=kelas" class="nav-item <?= $page === 'kelas' ? 'active' : '' ?>"><i class="fa-solid fa-chalkboard-user"></i> Pengaturan Kelas</a>

            <div class="nav-section">Kesiswaan & Buku Induk</div>
            <a href="?page=siswa" class="nav-item <?= $page === 'siswa' ? 'active' : '' ?>"><i class="fa-solid fa-user-graduate"></i> Data Peserta Didik</a>
            <a href="?page=buku_induk" class="nav-item <?= $page === 'buku_induk' ? 'active' : '' ?>"><i class="fa-solid fa-address-book"></i> Buku Induk Siswa</a>
	    <a href="?page=nilai_mapel" class="nav-item <?= $page === 'nilai_mapel' ? 'active' : '' ?>"><i class="fa-solid fa-award"></i> Nilai & Mata Pelajaran</a>
            <a href="?page=orang_tua" class="nav-item <?= $page === 'orang_tua' ? 'active' : '' ?>"><i class="fa-solid fa-users"></i> Data Orang Tua dan Wali</a>
            <a href="?page=riwayat_pendidikan" class="nav-item <?= $page === 'riwayat_pendidikan' ? 'active' : '' ?>"><i class="fa-solid fa-timeline"></i> Riwayat Pendidikan</a>

            <div class="nav-section">Layanan Akademik</div>
            <a href="?page=kenaikan_kelas" class="nav-item <?= $page === 'kenaikan_kelas' ? 'active' : '' ?>"><i class="fa-solid fa-arrow-up-right-dots"></i> Kenaikan Kelas</a>
            <a href="?page=mutasi" class="nav-item <?= $page === 'mutasi' ? 'active' : '' ?>"><i class="fa-solid fa-right-left"></i> Mutasi Siswa</a>
            <a href="?page=kelulusan" class="nav-item <?= $page === 'kelulusan' ? 'active' : '' ?>"><i class="fa-solid fa-graduation-cap"></i> Kelulusan</a>

            <div class="nav-section">Data & Pencetakan</div>
            <a href="?page=impor" class="nav-item <?= $page === 'impor' ? 'active' : '' ?>"><i class="fa-solid fa-file-import"></i> Impor Data Excel</a>
            <a href="?page=ekspor" class="nav-item <?= $page === 'ekspor' ? 'active' : '' ?>"><i class="fa-solid fa-file-export"></i> Ekspor Data</a>
            <a href="?page=cetak_buku_induk" class="nav-item <?= $page === 'cetak_buku_induk' ? 'active' : '' ?>"><i class="fa-solid fa-print"></i> Cetak Buku Induk</a>

            <div class="nav-section">Kustomisasi & Sistem</div>
            <a href="?page=form_builder" class="nav-item <?= $page === 'form_builder' ? 'active' : '' ?>"><i class="fa-solid fa-sliders"></i> Pengaturan Formulir</a>
            <a href="?page=format_buku_induk" class="nav-item <?= $page === 'format_buku_induk' ? 'active' : '' ?>"><i class="fa-solid fa-file-lines"></i> Pengaturan Format Buku Induk</a>
            <a href="?page=pengguna" class="nav-item <?= $page === 'pengguna' ? 'active' : '' ?>"><i class="fa-solid fa-user-shield"></i> Manajemen Pengguna</a>
            <a href="?page=backup" class="nav-item <?= $page === 'backup' ? 'active' : '' ?>"><i class="fa-solid fa-database"></i> Backup & Restore Database</a>
            <a href="?page=pengaturan_aplikasi" class="nav-item <?= $page === 'pengaturan_aplikasi' ? 'active' : '' ?>"><i class="fa-solid fa-gear"></i> Pengaturan Aplikasi</a>
        </nav>
    </aside>

    <div class="main-wrapper">
        <header class="topbar">
<div class="topbar-left">
                <button class="menu-toggle" id="menuToggle"><i class="fa-solid fa-bars"></i></button>
                <div style="display:flex;align-items:center;gap:10px;">
                    <i class="fa-solid fa-building-columns" style="color:var(--primary);font-size:18px;"></i>
                    <div style="line-height:1.25;">
                        <div style="font-weight:700;font-size:14px;color:var(--text);">
                            <?= e($activeLembaga['nama_lembaga'] ?? 'Lembaga Pendidikan') ?>
                        </div>
                        <div style="font-size:11.5px;color:var(--text-muted);font-weight:500;">
                            Tahun Pelajaran <?= e($tahunPelajaran) ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="topbar-right">
                <button id="themeToggle" class="btn btn-outline btn-sm" title="Ganti Tema Light/Dark"><i class="fa-solid fa-moon"></i></button>
                <div style="text-align:right;line-height:1.2;">
                    <div style="font-weight:700;font-size:13px;"><?= e($user['nama_lengkap']) ?></div>
                    <small style="color:var(--text-muted);text-transform:uppercase;font-size:10px;"><?= e(str_replace('_', ' ', $user['role'])) ?></small>
                </div>
                <a href="logout.php" class="btn btn-outline btn-sm" title="Keluar"><i class="fa-solid fa-right-from-bracket"></i></a>
            </div>
        </header>

        <main class="content-area">
            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= $f['type'] === 'error' ? 'danger' : 'success' ?>">
                    <i class="fa-solid <?= $f['type'] === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?>"></i>
                    <?= e($f['msg']) ?>
                </div>
            <?php endforeach; ?>

            <?php require __DIR__ . '/pages/' . $page . '.php'; ?>
        </main>
    </div>
</div>

<script src="assets/js/app.js"></script>
</body>
</html>