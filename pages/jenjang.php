<?php
$pdo = db();
$lid = active_lembaga_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga']);
    $act = $_POST['act'] ?? '';
    if ($act === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $data = [$lid, trim($_POST['nama_jenjang']), trim($_POST['kode_jenjang']), trim($_POST['tingkat_list']), trim($_POST['tahun_ajaran']), trim($_POST['keterangan'])];
        if ($id > 0) {
            $pdo->prepare("UPDATE jenjang SET lembaga_id=?, nama_jenjang=?, kode_jenjang=?, tingkat_list=?, tahun_ajaran=?, keterangan=? WHERE id=? AND lembaga_id=?")->execute([...$data, $id, $lid]);
            set_flash('success', 'Jenjang berhasil diperbarui.');
        } else {
            $pdo->prepare("INSERT INTO jenjang (lembaga_id, nama_jenjang, kode_jenjang, tingkat_list, tahun_ajaran, keterangan) VALUES (?,?,?,?,?,?)")->execute($data);
            set_flash('success', 'Jenjang baru berhasil ditambahkan.');
        }
        log_aktivitas('SAVE', 'Pengaturan Jenjang', $_POST['nama_jenjang']);
        header('Location: ?page=jenjang'); exit;
    }
    if ($act === 'delete') {
        $id = (int)$_POST['id'];
        $pdo->prepare("DELETE FROM jenjang WHERE id=? AND lembaga_id=?")->execute([$id, $lid]);
        set_flash('success', 'Jenjang berhasil dihapus.');
        header('Location: ?page=jenjang'); exit;
    }
}

$jenjangList = $pdo->prepare("SELECT * FROM jenjang WHERE lembaga_id = ? ORDER BY id ASC");
$jenjangList->execute([$lid]);
$items = $jenjangList->fetchAll();
?>
<div class="page-header">
    <div><h1>Pengaturan Jenjang Pendidikan</h1><p>Atur jenjang (MI, MTs, MA, SD, SMP, SMA, SMK) beserta daftar tingkat kelas.</p></div>
    <?php if (has_role(['admin_utama', 'admin_lembaga'])): ?>
        <button class="btn btn-primary" onclick="editJenjang(null)"><i class="fa-solid fa-plus"></i> Tambah Jenjang</button>
    <?php endif; ?>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Kode</th><th>Nama Jenjang</th><th>Daftar Tingkat</th><th>Tahun Ajaran</th><th>Keterangan</th><th>Aksi</th></tr></thead>
            <tbody>
                <?php if (!$items): ?>
                    <tr><td colspan="6" class="empty-state">Belum ada jenjang pendidikan.</td></tr>
                <?php else: foreach ($items as $j): ?>
                    <tr>
                        <td><span class="badge badge-info"><?= e($j['kode_jenjang']) ?></span></td>
                        <td><strong><?= e($j['nama_jenjang']) ?></strong></td>
                        <td><?= e($j['tingkat_list']) ?></td>
                        <td><?= e($j['tahun_ajaran']) ?></td>
                        <td><?= e($j['keterangan']) ?></td>
                        <td style="display:flex;gap:6px;">
                            <button class="btn btn-outline btn-sm" onclick='editJenjang(<?= json_encode($j) ?>)'>Edit</button>
                            <a href="?page=form_builder&jenjang_id=<?= $j['id'] ?>" class="btn btn-success btn-sm">Formulir</a>
                            <form method="POST" data-confirm="Hapus jenjang ini?">
                                <?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= $j['id'] ?>">
                                <button class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="modalJenjang">
    <div class="modal-box" style="max-width:560px;">
        <div class="modal-header"><h3 id="jModalTitle">Tambah Jenjang</h3><button class="btn btn-outline btn-sm" onclick="closeModal('modalJenjang')">Tutup</button></div>
        <form method="POST">
            <?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" id="j_id" value="0">
            <div class="form-group"><label>Nama Jenjang *</label><input type="text" name="nama_jenjang" id="j_nama" required placeholder="Contoh: Madrasah Aliyah"></div>
            <div class="grid-2">
                <div class="form-group"><label>Kode Jenjang *</label><input type="text" name="kode_jenjang" id="j_kode" required placeholder="Contoh: MA"></div>
                <div class="form-group"><label>Tahun Ajaran *</label><input type="text" name="tahun_ajaran" id="j_ta" required value="2026/2027"></div>
            </div>
            <div class="form-group"><label>Daftar Tingkat (pisahkan koma) *</label><input type="text" name="tingkat_list" id="j_tingkat" required placeholder="Contoh: X,XI,XII atau 1,2,3,4,5,6"></div>
            <div class="form-group"><label>Keterangan</label><textarea name="keterangan" id="j_ket" rows="2"></textarea></div>
            <button type="submit" class="btn btn-primary">Simpan Jenjang</button>
        </form>
    </div>
</div>
<script>
function editJenjang(d) {
    document.getElementById('jModalTitle').textContent = d ? 'Edit Jenjang' : 'Tambah Jenjang';
    document.getElementById('j_id').value = d ? d.id : 0;
    document.getElementById('j_nama').value = d ? d.nama_jenjang : '';
    document.getElementById('j_kode').value = d ? d.kode_jenjang : '';
    document.getElementById('j_ta').value = d ? d.tahun_ajaran : '2026/2027';
    document.getElementById('j_tingkat').value = d ? d.tingkat_list : 'X,XI,XII';
    document.getElementById('j_ket').value = d ? (d.keterangan || '') : '';
    openModal('modalJenjang');
}
</script>