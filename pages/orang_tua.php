<?php
$pdo = db();
$lid = active_lembaga_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga', 'operator']);
    $sid = (int)$_POST['siswa_id'];
    $pdo->prepare("INSERT INTO orang_tua (siswa_id, nama_ayah, nik_ayah, pekerjaan_ayah, pendidikan_ayah, penghasilan_ayah, telepon_ayah, nama_ibu, nik_ibu, pekerjaan_ibu, pendidikan_ibu, penghasilan_ibu, telepon_ibu, nama_wali, nik_wali, pekerjaan_wali, telepon_wali, alamat_ortu)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE nama_ayah=VALUES(nama_ayah), nik_ayah=VALUES(nik_ayah), pekerjaan_ayah=VALUES(pekerjaan_ayah), pendidikan_ayah=VALUES(pendidikan_ayah), penghasilan_ayah=VALUES(penghasilan_ayah), telepon_ayah=VALUES(telepon_ayah),
                   nama_ibu=VALUES(nama_ibu), nik_ibu=VALUES(nik_ibu), pekerjaan_ibu=VALUES(pekerjaan_ibu), pendidikan_ibu=VALUES(pendidikan_ibu), penghasilan_ibu=VALUES(penghasilan_ibu), telepon_ibu=VALUES(telepon_ibu),
                   nama_wali=VALUES(nama_wali), nik_wali=VALUES(nik_wali), pekerjaan_wali=VALUES(pekerjaan_wali), telepon_wali=VALUES(telepon_wali), alamat_ortu=VALUES(alamat_ortu)")
        ->execute([
            $sid, trim($_POST['nama_ayah']), trim($_POST['nik_ayah']), trim($_POST['pekerjaan_ayah']), trim($_POST['pendidikan_ayah']), trim($_POST['penghasilan_ayah']), trim($_POST['telepon_ayah']),
            trim($_POST['nama_ibu']), trim($_POST['nik_ibu']), trim($_POST['pekerjaan_ibu']), trim($_POST['pendidikan_ibu']), trim($_POST['penghasilan_ibu']), trim($_POST['telepon_ibu']),
            trim($_POST['nama_wali']), trim($_POST['nik_wali']), trim($_POST['pekerjaan_wali']), trim($_POST['telepon_wali']), trim($_POST['alamat_ortu'])
        ]);
    log_aktivitas('UPDATE', 'Data Orang Tua', "Siswa ID: $sid");
    set_flash('success', 'Data orang tua/wali berhasil disimpan.');
    header('Location: ?page=orang_tua');
    exit;
}

$q = trim($_GET['q'] ?? '');
$sql = "SELECT s.id AS sid, s.nis, s.nama_lengkap, k.nama_kelas, o.* FROM siswa s LEFT JOIN kelas k ON s.kelas_id=k.id LEFT JOIN orang_tua o ON s.id=o.siswa_id WHERE s.lembaga_id=?";
$params = [$lid];
if ($q !== '') {
    $sql .= " AND (s.nama_lengkap LIKE ? OR o.nama_ayah LIKE ? OR o.nama_ibu LIKE ? OR o.nama_wali LIKE ?)";
    $like = "%$q%";
    array_push($params, $like, $like, $like, $like);
}
$sql .= " ORDER BY s.nama_lengkap ASC";
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

