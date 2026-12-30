<?php
$pdo = db();
$lid = active_lembaga_id();

$pdo->exec("CREATE TABLE IF NOT EXISTS `siswa_penilaian_induk` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `siswa_id` INT NOT NULL UNIQUE,
  `data_json` LONGTEXT,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB");

$pdo->exec("CREATE TABLE IF NOT EXISTS `mata_pelajaran` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `lembaga_id` INT NOT NULL,
  `jenjang_id` INT DEFAULT NULL,
  `kelompok` ENUM('A_Umum','B_Pilihan','C_Mulok') NOT NULL DEFAULT 'A_Umum',
  `nama_mapel` VARCHAR(150) NOT NULL,
  `hanya_tingkat_awal` TINYINT(1) DEFAULT 0,
  `ada_x` TINYINT(1) NOT NULL DEFAULT 1,
  `ada_xi` TINYINT(1) NOT NULL DEFAULT 1,
  `ada_xii` TINYINT(1) NOT NULL DEFAULT 1,
  `urutan` INT DEFAULT 1,
  `is_active` TINYINT(1) DEFAULT 1
) ENGINE=InnoDB");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'save_nilai_induk') {
    verify_csrf();
    require_role(['admin_utama', 'admin_lembaga', 'operator']);
    $sidPost = (int)$_POST['siswa_id'];
    $payload = [
        'umum' => $_POST['umum'] ?? [],
        'pilihan' => $_POST['pilihan'] ?? [],
        'mulok' => $_POST['mulok'] ?? [],
        'ekskul' => $_POST['ekskul'] ?? [],
        'absensi' => $_POST['absensi'] ?? [],
    ];
    $pdo->prepare("INSERT INTO siswa_penilaian_induk (siswa_id, data_json) VALUES (?, ?) ON DUPLICATE KEY UPDATE data_json = VALUES(data_json)")
        ->execute([$sidPost, json_encode($payload, JSON_UNESCAPED_UNICODE)]);
    log_aktivitas('SAVE_NILAI_INDUK', 'Buku Induk Siswa', "Simpan nilai rapor & absensi Siswa ID: $sidPost");
    set_flash('success', 'Data penilaian hasil belajar, ekskul, dan ketidakhadiran berhasil disimpan.');
    header('Location: ?page=buku_induk&id=' . $sidPost);
    exit;
}

$sid = (int)($_GET['id'] ?? 0);
$allStmt = $pdo->prepare("SELECT id, nis, nama_lengkap, status FROM siswa WHERE lembaga_id = ? ORDER BY nama_lengkap ASC");
$allStmt->execute([$lid]);
$siswaSelector = $allStmt->fetchAll();

if (!$sid && $siswaSelector) $sid = (int)$siswaSelector[0]['id'];

