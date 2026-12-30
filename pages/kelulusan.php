<?php
$pdo = db();
$lid = active_lembaga_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga', 'operator']);
    $ids = $_POST['siswa_ids'] ?? [];
    $tahun = trim($_POST['tahun_lulus']);
    $tgl = $_POST['tanggal_lulus'] ?: date('Y-m-d');
    if ($ids) {
        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare("INSERT INTO kelulusan (siswa_id, lembaga_id, tahun_lulus, tanggal_lulus, no_ijazah, no_skl, melanjutkan_ke, keterangan, created_by) VALUES (?,?,?,?,?,?,?,?,?)");
            $upd = $pdo->prepare("UPDATE siswa SET status = 'Lulus' WHERE id = ? AND lembaga_id = ?");
            foreach ($ids as $sid) {
                $sid = (int)$sid;
                $ins->execute([$sid, $lid, $tahun, $tgl, trim($_POST['no_ijazah_prefix'] ?? ''), trim($_POST['no_skl'] ?? ''), trim($_POST['melanjutkan_ke'] ?? ''), trim($_POST['keterangan'] ?? ''), current_user()['id']]);
                $upd->execute([$sid, $lid]);
            }
            $pdo->commit();
            log_aktivitas('KELULUSAN', 'Kelulusan', count($ids) . " siswa diluluskan tahun $tahun");
            set_flash('success', count($ids) . ' siswa berhasil diluluskan.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('error', $e->getMessage());
        }
    }
    header('Location: ?page=kelulusan'); exit;
}

$lulusList = $pdo->prepare("SELECT kl.*, s.nis, s.nisn, s.nama_lengkap FROM kelulusan kl JOIN siswa s ON kl.siswa_id=s.id WHERE kl.lembaga_id=? ORDER BY kl.tahun_lulus DESC, s.nama_lengkap ASC");
$lulusList->execute([$lid]);
$lulusRows = $lulusList->fetchAll();

$aktifSiswa = $pdo->prepare("SELECT s.id, s.nis, s.nama_lengkap, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON s.kelas_id=k.id WHERE s.lembaga_id=? AND s.status='Aktif' ORDER BY k.tingkat DESC, s.nama_lengkap ASC");
$aktifSiswa->execute([$lid]);
$candidates = $aktifSiswa->fetchAll();
?>
<div class="page-header">
    <div><h1>Kelulusan Peserta Didik</h1><p>Kelola data alumni, nomor ijazah/SKL, dan proses kelulusan siswa tingkat akhir.</p></div>
    <button type="button" class="btn btn-primary" onclick="document.getElementById('modalLulus').classList.add('open')"><i class="fa-solid fa-graduation-cap"></i> Proses Kelulusan</button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Tahun Lulus</th><th>NIS / NISN</th><th>Nama Siswa</th><th>Tanggal Lulus</th><th>No. Ijazah / SKL</th><th>Melanjutkan Ke</th></tr></thead>
            <tbody>
                <?php if (!$lulusRows): ?>
                    <tr><td colspan="6" class="empty-state">Belum ada data kelulusan.</td></tr>
                <?php else: foreach ($lulusRows as $r): ?>
                    <tr>
                        <td><span class="badge badge-success"><?= e($r['tahun_lulus']) ?></span></td>
                        <td><?= e($r['nis']) ?> / <?= e($r['nisn'] ?: '-') ?></td>
                        <td><strong><?= e($r['nama_lengkap']) ?></strong></td>
                        <td><?= e($r['tanggal_lulus']) ?></td>
                        <td>Ijazah: <?= e($r['no_ijazah'] ?: '-') ?><br><small>SKL: <?= e($r['no_skl'] ?: '-') ?></small></td>
                        <td><?= e($r['melanjutkan_ke'] ?: '-') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="modalLulus" onclick="if(event.target===this) this.classList.remove('open')">
    <div class="modal-box">
        <div class="modal-header"><h3>Proses Kelulusan Siswa</h3><button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modalLulus').classList.remove('open')">Tutup</button></div>
        <form method="POST">
            <?= csrf_field() ?>
            <div class="grid-3">
                <div class="form-group"><label>Tahun Lulus *</label><input type="text" name="tahun_lulus" value="<?= date('Y') ?>" required></div>
                <div class="form-group"><label>Tanggal Kelulusan *</label><input type="date" name="tanggal_lulus" value="<?= date('Y-m-d') ?>" required></div>
                <div class="form-group"><label>Melanjutkan Ke (Opsional)</label><input type="text" name="melanjutkan_ke" placeholder="PTN / Bekerja / Lainnya"></div>
            </div>
            <div class="grid-2">
                <div class="form-group"><label>No. Ijazah (Opsional)</label><input type="text" name="no_ijazah_prefix"></div>
                <div class="form-group"><label>No. SKL (Opsional)</label><input type="text" name="no_skl"></div>
            </div>
            <div class="form-group"><label>Pilih Siswa yang Lulus *</label>
                <div style="max-height:240px;overflow-y:auto;border:1px solid var(--border);border-radius:10px;padding:10px;">
                    <?php foreach ($candidates as $c): ?>
                        <label style="display:flex;align-items:center;gap:8px;padding:4px 0;font-weight:400;">
                            <input type="checkbox" name="siswa_ids[]" value="<?= $c['id'] ?>" style="width:auto;">
                            <strong><?= e($c['nis']) ?></strong> - <?= e($c['nama_lengkap']) ?> <small style="color:var(--text-muted)">(<?= e($c['nama_kelas'] ?: 'Tanpa Kelas') ?>)</small>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <button type="submit" class="btn btn-success">Tetapkan Lulus</button>
        </form>
    </div>
</div>