<?php
$pdo = db();
$lid = active_lembaga_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga', 'operator']);
    $sid = (int)$_POST['siswa_id'];
    $jenis = $_POST['jenis_mutasi'];
    $tgl = $_POST['tanggal_mutasi'];

    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO mutasi (siswa_id, lembaga_id, jenis_mutasi, tanggal_mutasi, sekolah_asal_tujuan, alasan, no_surat, created_by) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$sid, $lid, $jenis, $tgl, trim($_POST['sekolah_asal_tujuan']), trim($_POST['alasan']), trim($_POST['no_surat']), current_user()['id']]);
        if ($jenis === 'Mutasi Keluar') {
            $pdo->prepare("UPDATE siswa SET status = 'Mutasi Keluar' WHERE id = ? AND lembaga_id = ?")->execute([$sid, $lid]);
        } else {
            $pdo->prepare("UPDATE siswa SET status = 'Aktif' WHERE id = ? AND lembaga_id = ?")->execute([$sid, $lid]);
        }
        $pdo->commit();
        log_aktivitas('MUTASI', 'Mutasi Siswa', "Siswa ID: $sid ($jenis)");
        set_flash('success', "Data $jenis berhasil dicatat.");
    } catch (Throwable $e) {
        $pdo->rollBack();
        set_flash('error', $e->getMessage());
    }
    header('Location: ?page=mutasi'); exit;
}

$siswas = $pdo->prepare("SELECT id, nis, nama_lengkap, status FROM siswa WHERE lembaga_id=? ORDER BY nama_lengkap");
$siswas->execute([$lid]);
$siswaList = $siswas->fetchAll();

$muts = $pdo->prepare("SELECT m.*, s.nis, s.nama_lengkap FROM mutasi m JOIN siswa s ON m.siswa_id=s.id WHERE m.lembaga_id=? ORDER BY m.id DESC");
$muts->execute([$lid]);
$mutasiRows = $muts->fetchAll();
?>
<div class="page-header">
    <div><h1>Mutasi Siswa</h1><p>Pencatatan mutasi masuk dan mutasi keluar peserta didik beserta nomor surat.</p></div>
    <button type="button" class="btn btn-primary" onclick="document.getElementById('modalMutasi').classList.add('open')"><i class="fa-solid fa-plus"></i> Catat Mutasi</button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Tanggal</th><th>NIS / Nama Siswa</th><th>Jenis Mutasi</th><th>Sekolah Asal / Tujuan</th><th>No. Surat</th><th>Alasan</th></tr></thead>
            <tbody>
                <?php if (!$mutasiRows): ?>
                    <tr><td colspan="6" class="empty-state">Belum ada catatan mutasi siswa.</td></tr>
                <?php else: foreach ($mutasiRows as $m): ?>
                    <tr>
                        <td><?= e($m['tanggal_mutasi']) ?></td>
                        <td><strong><?= e($m['nama_lengkap']) ?></strong> <small>(<?= e($m['nis']) ?>)</small></td>
                        <td><span class="badge <?= $m['jenis_mutasi']==='Mutasi Keluar'?'badge-warning':'badge-success' ?>"><?= e($m['jenis_mutasi']) ?></span></td>
                        <td><?= e($m['sekolah_asal_tujuan']) ?></td>
                        <td><?= e($m['no_surat']) ?></td>
                        <td><?= e($m['alasan']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="modalMutasi" onclick="if(event.target===this) this.classList.remove('open')">
    <div class="modal-box" style="max-width:540px;">
        <div class="modal-header"><h3>Catat Mutasi Peserta Didik</h3><button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modalMutasi').classList.remove('open')">Tutup</button></div>
        <form method="POST">
            <?= csrf_field() ?>
            <div class="form-group"><label>Peserta Didik *</label><select name="siswa_id" required><?php foreach($siswaList as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['nis'].' - '.$s['nama_lengkap'].' ('.$s['status'].')') ?></option><?php endforeach; ?></select></div>
            <div class="grid-2">
                <div class="form-group"><label>Jenis Mutasi *</label><select name="jenis_mutasi"><option>Mutasi Keluar</option><option>Mutasi Masuk</option></select></div>
                <div class="form-group"><label>Tanggal Mutasi *</label><input type="date" name="tanggal_mutasi" value="<?= date('Y-m-d') ?>" required></div>
            </div>
            <div class="form-group"><label>Sekolah / Madrasah Asal atau Tujuan *</label><input type="text" name="sekolah_asal_tujuan" required></div>
            <div class="form-group"><label>Nomor Surat Mutasi</label><input type="text" name="no_surat"></div>
            <div class="form-group"><label>Alasan Mutasi</label><textarea name="alasan" rows="2"></textarea></div>
            <button type="submit" class="btn btn-primary">Simpan Data Mutasi</button>
        </form>
    </div>
</div>
