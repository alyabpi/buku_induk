<?php
$pdo = db();
$lid = active_lembaga_id();

$pdo->exec("CREATE TABLE IF NOT EXISTS `mata_pelajaran` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `lembaga_id` INT NOT NULL,
  `jenjang_id` INT DEFAULT NULL,
  `kelompok` ENUM('A_Umum','B_Pilihan','C_Mulok') NOT NULL DEFAULT 'A_Umum',
  `nama_mapel` VARCHAR(150) NOT NULL,
  `kode_leger` VARCHAR(40) DEFAULT NULL,
  `hanya_tingkat_awal` TINYINT(1) DEFAULT 0,
  `ada_x` TINYINT(1) NOT NULL DEFAULT 1,
  `ada_xi` TINYINT(1) NOT NULL DEFAULT 1,
  `ada_xii` TINYINT(1) NOT NULL DEFAULT 1,
  `target_xi` VARCHAR(255) DEFAULT 'Umum',
  `target_xii` VARCHAR(255) DEFAULT 'Umum',
  `urutan` INT DEFAULT 1,
  `is_active` TINYINT(1) DEFAULT 1
) ENGINE=InnoDB");

if (!$pdo->query("SHOW COLUMNS FROM `mata_pelajaran` LIKE 'kode_leger'")->fetch()) {
    $pdo->exec("ALTER TABLE `mata_pelajaran` ADD COLUMN `kode_leger` VARCHAR(40) DEFAULT NULL AFTER `nama_mapel`");
}