$detail = null;
if ($sid) {
    $st = $pdo->prepare("SELECT s.*, j.nama_jenjang, k.nama_kelas, l.nama_lembaga, l.npsn_nsm, o.*, r.*
                         FROM siswa s
                         LEFT JOIN lembaga l ON s.lembaga_id = l.id
                         LEFT JOIN jenjang j ON s.jenjang_id = j.id
                         LEFT JOIN kelas k ON s.kelas_id = k.id
                         LEFT JOIN orang_tua o ON s.id = o.siswa_id
                         LEFT JOIN riwayat_pendidikan r ON s.id = r.siswa_id
                         WHERE s.id = ? AND s.lembaga_id = ?");
    $st->execute([$sid, $lid]);
    $detail = $st->fetch();
}
?>
<div class="page-header">
    <div><h1>Buku Induk Siswa</h1><p>Profil lengkap register induk peserta didik, nilai rapor hasil belajar, riwayat kelas, dan cetak resmi.</p></div>
    <?php if ($detail): ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <?php if (has_role(['admin_utama','admin_lembaga','operator'])): ?>
                <button type="button" class="btn btn-warning" onclick="document.getElementById('modalNilaiInduk').classList.add('open')"><i class="fa-solid fa-table-list"></i> Input Nilai & Absensi</button>
                <a href="?page=siswa&action=edit&id=<?= $sid ?>" class="btn btn-primary"><i class="fa-solid fa-pen"></i> Edit Biodata</a>
            <?php endif; ?>
            <a href="print_buku_induk.php?ids=<?= $sid ?>" target="_blank" class="btn btn-success"><i class="fa-solid fa-print"></i> Cetak / PDF Resmi</a>
        </div>
    <?php endif; ?>
</div>

<div class="card">
    <form method="GET" class="filter-bar">
        <input type="hidden" name="page" value="buku_induk">
        <div class="form-group" style="max-width:460px;">
            <label>Pilih Peserta Didik</label>
            <select name="id" onchange="this.form.submit()">
                <?php foreach ($siswaSelector as $ss): ?>
                    <option value="<?= $ss['id'] ?>" <?= (int)$ss['id'] === $sid ? 'selected' : '' ?>><?= e($ss['nis']) ?> - <?= e($ss['nama_lengkap']) ?> (<?= e($ss['status']) ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>

<?php if (!$detail): ?>
    <div class="empty-state"><i class="fa-solid fa-book"></i><p>Belum ada data siswa yang dapat ditampilkan.</p></div>
<?php else:
    $fields = get_form_fields($lid, (int)$detail['jenjang_id'], true);
    $cv = $pdo->prepare("SELECT field_id, nilai FROM siswa_custom_values WHERE siswa_id = ?");
    $cv->execute([$sid]);
    $customMap = [];
    foreach ($cv->fetchAll() as $c) $customMap[$c['field_id']] = $c['nilai'];

    $rk = $pdo->prepare("SELECT * FROM riwayat_kelas WHERE siswa_id = ? ORDER BY tanggal_perubahan ASC, id ASC");
    $rk->execute([$sid]);
    $riwayatKelas = $rk->fetchAll();

    $mut = $pdo->prepare("SELECT * FROM mutasi WHERE siswa_id = ?");
    $mut->execute([$sid]);
    $mutasiList = $mut->fetchAll();

    $lul = $pdo->prepare("SELECT * FROM kelulusan WHERE siswa_id = ?");
    $lul->execute([$sid]);
    $lulusData = $lul->fetch();

    $nRow = $pdo->query("SELECT data_json FROM siswa_penilaian_induk WHERE siswa_id = $sid")->fetchColumn();
    $nData = $nRow ? (json_decode($nRow, true) ?: []) : [];

    $mpStmt = $pdo->prepare("SELECT * FROM mata_pelajaran WHERE lembaga_id = ? AND is_active = 1 AND (jenjang_id IS NULL OR jenjang_id = ?) ORDER BY urutan ASC, id ASC");
    $mpStmt->execute([$lid, (int)$detail['jenjang_id']]);
    $allMapel = $mpStmt->fetchAll();
    $mUmum = array_values(array_filter($allMapel, fn($m) => $m['kelompok'] === 'A_Umum'));
    $mPilihan = array_values(array_filter($allMapel, fn($m) => $m['kelompok'] === 'B_Pilihan'));
    $mMulok = array_values(array_filter($allMapel, fn($m) => $m['kelompok'] === 'C_Mulok'));
?>
    <div style="display:flex;gap:20px;align-items:center;padding:16px;border:1px solid var(--border);border-radius:12px;margin-bottom:20px;flex-wrap:wrap;">
        <?php if ($detail['foto']): ?>
            <img src="file.php?path=<?= urlencode($detail['foto']) ?>" style="width:96px;height:120px;object-fit:cover;border-radius:10px;border:2px solid var(--primary);">
        <?php else: ?>
            <div style="width:96px;height:120px;border-radius:10px;background:var(--primary-soft);display:flex;align-items:center;justify-content:center;font-size:32px;color:var(--primary);"><i class="fa-solid fa-user"></i></div>
        <?php endif; ?>
        <div>
            <h2 style="margin-bottom:4px;"><?= e($detail['nama_lengkap']) ?></h2>
            <p style="color:var(--text-muted);">NIS: <strong><?= e($detail['nis']) ?></strong> | NISN: <strong><?= e(format_nisn($detail['nisn']) ?: '-') ?></strong> | <?= status_badge($detail['status']) ?></p>
            <p style="margin-top:6px;"><span class="badge badge-info"><?= e($detail['nama_jenjang']) ?></span> Kelas: <strong><?= e($detail['nama_kelas'] ?: '-') ?></strong> | Tahun Masuk: <strong><?= e($detail['tahun_masuk']) ?></strong></p>
        </div>
    </div>

    <div class="grid-2">
        <?php
        $groups = ['B_Siswa'=>'B. Identitas Peserta Didik', 'C_OrangTua'=>'C. Data Orang Tua & Wali', 'D_Riwayat'=>'D. Riwayat Pendidikan Awal', 'E_Tambahan'=>'E. Data Tambahan & Kustom'];
        foreach ($groups as $gKey => $gTitle):
        ?>
        <div class="card" style="margin-bottom:0;">
            <div class="card-header"><div class="card-title"><?= $gTitle ?></div></div>
            <table class="data-table">
                <tbody>
                <?php foreach ($fields as $f): if ($f['kelompok'] !== $gKey) continue;
                    $val = (int)$f['is_core'] === 1 ? ($detail[$f['field_key']] ?? '') : ($customMap[$f['id']] ?? '');
                    if ($f['field_key'] === 'nisn') $val = format_nisn($val) ?: '';
                ?>
                    <tr>
                        <th style="width:42%;"><?= e($f['field_label']) ?></th>
                        <td>
                            <?php if (($f['field_type']==='file_photo' || $f['field_type']==='file_doc') && $val): ?>
                                <a href="file.php?path=<?= urlencode($val) ?>" target="_blank" class="btn btn-outline btn-sm">Lihat Dokumen</a>
                            <?php else: ?>
                                <?= e($val ?: '-') ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="card" style="margin-top:20px;">
        <div class="card-header"><div class="card-title">Riwayat Kenaikan / Pindah Kelas, Mutasi & Kelulusan</div></div>
        <table class="data-table">
            <thead><tr><th>Tanggal</th><th>Jenis</th><th>Kelas / Tujuan</th><th>Tahun Ajaran</th><th>Keterangan</th></tr></thead>
            <tbody>
                <?php foreach ($riwayatKelas as $r): ?>
                    <tr><td><?= e($r['tanggal_perubahan']) ?></td><td><span class="badge badge-info"><?= e($r['jenis_perubahan']) ?></span></td><td><?= e($r['nama_kelas_tujuan']) ?></td><td><?= e($r['tahun_ajaran']) ?></td><td><?= e($r['keterangan']) ?></td></tr>
                <?php endforeach; ?>
                <?php foreach ($mutasiList as $m): ?>
                    <tr><td><?= e($m['tanggal_mutasi']) ?></td><td><span class="badge badge-warning"><?= e($m['jenis_mutasi']) ?></span></td><td><?= e($m['sekolah_asal_tujuan']) ?></td><td>-</td><td>No Surat: <?= e($m['no_surat']) ?> - <?= e($m['alasan']) ?></td></tr>
                <?php endforeach; ?>
                <?php if ($lulusData): ?>
                    <tr><td><?= e($lulusData['tanggal_lulus']) ?></td><td><span class="badge badge-success">Lulus</span></td><td>Melanjutkan: <?= e($lulusData['melanjutkan_ke']) ?></td><td><?= e($lulusData['tahun_lulus']) ?></td><td>No Ijazah: <?= e($lulusData['no_ijazah']) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

<div class="modal-backdrop" id="modalNilaiInduk" style="align-items:flex-start;padding-top:24px;overflow-y:auto;" onclick="if(event.target===this) this.classList.remove('open')">
        <div class="modal-box" style="max-width:980px;margin-top:0;">
            <div class="modal-header">
                <h3>Input Nilai Hasil Belajar, Ekskul & Ketidakhadiran — <?= e($detail['nama_lengkap']) ?></h3>
                <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modalNilaiInduk').classList.remove('open')">Tutup</button>
            </div>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="act" value="save_nilai_induk">
                <input type="hidden" name="siswa_id" value="<?= $sid ?>">

                <div class="table-responsive" style="margin-bottom:16px;">
                    <table class="data-table">
                        <thead>
                            <tr><th>No</th><th>Mata Pelajaran</th><th>X Ganjil</th><th>X Genap</th><th>XI Ganjil</th><th>XI Genap</th><th>XII Ganjil</th><th>XII Genap</th><th>Ijazah</th></tr>
                        </thead>
                        <tbody>
                            <tr><td colspan="9"><strong>A. Mata Pelajaran Umum</strong></td></tr>
                            <?php foreach ($mUmum as $idxM => $m):
                                $no = $idxM + 1; $mid = (int)$m['id'];
                                $v = $nData['umum'][$mid] ?? ($nData['umum'][$no] ?? []);
                                $slots = [['x1',(int)($m['ada_x']??1)],['x2',(int)($m['ada_x']??1)],['xi1',(int)($m['ada_xi']??1)],['xi2',(int)($m['ada_xi']??1)],['xii1',(int)($m['ada_xii']??1)],['xii2',(int)($m['ada_xii']??1)]];
                            ?>
                            <tr>
                                <td><?= $no ?></td>
                                <td><strong><?= e($m['nama_mapel']) ?></strong></td>
                                <?php foreach ($slots as [$sem, $ok]): ?>
                                    <td><?= $ok ? '<input type="text" name="umum['.$mid.']['.$sem.']" value="'.e($v[$sem] ?? '').'" style="width:58px;padding:4px 6px;text-align:center;">' : '<span style="display:block;text-align:center;color:var(--text-muted);">—</span>' ?></td>
                                <?php endforeach; ?>
                                <td><input type="text" name="umum[<?= $mid ?>][ijz]" value="<?= e($v['ijz'] ?? '') ?>" style="width:58px;padding:4px 6px;text-align:center;"></td>
                            </tr>
                            <?php endforeach; ?>

                            <tr><td colspan="9"><strong>B. Mata Pelajaran Pilihan</strong></td></tr>
                            <?php foreach ($mPilihan as $idxM => $m):
                                $no = $idxM + 1; $mid = (int)$m['id'];
                                $pv = $nData['pilihan'][$mid] ?? ($nData['pilihan'][$no] ?? []);
                                $defN = str_starts_with($m['nama_mapel'], 'Slot ') ? '' : $m['nama_mapel'];
                                $slots = [['x1',(int)($m['ada_x']??0)],['x2',(int)($m['ada_x']??0)],['xi1',(int)($m['ada_xi']??1)],['xi2',(int)($m['ada_xi']??1)],['xii1',(int)($m['ada_xii']??1)],['xii2',(int)($m['ada_xii']??1)]];
                            ?>
                            <tr>
                                <td><?= $no ?></td>
                                <td><input type="text" name="pilihan[<?= $mid ?>][nama]" value="<?= e($pv['nama'] ?? $defN) ?>" placeholder="Nama Mapel Pilihan <?= $no ?>" style="padding:4px 8px;"></td>
                                <?php foreach ($slots as [$sem, $ok]): ?>
                                    <td><?= $ok ? '<input type="text" name="pilihan['.$mid.']['.$sem.']" value="'.e($pv[$sem] ?? '').'" style="width:58px;padding:4px 6px;text-align:center;">' : '<span style="display:block;text-align:center;color:var(--text-muted);">—</span>' ?></td>
                                <?php endforeach; ?>
                                <td><input type="text" name="pilihan[<?= $mid ?>][ijz]" value="<?= e($pv['ijz'] ?? '') ?>" style="width:58px;padding:4px 6px;text-align:center;"></td>
                            </tr>
                            <?php endforeach; ?>

                            <tr><td colspan="9"><strong>C. Muatan Lokal</strong></td></tr>
                            <?php foreach ($mMulok as $idxM => $m):
                                $no = $idxM + 1; $mid = (int)$m['id'];
                                $mv = $nData['mulok'][$mid] ?? ($nData['mulok'][$no] ?? []);
                                $defN = str_starts_with($m['nama_mapel'], 'Slot ') ? '' : $m['nama_mapel'];
                                $slots = [['x1',(int)($m['ada_x']??1)],['x2',(int)($m['ada_x']??1)],['xi1',(int)($m['ada_xi']??1)],['xi2',(int)($m['ada_xi']??1)],['xii1',(int)($m['ada_xii']??1)],['xii2',(int)($m['ada_xii']??1)]];
                            ?>
                            <tr>
                                <td><?= $no ?></td>
                                <td><input type="text" name="mulok[<?= $mid ?>][nama]" value="<?= e($mv['nama'] ?? $defN) ?>" placeholder="Nama Muatan Lokal <?= $no ?>" style="padding:4px 8px;"></td>
                                <?php foreach ($slots as [$sem, $ok]): ?>
                                    <td><?= $ok ? '<input type="text" name="mulok['.$mid.']['.$sem.']" value="'.e($mv[$sem] ?? '').'" style="width:58px;padding:4px 6px;text-align:center;">' : '<span style="display:block;text-align:center;color:var(--text-muted);">—</span>' ?></td>
                                <?php endforeach; ?>
                                <td><input type="text" name="mulok[<?= $mid ?>][ijz]" value="<?= e($mv['ijz'] ?? '') ?>" style="width:58px;padding:4px 6px;text-align:center;"></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="grid-2">
                    <div>
                        <h4 style="margin-bottom:8px;">Kegiatan Ekstrakurikuler</h4>
                        <table class="data-table">
                            <thead><tr><th>No</th><th>Nama Ekskul</th><th>Kls X</th><th>Kls XI</th><th>Kls XII</th></tr></thead>
                            <tbody>
                                <?php for ($i=1; $i<=4; $i++): $ek = $nData['ekskul'][$i] ?? []; ?>
                                <tr>
                                    <td><?= $i ?></td>
                                    <td><input type="text" name="ekskul[<?= $i ?>][nama]" value="<?= e($ek['nama'] ?? '') ?>" placeholder="Nama Ekskul" style="padding:4px 6px;"></td>
                                    <td><input type="text" name="ekskul[<?= $i ?>][x]" value="<?= e($ek['x'] ?? '') ?>" style="width:52px;padding:4px;text-align:center;"></td>
                                    <td><input type="text" name="ekskul[<?= $i ?>][xi]" value="<?= e($ek['xi'] ?? '') ?>" style="width:52px;padding:4px;text-align:center;"></td>
                                    <td><input type="text" name="ekskul[<?= $i ?>][xii]" value="<?= e($ek['xii'] ?? '') ?>" style="width:52px;padding:4px;text-align:center;"></td>
                                </tr>
                                <?php endfor; ?>
                            </tbody>
                        </table>
                    </div>
                    <div>
                        <h4 style="margin-bottom:8px;">Ketidakhadiran (Hari)</h4>
                        <table class="data-table">
                            <thead><tr><th>Jenis</th><th>X1</th><th>X2</th><th>XI1</th><th>XI2</th><th>XII1</th><th>XII2</th></tr></thead>
                            <tbody>
                                <?php foreach (['Sakit','Izin','Alpa'] as $abs): $ab = $nData['absensi'][$abs] ?? []; ?>
                                <tr>
                                    <td><strong><?= $abs ?></strong></td>
                                    <?php foreach (['x1','x2','xi1','xi2','xii1','xii2'] as $sem): ?>
                                        <td><input type="text" name="absensi[<?= $abs ?>][<?= $sem ?>]" value="<?= e($ab[$sem] ?? '') ?>" style="width:42px;padding:4px;text-align:center;"></td>
                                    <?php endforeach; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div style="margin-top:16px;text-align:right;">
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Nilai & Absensi</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
</div>