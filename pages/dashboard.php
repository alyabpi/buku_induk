<?php
$lid = active_lembaga_id();
$pdo = db();

// Proses ganti Tahun Pelajaran Aktif dari dropdown Dashboard
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'switch_tahun_ajaran') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga', 'operator']);
    $newTA = trim((string)($_POST['tahun_ajaran'] ?? ''));
    if ($newTA !== '') {
        $pdo->prepare("INSERT INTO pengaturan_aplikasi (kunci, nilai) VALUES ('tahun_ajaran_default', ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)")
            ->execute([$newTA]);
        $pdo->prepare("UPDATE lembaga SET tahun_ajaran_aktif = ? WHERE id = ?")
            ->execute([$newTA, $lid]);
        log_aktivitas('SWITCH_TA', 'Dashboard', "Mengubah Tahun Pelajaran aktif ke $newTA");
        set_flash('success', "Tahun Pelajaran aktif berhasil diubah menjadi $newTA.");
    }
    header('Location: ?page=dashboard');
    exit;
}

$activeTA = get_app_setting('tahun_ajaran_default', '2026/2027');

// Kumpulkan daftar Tahun Pelajaran dari database + rentang tahun standar
$taList = ['2021/2022', '2022/2023', '2023/2024', '2024/2025', '2025/2026', '2026/2027', '2027/2028', '2028/2029', $activeTA];
foreach ($pdo->query("SELECT DISTINCT tahun_ajaran FROM kelas WHERE tahun_ajaran IS NOT NULL AND tahun_ajaran != ''")->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $taList[] = trim($t);
}
foreach ($pdo->query("SELECT DISTINCT tahun_ajaran FROM jenjang WHERE tahun_ajaran IS NOT NULL AND tahun_ajaran != ''")->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $taList[] = trim($t);
}
$lembagaTA = $pdo->query("SELECT tahun_ajaran_aktif FROM lembaga WHERE id = $lid")->fetchColumn();
if ($lembagaTA) $taList[] = trim($lembagaTA);
$taList = array_values(array_unique(array_filter($taList)));
rsort($taList);

$tahunAwalTA = preg_match('/^(\d{4})/', $activeTA, $mTA) ? $mTA[1] : date('Y');

$totalSiswa = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE lembaga_id = $lid")->fetchColumn();
$siswaAktif = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE lembaga_id = $lid AND status = 'Aktif'")->fetchColumn();
$siswaL = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE lembaga_id = $lid AND jenis_kelamin = 'L' AND status = 'Aktif'")->fetchColumn();
$siswaP = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE lembaga_id = $lid AND jenis_kelamin = 'P' AND status = 'Aktif'")->fetchColumn();

$stBaru = $pdo->prepare("SELECT COUNT(*) FROM siswa WHERE lembaga_id = ? AND (tahun_masuk = ? OR YEAR(tanggal_diterima) = ?)");
$stBaru->execute([$lid, $tahunAwalTA, (int)$tahunAwalTA]);
$siswaBaru = (int)$stBaru->fetchColumn();

$siswaMutasi = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE lembaga_id = $lid AND status = 'Mutasi Keluar'")->fetchColumn();
$siswaLulus = (int)$pdo->query("SELECT COUNT(*) FROM siswa WHERE lembaga_id = $lid AND status = 'Lulus'")->fetchColumn();

$recentLogs = $pdo->query("SELECT * FROM log_aktivitas ORDER BY id DESC LIMIT 50")->fetchAll();
?>
<div class="page-header">
    <div>
        <h1>Dashboard Statistik</h1>
        <p>Ringkasan data peserta didik dan status akademik secara real-time.</p>
    </div>
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
        <?php if (has_role(['admin_utama', 'admin_lembaga', 'operator'])): ?>
            <form method="POST" style="display:flex;align-items:center;gap:8px;background:var(--surface);padding:6px 12px;border-radius:10px;border:1px solid var(--border);box-shadow:var(--shadow);">
                <?= csrf_field() ?>
                <input type="hidden" name="act" value="switch_tahun_ajaran">
                <label for="dash_ta" style="font-size:12.5px;font-weight:700;color:var(--text-muted);white-space:nowrap;margin:0;">
                    <i class="fa-solid fa-calendar-days" style="color:var(--primary);"></i> Tahun Pelajaran:
                </label>
                <select name="tahun_ajaran" id="dash_ta" onchange="this.form.submit()" style="width:auto;padding:5px 10px;font-weight:700;border-radius:8px;">
                    <?php foreach ($taList as $taOpt): ?>
                        <option value="<?= e($taOpt) ?>" <?= $taOpt === $activeTA ? 'selected' : '' ?>><?= e($taOpt) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
        <a href="?page=siswa&action=add" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Tambah Siswa</a>
        <a href="?page=cetak_buku_induk" class="btn btn-success"><i class="fa-solid fa-print"></i> Cetak Buku Induk</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <div><div class="stat-label">Total Peserta Didik</div><div class="stat-value"><?= $totalSiswa ?></div></div>
        <div class="stat-icon icon-blue"><i class="fa-solid fa-users"></i></div>
    </div>
    <div class="stat-card">
        <div><div class="stat-label">Siswa Aktif</div><div class="stat-value"><?= $siswaAktif ?></div></div>
        <div class="stat-icon icon-green"><i class="fa-solid fa-user-check"></i></div>
    </div>
    <div class="stat-card">
        <div><div class="stat-label">Laki-Laki / Perempuan</div><div class="stat-value"><?= $siswaL ?> / <?= $siswaP ?></div></div>
        <div class="stat-icon icon-purple"><i class="fa-solid fa-venus-mars"></i></div>
    </div>
    <div class="stat-card">
        <div><div class="stat-label">Siswa Baru (TA <?= e($activeTA) ?>)</div><div class="stat-value"><?= $siswaBaru ?></div></div>
        <div class="stat-icon icon-blue"><i class="fa-solid fa-user-plus"></i></div>
    </div>
    <div class="stat-card">
        <div><div class="stat-label">Siswa Mutasi Keluar</div><div class="stat-value"><?= $siswaMutasi ?></div></div>
        <div class="stat-icon icon-amber"><i class="fa-solid fa-right-left"></i></div>
    </div>
    <div class="stat-card">
        <div><div class="stat-label">Siswa Lulus</div><div class="stat-value"><?= $siswaLulus ?></div></div>
        <div class="stat-icon icon-green"><i class="fa-solid fa-graduation-cap"></i></div>
    </div>
</div>

<div class="card">
    <div class="card-header"><div class="card-title"><i class="fa-solid fa-clock-rotate-left"></i> Log Aktivitas Terbaru</div></div>
    <div class="table-responsive">
        <table class="data-table" data-max-rows="5">
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aktivitas</th><th>Detail</th></tr></thead>
            <tbody>
                <?php if (!$recentLogs): ?>
                    <tr><td colspan="4" class="empty-state">Belum ada log aktivitas.</td></tr>
                <?php else: foreach ($recentLogs as $lg): ?>
                    <tr>
                        <td><small><?= e($lg['created_at']) ?></small></td>
                        <td><strong><?= e($lg['username']) ?></strong></td>
                        <td><span class="badge badge-info"><?= e($lg['aksi']) ?></span> <?= e($lg['modul']) ?></td>
                        <td><small><?= e($lg['detail'] ?: '-') ?></small></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>