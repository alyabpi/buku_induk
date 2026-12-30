<?php
$pdo = db();
$lid = active_lembaga_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga', 'operator']);
    $sid = (int)$_POST['siswa_id'];
    $kelasTujuan = (int)$_POST['kelas_tujuan_id'];
    $nk = $pdo->query("SELECT nama_kelas FROM kelas WHERE id = $kelasTujuan")->fetchColumn();
    $pdo->prepare("INSERT INTO riwayat_kelas (siswa_id, kelas_tujuan_id, nama_kelas_tujuan, tahun_ajaran, jenis_perubahan, tanggal_perubahan, keterangan, created_by) VALUES (?,?,?,?,?,?,?,?)")
        ->execute([$sid, $kelasTujuan, $nk, trim($_POST['tahun_ajaran']), $_POST['jenis_perubahan'], $_POST['tanggal_perubahan'], trim($_POST['keterangan']), current_user()['id']]);
    if ($_POST['update_kelas_aktif'] ?? '') {
        $pdo->prepare("UPDATE siswa SET kelas_id = ? WHERE id = ? AND lembaga_id = ?")->execute([$kelasTujuan, $sid, $lid]);
    }
    log_aktivitas('CREATE', 'Riwayat Pendidikan', "Siswa ID: $sid - {$_POST['jenis_perubahan']}");
    set_flash('success', 'Catatan riwayat kelas berhasil ditambahkan.');
    header('Location: ?page=riwayat_pendidikan'); exit;
}

$siswaList = $pdo->prepare("SELECT id, nis, nama_lengkap FROM siswa WHERE lembaga_id=? ORDER BY nama_lengkap");
$siswaList->execute([$lid]);
$siswas = $siswaList->fetchAll();

$kelasList = $pdo->prepare("SELECT id, nama_kelas, tahun_ajaran FROM kelas WHERE lembaga_id=? ORDER BY tingkat, nama_kelas");
$kelasList->execute([$lid]);
$kelases = $kelasList->fetchAll();

$logs = $pdo->prepare("SELECT rk.*, s.nis, s.nama_lengkap FROM riwayat_kelas rk JOIN siswa s ON rk.siswa_id=s.id WHERE s.lembaga_id=? ORDER BY rk.id DESC LIMIT 100");
$logs->execute([$lid]);
$history = $logs->fetchAll();
?>
<div class="page-header">
    <div><h1>Riwayat Pendidikan & Riwayat Kelas</h1><p>Rekam jejak asal sekolah, kelas awal, perpindahan kelas, dan kenaikan tingkat siswa.</p></div>
    <button class="btn btn-primary" onclick="openModal('modalRiwayat')"><i class="fa-solid fa-plus"></i> Catat Pindah / Riwayat Kelas</button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Tanggal</th><th>NIS / Siswa</th><th>Jenis Perubahan</th><th>Kelas Tujuan</th><th>Tahun Ajaran</th><th>Keterangan</th></tr></thead>
            <tbody>
                <?php if (!$history): ?>
                    <tr><td colspan="6" class="empty-state">Belum ada catatan riwayat kelas.</td></tr>
                <?php else: foreach ($history as $h): ?>
                    <tr>
                        <td><?= e($h['tanggal_perubahan']) ?></td>
                        <td><strong><?= e($h['nama_lengkap']) ?></strong> <small>(<?= e($h['nis']) ?>)</small></td>
                        <td><span class="badge badge-info"><?= e($h['jenis_perubahan']) ?></span></td>
                        <td><?= e($h['nama_kelas_tujuan']) ?></td>
                        <td><?= e($h['tahun_ajaran']) ?></td>
                        <td><?= e($h['keterangan']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="modalRiwayat">
    <div class="modal-box" style="max-width:540px;">
        <div class="modal-header"><h3>Tambah Riwayat / Pindah Kelas</h3><button class="btn btn-outline btn-sm" onclick="closeModal('modalRiwayat')">Tutup</button></div>
        <form method="POST">
            <?= csrf_field() ?>
            <div class="form-group"><label>Peserta Didik *</label><select name="siswa_id" required><?php foreach($siswas as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['nis'].' - '.$s['nama_lengkap']) ?></option><?php endforeach; ?></select></div>
            <div class="grid-2">
                <div class="form-group"><label>Jenis Perubahan *</label><select name="jenis_perubahan"><option>Pindah Kelas</option><option>Kenaikan Kelas</option><option>Tinggal Kelas</option><option>Masuk Awal</option></select></div>
                <div class="form-group"><label>Kelas Tujuan *</label><select name="kelas_tujuan_id" required><?php foreach($kelases as $k): ?><option value="<?= $k['id'] ?>"><?= e($k['nama_kelas']) ?></option><?php endforeach; ?></select></div>
                <div class="form-group"><label>Tahun Ajaran *</label><input type="text" name="tahun_ajaran" value="2026/2027" required></div>
                <div class="form-group"><label>Tanggal *</label><input type="date" name="tanggal_perubahan" value="<?= date('Y-m-d') ?>" required></div>
            </div>
            <div class="form-group"><label>Keterangan</label><input type="text" name="keterangan" placeholder="Contoh: Pindah jurusan IPS ke IPA"></div>
            <div class="form-group"><label style="display:flex;align-items:center;gap:8px;"><input type="checkbox" name="update_kelas_aktif" value="1" checked style="width:auto;"> Sekaligus perbarui kelas aktif siswa</label></div>
            <button type="submit" class="btn btn-primary">Simpan Riwayat</button>
        </form>
    </div>
</div>
