<?php
$pdo = db();
$lid = active_lembaga_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga', 'operator']);
    $ids = $_POST['siswa_ids'] ?? [];
    $kelasTujuan = (int)$_POST['kelas_tujuan_id'];
    $ta = trim($_POST['tahun_ajaran']);
    $tgl = $_POST['tanggal_perubahan'] ?: date('Y-m-d');

    if (!$ids || !$kelasTujuan) {
        set_flash('error', 'Pilih minimal 1 siswa dan kelas tujuan.');
    } else {
        $nk = $pdo->query("SELECT nama_kelas FROM kelas WHERE id = $kelasTujuan")->fetchColumn();
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare("UPDATE siswa SET kelas_id = ? WHERE id = ? AND lembaga_id = ?");
            $ins = $pdo->prepare("INSERT INTO riwayat_kelas (siswa_id, kelas_asal_id, kelas_tujuan_id, nama_kelas_tujuan, tahun_ajaran, jenis_perubahan, tanggal_perubahan, keterangan, created_by) VALUES (?,?,?,?,?, 'Kenaikan Kelas', ?, 'Kenaikan Kelas Massal', ?)");
            foreach ($ids as $sid) {
                $sid = (int)$sid;
                $asalId = $pdo->query("SELECT kelas_id FROM siswa WHERE id = $sid")->fetchColumn() ?: null;
                $upd->execute([$kelasTujuan, $sid, $lid]);
                $ins->execute([$sid, $asalId, $kelasTujuan, $nk, $ta, $tgl, current_user()['id']]);
            }
            $pdo->commit();
            log_aktivitas('KENAIKAN_KELAS', 'Kenaikan Kelas', count($ids) . " siswa naik ke $nk");
            set_flash('success', count($ids) . " peserta didik berhasil dinaikkan ke kelas $nk.");
        } catch (Throwable $e) {
            $pdo->rollBack();
            set_flash('error', $e->getMessage());
        }
    }
    header('Location: ?page=kenaikan_kelas'); exit;
}

$kelasList = $pdo->prepare("SELECT * FROM kelas WHERE lembaga_id=? ORDER BY tingkat, nama_kelas");
$kelasList->execute([$lid]);
$kelases = $kelasList->fetchAll();

$kelasAsal = (int)($_GET['kelas_asal'] ?? ($kelases[0]['id'] ?? 0));
$siswaList = [];
if ($kelasAsal) {
    $st = $pdo->prepare("SELECT id, nis, nisn, nama_lengkap, jenis_kelamin FROM siswa WHERE lembaga_id=? AND kelas_id=? AND status='Aktif' ORDER BY nama_lengkap");
    $st->execute([$lid, $kelasAsal]);
    $siswaList = $st->fetchAll();
}
?>
<div class="page-header"><div><h1>Kenaikan Kelas</h1><p>Proses kenaikan kelas peserta didik secara kolektif dan otomatis mencatat riwayat kelas.</p></div></div>

<div class="card">
    <form method="GET" class="filter-bar">
        <input type="hidden" name="page" value="kenaikan_kelas">
        <div class="form-group" style="max-width:360px;">
            <label>Pilih Kelas Asal</label>
            <select name="kelas_asal" onchange="this.form.submit()">
                <?php foreach ($kelases as $k): ?>
                    <option value="<?= $k['id'] ?>" <?= $kelasAsal === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['nama_kelas']) ?> (<?= e($k['tahun_ajaran']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>

    <form method="POST">
        <?= csrf_field() ?>
        <div class="grid-3" style="padding:14px;background:var(--primary-soft);border-radius:12px;margin-bottom:16px;">
            <div class="form-group" style="margin:0;"><label>Kelas Tujuan *</label><select name="kelas_tujuan_id" required><?php foreach($kelases as $k): ?><option value="<?= $k['id'] ?>"><?= e($k['nama_kelas']) ?> (<?= e($k['tahun_ajaran']) ?>)</option><?php endforeach; ?></select></div>
            <div class="form-group" style="margin:0;"><label>Tahun Ajaran Baru *</label><input type="text" name="tahun_ajaran" value="2026/2027" required></div>
            <div class="form-group" style="margin:0;"><label>Tanggal Kenaikan</label><input type="date" name="tanggal_perubahan" value="<?= date('Y-m-d') ?>"></div>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th width="40"><input type="checkbox" onclick="document.querySelectorAll('.chk-naik').forEach(c=>c.checked=this.checked)" checked style="width:auto;"></th><th>NIS</th><th>NISN</th><th>Nama Lengkap</th><th>JK</th></tr></thead>
                <tbody>
                    <?php if (!$siswaList): ?>
                        <tr><td colspan="5" class="empty-state">Tidak ada siswa aktif di kelas asal ini.</td></tr>
                    <?php else: foreach ($siswaList as $s): ?>
                        <tr>
                            <td><input type="checkbox" class="chk-naik" name="siswa_ids[]" value="<?= $s['id'] ?>" checked style="width:auto;"></td>
                            <td><?= e($s['nis']) ?></td>
                            <td><?= e($s['nisn']) ?></td>
                            <td><strong><?= e($s['nama_lengkap']) ?></strong></td>
                            <td><?= e($s['jenis_kelamin']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($siswaList): ?>
            <div style="margin-top:16px;"><button type="submit" class="btn btn-primary"><i class="fa-solid fa-arrow-up-right-dots"></i> Proses Kenaikan Kelas Terpilih</button></div>
        <?php endif; ?>
    </form>
</div>