$ortuById = [];
foreach ($rows as $r) {
    $ortuById[(int)$r['sid']] = $r;
}
?>
<div class="page-header"><div><h1>Data Orang Tua dan Wali</h1><p>Kelola data ayah, ibu, dan wali peserta didik secara terintegrasi.</p></div></div>
<div class="card">
    <form method="GET" class="filter-bar">
        <input type="hidden" name="page" value="orang_tua">
        <div class="form-group"><input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama siswa / ayah / ibu / wali..."></div>
        <button class="btn btn-primary" type="submit"><i class="fa-solid fa-search"></i> Cari</button>
    </form>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>NIS / Siswa</th><th>Kelas</th><th>Nama Ayah</th><th>Nama Ibu</th><th>Nama Wali</th><th>Telepon</th><th>Aksi</th></tr></thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="7" class="empty-state">Tidak ada data.</td></tr>
                <?php else: foreach ($rows as $r): ?>
                    <tr>
                        <td><strong><?= e($r['nama_lengkap']) ?></strong><br><small><?= e($r['nis']) ?></small></td>
                        <td><?= e($r['nama_kelas'] ?: '-') ?></td>
                        <td><?= e($r['nama_ayah'] ?: '-') ?><br><small><?= e($r['pekerjaan_ayah']) ?></small></td>
                        <td><?= e($r['nama_ibu'] ?: '-') ?><br><small><?= e($r['pekerjaan_ibu']) ?></small></td>
                        <td><?= e($r['nama_wali'] ?: '-') ?></td>
                        <td><?= e($r['telepon_ayah'] ?: $r['telepon_ibu'] ?: $r['telepon_wali'] ?: '-') ?></td>
                        <td>
                            <button type="button" class="btn btn-outline btn-sm" onclick="editOrtu(<?= (int)$r['sid'] ?>)">
                                <i class="fa-solid fa-pen"></i> Edit Ortu/Wali
                            </button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="modalOrtu" onclick="if(event.target===this) closeOrtuModal()">
    <div class="modal-box">
        <div class="modal-header">
            <h3 id="oTitle">Edit Data Orang Tua / Wali</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeOrtuModal()">Tutup</button>
        </div>
        <form method="POST">
            <?= csrf_field() ?><input type="hidden" name="siswa_id" id="o_sid">
            <div class="grid-3">
                <div class="form-group"><label>Nama Ayah</label><input type="text" name="nama_ayah" id="o_na"></div>
                <div class="form-group"><label>NIK Ayah</label><input type="text" name="nik_ayah" id="o_nika"></div>
                <div class="form-group"><label>Pekerjaan Ayah</label><input type="text" name="pekerjaan_ayah" id="o_pa"></div>
                <div class="form-group"><label>Pendidikan Ayah</label><input type="text" name="pendidikan_ayah" id="o_pda"></div>
                <div class="form-group"><label>Penghasilan Ayah</label><input type="text" name="penghasilan_ayah" id="o_pha"></div>
                <div class="form-group"><label>Telepon Ayah</label><input type="text" name="telepon_ayah" id="o_ta"></div>

                <div class="form-group"><label>Nama Ibu</label><input type="text" name="nama_ibu" id="o_ni"></div>
                <div class="form-group"><label>NIK Ibu</label><input type="text" name="nik_ibu" id="o_niki"></div>
                <div class="form-group"><label>Pekerjaan Ibu</label><input type="text" name="pekerjaan_ibu" id="o_pi"></div>
                <div class="form-group"><label>Pendidikan Ibu</label><input type="text" name="pendidikan_ibu" id="o_pdi"></div>
                <div class="form-group"><label>Penghasilan Ibu</label><input type="text" name="penghasilan_ibu" id="o_phi"></div>
                <div class="form-group"><label>Telepon Ibu</label><input type="text" name="telepon_ibu" id="o_ti"></div>

                <div class="form-group"><label>Nama Wali</label><input type="text" name="nama_wali" id="o_nw"></div>
                <div class="form-group"><label>NIK Wali</label><input type="text" name="nik_wali" id="o_nikw"></div>
                <div class="form-group"><label>Pekerjaan Wali</label><input type="text" name="pekerjaan_wali" id="o_pw"></div>
            </div>
            <div class="grid-2">
                <div class="form-group"><label>Telepon Wali</label><input type="text" name="telepon_wali" id="o_tw"></div>
                <div class="form-group"><label>Alamat Orang Tua / Wali</label><textarea name="alamat_ortu" id="o_al" rows="2"></textarea></div>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Perubahan</button>
        </form>
    </div>
</div>
<script>
const ORTU_BY_ID = <?= json_encode($ortuById, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
function editOrtu(sid) {
    const r = ORTU_BY_ID[sid];
    if (!r) return;
    document.getElementById('oTitle').textContent = 'Orang Tua / Wali: ' + r.nama_lengkap;
    document.getElementById('o_sid').value = r.sid;
    const map = {o_na:'nama_ayah',o_nika:'nik_ayah',o_pa:'pekerjaan_ayah',o_pda:'pendidikan_ayah',o_pha:'penghasilan_ayah',o_ta:'telepon_ayah',o_ni:'nama_ibu',o_niki:'nik_ibu',o_pi:'pekerjaan_ibu',o_pdi:'pendidikan_ibu',o_phi:'penghasilan_ibu',o_ti:'telepon_ibu',o_nw:'nama_wali',o_nikw:'nik_wali',o_pw:'pekerjaan_wali',o_tw:'telepon_wali',o_al:'alamat_ortu'};
    for (const [id, col] of Object.entries(map)) document.getElementById(id).value = r[col] || '';
    document.getElementById('modalOrtu').classList.add('open');
}
function closeOrtuModal() {
    document.getElementById('modalOrtu').classList.remove('open');
}
</script>