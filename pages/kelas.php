<?php
$pdo = db();
$lid = active_lembaga_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga', 'operator']);
    $act = $_POST['act'] ?? '';
    if ($act === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $data = [
            $lid,
            (int)$_POST['jenjang_id'],
            trim($_POST['tingkat']),
            trim($_POST['nama_kelas']),
            trim($_POST['tahun_ajaran']),
            trim($_POST['wali_kelas']),
            (int)$_POST['kapasitas']
        ];
        if ($id > 0) {
            $pdo->prepare("UPDATE kelas SET lembaga_id=?, jenjang_id=?, tingkat=?, nama_kelas=?, tahun_ajaran=?, wali_kelas=?, kapasitas=? WHERE id=? AND lembaga_id=?")
                ->execute([...$data, $id, $lid]);
            set_flash('success', 'Kelas berhasil diperbarui.');
        } else {
            $pdo->prepare("INSERT INTO kelas (lembaga_id, jenjang_id, tingkat, nama_kelas, tahun_ajaran, wali_kelas, kapasitas) VALUES (?,?,?,?,?,?,?)")
                ->execute($data);
            set_flash('success', 'Rombongan belajar berhasil ditambahkan.');
        }
        log_aktivitas('SAVE', 'Pengaturan Kelas', $_POST['nama_kelas']);
        header('Location: ?page=kelas'); exit;
    }
    if ($act === 'delete') {
        $pdo->prepare("DELETE FROM kelas WHERE id=? AND lembaga_id=?")->execute([(int)$_POST['id'], $lid]);
        set_flash('success', 'Kelas berhasil dihapus.');
        header('Location: ?page=kelas'); exit;
    }
}

$jenjangs = $pdo->prepare("SELECT * FROM jenjang WHERE lembaga_id = ?");
$jenjangs->execute([$lid]);
$jenjangList = $jenjangs->fetchAll();

$kelasStmt = $pdo->prepare("SELECT k.*, j.nama_jenjang, (SELECT COUNT(*) FROM siswa s WHERE s.kelas_id = k.id AND s.status='Aktif') AS jml_siswa FROM kelas k JOIN jenjang j ON k.jenjang_id = j.id WHERE k.lembaga_id = ? ORDER BY j.id, k.tingkat, k.nama_kelas");
$kelasStmt->execute([$lid]);
$kelasList = $kelasStmt->fetchAll();

$kelasById = [];
foreach ($kelasList as $k) {
    $kelasById[(int)$k['id']] = $k;
}
?>
<div class="page-header">
    <div>
        <h1>Pengaturan Kelas / Rombel</h1>
        <p>Kelola rombongan belajar berdasarkan jenjang, tingkat, dan tahun ajaran.</p>
    </div>
    <button type="button" class="btn btn-primary" onclick="editKelas(0)"><i class="fa-solid fa-plus"></i> Tambah Kelas</button>
</div>

<div class="card">
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Jenjang</th>
                    <th>Tingkat</th>
                    <th>Nama Kelas / Rombel</th>
                    <th>Tahun Ajaran</th>
                    <th>Wali Kelas</th>
                    <th>Terisi / Kapasitas</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$kelasList): ?>
                    <tr><td colspan="7" class="empty-state">Belum ada kelas terdaftar.</td></tr>
                <?php else: foreach ($kelasList as $k): ?>
                    <tr>
                        <td><span class="badge badge-info"><?= e($k['nama_jenjang']) ?></span></td>
                        <td><?= e($k['tingkat']) ?></td>
                        <td><strong><?= e($k['nama_kelas']) ?></strong></td>
                        <td><?= e($k['tahun_ajaran']) ?></td>
                        <td><?= e($k['wali_kelas'] ?: '-') ?></td>
                        <td><?= (int)$k['jml_siswa'] ?> / <?= (int)$k['kapasitas'] ?> siswa</td>
                        <td>
                            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                <button type="button" class="btn btn-outline btn-sm" onclick="editKelas(<?= (int)$k['id'] ?>)">
                                    <i class="fa-solid fa-pen"></i> Edit
                                </button>
                                <form method="POST" data-confirm="Hapus kelas '<?= e($k['nama_kelas']) ?>'?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="act" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i> Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="modalKelas" onclick="if(event.target===this) closeKelasModal()">
    <div class="modal-box" style="max-width:540px;">
        <div class="modal-header">
            <h3 id="kTitle">Tambah Kelas</h3>
            <button type="button" class="btn btn-outline btn-sm" onclick="closeKelasModal()">Tutup</button>
        </div>
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="save">
            <input type="hidden" name="id" id="k_id" value="0">
            <div class="form-group">
                <label>Jenjang *</label>
                <select name="jenjang_id" id="k_jenjang" required>
                    <?php foreach ($jenjangList as $j): ?>
                        <option value="<?= $j['id'] ?>"><?= e($j['nama_jenjang']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="grid-2">
                <div class="form-group"><label>Tingkat *</label><input type="text" name="tingkat" id="k_tingkat" required placeholder="X / XI / XII"></div>
                <div class="form-group"><label>Nama Kelas / Rombel *</label><input type="text" name="nama_kelas" id="k_nama" required placeholder="X IPA 1"></div>
                <div class="form-group"><label>Tahun Ajaran *</label><input type="text" name="tahun_ajaran" id="k_ta" required value="2026/2027"></div>
                <div class="form-group"><label>Kapasitas</label><input type="number" name="kapasitas" id="k_kap" value="36"></div>
            </div>
            <div class="form-group"><label>Wali Kelas</label><input type="text" name="wali_kelas" id="k_wali"></div>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Kelas</button>
        </form>
    </div>
</div>

<script>
const KELAS_BY_ID = <?= json_encode($kelasById, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function editKelas(id) {
    const d = id ? KELAS_BY_ID[id] : null;
    document.getElementById('kTitle').textContent = d ? ('Edit Kelas: ' + d.nama_kelas) : 'Tambah Kelas';
    document.getElementById('k_id').value = d ? d.id : 0;
    if (d && d.jenjang_id) {
        document.getElementById('k_jenjang').value = d.jenjang_id;
    }
    document.getElementById('k_tingkat').value = d ? d.tingkat : '';
    document.getElementById('k_nama').value = d ? d.nama_kelas : '';
    document.getElementById('k_ta').value = d ? d.tahun_ajaran : '2026/2027';
    document.getElementById('k_kap').value = d ? d.kapasitas : 36;
    document.getElementById('k_wali').value = d ? (d.wali_kelas || '') : '';
    document.getElementById('modalKelas').classList.add('open');
}

function closeKelasModal() {
    document.getElementById('modalKelas').classList.remove('open');
}
</script>