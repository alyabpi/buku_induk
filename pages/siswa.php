<?php
$pdo = db();
$lid = active_lembaga_id();

$jenjangs = $pdo->prepare("SELECT * FROM jenjang WHERE lembaga_id = ?");
$jenjangs->execute([$lid]);
$jenjangList = $jenjangs->fetchAll();

$kelasStmt = $pdo->prepare("SELECT * FROM kelas WHERE lembaga_id = ? ORDER BY tingkat, nama_kelas");
$kelasStmt->execute([$lid]);
$kelasList = $kelasStmt->fetchAll();

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'delete') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga', 'operator']);
    $sid = (int)$_POST['id'];
    $pdo->prepare("DELETE FROM siswa WHERE id = ? AND lembaga_id = ?")->execute([$sid, $lid]);
    log_aktivitas('DELETE', 'Data Siswa', "Hapus siswa ID $sid");
    set_flash('success', 'Data peserta didik berhasil dihapus.');
    header('Location: ?page=siswa');
    exit;
}

// Handle Create / Update Siswa
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'save_siswa') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga', 'operator']);

    $sid = (int)($_POST['id'] ?? 0);
    $jenjangId = (int)$_POST['jenjang_id'];
    $kelasId = !empty($_POST['kelas_id']) ? (int)$_POST['kelas_id'] : null;
    $status = $_POST['status'] ?? 'Aktif';

    $fields = get_form_fields($lid, $jenjangId, true);

    $coreSiswa = [
        'nis' => '', 'nisn' => null, 'nama_lengkap' => '', 'nama_panggilan' => null,
        'jenis_kelamin' => 'L', 'tempat_lahir' => null, 'tanggal_lahir' => null,
        'agama' => 'Islam', 'kewarganegaraan' => 'Indonesia', 'nik' => null, 'no_kk' => null,
        'alamat' => null, 'telepon' => null, 'email' => null, 'foto' => $_POST['existing_foto'] ?? null,
        'tahun_masuk' => date('Y'), 'tanggal_diterima' => date('Y-m-d')
    ];
    $coreOrtu = [
        'nama_ayah'=>null,'nik_ayah'=>null,'pekerjaan_ayah'=>null,'pendidikan_ayah'=>null,'penghasilan_ayah'=>null,'telepon_ayah'=>null,
        'nama_ibu'=>null,'nik_ibu'=>null,'pekerjaan_ibu'=>null,'pendidikan_ibu'=>null,'penghasilan_ibu'=>null,'telepon_ibu'=>null,
        'nama_wali'=>null,'nik_wali'=>null,'pekerjaan_wali'=>null,'pendidikan_wali'=>null,'penghasilan_wali'=>null,'telepon_wali'=>null,'alamat_ortu'=>null
    ];
    $coreRiwayat = [
        'asal_sekolah'=>null,'jenjang_sebelumnya'=>null,'tahun_masuk'=>date('Y'),'tanggal_diterima'=>date('Y-m-d'),
        'kelas_awal'=>null,'no_peserta_ujian'=>null,'no_ijazah_sebelumnya'=>null,'catatan_riwayat'=>null
    ];
    $customValues = [];

    foreach ($fields as $f) {
        $key = $f['field_key'];
        $inputName = 'f_' . $f['id'];

        if ($f['field_type'] === 'file_photo' || $f['field_type'] === 'file_doc') {
            $val = $_POST['existing_' . $inputName] ?? null;
            if (!empty($_FILES[$inputName]['name'])) {
                $subdir = $f['field_type'] === 'file_photo' ? 'foto' : 'dokumen';
                $exts = $f['field_type'] === 'file_photo' ? ['jpg','jpeg','png','webp'] : ['jpg','jpeg','png','pdf','doc','docx'];
                $val = handle_upload($_FILES[$inputName], $subdir, $exts);
            }
            if ($key === 'foto') $coreSiswa['foto'] = $val;
        } elseif ($f['field_type'] === 'checkbox') {
            $arr = $_POST[$inputName] ?? [];
            $val = is_array($arr) ? implode(', ', $arr) : '';
        } else {
            $val = isset($_POST[$inputName]) ? trim((string)$_POST[$inputName]) : '';
        }

        if ((int)$f['is_required'] === 1 && ($val === '' || $val === null)) {
            set_flash('error', "Kolom '{$f['field_label']}' wajib diisi.");
            header('Location: ?page=siswa&action=' . ($sid ? 'edit&id=' . $sid : 'add'));
            exit;
        }

        if ((int)$f['is_core'] === 1) {
            if (array_key_exists($key, $coreSiswa)) $coreSiswa[$key] = $val === '' ? null : $val;
            if (array_key_exists($key, $coreOrtu)) $coreOrtu[$key] = $val === '' ? null : $val;
            if (array_key_exists($key, $coreRiwayat)) $coreRiwayat[$key] = $val === '' ? null : $val;
        } else {
            $customValues[$f['id']] = $val;
        }
    }

    // Format NISN otomatis 10 digit (angka depan nol tetap terjaga)
    $coreSiswa['nisn'] = format_nisn($coreSiswa['nisn']);
    if ($coreSiswa['nisn'] !== null && strlen($coreSiswa['nisn']) !== 10) {
        set_flash('error', 'NISN harus terdiri dari maksimal 10 digit angka.');
        header('Location: ?page=siswa&action=' . ($sid ? 'edit&id=' . $sid : 'add'));
        exit;
    }

    // Validasi duplikasi NIS
    $chk = $pdo->prepare("SELECT id FROM siswa WHERE lembaga_id = ? AND nis = ? AND id != ?");
    $chk->execute([$lid, $coreSiswa['nis'], $sid]);
    if ($chk->fetch()) {
        set_flash('error', 'NIS "' . $coreSiswa['nis'] . '" sudah terdaftar pada lembaga ini.');
        header('Location: ?page=siswa&action=' . ($sid ? 'edit&id=' . $sid : 'add'));
        exit;
    }

    $pdo->beginTransaction();
    try {
        if ($sid > 0) {
            $sql = "UPDATE siswa SET jenjang_id=?, kelas_id=?, nis=?, nisn=?, nama_lengkap=?, nama_panggilan=?, jenis_kelamin=?, tempat_lahir=?, tanggal_lahir=?, agama=?, kewarganegaraan=?, nik=?, no_kk=?, alamat=?, telepon=?, email=?, foto=?, tahun_masuk=?, tanggal_diterima=?, status=? WHERE id=? AND lembaga_id=?";
            $pdo->prepare($sql)->execute([
                $jenjangId, $kelasId, $coreSiswa['nis'], $coreSiswa['nisn'], $coreSiswa['nama_lengkap'], $coreSiswa['nama_panggilan'],
                $coreSiswa['jenis_kelamin'] ?: 'L', $coreSiswa['tempat_lahir'], $coreSiswa['tanggal_lahir'], $coreSiswa['agama'],
                $coreSiswa['kewarganegaraan'], $coreSiswa['nik'], $coreSiswa['no_kk'], $coreSiswa['alamat'], $coreSiswa['telepon'],
                $coreSiswa['email'], $coreSiswa['foto'], $coreSiswa['tahun_masuk'], $coreSiswa['tanggal_diterima'], $status, $sid, $lid
            ]);
            log_aktivitas('UPDATE', 'Data Siswa', $coreSiswa['nama_lengkap']);
        } else {
            $sql = "INSERT INTO siswa (lembaga_id, jenjang_id, kelas_id, nis, nisn, nama_lengkap, nama_panggilan, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, kewarganegaraan, nik, no_kk, alamat, telepon, email, foto, tahun_masuk, tanggal_diterima, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
            $pdo->prepare($sql)->execute([
                $lid, $jenjangId, $kelasId, $coreSiswa['nis'], $coreSiswa['nisn'], $coreSiswa['nama_lengkap'], $coreSiswa['nama_panggilan'],
                $coreSiswa['jenis_kelamin'] ?: 'L', $coreSiswa['tempat_lahir'], $coreSiswa['tanggal_lahir'], $coreSiswa['agama'],
                $coreSiswa['kewarganegaraan'], $coreSiswa['nik'], $coreSiswa['no_kk'], $coreSiswa['alamat'], $coreSiswa['telepon'],
                $coreSiswa['email'], $coreSiswa['foto'], $coreSiswa['tahun_masuk'], $coreSiswa['tanggal_diterima'], $status
            ]);
            $sid = (int)$pdo->lastInsertId();
            if ($kelasId) {
                $nk = $pdo->query("SELECT nama_kelas FROM kelas WHERE id = " . (int)$kelasId)->fetchColumn();
                $ta = $pdo->query("SELECT tahun_ajaran_aktif FROM lembaga WHERE id = " . (int)$lid)->fetchColumn();
                $pdo->prepare("INSERT INTO riwayat_kelas (siswa_id, kelas_tujuan_id, nama_kelas_tujuan, tahun_ajaran, jenis_perubahan, tanggal_perubahan, keterangan, created_by) VALUES (?,?,?,?, 'Masuk Awal', ?, 'Pendaftaran Awal', ?)")
                    ->execute([$sid, $kelasId, $nk, $ta, $coreSiswa['tanggal_diterima'] ?: date('Y-m-d'), current_user()['id']]);
            }
            log_aktivitas('CREATE', 'Data Siswa', $coreSiswa['nama_lengkap']);
        }

        // Simpan Orang Tua
        $pdo->prepare("INSERT INTO orang_tua (siswa_id, nama_ayah, nik_ayah, pekerjaan_ayah, pendidikan_ayah, penghasilan_ayah, telepon_ayah, nama_ibu, nik_ibu, pekerjaan_ibu, pendidikan_ibu, penghasilan_ibu, telepon_ibu, nama_wali, nik_wali, pekerjaan_wali, telepon_wali, alamat_ortu)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE nama_ayah=VALUES(nama_ayah), nik_ayah=VALUES(nik_ayah), pekerjaan_ayah=VALUES(pekerjaan_ayah), pendidikan_ayah=VALUES(pendidikan_ayah), penghasilan_ayah=VALUES(penghasilan_ayah), telepon_ayah=VALUES(telepon_ayah),
                       nama_ibu=VALUES(nama_ibu), nik_ibu=VALUES(nik_ibu), pekerjaan_ibu=VALUES(pekerjaan_ibu), pendidikan_ibu=VALUES(pendidikan_ibu), penghasilan_ibu=VALUES(penghasilan_ibu), telepon_ibu=VALUES(telepon_ibu),
                       nama_wali=VALUES(nama_wali), nik_wali=VALUES(nik_wali), pekerjaan_wali=VALUES(pekerjaan_wali), telepon_wali=VALUES(telepon_wali), alamat_ortu=VALUES(alamat_ortu)")
            ->execute([
                $sid, $coreOrtu['nama_ayah'], $coreOrtu['nik_ayah'], $coreOrtu['pekerjaan_ayah'], $coreOrtu['pendidikan_ayah'], $coreOrtu['penghasilan_ayah'], $coreOrtu['telepon_ayah'],
                $coreOrtu['nama_ibu'], $coreOrtu['nik_ibu'], $coreOrtu['pekerjaan_ibu'], $coreOrtu['pendidikan_ibu'], $coreOrtu['penghasilan_ibu'], $coreOrtu['telepon_ibu'],
                $coreOrtu['nama_wali'], $coreOrtu['nik_wali'], $coreOrtu['pekerjaan_wali'], $coreOrtu['telepon_wali'], $coreOrtu['alamat_ortu']
            ]);

        // Simpan Riwayat Pendidikan
        $pdo->prepare("INSERT INTO riwayat_pendidikan (siswa_id, asal_sekolah, jenjang_sebelumnya, tahun_masuk, tanggal_diterima, kelas_awal, no_peserta_ujian, no_ijazah_sebelumnya)
                       VALUES (?,?,?,?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE asal_sekolah=VALUES(asal_sekolah), jenjang_sebelumnya=VALUES(jenjang_sebelumnya), tahun_masuk=VALUES(tahun_masuk), tanggal_diterima=VALUES(tanggal_diterima), kelas_awal=VALUES(kelas_awal), no_peserta_ujian=VALUES(no_peserta_ujian), no_ijazah_sebelumnya=VALUES(no_ijazah_sebelumnya)")
            ->execute([$sid, $coreRiwayat['asal_sekolah'], $coreRiwayat['jenjang_sebelumnya'], $coreRiwayat['tahun_masuk'], $coreRiwayat['tanggal_diterima'], $coreRiwayat['kelas_awal'], $coreRiwayat['no_peserta_ujian'], $coreRiwayat['no_ijazah_sebelumnya']]);

        // Simpan Kolom Dinamis / Tambahan
        $stmtC = $pdo->prepare("INSERT INTO siswa_custom_values (siswa_id, field_id, nilai) VALUES (?,?,?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)");
        foreach ($customValues as $fid => $val) {
            $stmtC->execute([$sid, $fid, $val]);
        }

        $pdo->commit();
        set_flash('success', 'Data peserta didik berhasil disimpan.');
        header('Location: ?page=siswa');
        exit;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        set_flash('error', 'Gagal menyimpan: ' . $ex->getMessage());
    }
}

$action = $_GET['action'] ?? 'list';

if ($action === 'add' || $action === 'edit'):
    require_role(['admin_utama', 'admin_lembaga', 'operator']);
    $editId = (int)($_GET['id'] ?? 0);
    $siswaData = [];
    $customMap = [];
    if ($editId > 0) {
        $st = $pdo->prepare("SELECT s.*, o.*, r.*, s.id AS siswa_id, s.tahun_masuk AS s_tahun_masuk, s.tanggal_diterima AS s_tgl_diterima FROM siswa s LEFT JOIN orang_tua o ON s.id=o.siswa_id LEFT JOIN riwayat_pendidikan r ON s.id=r.siswa_id WHERE s.id=? AND s.lembaga_id=?");
        $st->execute([$editId, $lid]);
        $siswaData = $st->fetch() ?: [];
        $cv = $pdo->prepare("SELECT field_id, nilai FROM siswa_custom_values WHERE siswa_id=?");
        $cv->execute([$editId]);
        foreach ($cv->fetchAll() as $c) {
            $customMap[$c['field_id']] = $c['nilai'];
        }
    }
    $selectedJenjang = (int)($_GET['jenjang_id'] ?? ($siswaData['jenjang_id'] ?? ($jenjangList[0]['id'] ?? 0)));
    $fields = get_form_fields($lid, $selectedJenjang ?: null, true);
    $grouped = ['B_Siswa'=>[], 'C_OrangTua'=>[], 'D_Riwayat'=>[], 'E_Tambahan'=>[]];
    foreach ($fields as $f) {
        $grouped[$f['kelompok']][] = $f;
    }
?>
<div class="page-header">
    <div><h1><?= $editId ? 'Edit Peserta Didik' : 'Tambah Peserta Didik Baru' ?></h1><p>Formulir bertahap dinamis menyesuaikan jenjang pendidikan.</p></div>
    <a href="?page=siswa" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Kembali ke Daftar</a>
</div>

<div class="card">
    <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="save_siswa">
        <input type="hidden" name="id" value="<?= $editId ?>">
        <input type="hidden" name="existing_foto" value="<?= e($siswaData['foto'] ?? '') ?>">

        <div class="grid-3" style="margin-bottom:18px;padding-bottom:14px;border-bottom:1px solid var(--border);">
            <div class="form-group">
                <label>Jenjang Pendidikan *</label>
                <select name="jenjang_id" required <?= !$editId ? 'onchange="location.href=\'?page=siswa&action=add&jenjang_id=\'+this.value"' : '' ?>>
                    <?php foreach ($jenjangList as $j): ?>
                        <option value="<?= $j['id'] ?>" <?= $selectedJenjang === (int)$j['id'] ? 'selected' : '' ?>><?= e($j['nama_jenjang']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Kelas / Rombel Saat Ini</label>
                <select name="kelas_id">
                    <option value="">-- Belum Ditentukan --</option>
                    <?php foreach ($kelasList as $k): ?>
                        <option value="<?= $k['id'] ?>" <?= (int)($siswaData['kelas_id'] ?? 0) === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['nama_kelas']) ?> (<?= e($k['tahun_ajaran']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Status Peserta Didik</label>
                <select name="status">
                    <?php foreach (['Aktif','Lulus','Mutasi Keluar','Tidak Aktif'] as $stOpt): ?>
                        <option value="<?= $stOpt ?>" <?= ($siswaData['status'] ?? 'Aktif') === $stOpt ? 'selected' : '' ?>><?= $stOpt ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="tabs">
            <button type="button" class="tab-btn active" data-tab="tabSiswa">1. Identitas Siswa</button>
            <button type="button" class="tab-btn" data-tab="tabOrtu">2. Orang Tua & Wali</button>
            <button type="button" class="tab-btn" data-tab="tabRiwayat">3. Riwayat Pendidikan</button>
            <button type="button" class="tab-btn" data-tab="tabTambahan">4. Data Tambahan & Kustom</button>
        </div>

        <?php
        $tabMap = ['B_Siswa'=>'tabSiswa', 'C_OrangTua'=>'tabOrtu', 'D_Riwayat'=>'tabRiwayat', 'E_Tambahan'=>'tabTambahan'];
        foreach ($tabMap as $grpKey => $tabId):
        ?>
        <div class="tab-pane <?= $tabId === 'tabSiswa' ? 'active' : '' ?>" id="<?= $tabId ?>">
            <div class="grid-2">
            <?php foreach ($grouped[$grpKey] as $f):
                $name = 'f_' . $f['id'];
                $val = (int)$f['is_core'] === 1 ? ($siswaData[$f['field_key']] ?? '') : ($customMap[$f['id']] ?? '');
                if ($f['field_key'] === 'tahun_masuk' && !$val) $val = $siswaData['s_tahun_masuk'] ?? date('Y');
                if ($f['field_key'] === 'tanggal_diterima' && !$val) $val = $siswaData['s_tgl_diterima'] ?? date('Y-m-d');
                $reqAttr = (int)$f['is_required'] === 1 ? 'required' : '';
                $opts = array_filter(array_map('trim', explode(',', (string)$f['field_options'])));
            ?>
                <div class="form-group">
                    <label><?= e($f['field_label']) ?> <?= $reqAttr ? '<span class="req">*</span>' : '' ?></label>
                    <?php if ($f['field_type'] === 'textarea'): ?>
                        <textarea name="<?= $name ?>" rows="2" <?= $reqAttr ?> placeholder="<?= e($f['placeholder']) ?>"><?= e($val) ?></textarea>
                    <?php elseif ($f['field_type'] === 'select'): ?>
                        <select name="<?= $name ?>" <?= $reqAttr ?>>
                            <option value="">-- Pilih --</option>
                            <?php foreach ($opts as $o): ?>
                                <option value="<?= e($o) ?>" <?= $val === $o ? 'selected' : '' ?>><?= e($o) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($f['field_type'] === 'radio'): ?>
                        <div style="display:flex;gap:16px;padding-top:6px;">
                            <?php foreach ($opts as $o): ?>
                                <label style="font-weight:400;display:flex;align-items:center;gap:6px;">
                                    <input type="radio" name="<?= $name ?>" value="<?= e($o) ?>" <?= ($val ?: ($opts[0] ?? '')) === $o ? 'checked' : '' ?> style="width:auto;"> <?= e($o) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php elseif ($f['field_type'] === 'checkbox'):
                        $checkedArr = array_map('trim', explode(',', (string)$val));
                    ?>
                        <div style="display:flex;flex-wrap:wrap;gap:12px;padding-top:6px;">
                            <?php foreach ($opts as $o): ?>
                                <label style="font-weight:400;display:flex;align-items:center;gap:6px;">
                                    <input type="checkbox" name="<?= $name ?>[]" value="<?= e($o) ?>" <?= in_array($o, $checkedArr, true) ? 'checked' : '' ?> style="width:auto;"> <?= e($o) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php elseif ($f['field_type'] === 'file_photo' || $f['field_type'] === 'file_doc'): ?>
                        <input type="hidden" name="existing_<?= $name ?>" value="<?= e($val) ?>">
                        <input type="file" name="<?= $name ?>" accept="<?= $f['field_type'] === 'file_photo' ? 'image/*' : '*' ?>">
                        <?php if ($val): ?>
                            <small>Berkas tersimpan: <a href="file.php?path=<?= urlencode($val) ?>" target="_blank">Lihat Berkas</a></small>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php if ($f['field_key'] === 'nisn'): ?>
                            <input type="text" name="<?= $name ?>" value="<?= e(format_nisn($val) ?? '') ?>" <?= $reqAttr ?>
                                   maxlength="10" inputmode="numeric" placeholder="10 digit NISN (contoh: 0081234567)"
                                   oninput="this.value=this.value.replace(/\D/g,'').slice(0,10)"
                                   onblur="if(this.value.length>0 && this.value.length<10) this.value=this.value.padStart(10,'0')">
                        <?php else: ?>
                            <input type="<?= e($f['field_type']) ?>" name="<?= $name ?>" value="<?= e($val) ?>" <?= $reqAttr ?> placeholder="<?= e($f['placeholder']) ?>">
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <div style="margin-top:20px;padding-top:14px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;gap:10px;">
            <a href="?page=siswa" class="btn btn-outline">Batal</a>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Data Peserta Didik</button>
        </div>
    </form>
</div>

<?php else:
    $q = trim($_GET['q'] ?? '');
    $fJenjang = (int)($_GET['jenjang_id'] ?? 0);
    $fKelas = (int)($_GET['kelas_id'] ?? 0);
    $fTahun = trim($_GET['tahun_masuk'] ?? '');
    $fStatus = trim($_GET['status'] ?? '');

    $sql = "SELECT s.*, j.kode_jenjang, k.nama_kelas FROM siswa s LEFT JOIN jenjang j ON s.jenjang_id=j.id LEFT JOIN kelas k ON s.kelas_id=k.id WHERE s.lembaga_id = ?";
    $params = [$lid];
    if ($q !== '') {
        $sql .= " AND (s.nama_lengkap LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ? OR s.nik LIKE ? OR EXISTS (SELECT 1 FROM siswa_custom_values scv WHERE scv.siswa_id = s.id AND scv.nilai LIKE ?))";
        $like = "%$q%";
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($fJenjang) { $sql .= " AND s.jenjang_id = ?"; $params[] = $fJenjang; }
    if ($fKelas) { $sql .= " AND s.kelas_id = ?"; $params[] = $fKelas; }
    if ($fTahun !== '') { $sql .= " AND s.tahun_masuk = ?"; $params[] = $fTahun; }
    if ($fStatus !== '') { $sql .= " AND s.status = ?"; $params[] = $fStatus; }
    $sql .= " ORDER BY s.id DESC";

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $students = $st->fetchAll();
?>
<div class="page-header">
    <div><h1>Data Peserta Didik</h1><p>Pencarian cepat berdasarkan Nama, NIS, NISN, NIK, Kelas, Jenjang, Tahun Masuk, Status, & Kolom Kustom.</p></div>
    <?php if (has_role(['admin_utama', 'admin_lembaga', 'operator'])): ?>
        <a href="?page=siswa&action=add" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Tambah Siswa</a>
    <?php endif; ?>
</div>

<div class="card">
    <form method="GET" class="filter-bar">
        <input type="hidden" name="page" value="siswa">
        <div class="form-group" style="flex:2;"><label>Cari Siswa (Nama/NIS/NISN/NIK/Kustom)</label><input type="text" name="q" value="<?= e($q) ?>" placeholder="Ketik kata kunci..."></div>
        <div class="form-group"><label>Jenjang</label><select name="jenjang_id"><option value="">Semua</option><?php foreach($jenjangList as $j): ?><option value="<?= $j['id'] ?>" <?= $fJenjang===(int)$j['id']?'selected':'' ?>><?= e($j['nama_jenjang']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Kelas</label><select name="kelas_id"><option value="">Semua</option><?php foreach($kelasList as $k): ?><option value="<?= $k['id'] ?>" <?= $fKelas===(int)$k['id']?'selected':'' ?>><?= e($k['nama_kelas']) ?></option><?php endforeach; ?></select></div>
        <div class="form-group"><label>Thn Masuk</label><input type="text" name="tahun_masuk" value="<?= e($fTahun) ?>" placeholder="2026"></div>
        <div class="form-group"><label>Status</label><select name="status"><option value="">Semua</option><?php foreach(['Aktif','Lulus','Mutasi Keluar','Tidak Aktif'] as $sOpt): ?><option value="<?= $sOpt ?>" <?= $fStatus===$sOpt?'selected':'' ?>><?= $sOpt ?></option><?php endforeach; ?></select></div>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-search"></i> Filter</button>
        <a href="?page=siswa" class="btn btn-outline">Reset</a>
    </form>

    <div class="table-responsive">
        <table class="data-table">
            <thead><tr><th>Foto</th><th>NIS / NISN</th><th>Nama Lengkap</th><th>JK</th><th>Jenjang / Kelas</th><th>Thn Masuk</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                <?php if (!$students): ?>
                    <tr><td colspan="8" class="empty-state"><i class="fa-solid fa-users-slash"></i><p>Belum ada data peserta didik sesuai filter.</p></td></tr>
                <?php else: foreach ($students as $s): ?>
<tr>
                        <td class="text-center">
                            <?php if ($s['foto']): ?>
                                <img src="file.php?path=<?= urlencode($s['foto']) ?>" class="avatar-sm">
                            <?php else: ?>
                                <div class="avatar-sm" style="margin:0 auto;display:flex;align-items:center;justify-content:center;background:var(--primary-soft);color:var(--primary);font-weight:700;"><?= e(mb_substr($s['nama_lengkap'],0,1)) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><strong><?= e($s['nis']) ?></strong><br><small style="color:var(--text-muted)">NISN: <?= e(format_nisn($s['nisn']) ?: '-') ?></small></td>
                        <td><strong><?= e($s['nama_lengkap']) ?></strong><br><small style="color:var(--text-muted)">NIK: <?= e($s['nik'] ?: '-') ?></small></td>
                        <td class="text-center"><?= e($s['jenis_kelamin']) ?></td>
                        <td class="text-center"><span class="badge badge-info"><?= e($s['kode_jenjang']) ?></span> <?= e($s['nama_kelas'] ?: '-') ?></td>
                        <td class="text-center"><?= e($s['tahun_masuk']) ?></td>
                        <td class="text-center"><?= status_badge($s['status']) ?></td>
                        <td class="text-center">
                            <div style="display:flex;gap:5px;flex-wrap:wrap;justify-content:center;">
                                <a href="?page=buku_induk&id=<?= $s['id'] ?>" class="btn btn-success btn-sm" title="Lihat Buku Induk"><i class="fa-solid fa-book"></i></a>
                                <a href="print_buku_induk.php?ids=<?= $s['id'] ?>" target="_blank" class="btn btn-outline btn-sm" title="Cetak Buku Induk"><i class="fa-solid fa-print"></i></a>
                                <?php if (has_role(['admin_utama','admin_lembaga','operator'])): ?>
                                    <a href="?page=siswa&action=edit&id=<?= $s['id'] ?>" class="btn btn-primary btn-sm" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <form method="POST" data-confirm="Hapus permanen data siswa <?= e($s['nama_lengkap']) ?>?">
                                        <?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <button class="btn btn-danger btn-sm" title="Hapus"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>