if (!$pdo->query("SHOW COLUMNS FROM `mata_pelajaran` LIKE 'ada_x'")->fetch()) {
    $pdo->exec("ALTER TABLE `mata_pelajaran`
        ADD COLUMN `ada_x` TINYINT(1) NOT NULL DEFAULT 1 AFTER `hanya_tingkat_awal`,
        ADD COLUMN `ada_xi` TINYINT(1) NOT NULL DEFAULT 1 AFTER `ada_x`,
        ADD COLUMN `ada_xii` TINYINT(1) NOT NULL DEFAULT 1 AFTER `ada_xi`");
    $pdo->exec("UPDATE `mata_pelajaran` SET ada_xi = 0, ada_xii = 0 WHERE hanya_tingkat_awal = 1");
    $pdo->exec("UPDATE `mata_pelajaran` SET ada_x = 0 WHERE kelompok = 'B_Pilihan'");
    $pdo->exec("UPDATE `mata_pelajaran` SET ada_x = 0, ada_xi = 1, ada_xii = 1 WHERE LOWER(nama_mapel) LIKE '%seni budaya%'");
}

if (!$pdo->query("SHOW COLUMNS FROM `mata_pelajaran` LIKE 'target_xi'")->fetch()) {
    $pdo->exec("ALTER TABLE `mata_pelajaran`
        ADD COLUMN `target_xi` VARCHAR(255) DEFAULT 'Umum' AFTER `ada_xii`,
        ADD COLUMN `target_xii` VARCHAR(255) DEFAULT 'Umum' AFTER `target_xi`");
    $pdo->exec("UPDATE `mata_pelajaran` SET target_xi = IF(ada_xi = 1, 'Umum', ''), target_xii = IF(ada_xii = 1, 'Umum', '')");
}

$defaultCodes = [
    "al qur'an hadits" => 'QH', 'akidah akhlak' => 'AA', 'fikih' => 'FIK',
    'sejarah kebudayaan islam' => 'SKI', 'bahasa arab' => 'BAR', 'pendidikan pancasila' => 'PP',
    'bahasa indonesia' => 'BINDO', 'matematika' => 'MTK', 'ilmu pengetahuan alam' => 'IPAT',
    'ilmu pengetahuan sosial' => 'IPST', 'bahasa inggris' => 'BING', 'penjaskes' => 'PJOK',
    'sejarah' => 'SEJ', 'seni budaya' => 'SB', 'prakarya' => 'PRAUM'
];
$existingM = $pdo->query("SELECT id, nama_mapel, kode_leger FROM mata_pelajaran WHERE lembaga_id = $lid")->fetchAll();
foreach ($existingM as $em) {
    if (empty($em['kode_leger'])) {
        $low = strtolower($em['nama_mapel']);
        foreach ($defaultCodes as $needle => $codeVal) {
            if (str_contains($low, $needle)) {
                $pdo->prepare("UPDATE mata_pelajaran SET kode_leger = ? WHERE id = ?")->execute([$codeVal, $em['id']]);
                break;
            }
        }
    }
}

$pdo->exec("CREATE TABLE IF NOT EXISTS `siswa_penilaian_induk` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `siswa_id` INT NOT NULL UNIQUE,
  `data_json` LONGTEXT,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB");

$cntMapel = (int)$pdo->query("SELECT COUNT(*) FROM mata_pelajaran WHERE lembaga_id = $lid")->fetchColumn();
if ($cntMapel === 0) {
    $defaults = [
        ['A_Umum', "Al Qur'an Hadits", 'QH', 1, 1, 1, 'Umum', 'Umum', 1],
        ['A_Umum', 'Akidah Akhlak', 'AA', 1, 1, 1, 'Umum', 'Umum', 2],
        ['A_Umum', 'Fikih', 'FIK', 1, 1, 1, 'Umum', 'Umum', 3],
        ['A_Umum', 'Sejarah Kebudayaan Islam', 'SKI', 1, 1, 1, 'Umum', 'Umum', 4],
        ['A_Umum', 'Bahasa Arab', 'BAR', 1, 1, 1, 'Umum', 'Umum', 5],
        ['A_Umum', 'Pendidikan Pancasila', 'PP', 1, 1, 1, 'Umum', 'Umum', 6],
        ['A_Umum', 'Bahasa Indonesia', 'BINDO', 1, 1, 1, 'Umum', 'Umum', 7],
        ['A_Umum', 'Matematika', 'MTK', 1, 1, 1, 'Umum', 'Umum', 8],
        ['A_Umum', 'Ilmu Pengetahuan Alam (IPA)', 'IPAT', 1, 0, 0, '', '', 9],
        ['A_Umum', 'Ilmu Pengetahuan Sosial (IPS)', 'IPST', 1, 0, 0, '', '', 10],
        ['A_Umum', 'Bahasa Inggris', 'BING', 1, 1, 1, 'Umum', 'Umum', 11],
        ['A_Umum', 'Penjaskes', 'PJOK', 1, 1, 1, 'Umum', 'Umum', 12],
        ['A_Umum', 'Sejarah', 'SEJ', 1, 1, 1, 'Umum', 'Umum', 13],
        ['A_Umum', 'Seni Budaya', 'SB', 0, 1, 1, 'Umum', 'Umum', 14],
        ['A_Umum', 'Prakarya dan Kewirausahaan', 'PRAUM', 1, 1, 1, 'Umum', 'Umum', 15],
        ['B_Pilihan', 'Slot Mapel Pilihan 1', null, 0, 1, 1, 'Umum', 'Umum', 1],
        ['B_Pilihan', 'Slot Mapel Pilihan 2', null, 0, 1, 1, 'Umum', 'Umum', 2],
        ['B_Pilihan', 'Slot Mapel Pilihan 3', null, 0, 1, 1, 'Umum', 'Umum', 3],
        ['B_Pilihan', 'Slot Mapel Pilihan 4', null, 0, 1, 1, 'Umum', 'Umum', 4],
        ['B_Pilihan', 'Slot Mapel Pilihan 5', null, 0, 1, 1, 'Umum', 'Umum', 5],
        ['C_Mulok', 'Slot Muatan Lokal 1', null, 1, 1, 1, 'Umum', 'Umum', 1],
        ['C_Mulok', 'Slot Muatan Lokal 2', null, 1, 1, 1, 'Umum', 'Umum', 2],
    ];
    $insM = $pdo->prepare("INSERT INTO mata_pelajaran (lembaga_id, jenjang_id, kelompok, nama_mapel, kode_leger, hanya_tingkat_awal, ada_x, ada_xi, ada_xii, target_xi, target_xii, urutan, is_active) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
    foreach ($defaults as $d) {
        $hanyaX = ($d[3] === 1 && $d[4] === 0 && $d[5] === 0) ? 1 : 0;
        $insM->execute([$lid, $d[0], $d[1], $d[2], $hanyaX, $d[3], $d[4], $d[5], $d[6], $d[7], $d[8]]);
    }
}

if (!function_exists('norm_kelas_name')) {
    function norm_kelas_name(string $s): string {
        return preg_replace('/[\s\-]+/', '-', strtoupper(trim($s)));
    }
}

if (!function_exists('mapel_match_target')) {
    function mapel_match_target(?string $targetStr, array $studentClassNorms): bool {
        $targetStr = trim((string)$targetStr);
        if ($targetStr === '') return false;
        if (strcasecmp($targetStr, 'Umum') === 0) return true;
        $parts = array_filter(array_map('trim', explode(',', $targetStr)));
        if (in_array('Umum', $parts, true)) return true;
        foreach ($parts as $p) {
            if (in_array(norm_kelas_name($p), $studentClassNorms, true)) return true;
        }
        return false;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $act = $_POST['act'] ?? '';

    if ($act === 'save_nilai') {
        require_role(['admin_utama', 'admin_lembaga', 'operator']);
        $sid = (int)$_POST['siswa_id'];
        $payload = [
            'umum' => $_POST['umum'] ?? [],
            'pilihan' => $_POST['pilihan'] ?? [],
            'mulok' => $_POST['mulok'] ?? [],
            'ekskul' => $_POST['ekskul'] ?? [],
            'absensi' => $_POST['absensi'] ?? [],
        ];
        $pdo->prepare("INSERT INTO siswa_penilaian_induk (siswa_id, data_json) VALUES (?, ?) ON DUPLICATE KEY UPDATE data_json = VALUES(data_json)")
            ->execute([$sid, json_encode($payload, JSON_UNESCAPED_UNICODE)]);
        log_aktivitas('SAVE_NILAI', 'Nilai & Mapel', "Simpan nilai Siswa ID: $sid");
        set_flash('success', 'Nilai rapor, ekstrakurikuler, dan ketidakhadiran berhasil disimpan.');
        header('Location: ?page=nilai_mapel&tab=nilai&kelas_id=' . (int)($_POST['filter_kelas'] ?? 0) . '&siswa_id=' . $sid);
        exit;
    }

    if ($act === 'move_semester') {
        require_role(['admin_utama', 'admin_lembaga', 'operator']);
        $fromSem = $_POST['from_sem'] ?? '';
        $toSem = $_POST['to_sem'] ?? '';
        $targetKelas = (int)($_POST['move_kelas_id'] ?? 0);
        $clearSource = isset($_POST['clear_source']);
        $validSems = ['x1','x2','xi1','xi2','xii1','xii2','ijz'];

        if (!in_array($fromSem, $validSems, true) || !in_array($toSem, $validSems, true) || $fromSem === $toSem) {
            set_flash('error', 'Semester asal dan semester tujuan harus valid dan tidak boleh sama.');
        } else {
            $sqlMv = "SELECT p.siswa_id, p.data_json FROM siswa_penilaian_induk p JOIN siswa s ON p.siswa_id = s.id WHERE s.lembaga_id = ?";
            $prmMv = [$lid];
            if ($targetKelas > 0) {
                $sqlMv .= " AND s.kelas_id = ?";
                $prmMv[] = $targetKelas;
            }
            $stMv = $pdo->prepare($sqlMv);
            $stMv->execute($prmMv);
            $updMv = $pdo->prepare("UPDATE siswa_penilaian_induk SET data_json = ? WHERE siswa_id = ?");
            $moved = 0;

            foreach ($stMv->fetchAll() as $row) {
                $data = json_decode((string)$row['data_json'], true);
                if (!is_array($data)) continue;
                $changed = false;
                foreach (['umum', 'pilihan', 'mulok', 'absensi'] as $grp) {
                    if (empty($data[$grp]) || !is_array($data[$grp])) continue;
                    foreach ($data[$grp] as $itemId => &$semArr) {
                        if (is_array($semArr) && isset($semArr[$fromSem]) && trim((string)$semArr[$fromSem]) !== '') {
                            $semArr[$toSem] = $semArr[$fromSem];
                            if ($clearSource) {
                                unset($semArr[$fromSem]);
                            }
                            $changed = true;
                        }
                    }
                    unset($semArr);
                }
                if ($changed) {
                    $updMv->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $row['siswa_id']]);
                    $moved++;
                }
            }
            log_aktivitas('MOVE_SEMESTER', 'Nilai & Mapel', "Pindah nilai $fromSem -> $toSem ($moved siswa)");
            set_flash('success', "Berhasil memindahkan nilai dari $fromSem ke $toSem untuk $moved siswa.");
        }
        header('Location: ?page=nilai_mapel&tab=nilai');
        exit;
    }

    if ($act === 'save_mapel') {
        require_role(['admin_utama', 'admin_lembaga']);
        $mid = (int)($_POST['id'] ?? 0);
        $jenjangId = !empty($_POST['jenjang_id']) ? (int)$_POST['jenjang_id'] : null;
        $kelompok = $_POST['kelompok'];
        $nama = trim($_POST['nama_mapel']);
        $kodeLeger = strtoupper(trim((string)($_POST['kode_leger'] ?? ''))) ?: null;
        $adaX = isset($_POST['ada_x']) ? 1 : 0;

        $arrXI = $_POST['target_xi'] ?? [];
        if (in_array('Umum', $arrXI, true)) $targetXI = 'Umum';
        else $targetXI = implode(',', array_filter(array_map('trim', $arrXI)));

        $arrXII = $_POST['target_xii'] ?? [];
        if (in_array('Umum', $arrXII, true)) $targetXII = 'Umum';
        else $targetXII = implode(',', array_filter(array_map('trim', $arrXII)));

        $adaXI = $targetXI !== '' ? 1 : 0;
        $adaXII = $targetXII !== '' ? 1 : 0;
        $hanyaX = ($adaX && !$adaXI && !$adaXII) ? 1 : 0;
        $urutan = (int)$_POST['urutan'];
        $active = isset($_POST['is_active']) ? 1 : 0;

        if ($mid > 0) {
            $pdo->prepare("UPDATE mata_pelajaran SET jenjang_id=?, kelompok=?, nama_mapel=?, kode_leger=?, hanya_tingkat_awal=?, ada_x=?, ada_xi=?, ada_xii=?, target_xi=?, target_xii=?, urutan=?, is_active=? WHERE id=? AND lembaga_id=?")
                ->execute([$jenjangId, $kelompok, $nama, $kodeLeger, $hanyaX, $adaX, $adaXI, $adaXII, $targetXI, $targetXII, $urutan, $active, $mid, $lid]);
            set_flash('success', "Mata pelajaran '$nama' berhasil diperbarui.");
        } else {
            $pdo->prepare("INSERT INTO mata_pelajaran (lembaga_id, jenjang_id, kelompok, nama_mapel, kode_leger, hanya_tingkat_awal, ada_x, ada_xi, ada_xii, target_xi, target_xii, urutan, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)")
                ->execute([$lid, $jenjangId, $kelompok, $nama, $kodeLeger, $hanyaX, $adaX, $adaXI, $adaXII, $targetXI, $targetXII, $urutan, $active]);
            set_flash('success', "Mata pelajaran '$nama' berhasil ditambahkan.");
        }
        log_aktivitas('SAVE_MAPEL', 'Format Mata Pelajaran', $nama);
        header('Location: ?page=nilai_mapel&tab=mapel');
        exit;
    }

    if ($act === 'delete_mapel') {
        require_role(['admin_utama', 'admin_lembaga']);
        $mid = (int)$_POST['id'];
        $pdo->prepare("DELETE FROM mata_pelajaran WHERE id=? AND lembaga_id=?")->execute([$mid, $lid]);
        set_flash('success', 'Mata pelajaran berhasil dihapus.');
        header('Location: ?page=nilai_mapel&tab=mapel');
        exit;
    }
}

$activeTab = $_GET['tab'] ?? 'nilai';
if (!in_array($activeTab, ['nilai', 'mapel', 'rekap'], true)) $activeTab = 'nilai';

$jenjangList = $pdo->query("SELECT * FROM jenjang WHERE lembaga_id = $lid")->fetchAll();
$kelasList = $pdo->query("SELECT * FROM kelas WHERE lembaga_id = $lid ORDER BY tingkat, nama_kelas")->fetchAll();

$fKelas = (int)($_GET['kelas_id'] ?? 0);
$sqlS = "SELECT s.id, s.nis, s.nama_lengkap, s.jenjang_id, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON s.kelas_id = k.id WHERE s.lembaga_id = $lid";
if ($fKelas) $sqlS .= " AND s.kelas_id = $fKelas";
$sqlS .= " ORDER BY s.nama_lengkap ASC";
$siswaList = $pdo->query($sqlS)->fetchAll();

$sid = (int)($_GET['siswa_id'] ?? ($siswaList[0]['id'] ?? 0));
$selectedSiswa = null;
foreach ($siswaList as $ss) {
    if ((int)$ss['id'] === $sid) $selectedSiswa = $ss;
}

$mapelAll = $pdo->query("SELECT m.*, j.nama_jenjang FROM mata_pelajaran m LEFT JOIN jenjang j ON m.jenjang_id=j.id WHERE m.lembaga_id=$lid ORDER BY m.kelompok ASC, m.urutan ASC, m.id ASC")->fetchAll();
$mapelById = [];
foreach ($mapelAll as $m) $mapelById[(int)$m['id']] = $m;

$opsiXI = ['Umum', 'XI-1', 'XI-2', 'XI-3', 'XI-4', 'XI-5', 'XI-6', 'XI-7', 'XI-8'];
$opsiXII = ['Umum', 'XII-1', 'XII-2', 'XII-3', 'XII-4', 'XII-5', 'XII-6', 'XII-7', 'XII-8'];
?>
<div class="page-header">
    <div>
        <h1>Nilai Hasil Belajar & Format Mata Pelajaran</h1>
        <p>Input nilai per siswa, impor Leger Rapor (Sem 1–6), lihat Rekap Nilai Siswa, dan atur daftar mata pelajaran.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php if ($activeTab === 'nilai' && has_role(['admin_utama', 'admin_lembaga', 'operator'])): ?>
            <button type="button" class="btn btn-warning" onclick="document.getElementById('modalImportLegger').classList.add('open')"><i class="fa-solid fa-table"></i> Impor Leger Rapor (Sem 1–6)</button>
            <button type="button" class="btn btn-outline" onclick="document.getElementById('modalMoveSemester').classList.add('open')"><i class="fa-solid fa-right-left"></i> Pindahkan Nilai Semester</button>
            <button type="button" class="btn btn-outline" onclick="downloadGradeTemplate('xlsx')"><i class="fa-solid fa-file-excel" style="color:#10b981;"></i> Template Excel</button>
            <button type="button" class="btn btn-primary" onclick="document.getElementById('modalImportNilai').classList.add('open')"><i class="fa-solid fa-file-import"></i> Impor Template Nilai</button>
        <?php endif; ?>
        <?php if ($selectedSiswa && $activeTab === 'nilai'): ?>
            <a href="print_buku_induk.php?ids=<?= $sid ?>" target="_blank" class="btn btn-success"><i class="fa-solid fa-print"></i> Cetak Buku Induk</a>
        <?php endif; ?>
        <?php if ($activeTab === 'rekap'): ?>
            <button type="button" class="btn btn-success" onclick="exportRekapExcel()"><i class="fa-solid fa-file-excel"></i> Ekspor Rekap Nilai (.xlsx)</button>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div style="display:flex;gap:8px;border-bottom:1px solid var(--border);margin-bottom:18px;padding-bottom:10px;flex-wrap:wrap;">
        <a href="?page=nilai_mapel&tab=nilai" class="btn <?= $activeTab==='nilai'?'btn-primary':'btn-outline' ?>"><i class="fa-solid fa-pen-to-square"></i> 1. Input Nilai Rapor & Absensi</a>
        <a href="?page=nilai_mapel&tab=mapel" class="btn <?= $activeTab==='mapel'?'btn-primary':'btn-outline' ?>"><i class="fa-solid fa-list-check"></i> 2. Format Daftar Mata Pelajaran</a>
        <a href="?page=nilai_mapel&tab=rekap" class="btn <?= $activeTab==='rekap'?'btn-primary':'btn-outline' ?>"><i class="fa-solid fa-table-cells"></i> 3. Rekap Nilai Siswa (Sem 1–6)</a>
    </div>

    <?php if ($activeTab === 'nilai'): ?>
        <form method="GET" class="filter-bar">
            <input type="hidden" name="page" value="nilai_mapel">
            <input type="hidden" name="tab" value="nilai">
            <div class="form-group" style="max-width:240px;">
                <label>Filter Kelas</label>
                <select name="kelas_id" id="nilaiFilterKelas" onchange="this.form.submit()">
                    <option value="0">Semua Kelas</option>
                    <?php foreach ($kelasList as $k): ?>
                        <option value="<?= $k['id'] ?>" <?= $fKelas===(int)$k['id']?'selected':'' ?>><?= e($k['nama_kelas']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="max-width:420px;">
                <label>Pilih Peserta Didik</label>
                <select name="siswa_id" onchange="this.form.submit()">
                    <?php foreach ($siswaList as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= $sid===(int)$s['id']?'selected':'' ?>><?= e($s['nis']) ?> - <?= e($s['nama_lengkap']) ?> (<?= e($s['nama_kelas'] ?: '-') ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <?php if (!$selectedSiswa): ?>
            <div class="empty-state"><i class="fa-solid fa-user-graduate"></i><p>Belum ada data peserta didik untuk diinput nilainya.</p></div>
        <?php else:
            $nRow = $pdo->query("SELECT data_json FROM siswa_penilaian_induk WHERE siswa_id = $sid")->fetchColumn();
            $nData = $nRow ? (json_decode($nRow, true) ?: []) : [];

            $stuClasses = [];
            if (!empty($selectedSiswa['nama_kelas'])) $stuClasses[] = norm_kelas_name($selectedSiswa['nama_kelas']);
            $rkNames = $pdo->query("SELECT nama_kelas_tujuan FROM riwayat_kelas WHERE siswa_id = $sid")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($rkNames as $rn) {
                if ($rn) $stuClasses[] = norm_kelas_name($rn);
            }
            $stuClasses = array_unique($stuClasses);

            $sJenjang = (int)$selectedSiswa['jenjang_id'];
            $mapelSiswa = array_filter($mapelAll, fn($m) => (int)$m['is_active'] === 1 && ($m['jenjang_id'] === null || (int)$m['jenjang_id'] === $sJenjang));
            $mUmum = array_values(array_filter($mapelSiswa, fn($m) => $m['kelompok'] === 'A_Umum'));
            $mPilihanAll = array_values(array_filter($mapelSiswa, fn($m) => $m['kelompok'] === 'B_Pilihan'));
            $mMulok = array_values(array_filter($mapelSiswa, fn($m) => $m['kelompok'] === 'C_Mulok'));

            $mPilihan = [];
            foreach ($mPilihanAll as $mp) {
                $mid = (int)$mp['id'];
                $txi = $mp['target_xi'] ?? ((int)$mp['ada_xi'] ? 'Umum' : '');
                $txii = $mp['target_xii'] ?? ((int)$mp['ada_xii'] ? 'Umum' : '');
                $isSlot = str_starts_with($mp['nama_mapel'], 'Slot ');
                if ($isSlot || (int)$mp['ada_x'] === 1 || mapel_match_target($txi, $stuClasses) || mapel_match_target($txii, $stuClasses) || !empty($nData['pilihan'][$mid])) {
                    $mPilihan[] = $mp;
                }
            }
        ?>
        <form method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="save_nilai">
            <input type="hidden" name="siswa_id" value="<?= $sid ?>">
            <input type="hidden" name="filter_kelas" value="<?= $fKelas ?>">

            <div class="table-responsive" style="margin-bottom:18px;">
                <table class="data-table">
                    <thead>
                        <tr><th>No</th><th>Mata Pelajaran</th><th>Sem 1 (X1)</th><th>Sem 2 (X2)</th><th>Sem 3 (XI1)</th><th>Sem 4 (XI2)</th><th>Sem 5 (XII1)</th><th>Sem 6 (XII2)</th><th>Ijazah</th></tr>
                    </thead>
                    <tbody>
                        <tr><td colspan="9" style="background:var(--primary-soft);"><strong>A. MATA PELAJARAN UMUM</strong></td></tr>
                        <?php foreach ($mUmum as $idx => $m):
                            $no = $idx + 1;
                            $mid = (int)$m['id'];
                            $v = $nData['umum'][$mid] ?? ($nData['umum'][$no] ?? []);
                            $okX = (int)$m['ada_x'] === 1;
                            $okXI = mapel_match_target($m['target_xi'] ?? ((int)$m['ada_xi'] ? 'Umum' : ''), $stuClasses);
                            $okXII = mapel_match_target($m['target_xii'] ?? ((int)$m['ada_xii'] ? 'Umum' : ''), $stuClasses);
                            $slots = [['x1',$okX], ['x2',$okX], ['xi1',$okXI], ['xi2',$okXI], ['xii1',$okXII], ['xii2',$okXII]];
                        ?>
                        <tr>
                            <td><?= $no ?></td>
                            <td><strong><?= e($m['nama_mapel']) ?></strong></td>
                            <?php foreach ($slots as [$sem, $enabled]): ?>
                                <td>
                                    <?php if ($enabled): ?>
                                        <input type="text" name="umum[<?= $mid ?>][<?= $sem ?>]" value="<?= e($v[$sem] ?? '') ?>" style="width:62px;padding:5px;text-align:center;">
                                    <?php else: ?>
                                        <span style="color:var(--text-muted);display:block;text-align:center;">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <td><input type="text" name="umum[<?= $mid ?>][ijz]" value="<?= e($v['ijz'] ?? '') ?>" style="width:62px;padding:5px;text-align:center;"></td>
                        </tr>
                        <?php endforeach; ?>

                        <tr><td colspan="9" style="background:var(--primary-soft);"><strong>B. MATA PELAJARAN PILIHAN</strong></td></tr>
                        <?php foreach ($mPilihan as $idx => $m):
                            $no = $idx + 1;
                            $mid = (int)$m['id'];
                            $pv = $nData['pilihan'][$mid] ?? ($nData['pilihan'][$no] ?? []);
                            $defaultNama = str_starts_with($m['nama_mapel'], 'Slot ') ? '' : $m['nama_mapel'];
                            $okX = (int)$m['ada_x'] === 1;
                            $okXI = mapel_match_target($m['target_xi'] ?? ((int)$m['ada_xi'] ? 'Umum' : ''), $stuClasses);
                            $okXII = mapel_match_target($m['target_xii'] ?? ((int)$m['ada_xii'] ? 'Umum' : ''), $stuClasses);
                            $slots = [['x1',$okX], ['x2',$okX], ['xi1',$okXI], ['xi2',$okXI], ['xii1',$okXII], ['xii2',$okXII]];
                        ?>
                        <tr>
                            <td><?= $no ?></td>
                            <td><input type="text" name="pilihan[<?= $mid ?>][nama]" value="<?= e($pv['nama'] ?? $defaultNama) ?>" placeholder="Nama Mapel Pilihan <?= $no ?>" style="padding:5px 8px;"></td>
                            <?php foreach ($slots as [$sem, $enabled]): ?>
                                <td>
                                    <?php if ($enabled): ?>
                                        <input type="text" name="pilihan[<?= $mid ?>][<?= $sem ?>]" value="<?= e($pv[$sem] ?? '') ?>" style="width:62px;padding:5px;text-align:center;">
                                    <?php else: ?>
                                        <span style="color:var(--text-muted);display:block;text-align:center;">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <td><input type="text" name="pilihan[<?= $mid ?>][ijz]" value="<?= e($pv['ijz'] ?? '') ?>" style="width:62px;padding:5px;text-align:center;"></td>
                        </tr>
                        <?php endforeach; ?>

                        <tr><td colspan="9" style="background:var(--primary-soft);"><strong>C. MUATAN LOKAL</strong></td></tr>
                        <?php foreach ($mMulok as $idx => $m):
                            $no = $idx + 1;
                            $mid = (int)$m['id'];
                            $mv = $nData['mulok'][$mid] ?? ($nData['mulok'][$no] ?? []);
                            $defaultNama = str_starts_with($m['nama_mapel'], 'Slot ') ? '' : $m['nama_mapel'];
                            $okX = (int)$m['ada_x'] === 1;
                            $okXI = mapel_match_target($m['target_xi'] ?? ((int)$m['ada_xi'] ? 'Umum' : ''), $stuClasses);
                            $okXII = mapel_match_target($m['target_xii'] ?? ((int)$m['ada_xii'] ? 'Umum' : ''), $stuClasses);
                            $slots = [['x1',$okX], ['x2',$okX], ['xi1',$okXI], ['xi2',$okXI], ['xii1',$okXII], ['xii2',$okXII]];
                        ?>
                        <tr>
                            <td><?= $no ?></td>
                            <td><input type="text" name="mulok[<?= $mid ?>][nama]" value="<?= e($mv['nama'] ?? $defaultNama) ?>" placeholder="Nama Muatan Lokal <?= $no ?>" style="padding:5px 8px;"></td>
                            <?php foreach ($slots as [$sem, $enabled]): ?>
                                <td>
                                    <?php if ($enabled): ?>
                                        <input type="text" name="mulok[<?= $mid ?>][<?= $sem ?>]" value="<?= e($mv[$sem] ?? '') ?>" style="width:62px;padding:5px;text-align:center;">
                                    <?php else: ?>
                                        <span style="color:var(--text-muted);display:block;text-align:center;">—</span>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <td><input type="text" name="mulok[<?= $mid ?>][ijz]" value="<?= e($mv['ijz'] ?? '') ?>" style="width:62px;padding:5px;text-align:center;"></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="grid-2">
                <div>
                    <h4 style="margin-bottom:8px;">Kegiatan Ekstrakurikuler</h4>
                    <table class="data-table">
                        <thead><tr><th>No</th><th>Nama Ekstrakurikuler</th><th>Kls X</th><th>Kls XI</th><th>Kls XII</th></tr></thead>
                        <tbody>
                            <?php for ($i=1; $i<=4; $i++): $ek = $nData['ekskul'][$i] ?? []; ?>
                            <tr>
                                <td><?= $i ?></td>
                                <td><input type="text" name="ekskul[<?= $i ?>][nama]" value="<?= e($ek['nama'] ?? '') ?>" placeholder="Contoh: Pramuka / Paskibra" style="padding:5px 8px;"></td>
                                <td><input type="text" name="ekskul[<?= $i ?>][x]" value="<?= e($ek['x'] ?? '') ?>" placeholder="A/B" style="width:58px;padding:5px;text-align:center;"></td>
                                <td><input type="text" name="ekskul[<?= $i ?>][xi]" value="<?= e($ek['xi'] ?? '') ?>" placeholder="A/B" style="width:58px;padding:5px;text-align:center;"></td>
                                <td><input type="text" name="ekskul[<?= $i ?>][xii]" value="<?= e($ek['xii'] ?? '') ?>" placeholder="A/B" style="width:58px;padding:5px;text-align:center;"></td>
                            </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>
                </div>
                <div>
                    <h4 style="margin-bottom:8px;">Ketidakhadiran (Jumlah Hari)</h4>
                    <table class="data-table">
                        <thead><tr><th>Jenis</th><th>X1</th><th>X2</th><th>XI1</th><th>XI2</th><th>XII1</th><th>XII2</th></tr></thead>
                        <tbody>
                            <?php foreach (['Sakit','Izin','Alpa'] as $abs): $ab = $nData['absensi'][$abs] ?? []; ?>
                            <tr>
                                <td><strong><?= $abs ?></strong></td>
                                <?php foreach (['x1','x2','xi1','xi2','xii1','xii2'] as $sem): ?>
                                    <td><input type="text" name="absensi[<?= $abs ?>][<?= $sem ?>]" value="<?= e($ab[$sem] ?? '') ?>" style="width:46px;padding:5px;text-align:center;"></td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div style="margin-top:18px;display:flex;justify-content:flex-end;gap:10px;">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Nilai, Ekskul & Absensi</button>
            </div>
        </form>
        <?php endif; ?>

        <!-- MODAL: PINDAHKAN NILAI SALAH SEMESTER -->
        <div class="modal-backdrop" id="modalMoveSemester" style="align-items:flex-start;padding-top:24px;overflow-y:auto;" onclick="if(event.target===this) this.classList.remove('open')">
            <div class="modal-box" style="max-width:560px;margin-top:0;">
                <div class="modal-header">
                    <h3><i class="fa-solid fa-right-left"></i> Pindahkan Nilai Antar Semester</h3>
                    <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modalMoveSemester').classList.remove('open')">Tutup</button>
                </div>
                <p style="color:var(--text-muted);margin-bottom:14px;">
                    Gunakan alat ini jika nilai terlanjur masuk ke kolom semester yang keliru (misalnya nilai Kelas X Ganjil TP 2024/2025 masuk ke Kelas XI Ganjil).
                </p>
                <form method="POST" data-confirm="Yakin ingin memindahkan nilai antar semester sesuai pilihan ini?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="act" value="move_semester">
                    <div class="grid-2">
                        <div class="form-group">
                            <label>Dari Semester (Asal) *</label>
                            <select name="from_sem" required>
                                <option value="xi1" selected>Sem 3 (Kelas XI Ganjil)</option>
                                <option value="xi2">Sem 4 (Kelas XI Genap)</option>
                                <option value="x1">Sem 1 (Kelas X Ganjil)</option>
                                <option value="x2">Sem 2 (Kelas X Genap)</option>
                                <option value="xii1">Sem 5 (Kelas XII Ganjil)</option>
                                <option value="xii2">Sem 6 (Kelas XII Genap)</option>
                                <option value="ijz">Ijazah</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Pindahkan Ke Semester (Tujuan) *</label>
                            <select name="to_sem" required>
                                <option value="x1" selected>Sem 1 (Kelas X Ganjil)</option>
                                <option value="x2">Sem 2 (Kelas X Genap)</option>
                                <option value="xi1">Sem 3 (Kelas XI Ganjil)</option>
                                <option value="xi2">Sem 4 (Kelas XI Genap)</option>
                                <option value="xii1">Sem 5 (Kelas XII Ganjil)</option>
                                <option value="xii2">Sem 6 (Kelas XII Genap)</option>
                                <option value="ijz">Ijazah</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Filter Kelas Siswa</label>
                        <select name="move_kelas_id">
                            <option value="0">Semua Siswa di Lembaga Ini</option>
                            <?php foreach ($kelasList as $k): ?>
                                <option value="<?= $k['id'] ?>"><?= e($k['nama_kelas']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label style="display:flex;align-items:center;gap:8px;font-weight:500;">
                            <input type="checkbox" name="clear_source" checked style="width:auto;">
                            Kosongkan kolom semester asal setelah dipindahkan
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Pindahkan Nilai Sekarang</button>
                </form>
            </div>
        </div>

        <!-- MODAL 1: IMPOR LEGGER RAPOR (SEMESTER 1 - 6) -->
        <div class="modal-backdrop" id="modalImportLegger" style="align-items:flex-start;padding-top:24px;overflow-y:auto;" onclick="if(event.target===this) this.classList.remove('open')">
            <div class="modal-box" style="max-width:880px;margin-top:0;">
                <div class="modal-header">
                    <h3><i class="fa-solid fa-table"></i> Impor Nilai dari Leger Rapor (Sem 1 – Sem 6)</h3>
                    <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modalImportLegger').classList.remove('open')">Tutup</button>
                </div>
                <p style="color:var(--text-muted);margin-bottom:14px;">
                    Unggah langsung file Leger Rapor RDM / Madrasah (<code>.xlsx</code> / <code>.xls</code>). Sistem otomatis mendeteksi Kelas, Semester, Tahun Ajaran, dan header 2 baris.
                </p>

                <div class="grid-2">
                    <div class="form-group">
                        <label>1. Pilih File Excel Leger (.xlsx / .xls) *</label>
                        <input type="file" id="leggerFile" accept=".xlsx,.xls" onchange="parseLeggerWorkbook()">
                    </div>
                    <div class="form-group" id="leggerSheetWrap" style="display:none;">
                        <label>Pilih Sheet Excel</label>
                        <select id="leggerSheetSelect" onchange="readLeggerSheet()"></select>
                    </div>
                </div>

                <div id="leggerPreviewSection" style="display:none;">
                    <div class="grid-3" style="padding:12px;background:var(--primary-soft);border-radius:10px;margin-bottom:14px;">
                        <div><small style="color:var(--text-muted);">Info Leger Terdeteksi:</small><br><strong id="leggerKelasInfo">-</strong></div>
                        <div><small style="color:var(--text-muted);">Jumlah Siswa Terbaca:</small><br><strong id="leggerCountInfo">0</strong> siswa</div>
                        <div class="form-group" style="margin:0;">
                            <label>Target Semester Buku Induk *</label>
                            <select id="leggerSemesterSelect">
                                <option value="x1">Semester 1 (Kelas X Ganjil)</option>
                                <option value="x2">Semester 2 (Kelas X Genap)</option>
                                <option value="xi1">Semester 3 (Kelas XI Ganjil)</option>
                                <option value="xi2">Semester 4 (Kelas XI Genap)</option>
                                <option value="xii1">Semester 5 (Kelas XII Ganjil)</option>
                                <option value="xii2">Semester 6 (Kelas XII Genap)</option>
                                <option value="ijz">Nilai Ijazah</option>
                            </select>
                        </div>
                    </div>

                    <h4 style="margin-bottom:8px;">2. Pemetaan Kolom Mata Pelajaran Leger → Buku Induk</h4>
                    <div class="table-responsive" style="max-height:260px;overflow-y:auto;border:1px solid var(--border);border-radius:10px;margin-bottom:14px;">
                        <table class="data-table">
                            <thead><tr><th>Kode Leger</th><th>Nama Mapel (Bila Baru)</th><th>Dipetakan ke Mata Pelajaran Buku Induk</th></tr></thead>
                            <tbody id="leggerMappingBody"></tbody>
                        </table>
                    </div>

                    <button type="button" class="btn btn-primary" onclick="submitLeggerImport()"><i class="fa-solid fa-cloud-arrow-up"></i> Impor Nilai Leger ke Database</button>
                </div>

                <div id="leggerReport" style="margin-top:14px;"></div>
            </div>
        </div>

        <!-- MODAL 2: IMPOR TEMPLATE NILAI BAWAAN -->
        <div class="modal-backdrop" id="modalImportNilai" style="align-items:flex-start;padding-top:24px;overflow-y:auto;" onclick="if(event.target===this) this.classList.remove('open')">
            <div class="modal-box" style="max-width:740px;margin-top:0;">
                <div class="modal-header">
                    <h3>Impor Nilai dari Template Excel</h3>
                    <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modalImportNilai').classList.remove('open')">Tutup</button>
                </div>
                <p style="color:var(--text-muted);margin-bottom:12px;">
                    Unduh template terlebih dahulu (daftar siswa sesuai filter kelas sudah otomatis terisi di dalam file). Jangan mengubah kode kolom dalam tanda kurung siku seperti <code>[U1]</code>, <code>[P16]</code>, <code>[E1]</code>, atau <code>[ABS]</code>.
                </p>
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
                    <button type="button" class="btn btn-success" onclick="downloadGradeTemplate('xlsx')"><i class="fa-solid fa-file-excel"></i> Unduh Template Excel (.xlsx)</button>
                    <button type="button" class="btn btn-outline" onclick="downloadGradeTemplate('csv')"><i class="fa-solid fa-file-csv"></i> Unduh Template CSV (.csv)</button>
                </div>

                <div class="form-group">
                    <label>Pilih Berkas Excel Nilai (.xlsx / .xls / .csv)</label>
                    <input type="file" id="impGradeFile" accept=".xlsx,.xls,.csv">
                </div>
                <div class="form-group">
                    <label style="display:flex;align-items:center;gap:8px;font-weight:500;">
                        <input type="checkbox" id="impGradeOverwrite" style="width:auto;">
                        Timpa/kosongkan nilai lama jika sel di Excel kosong
                    </label>
                </div>
                <button type="button" class="btn btn-primary" onclick="processGradeImport()"><i class="fa-solid fa-cloud-arrow-up"></i> Validasi & Impor Nilai ke Database</button>
                <div id="impGradeReport" style="margin-top:16px;"></div>
            </div>
        </div>

        <script>
        const ALL_MAPEL_LIST = <?= json_encode($mapelAll, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

        const LEGGER_KNOWN = {
            'QH':    { nama: "Al Qur'an Hadits", grp: 'A_Umum' },
            'AA':    { nama: 'Akidah Akhlak', grp: 'A_Umum' },
            'FIK':   { nama: 'Fikih', grp: 'A_Umum' },
            'SKI':   { nama: 'Sejarah Kebudayaan Islam', grp: 'A_Umum' },
            'BAR':   { nama: 'Bahasa Arab', grp: 'A_Umum' },
            'PP':    { nama: 'Pendidikan Pancasila', grp: 'A_Umum' },
            'BINDO': { nama: 'Bahasa Indonesia', grp: 'A_Umum' },
            'MTK':   { nama: 'Matematika', grp: 'A_Umum' },
            'IPAT':  { nama: 'Ilmu Pengetahuan Alam (IPA)', grp: 'A_Umum' },
            'IPA':   { nama: 'Ilmu Pengetahuan Alam (IPA)', grp: 'A_Umum' },
            'IPST':  { nama: 'Ilmu Pengetahuan Sosial (IPS)', grp: 'A_Umum' },
            'IPS':   { nama: 'Ilmu Pengetahuan Sosial (IPS)', grp: 'A_Umum' },
            'BING':  { nama: 'Bahasa Inggris', grp: 'A_Umum' },
            'PJOK':  { nama: 'Penjaskes', grp: 'A_Umum' },
            'SEJ':   { nama: 'Sejarah', grp: 'A_Umum' },
            'SB':    { nama: 'Seni Budaya', grp: 'A_Umum' },
            'PRAUM': { nama: 'Prakarya dan Kewirausahaan', grp: 'A_Umum' },
            'PKWU':  { nama: 'Prakarya dan Kewirausahaan', grp: 'A_Umum' },
            'BIO':   { nama: 'Biologi', grp: 'B_Pilihan' },
            'KIM':   { nama: 'Kimia', grp: 'B_Pilihan' },
            'FIS':   { nama: 'Fisika', grp: 'B_Pilihan' },
            'MTL':   { nama: 'Matematika Tingkat Lanjut', grp: 'B_Pilihan' },
            'INFOP': { nama: 'Informatika', grp: 'B_Pilihan' },
            'INF':   { nama: 'Informatika', grp: 'B_Pilihan' },
            'INFO':  { nama: 'Informatika', grp: 'A_Umum' },
            'BJEP':  { nama: 'Bahasa Jepang', grp: 'B_Pilihan' },
            'EKO':   { nama: 'Ekonomi', grp: 'B_Pilihan' },
            'SOS':   { nama: 'Sosiologi', grp: 'B_Pilihan' },
            'GEO':   { nama: 'Geografi', grp: 'B_Pilihan' },
            'ANT':   { nama: 'Antropologi', grp: 'B_Pilihan' },
            'TAF':   { nama: 'Ilmu Tafsir', grp: 'B_Pilihan' },
            'HAD':   { nama: 'Ilmu Hadits', grp: 'B_Pilihan' },
            'USFIK': { nama: 'Ushul Fikih', grp: 'B_Pilihan' },
            'TAQ':   { nama: "Tahfidz Al-Qur'an (TAQ)", grp: 'C_Mulok' }
        };

        let leggerWorkbook = null;
        let parsedLeggerData = { kelas: '', cols: [], rows: [] };

        function ensureNilaiXLSX() {
            return new Promise((resolve, reject) => {
                if (typeof XLSX !== 'undefined') return resolve();
                const s = document.createElement('script');
                s.src = 'https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js';
                s.onload = () => typeof XLSX !== 'undefined' ? resolve() : reject(new Error('Library Excel gagal dimuat.'));
                s.onerror = () => reject(new Error('Tidak dapat memuat library Excel (periksa koneksi internet).'));
                document.head.appendChild(s);
            });
        }

        async function parseLeggerWorkbook() {
            const file = document.getElementById('leggerFile').files[0];
            const reportEl = document.getElementById('leggerReport');
            reportEl.innerHTML = '';
            if (!file) return;

            try {
                await ensureNilaiXLSX();
                const buf = await file.arrayBuffer();
                leggerWorkbook = XLSX.read(new Uint8Array(buf), { type: 'array' });
                const sel = document.getElementById('leggerSheetSelect');
                sel.innerHTML = '';
                leggerWorkbook.SheetNames.forEach(name => {
                    const opt = document.createElement('option');
                    opt.value = name;
                    opt.textContent = name;
                    sel.appendChild(opt);
                });
                document.getElementById('leggerSheetWrap').style.display = leggerWorkbook.SheetNames.length > 1 ? 'block' : 'none';
                readLeggerSheet();
            } catch (err) {
                reportEl.innerHTML = `<div class="alert alert-danger">${err.message}</div>`;
            }
        }

        function readLeggerSheet() {
            const sheetName = document.getElementById('leggerSheetSelect').value || leggerWorkbook.SheetNames[0];
            const ws = leggerWorkbook.Sheets[sheetName];
            const aoa = XLSX.utils.sheet_to_json(ws, { header: 1, defval: '', raw: false });

            let kelasText = '';
            let semText = '';
            let taText = '';
            for (let r = 0; r < Math.min(7, aoa.length); r++) {
                const row = aoa[r] || [];
                for (let c = 0; c < row.length; c++) {
                    const low = String(row[c] || '').trim().toLowerCase();
                    if (low.startsWith('kelas')) {
                        for (let k = c + 1; k < Math.min(c + 4, row.length); k++) {
                            if (String(row[k] || '').trim() !== '') { kelasText = String(row[k]).trim(); break; }
                        }
                    }
                    if (low.startsWith('semester')) {
                        for (let k = c + 1; k < Math.min(c + 4, row.length); k++) {
                            if (String(row[k] || '').trim() !== '') { semText = String(row[k]).trim().toLowerCase(); break; }
                        }
                    }
                    if (low.startsWith('tahun ajaran') || low.startsWith('tahun pelajaran')) {
                        for (let k = c + 1; k < Math.min(c + 4, row.length); k++) {
                            if (String(row[k] || '').trim() !== '') { taText = String(row[k]).trim(); break; }
                        }
                    }
                }
            }

            if (!kelasText) {
                const titleStr = String((aoa[0] || []).join(' ') + ' ' + sheetName).toUpperCase();
                const mK = titleStr.match(/\b(XII|XI|X)[\.\-\s]*\d*\b/);
                kelasText = mK ? mK[0] : sheetName;
            }

            let autoSem = 'x1';
            const ku = kelasText.toUpperCase().trim();
            const isGenap = semText.includes('genap') || semText === '2';
            if (/^XII(\b|[\.\-\s\d])/.test(ku) || /^12(\b|[\.\-\s])/.test(ku)) {
                autoSem = isGenap ? 'xii2' : 'xii1';
            } else if (/^XI(\b|[\.\-\s\d])/.test(ku) || /^11(\b|[\.\-\s])/.test(ku)) {
                autoSem = isGenap ? 'xi2' : 'xi1';
            } else if (/^X(\b|[\.\-\s\d])/.test(ku) || /^10(\b|[\.\-\s])/.test(ku)) {
                autoSem = isGenap ? 'x2' : 'x1';
            }
            document.getElementById('leggerSemesterSelect').value = autoSem;

            let hdrIdx = -1;
            for (let r = 0; r < Math.min(15, aoa.length); r++) {
                const lowRow = (aoa[r] || []).map(x => String(x || '').trim().toLowerCase());
                if (lowRow.includes('nis') && (lowRow.includes('nama') || lowRow.includes('nama lengkap'))) {
                    hdrIdx = r;
                    break;
                }
            }
            if (hdrIdx < 0) {
                document.getElementById('leggerReport').innerHTML = `<div class="alert alert-danger">Format header Leger (kolom NIS & Nama) tidak ditemukan pada sheet "${sheetName}".</div>`;
                document.getElementById('leggerPreviewSection').style.display = 'none';
                return;
            }

            const rowTop = aoa[hdrIdx] || [];
            const rowSub = aoa[hdrIdx + 1] || [];
            const hasSubHeader = rowSub.some((v, idx) => idx > 4 && String(v || '').trim() !== '' && isNaN(Number(v)));
            const dataStartIdx = hasSubHeader ? hdrIdx + 2 : hdrIdx + 1;

            let nisCol = -1, nisnCol = -1, namaCol = -1;
            const subjectCols = [];
            const skipHeaders = ['no', 'nis', 'nisn', 'nama', 'nama lengkap', 'jk', 'l/p', 'jumlah', 'total', 'rata-rata', 'rata', 'peringkat', 'rank'];

            const maxCols = Math.max(rowTop.length, rowSub.length);
            for (let c = 0; c < maxCols; c++) {
                const topVal = String(rowTop[c] || '').trim();
                const subVal = hasSubHeader ? String(rowSub[c] || '').trim() : '';
                const code = (subVal !== '' ? subVal : topVal).trim();
                const low = code.toLowerCase();

                if (low === 'nis') { nisCol = c; continue; }
                if (low === 'nisn') { nisnCol = c; continue; }
                if (low === 'nama' || low === 'nama lengkap') { namaCol = c; continue; }
                if (!code || skipHeaders.includes(low)) continue;

                subjectCols.push({ col_idx: c, code: code.toUpperCase() });
            }

            const rows = [];
            for (let r = dataStartIdx; r < aoa.length; r++) {
                const line = aoa[r] || [];
                const nis = nisCol >= 0 ? String(line[nisCol] || '').trim() : '';
                const nisn = nisnCol >= 0 ? String(line[nisnCol] || '').trim() : '';
                const nama = namaCol >= 0 ? String(line[namaCol] || '').trim() : '';
                if (!nis && !nisn) continue;

                const scores = {};
                subjectCols.forEach(sc => {
                    scores[sc.col_idx] = String(line[sc.col_idx] ?? '').trim();
                });
                rows.push({ row_num: r + 1, nis, nisn, nama, scores });
            }

            parsedLeggerData = { kelas: kelasText, cols: subjectCols, rows };
            document.getElementById('leggerKelasInfo').textContent = `${kelasText} • ${semText || 'Ganjil/Genap'} ${taText ? '• TP ' + taText : ''}`;
            document.getElementById('leggerCountInfo').textContent = rows.length;

            const tbody = document.getElementById('leggerMappingBody');
            tbody.innerHTML = '';
            subjectCols.forEach(sc => {
                const code = sc.code;
                const known = LEGGER_KNOWN[code] || null;
                let matchedId = '';
                const byCode = ALL_MAPEL_LIST.find(m => String(m.kode_leger || '').toUpperCase() === code);
                if (byCode) {
                    matchedId = 'mapel:' + byCode.id;
                } else if (known) {
                    const byName = ALL_MAPEL_LIST.find(m => m.nama_mapel.toLowerCase().includes(known.nama.toLowerCase()));
                    if (byName) matchedId = 'mapel:' + byName.id;
                    else matchedId = known.grp === 'C_Mulok' ? 'auto_mulok' : 'auto_pilihan';
                } else {
                    matchedId = 'auto_pilihan';
                }

                const optsHtml = [
                    `<option value="ignore">-- Abaikan Kolom Ini --</option>`,
                    `<option value="auto_pilihan" ${matchedId==='auto_pilihan'?'selected':''}>[Otomatis] Daftarkan sebagai Mapel Pilihan</option>`,
                    `<option value="auto_mulok" ${matchedId==='auto_mulok'?'selected':''}>[Otomatis] Daftarkan sebagai Muatan Lokal</option>`,
                    ...ALL_MAPEL_LIST.filter(m => !m.nama_mapel.startsWith('Slot ')).map(m =>
                        `<option value="mapel:${m.id}" ${matchedId==='mapel:'+m.id?'selected':''}>[${m.kelompok}] ${m.nama_mapel}</option>`
                    )
                ].join('');

                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td><span class="badge badge-info">${code}</span></td>
                    <td><input type="text" class="legger-map-name" data-col="${sc.col_idx}" value="${known ? known.nama : code}" style="padding:5px 8px;"></td>
                    <td><select class="legger-map-target" data-col="${sc.col_idx}" data-code="${code}">${optsHtml}</select></td>
                `;
                tbody.appendChild(tr);
            });

            document.getElementById('leggerPreviewSection').style.display = 'block';
            document.getElementById('leggerReport').innerHTML = '';
        }

        async function submitLeggerImport() {
            const reportEl = document.getElementById('leggerReport');
            if (!parsedLeggerData.rows.length) {
                alert('Tidak ada baris siswa untuk diimpor.');
                return;
            }

            const mappings = [];
            document.querySelectorAll('.legger-map-target').forEach(sel => {
                const colIdx = sel.dataset.col;
                const nameInput = document.querySelector(`.legger-map-name[data-col="${colIdx}"]`);
                mappings.push({
                    col_idx: Number(colIdx),
                    code: sel.dataset.code,
                    target: sel.value,
                    nama_mapel: nameInput ? nameInput.value : sel.dataset.code
                });
            });

            reportEl.innerHTML = `<div class="alert alert-success"><i class="fa-solid fa-spinner fa-spin"></i> Mengimpor nilai leger ${parsedLeggerData.rows.length} siswa...</div>`;
            if (typeof setLoading === 'function') setLoading(true);

            try {
                const res = await fetch('api.php?action=import_legger', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': '<?= e(csrf_token()) ?>' },
                    body: JSON.stringify({
                        csrf_token: '<?= e(csrf_token()) ?>',
                        kelas_leger: parsedLeggerData.kelas,
                        semester: document.getElementById('leggerSemesterSelect').value,
                        mappings: mappings,
                        rows: parsedLeggerData.rows
                    })
                });
                const rawText = await res.text();
                let json;
                try { json = JSON.parse(rawText); } catch (e) { throw new Error('Respons server tidak valid: ' + rawText.slice(0, 200)); }
                if (!res.ok || !json.ok) throw new Error(json.message || 'Gagal mengimpor leger.');

                reportEl.innerHTML = `
                    <div class="alert alert-success">Impor Leger selesai: <strong>${json.sukses}</strong> siswa berhasil diperbarui, <strong>${json.gagal.length}</strong> baris dilewati.</div>
                    ${json.gagal.length ? `<div class="alert alert-danger"><div><strong>Daftar Baris Dilewati:</strong><ul style="margin-left:18px;margin-top:6px;">${json.gagal.map(g => `<li>${g}</li>`).join('')}</ul></div></div>` : ''}
                    <div style="margin-top:8px;"><button type="button" class="btn btn-primary btn-sm" onclick="location.reload()">Muat Ulang Halaman</button></div>
                `;
            } catch (err) {
                reportEl.innerHTML = `<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> ${err.message}</div>`;
            } finally {
                if (typeof setLoading === 'function') setLoading(false);
            }
        }

        function parseGradeCsv(text) {
            const lines = text.split(/\r?\n/).filter(l => l.trim() !== '');
            if (lines.length < 2) return [];
            const sep = lines[0].includes(';') && !lines[0].includes(',') ? ';' : ',';
            const headers = lines[0].split(sep).map(h => h.replace(/^"|"$/g, '').trim());
            return lines.slice(1).map(line => {
                const cols = line.split(sep).map(c => c.replace(/^"|"$/g, '').trim());
                const obj = {};
                headers.forEach((h, i) => { obj[h] = cols[i] ?? ''; });
                return obj;
            });
        }

        async function downloadGradeTemplate(format = 'xlsx') {
            if (typeof setLoading === 'function') setLoading(true);
            try {
                const kelasId = document.getElementById('nilaiFilterKelas') ? document.getElementById('nilaiFilterKelas').value : 0;
                const res = await fetch('api.php?action=grade_template_data&kelas_id=' + encodeURIComponent(kelasId));
                const json = await res.json();
                if (!json.ok) throw new Error(json.message || 'Gagal mengambil template nilai.');

                const headers = ['nis', 'nama_lengkap', 'kelas'];
                const mapelCols = [];

                json.mapel.forEach(m => {
                    const prefix = m.kelompok === 'A_Umum' ? 'U' : (m.kelompok === 'B_Pilihan' ? 'P' : 'M');
                    const tag = `[${prefix}${m.id}] ${m.nama_mapel}`;
                    if (prefix !== 'U') {
                        headers.push(`${tag} - Nama`);
                        mapelCols.push({ type: prefix, id: m.id, nama: m.nama_mapel, key: 'nama', header: `${tag} - Nama` });
                    }
                    const sems = [];
                    if (Number(m.ada_x) === 1) sems.push(['x1','X1'], ['x2','X2']);
                    if (String(m.target_xi || '').trim() !== '' || Number(m.ada_xi) === 1) sems.push(['xi1','XI1'], ['xi2','XI2']);
                    if (String(m.target_xii || '').trim() !== '' || Number(m.ada_xii) === 1) sems.push(['xii1','XII1'], ['xii2','XII2']);
                    sems.push(['ijz','IJZ']);

                    sems.forEach(([k, lbl]) => {
                        const h = `${tag} - ${lbl}`;
                        headers.push(h);
                        mapelCols.push({ type: prefix, id: m.id, key: k, header: h });
                    });
                });

                for (let i = 1; i <= 4; i++) {
                    ['Nama','X','XI','XII'].forEach(lbl => {
                        const h = `[E${i}] Ekskul ${i} - ${lbl}`;
                        headers.push(h);
                        mapelCols.push({ type: 'E', id: i, key: lbl.toLowerCase(), header: h });
                    });
                }

                ['Sakit','Izin','Alpa'].forEach(abs => {
                    ['X1','X2','XI1','XI2','XII1','XII2'].forEach(sem => {
                        const h = `[ABS] ${abs} - ${sem}`;
                        headers.push(h);
                        mapelCols.push({ type: 'ABS', id: abs, key: sem.toLowerCase(), header: h });
                    });
                });

                const rows = (json.students.length ? json.students : [{ nis: '20260001', nama_lengkap: 'Contoh Siswa', kelas: 'X-1', nilai: {} }]).map(st => {
                    const r = { nis: st.nis, nama_lengkap: st.nama_lengkap, kelas: st.kelas };
                    const n = st.nilai || {};
                    mapelCols.forEach(c => {
                        if (c.type === 'U') r[c.header] = (n.umum && n.umum[c.id] && n.umum[c.id][c.key]) ? n.umum[c.id][c.key] : '';
                        else if (c.type === 'P') r[c.header] = (n.pilihan && n.pilihan[c.id] && n.pilihan[c.id][c.key]) ? n.pilihan[c.id][c.key] : '';
                        else if (c.type === 'M') r[c.header] = (n.mulok && n.mulok[c.id] && n.mulok[c.id][c.key]) ? n.mulok[c.id][c.key] : '';
                        else if (c.type === 'E') r[c.header] = (n.ekskul && n.ekskul[c.id] && n.ekskul[c.id][c.key]) ? n.ekskul[c.id][c.key] : '';
                        else if (c.type === 'ABS') r[c.header] = (n.absensi && n.absensi[c.id] && n.absensi[c.id][c.key]) ? n.absensi[c.id][c.key] : '';
                    });
                    return r;
                });

                if (format === 'csv') {
                    const esc = v => '"' + String(v ?? '').replace(/"/g, '""') + '"';
                    const csv = [headers.map(esc).join(','), ...rows.map(r => headers.map(h => esc(r[h])).join(','))].join('\n');
                    const blob = new Blob(["\uFEFF" + csv], { type: 'text/csv;charset=utf-8;' });
                    const a = document.createElement('a');
                    a.href = URL.createObjectURL(blob);
                    a.download = 'Template_Nilai_Buku_Induk.csv';
                    a.click();
                } else {
                    await ensureNilaiXLSX();
                    const wb = XLSX.utils.book_new();
                    const ws1 = XLSX.utils.json_to_sheet(rows, { header: headers });
                    for (let r = 2; r <= rows.length + 1; r++) {
                        if (ws1['A' + r]) { ws1['A' + r].t = 's'; ws1['A' + r].z = '@'; }
                    }
                    const guide = [
                        { 'Aturan': '1. Kolom nis wajib sesuai NIS siswa di database.' },
                        { 'Aturan': '2. Jangan ubah teks header dalam tanda kurung siku seperti [U1], [P16], [M21], [E1], [ABS].' },
                        { 'Aturan': '3. X1=Sem 1, X2=Sem 2, XI1=Sem 3, XI2=Sem 4, XII1=Sem 5, XII2=Sem 6, IJZ=Ijazah.' }
                    ];
                    const ws2 = XLSX.utils.json_to_sheet(guide);
                    XLSX.utils.book_append_sheet(wb, ws1, 'Nilai_Siswa');
                    XLSX.utils.book_append_sheet(wb, ws2, 'Petunjuk_Pengisian');
                    XLSX.writeFile(wb, 'Template_Nilai_Buku_Induk.xlsx');
                }
            } catch (err) {
                alert(err.message);
            } finally {
                if (typeof setLoading === 'function') setLoading(false);
            }
        }

        async function processGradeImport() {
            const fileInput = document.getElementById('impGradeFile');
            const reportEl = document.getElementById('impGradeReport');
            if (!fileInput.files.length) {
                alert('Pilih berkas Excel/CSV nilai terlebih dahulu!');
                return;
            }

            reportEl.innerHTML = `<div class="alert alert-success"><i class="fa-solid fa-spinner fa-spin"></i> Membaca berkas & mengimpor nilai...</div>`;
            if (typeof setLoading === 'function') setLoading(true);

            try {
                const file = fileInput.files[0];
                let rows;
                if (file.name.toLowerCase().endsWith('.csv') && typeof XLSX === 'undefined') {
                    rows = parseGradeCsv(await file.text());
                } else {
                    await ensureNilaiXLSX();
                    const buf = await file.arrayBuffer();
                    const wb = XLSX.read(new Uint8Array(buf), { type: 'array' });
                    const ws = wb.Sheets[wb.SheetNames[0]];
                    rows = XLSX.utils.sheet_to_json(ws, { defval: '', raw: false });
                }

                const res = await fetch('api.php?action=import_grades', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': '<?= e(csrf_token()) ?>' },
                    body: JSON.stringify({
                        csrf_token: '<?= e(csrf_token()) ?>',
                        overwrite_empty: document.getElementById('impGradeOverwrite').checked,
                        rows: rows
                    })
                });
                const rawText = await res.text();
                let json;
                try { json = JSON.parse(rawText); } catch (e) { throw new Error('Respons server tidak valid: ' + rawText.slice(0, 200)); }
                if (!res.ok || !json.ok) throw new Error(json.message || 'Gagal mengimpor nilai.');

                reportEl.innerHTML = `
                    <div class="alert alert-success">Impor nilai selesai: <strong>${json.sukses}</strong> siswa berhasil diperbarui, <strong>${json.gagal.length}</strong> baris dilewati.</div>
                    ${json.gagal.length ? `<div class="alert alert-danger"><div><strong>Baris Gagal:</strong><ul style="margin-left:18px;margin-top:6px;">${json.gagal.map(g => `<li>${g}</li>`).join('')}</ul></div></div>` : ''}
                    <div style="margin-top:8px;"><button type="button" class="btn btn-primary btn-sm" onclick="location.reload()">Muat Ulang Halaman untuk Melihat Nilai</button></div>
                `;
            } catch (err) {
                reportEl.innerHTML = `<div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> ${err.message}</div>`;
            } finally {
                if (typeof setLoading === 'function') setLoading(false);
            }
        }
        </script>

    <?php elseif ($activeTab === 'rekap'): ?>
        <?php
        $rKelas = (int)($_GET['r_kelas'] ?? 0);
        $rJenjang = (int)($_GET['r_jenjang'] ?? 0);
        $rTahun = trim($_GET['r_tahun'] ?? '');
        $rKelompok = trim($_GET['r_kelompok'] ?? '');
        $rQ = trim($_GET['r_q'] ?? '');

        $sqlR = "SELECT s.id, s.nis, s.nisn, s.nama_lengkap, s.jenjang_id, k.nama_kelas, p.data_json
                 FROM siswa s
                 LEFT JOIN kelas k ON s.kelas_id = k.id
                 LEFT JOIN siswa_penilaian_induk p ON s.id = p.siswa_id
                 WHERE s.lembaga_id = ?";
        $prmR = [$lid];
        if ($rKelas > 0) { $sqlR .= " AND s.kelas_id = ?"; $prmR[] = $rKelas; }
        if ($rJenjang > 0) { $sqlR .= " AND s.jenjang_id = ?"; $prmR[] = $rJenjang; }
        if ($rTahun !== '') { $sqlR .= " AND s.tahun_masuk = ?"; $prmR[] = $rTahun; }
        if ($rQ !== '') {
            $sqlR .= " AND (s.nama_lengkap LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
            $lk = "%$rQ%";
            array_push($prmR, $lk, $lk, $lk);
        }
        $sqlR .= " ORDER BY k.nama_kelas ASC, s.nama_lengkap ASC";
        $stR = $pdo->prepare($sqlR);
        $stR->execute($prmR);
        $rekapStudents = $stR->fetchAll();

        // Kumpulkan mata pelajaran aktif yang tampil di Rekap (abaikan Slot kosong)
        $rekapMapels = [];
        foreach ($mapelAll as $m) {
            if ((int)$m['is_active'] !== 1) continue;
            if (str_starts_with($m['nama_mapel'], 'Slot ')) continue;
            if ($rJenjang > 0 && $m['jenjang_id'] !== null && (int)$m['jenjang_id'] !== $rJenjang) continue;
            if ($rKelompok !== '' && $m['kelompok'] !== $rKelompok) continue;

            $sems = [];
            if ((int)$m['ada_x'] === 1) { $sems['x1'] = '1'; $sems['x2'] = '2'; }
            if (trim((string)($m['target_xi'] ?? '')) !== '' || (int)$m['ada_xi'] === 1) { $sems['xi1'] = '3'; $sems['xi2'] = '4'; }
            if (trim((string)($m['target_xii'] ?? '')) !== '' || (int)$m['ada_xii'] === 1) { $sems['xii1'] = '5'; $sems['xii2'] = '6'; }
            if (!$sems) continue;

            $m['sems'] = $sems;
            $m['grp_key'] = $m['kelompok'] === 'A_Umum' ? 'umum' : ($m['kelompok'] === 'B_Pilihan' ? 'pilihan' : 'mulok');
            $rekapMapels[] = $m;
        }
        ?>

        <form method="GET" class="filter-bar">
            <input type="hidden" name="page" value="nilai_mapel">
            <input type="hidden" name="tab" value="rekap">
            <div class="form-group" style="flex:1.5;"><label>Cari Siswa (Nama/NIS/NISN)</label><input type="text" name="r_q" value="<?= e($rQ) ?>" placeholder="Ketik nama / NIS / NISN..."></div>
            <div class="form-group"><label>Kelas</label>
                <select name="r_kelas">
                    <option value="0">Semua Kelas</option>
                    <?php foreach ($kelasList as $k): ?><option value="<?= $k['id'] ?>" <?= $rKelas===(int)$k['id']?'selected':'' ?>><?= e($k['nama_kelas']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Jenjang</label>
                <select name="r_jenjang">
                    <option value="0">Semua Jenjang</option>
                    <?php foreach ($jenjangList as $j): ?><option value="<?= $j['id'] ?>" <?= $rJenjang===(int)$j['id']?'selected':'' ?>><?= e($j['nama_jenjang']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="form-group"><label>Thn Masuk</label><input type="text" name="r_tahun" value="<?= e($rTahun) ?>" placeholder="2024"></div>
            <div class="form-group"><label>Kelompok Mapel</label>
                <select name="r_kelompok">
                    <option value="">Semua Kelompok</option>
                    <option value="A_Umum" <?= $rKelompok==='A_Umum'?'selected':'' ?>>A. Mapel Umum</option>
                    <option value="B_Pilihan" <?= $rKelompok==='B_Pilihan'?'selected':'' ?>>B. Mapel Pilihan</option>
                    <option value="C_Mulok" <?= $rKelompok==='C_Mulok'?'selected':'' ?>>C. Muatan Lokal</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> Tampilkan</button>
            <a href="?page=nilai_mapel&tab=rekap" class="btn btn-outline">Reset</a>
        </form>

        <style>
            #rekapWrap thead { position: sticky; top: 0; z-index: 6; }
            #rekapWrap th, #rekapWrap td { border-right: 1px solid var(--border); white-space: nowrap; padding: 7px 9px; font-size: 12.5px; }
            #rekapWrap thead th { position: static; }
        </style>

        <div class="table-responsive" id="rekapWrap">
            <table class="data-table" id="rekapNilaiTable">
                <thead>
                    <tr>
                        <th rowspan="2">No</th>
                        <th rowspan="2">NIS</th>
                        <th rowspan="2">NISN</th>
                        <th rowspan="2">Nama Siswa</th>
                        <th rowspan="2">Kelas</th>
                        <?php foreach ($rekapMapels as $rm): ?>
                            <th colspan="<?= count($rm['sems']) ?>" title="<?= e($rm['kode_leger'] ?: '') ?>">
                                <?= e($rm['nama_mapel']) ?>
                                <?= !empty($rm['kode_leger']) ? '<br><small style="opacity:0.75;">(' . e($rm['kode_leger']) . ')</small>' : '' ?>
                            </th>
                        <?php endforeach; ?>
                        <th rowspan="2">Rata-Rata</th>
                        <th rowspan="2">Aksi</th>
                    </tr>
                    <tr>
                        <?php foreach ($rekapMapels as $rm): ?>
                            <?php foreach ($rm['sems'] as $semCode => $semNo): ?>
                                <th style="min-width:34px;"><?= $semNo ?></th>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$rekapStudents): ?>
                        <tr><td colspan="20" class="empty-state">Tidak ada data siswa sesuai filter.</td></tr>
                    <?php else:
                        $exportMatrixRows = [];
                        foreach ($rekapStudents as $idxS => $rs):
                            $nd = $rs['data_json'] ? (json_decode($rs['data_json'], true) ?: []) : [];
                            $nisnFmt = format_nisn($rs['nisn']) ?: '-';
                            $sumVal = 0; $cntVal = 0;
                            $rowValsForExport = [$idxS + 1, $rs['nis'], $nisnFmt === '-' ? '' : $nisnFmt, $rs['nama_lengkap'], $rs['nama_kelas'] ?: '-'];
                    ?>
                        <tr>
                            <td class="text-center"><?= $idxS + 1 ?></td>
                            <td class="text-center"><?= e($rs['nis']) ?></td>
                            <td class="text-center"><?= e($nisnFmt) ?></td>
                            <td><strong><?= e($rs['nama_lengkap']) ?></strong></td>
                            <td class="text-center"><?= e($rs['nama_kelas'] ?: '-') ?></td>
                            <?php foreach ($rekapMapels as $rm):
                                $mid = (int)$rm['id'];
                                $grp = $rm['grp_key'];
                                foreach ($rm['sems'] as $semCode => $semNo):
                                    $val = $nd[$grp][$mid][$semCode] ?? '';
                                    if ($val !== '' && is_numeric($val)) {
                                        $sumVal += (float)$val;
                                        $cntVal++;
                                    }
                                    $rowValsForExport[] = $val;
                            ?>
                                <td class="text-center"><?= $val !== '' ? e($val) : '<span style="color:var(--text-muted);opacity:0.45;">-</span>' ?></td>
                            <?php endforeach; endforeach;
                            $avg = $cntVal > 0 ? number_format($sumVal / $cntVal, 2) : '-';
                            $rowValsForExport[] = $avg === '-' ? '' : (float)str_replace(',', '', $avg);
                            $exportMatrixRows[] = $rowValsForExport;
                            ?>
                            <td class="text-center"><strong><?= $avg ?></strong></td>
                            <td class="text-center">
                                <a href="?page=nilai_mapel&tab=nilai&siswa_id=<?= $rs['id'] ?>" class="btn btn-primary btn-sm" title="Input / Edit Nilai"><i class="fa-solid fa-pen"></i></a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <script>
        const REKAP_MAPELS = <?= json_encode(array_map(fn($rm) => ['nama' => $rm['nama_mapel'], 'kode' => $rm['kode_leger'] ?: '', 'sems' => array_values($rm['sems'])], $rekapMapels), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        const REKAP_ROWS = <?= json_encode($exportMatrixRows ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

        function ensureRekapXLSX() {
            return new Promise((resolve, reject) => {
                if (typeof XLSX !== 'undefined') return resolve();
                const s = document.createElement('script');
                s.src = 'https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js';
                s.onload = () => typeof XLSX !== 'undefined' ? resolve() : reject(new Error('Library Excel gagal dimuat.'));
                s.onerror = () => reject(new Error('Tidak dapat memuat library Excel (periksa koneksi internet).'));
                document.head.appendChild(s);
            });
        }

        async function exportRekapExcel() {
            if (!REKAP_ROWS.length) { alert('Tidak ada data untuk diekspor.'); return; }
            try {
                await ensureRekapXLSX();
                const h1 = ['No', 'NIS', 'NISN', 'NAMA', 'KELAS'];
                const h2 = ['', '', '', '', ''];
                const hCode = ['', '', '', '', ''];
                const merges = [
                    { s: { r: 1, c: 0 }, e: { r: 2, c: 0 } },
                    { s: { r: 1, c: 1 }, e: { r: 2, c: 1 } },
                    { s: { r: 1, c: 2 }, e: { r: 2, c: 2 } },
                    { s: { r: 1, c: 3 }, e: { r: 2, c: 3 } },
                    { s: { r: 1, c: 4 }, e: { r: 2, c: 4 } }
                ];

                let colPtr = 5;
                REKAP_MAPELS.forEach(m => {
                    const span = m.sems.length;
                    h1.push(m.nama);
                    hCode.push(m.kode);
                    for (let i = 1; i < span; i++) { h1.push(''); hCode.push(''); }
                    m.sems.forEach(s => h2.push(Number(s)));
                    if (span > 1) {
                        merges.push({ s: { r: 0, c: colPtr }, e: { r: 0, c: colPtr + span - 1 } });
                        merges.push({ s: { r: 1, c: colPtr }, e: { r: 1, c: colPtr + span - 1 } });
                    }
                    colPtr += span;
                });

                h1.push('RATA-RATA'); h2.push(''); hCode.push('');
                merges.push({ s: { r: 1, c: colPtr }, e: { r: 2, c: colPtr } });

                const aoa = [hCode, h1, h2, ...REKAP_ROWS];
                const wb = XLSX.utils.book_new();
                const ws = XLSX.utils.aoa_to_sheet(aoa);
                ws['!merges'] = merges;

                // Jaga NIS & NISN tetap bertipe teks (angka nol di depan tidak hilang)
                for (let r = 4; r <= aoa.length; r++) {
                    if (ws['B' + r]) { ws['B' + r].t = 's'; ws['B' + r].z = '@'; }
                    if (ws['C' + r]) { ws['C' + r].t = 's'; ws['C' + r].z = '@'; }
                }

                XLSX.utils.book_append_sheet(wb, ws, 'Rekap_Nilai');
                XLSX.writeFile(wb, 'Rekap_Nilai_Siswa_Sem1-6_' + new Date().toISOString().slice(0, 10) + '.xlsx');
            } catch (err) {
                alert(err.message);
            }
        }
        </script>

    <?php else: ?>
        <?php require_role(['admin_utama', 'admin_lembaga']); ?>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:10px;">
            <p style="color:var(--text-muted);">Atur daftar mata pelajaran, kode leger RDM, dan rombel berlakunya.</p>
            <button type="button" class="btn btn-primary" onclick="openMapelModal(0)"><i class="fa-solid fa-plus"></i> Tambah Mata Pelajaran</button>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead><tr><th>Urutan</th><th>Kelompok</th><th>Nama Mata Pelajaran</th><th>Kode Leger</th><th>Berlaku di Kelas</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($mapelAll as $m):
                        $badges = [];
                        if ((int)$m['ada_x'] === 1) $badges[] = '<span class="badge badge-info">X</span>';
                        $txi = trim((string)($m['target_xi'] ?? ''));
                        $txii = trim((string)($m['target_xii'] ?? ''));
                        if ($txi !== '') $badges[] = '<span class="badge badge-info">XI: ' . e($txi) . '</span>';
                        if ($txii !== '') $badges[] = '<span class="badge badge-info">XII: ' . e($txii) . '</span>';
                    ?>
                    <tr>
                        <td class="text-center"><strong>#<?= (int)$m['urutan'] ?></strong></td>
                        <td class="text-center"><span class="badge badge-info"><?= e($m['kelompok']) ?></span></td>
                        <td><strong><?= e($m['nama_mapel']) ?></strong></td>
                        <td class="text-center"><?= !empty($m['kode_leger']) ? '<code>' . e($m['kode_leger']) . '</code>' : '-' ?></td>
                        <td><div style="display:flex;gap:4px;flex-wrap:wrap;"><?= $badges ? implode('', $badges) : '<span class="badge badge-danger">Tidak ada</span>' ?></div></td>
                        <td class="text-center"><?= $m['is_active'] ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge badge-warning">Nonaktif</span>' ?></td>
                        <td class="text-center">
                            <div style="display:flex;gap:5px;justify-content:center;">
                                <button type="button" class="btn btn-outline btn-sm" onclick="openMapelModal(<?= (int)$m['id'] ?>)">Edit</button>
                                <form method="POST" data-confirm="Hapus mata pelajaran '<?= e($m['nama_mapel']) ?>'?">
                                    <?= csrf_field() ?><input type="hidden" name="act" value="delete_mapel"><input type="hidden" name="id" value="<?= $m['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="modal-backdrop" id="modalMapel" style="align-items:flex-start;padding-top:24px;overflow-y:auto;" onclick="if(event.target===this) this.classList.remove('open')">
            <div class="modal-box" style="max-width:680px;margin-top:0;">
                <div class="modal-header">
                    <h3 id="mTitle">Tambah Mata Pelajaran</h3>
                    <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('modalMapel').classList.remove('open')">Tutup</button>
                </div>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="act" value="save_mapel">
                    <input type="hidden" name="id" id="mp_id" value="0">
                    <div class="grid-2">
                        <div class="form-group"><label>Kelompok *</label>
                            <select name="kelompok" id="mp_kelompok">
                                <option value="A_Umum">A. Mata Pelajaran Umum</option>
                                <option value="B_Pilihan">B. Mata Pelajaran Pilihan</option>
                                <option value="C_Mulok">C. Muatan Lokal</option>
                            </select>
                        </div>
                        <div class="form-group"><label>Jenjang</label>
                            <select name="jenjang_id" id="mp_jenjang">
                                <option value="">Semua Jenjang</option>
                                <?php foreach ($jenjangList as $j): ?><option value="<?= $j['id'] ?>"><?= e($j['nama_jenjang']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="grid-3">
                        <div class="form-group"><label>Nama Mata Pelajaran *</label><input type="text" name="nama_mapel" id="mp_nama" required></div>
                        <div class="form-group"><label>Kode Leger (RDM)</label><input type="text" name="kode_leger" id="mp_kode" placeholder="QH / BIO / TAQ"></div>
                        <div class="form-group"><label>Urutan Tampil</label><input type="number" name="urutan" id="mp_urutan" value="1"></div>
                    </div>

                    <div class="form-group" style="padding:12px;border:1px solid var(--border);border-radius:10px;background:var(--primary-soft);">
                        <label style="margin-bottom:8px;">Berlaku di Kelas X:</label>
                        <label style="display:inline-flex;align-items:center;gap:6px;font-weight:500;">
                            <input type="checkbox" name="ada_x" id="mp_adax" checked style="width:auto;"> Berlaku untuk Kelas X
                        </label>

                        <label style="margin-top:12px;margin-bottom:6px;">Berlaku di Kelas XI:</label>
                        <div style="display:flex;flex-wrap:wrap;gap:10px;">
                            <?php foreach ($opsiXI as $ox): ?>
                                <label style="display:inline-flex;align-items:center;gap:5px;font-weight:500;background:var(--surface-solid);padding:4px 9px;border-radius:8px;border:1px solid var(--border);cursor:pointer;">
                                    <input type="checkbox" name="target_xi[]" class="chk-xi" value="<?= $ox ?>" onchange="handleUmumToggle('chk-xi', this)" style="width:auto;"> <?= $ox ?>
                                </label>
                            <?php endforeach; ?>
                        </div>

                        <label style="margin-top:12px;margin-bottom:6px;">Berlaku di Kelas XII:</label>
                        <div style="display:flex;flex-wrap:wrap;gap:10px;">
                            <?php foreach ($opsiXII as $oxii): ?>
                                <label style="display:inline-flex;align-items:center;gap:5px;font-weight:500;background:var(--surface-solid);padding:4px 9px;border-radius:8px;border:1px solid var(--border);cursor:pointer;">
                                    <input type="checkbox" name="target_xii[]" class="chk-xii" value="<?= $oxii ?>" onchange="handleUmumToggle('chk-xii', this)" style="width:auto;"> <?= $oxii ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="is_active" id="mp_act" checked style="width:auto;"> Aktif Tampil di Buku Induk</label>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Mata Pelajaran</button>
                </form>
            </div>
        </div>
        <script>
        const MAPEL_BY_ID = <?= json_encode($mapelById, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

        function handleUmumToggle(clsName, el) {
            const all = document.querySelectorAll('.' + clsName);
            if (el.value === 'Umum' && el.checked) {
                all.forEach(c => { if (c.value !== 'Umum') c.checked = false; });
            } else if (el.value !== 'Umum' && el.checked) {
                all.forEach(c => { if (c.value === 'Umum') c.checked = false; });
            }
        }

        function openMapelModal(id) {
            const m = id ? MAPEL_BY_ID[id] : null;
            document.getElementById('mTitle').textContent = m ? ('Edit Mata Pelajaran: ' + m.nama_mapel) : 'Tambah Mata Pelajaran';
            document.getElementById('mp_id').value = m ? m.id : 0;
            document.getElementById('mp_kelompok').value = m ? m.kelompok : 'A_Umum';
            document.getElementById('mp_jenjang').value = m ? (m.jenjang_id || '') : '';
            document.getElementById('mp_nama').value = m ? m.nama_mapel : '';
            document.getElementById('mp_kode').value = m ? (m.kode_leger || '') : '';
            document.getElementById('mp_urutan').value = m ? m.urutan : 1;
            document.getElementById('mp_adax').checked = m ? Number(m.ada_x) === 1 : true;
            document.getElementById('mp_act').checked = m ? Number(m.is_active) === 1 : true;

            const xiVals = m ? String(m.target_xi || '').split(',').map(s => s.trim()).filter(Boolean) : ['Umum'];
            document.querySelectorAll('.chk-xi').forEach(c => { c.checked = xiVals.includes(c.value); });

            const xiiVals = m ? String(m.target_xii || '').split(',').map(s => s.trim()).filter(Boolean) : ['Umum'];
            document.querySelectorAll('.chk-xii').forEach(c => { c.checked = xiiVals.includes(c.value); });

            document.getElementById('modalMapel').classList.add('open');
        }
        </script>
    <?php endif; ?>
</div>