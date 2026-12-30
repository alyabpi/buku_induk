<?php
$pdo = db();
$lid = active_lembaga_id();

// Tambah kolom logo_kiri otomatis jika belum ada
if (!$pdo->query("SHOW COLUMNS FROM `lembaga` LIKE 'logo_kiri'")->fetch()) {
    $pdo->exec("ALTER TABLE `lembaga` ADD COLUMN `logo_kiri` VARCHAR(255) DEFAULT NULL AFTER `logo`");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga']);
    $act = $_POST['act'] ?? '';

    if ($act === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        if (!has_role(['admin_utama']) && $id !== $lid) {
            die('Akses ditolak.');
        }

        $logoPath = $_POST['existing_logo'] ?? null;
        if (!empty($_FILES['logo']['name'])) {
            $logoPath = handle_upload($_FILES['logo'], 'logo', ['jpg','jpeg','png','webp']);
        }

        $logoKiriPath = $_POST['existing_logo_kiri'] ?? null;
        if (!empty($_FILES['logo_kiri']['name'])) {
            $logoKiriPath = handle_upload($_FILES['logo_kiri'], 'logo', ['jpg','jpeg','png','webp']);
        }

        $data = [
            trim($_POST['nama_lembaga']), trim($_POST['jenjang_utama']), trim($_POST['npsn_nsm']),
            trim($_POST['alamat']), trim($_POST['desa']), trim($_POST['kecamatan']),
            trim($_POST['kabupaten']), trim($_POST['provinsi']), trim($_POST['telepon']),
            trim($_POST['email']), trim($_POST['kepala_lembaga']), trim($_POST['nip_kepala']),
            $logoPath, $logoKiriPath, trim($_POST['tahun_ajaran_aktif'])
        ];
        if ($id > 0) {
            $data[] = $id;
            $pdo->prepare("UPDATE lembaga SET nama_lembaga=?, jenjang_utama=?, npsn_nsm=?, alamat=?, desa=?, kecamatan=?, kabupaten=?, provinsi=?, telepon=?, email=?, kepala_lembaga=?, nip_kepala=?, logo=?, logo_kiri=?, tahun_ajaran_aktif=? WHERE id=?")->execute($data);
            log_aktivitas('UPDATE', 'Profil Lembaga', $_POST['nama_lembaga']);
            set_flash('success', 'Profil lembaga berhasil diperbarui.');
        } else {
            require_role(['admin_utama']);
            $pdo->prepare("INSERT INTO lembaga (nama_lembaga, jenjang_utama, npsn_nsm, alamat, desa, kecamatan, kabupaten, provinsi, telepon, email, kepala_lembaga, nip_kepala, logo, logo_kiri, tahun_ajaran_aktif) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute($data);
            $newId = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO pengaturan_buku_induk (lembaga_id, bagian_tampil) VALUES (?, '[\"A_Lembaga\",\"B_Siswa\",\"C_OrangTua\",\"D_Riwayat\",\"E_Tambahan\",\"Riwayat_Kelas\",\"Mutasi_Kelulusan\"]')")->execute([$newId]);
            log_aktivitas('CREATE', 'Profil Lembaga', $_POST['nama_lembaga']);
            set_flash('success', 'Lembaga baru berhasil ditambahkan.');
        }
        header('Location: ?page=lembaga'); exit;
    }

    if ($act === 'delete') {
        require_role(['admin_utama']);
        $id = (int)$_POST['id'];
        $pdo->prepare("DELETE FROM lembaga WHERE id = ?")->execute([$id]);
        log_aktivitas('DELETE', 'Profil Lembaga', "ID: $id");
        set_flash('success', 'Lembaga berhasil dihapus.');
        header('Location: ?page=lembaga'); exit;
    }
}

$editId = (int)($_GET['edit'] ?? $lid);
$current = $pdo->prepare("SELECT * FROM lembaga WHERE id = ?");
$current->execute([has_role(['admin_utama']) ? $editId : $lid]);
$row = $current->fetch();
$allLembaga = has_role(['admin_utama']) ? $pdo->query("SELECT * FROM lembaga ORDER BY id ASC")->fetchAll() : [];
?>
<div class="page-header">
    <div><h1>Profil Lembaga Pendidikan</h1><p>Kelola identitas sekolah/madrasah, kop surat, logo Kemenag (kiri), logo lembaga (kanan), dan kepala lembaga.</p></div>
    <?php if (has_role(['admin_utama'])): ?>
        <button type="button" class="btn btn-primary" onclick="document.getElementById('modalAddLembaga').classList.add('open')"><i class="fa-solid fa-plus"></i> Tambah Lembaga Baru</button>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header"><div class="card-title"><i class="fa-solid fa-building"></i> Identitas Lembaga Aktif</div></div>
    <?php if ($row): ?>
    <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="save">
        <input type="hidden" name="id" value="<?= $row['id'] ?>">
        <input type="hidden" name="existing_logo" value="<?= e($row['logo']) ?>">
        <input type="hidden" name="existing_logo_kiri" value="<?= e($row['logo_kiri'] ?? '') ?>">
        <div class="grid-3">
            <div class="form-group"><label>Nama Lembaga <span class="req">*</span></label><input type="text" name="nama_lembaga" required value="<?= e($row['nama_lembaga']) ?>"></div>
            <div class="form-group"><label>Jenjang Utama</label><input type="text" name="jenjang_utama" value="<?= e($row['jenjang_utama']) ?>" placeholder="MA / MTs / MI / SMA"></div>
            <div class="form-group"><label>NPSN / NSM</label><input type="text" name="npsn_nsm" value="<?= e($row['npsn_nsm']) ?>"></div>
            <div class="form-group"><label>Tahun Ajaran Aktif</label><input type="text" name="tahun_ajaran_aktif" value="<?= e($row['tahun_ajaran_aktif']) ?>"></div>
            <div class="form-group"><label>Kepala Madrasah / Sekolah</label><input type="text" name="kepala_lembaga" value="<?= e($row['kepala_lembaga']) ?>"></div>
            <div class="form-group"><label>NIP / NUPTK Kepala</label><input type="text" name="nip_kepala" value="<?= e($row['nip_kepala']) ?>"></div>
            <div class="form-group"><label>Desa / Kelurahan</label><input type="text" name="desa" value="<?= e($row['desa']) ?>"></div>
            <div class="form-group"><label>Kecamatan</label><input type="text" name="kecamatan" value="<?= e($row['kecamatan']) ?>"></div>
            <div class="form-group"><label>Kabupaten / Kota</label><input type="text" name="kabupaten" value="<?= e($row['kabupaten']) ?>"></div>
            <div class="form-group"><label>Provinsi</label><input type="text" name="provinsi" value="<?= e($row['provinsi']) ?>"></div>
            <div class="form-group"><label>Telepon</label><input type="text" name="telepon" value="<?= e($row['telepon']) ?>"></div>
            <div class="form-group"><label>Email Lembaga</label><input type="email" name="email" value="<?= e($row['email']) ?>"></div>
        </div>
        <div class="form-group"><label>Alamat Lengkap</label><textarea name="alamat" rows="2"><?= e($row['alamat']) ?></textarea></div>
        <div class="grid-2">
            <div class="form-group">
                <label>Logo Kiri Kop (Logo Kementerian Agama)</label>
                <input type="file" name="logo_kiri" accept="image/*">
                <?php if (!empty($row['logo_kiri'])): ?>
                    <div style="margin-top:8px;"><img src="file.php?path=<?= urlencode($row['logo_kiri']) ?>" style="height:56px;border-radius:8px;"></div>
                <?php endif; ?>
            </div>
            <div class="form-group">
                <label>Logo Kanan Kop & Sidebar (Logo Mapansa / Lembaga)</label>
                <input type="file" name="logo" accept="image/*">
                <?php if (!empty($row['logo'])): ?>
                    <div style="margin-top:8px;"><img src="file.php?path=<?= urlencode($row['logo']) ?>" style="height:56px;border-radius:8px;"></div>
                <?php endif; ?>
            </div>
        </div>
        <?php if (has_role(['admin_utama', 'admin_lembaga'])): ?>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Profil Lembaga</button>
        <?php endif; ?>
    </form>
    <?php endif; ?>
</div>

<?php if (has_role(['admin_utama']) && $allLembaga): ?>
<div class="card">
    <div class="card-header"><div class="card-title"><i class="fa-solid fa-sitemap"></i> Daftar Seluruh Lembaga (Multi-Lembaga)</div></div>
    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Nama Lembaga</th><th>Jenjang</th><th>NPSN/NSM</th><th>Kepala Lembaga</th><th>Aksi</th></tr></thead>
            <tbody>
                <?php foreach ($allLembaga as $lb): ?>
                <tr>
                    <td><strong><?= e($lb['nama_lembaga']) ?></strong></td>
                    <td><span class="badge badge-info"><?= e($lb['jenjang_utama']) ?></span></td>
                    <td><?= e($lb['npsn_nsm']) ?></td>
                    <td><?= e($lb['kepala_lembaga']) ?></td>
                    <td>
                        <div style="display:flex;gap:6px;">
                            <a href="?page=lembaga&edit=<?= $lb['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                            <a href="?page=dashboard&switch_lembaga=<?= $lb['id'] ?>" class="btn btn-success btn-sm">Kelola</a>
                            <?php if (count($allLembaga) > 1): ?>
                            <form method="POST" data-confirm="Hapus lembaga ini beserta seluruh data siswanya?">
                                <?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= $lb['id'] ?>">
                                <button class="btn btn-danger btn-sm">Hapus</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-backdrop" id="modalAddLembaga" onclick="if(event.target===this) this.classList.remove('open')">
    <div class="modal-box">
        <div class="modal-header"><h3>Tambah Lembaga Pendidikan Baru</h3><button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modalAddLembaga').classList.remove('open')">Tutup</button></div>
        <form method="POST" enctype="multipart/form-data">
            <?= csrf_field() ?><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="0">
            <div class="grid-2">
                <div class="form-group"><label>Nama Lembaga *</label><input type="text" name="nama_lembaga" required></div>
                <div class="form-group"><label>Jenjang Utama</label><input type="text" name="jenjang_utama" value="MA" required></div>
                <div class="form-group"><label>NPSN / NSM</label><input type="text" name="npsn_nsm"></div>
                <div class="form-group"><label>Tahun Ajaran Aktif</label><input type="text" name="tahun_ajaran_aktif" value="2026/2027"></div>
                <div class="form-group"><label>Kepala Lembaga</label><input type="text" name="kepala_lembaga"></div>
                <div class="form-group"><label>NIP Kepala</label><input type="text" name="nip_kepala"></div>
                <div class="form-group"><label>Desa</label><input type="text" name="desa"></div>
                <div class="form-group"><label>Kecamatan</label><input type="text" name="kecamatan"></div>
                <div class="form-group"><label>Kabupaten</label><input type="text" name="kabupaten"></div>
                <div class="form-group"><label>Provinsi</label><input type="text" name="provinsi"></div>
                <div class="form-group"><label>Telepon</label><input type="text" name="telepon"></div>
                <div class="form-group"><label>Email</label><input type="email" name="email"></div>
            </div>
            <div class="form-group"><label>Alamat</label><textarea name="alamat" rows="2"></textarea></div>
            <div class="grid-2">
                <div class="form-group"><label>Logo Kiri (Kemenag)</label><input type="file" name="logo_kiri" accept="image/*"></div>
                <div class="form-group"><label>Logo Kanan (Lembaga)</label><input type="file" name="logo" accept="image/*"></div>
            </div>
            <button type="submit" class="btn btn-primary">Simpan Lembaga Baru</button>
        </form>
    </div>
</div>
<?php endif; ?>