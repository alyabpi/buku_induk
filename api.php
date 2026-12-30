<?php
require_once __DIR__ . '/config/database.php';
header('Content-Type: application/json; charset=utf-8');

if (!current_user()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sesi login Anda telah berakhir. Silakan refresh dan login kembali.']);
    exit;
}

if (!function_exists('format_nisn')) {
    function format_nisn($nisn): ?string {
        $clean = preg_replace('/\D/', '', trim((string)$nisn));
        if ($clean === '') return null;
        return strlen($clean) < 10 ? str_pad($clean, 10, '0', STR_PAD_LEFT) : $clean;
    }
}

$action = $_GET['action'] ?? '';
$lembagaId = active_lembaga_id();

function normalize_excel_date($val): ?string {
    $val = trim((string)$val);
    if ($val === '') return null;
    if (is_numeric($val) && (float)$val > 10000 && (float)$val < 90000) {
        $unix = ((int)$val - 25569) * 86400;
        return gmdate('Y-m-d', $unix);
    }
    $clean = str_replace('/', '-', $val);
    $ts = strtotime($clean);
    return $ts ? date('Y-m-d', $ts) : null;
}

function ensure_nilai_tables_api(PDO $pdo): void {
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
}

try {
    if ($action === 'import_students' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $rawBody = file_get_contents('php://input');
        $input = json_decode($rawBody, true);
        if (!is_array($input)) {
            throw new RuntimeException('Format payload JSON tidak valid.');
        }

        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? '');
        if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            throw new RuntimeException('Token keamanan (CSRF) tidak valid. Silakan refresh halaman ini.');
        }

        if (!has_role(['admin_utama', 'admin_lembaga', 'operator'])) {
            throw new RuntimeException('Peran Anda tidak memiliki izin untuk mengimpor data.');
        }

        $jenjangId = (int)($input['jenjang_id'] ?? 0);
        $defaultKelasId = !empty($input['kelas_id']) ? (int)$input['kelas_id'] : null;
        $rows = $input['rows'] ?? [];
        $dryRun = !empty($input['dry_run']);

        if (!$jenjangId) {
            throw new RuntimeException('Target Jenjang belum dipilih. Tambahkan jenjang di Pengaturan Jenjang terlebih dahulu.');
        }
        if (!is_array($rows) || count($rows) === 0) {
            throw new RuntimeException('File Excel/CSV kosong atau tidak memiliki baris data.');
        }

        $fields = get_form_fields($lembagaId, $jenjangId, true);
        $labelToKey = [];
        foreach ($fields as $f) {
            $labelToKey[strtolower(trim($f['field_label']))] = $f['field_key'];
            $labelToKey[strtolower(trim($f['field_key']))] = $f['field_key'];
        }

        $aliases = [
            'nama' => 'nama_lengkap',
            'nama siswa' => 'nama_lengkap',
            'jk' => 'jenis_kelamin',
            'l/p' => 'jenis_kelamin',
            'tgl lahir' => 'tanggal_lahir',
            'no hp' => 'telepon',
            'hp' => 'telepon',
            'no_hp' => 'telepon',
            'alamat siswa' => 'alamat',
        ];

        $kelasMap = [];
        $kStmt = db()->prepare("SELECT id, nama_kelas FROM kelas WHERE lembaga_id = ?");
        $kStmt->execute([$lembagaId]);
        foreach ($kStmt->fetchAll() as $kl) {
            $kelasMap[strtolower(trim($kl['nama_kelas']))] = (int)$kl['id'];
        }

        $sukses = 0;
        $gagal = [];
        $pdo = db();

        foreach ($rows as $idx => $rawRow) {
            $barisKe = $idx + 2;
            if (!is_array($rawRow)) continue;

            $row = [];
            foreach ($rawRow as $k => $v) {
                $lk = strtolower(trim((string)$k));
                $mappedKey = $labelToKey[$lk] ?? ($aliases[$lk] ?? $lk);
                $row[$mappedKey] = is_string($v) ? trim($v) : $v;
            }

            $nonEmpty = array_filter($row, fn($val) => trim((string)$val) !== '');
            if (!$nonEmpty) continue;

            $nis = trim((string)($row['nis'] ?? ''));
            $nama = trim((string)($row['nama_lengkap'] ?? ''));
            $jkRaw = strtoupper(trim((string)($row['jenis_kelamin'] ?? 'L')));
            if ($jkRaw === 'LAKI-LAKI' || $jkRaw === 'LAKI LAKI') $jk = 'L';
            elseif ($jkRaw === 'PEREMPUAN') $jk = 'P';
            else $jk = $jkRaw;

            if ($nis === '' || $nama === '') {
                $gagal[] = "Baris $barisKe: Kolom NIS dan Nama Lengkap wajib diisi.";
                continue;
            }
            if (!in_array($jk, ['L', 'P'], true)) {
                $gagal[] = "Baris $barisKe ($nama): Jenis kelamin harus L atau P (terbaca: '$jkRaw').";
                continue;
            }

            $nisn = format_nisn((string)($row['nisn'] ?? '')) ?? '';
            if ($nisn !== '' && strlen($nisn) !== 10) {
                $gagal[] = "Baris $barisKe ($nama): NISN tidak valid (harus maksimal 10 digit angka, terbaca: '$nisn').";
                continue;
            }

            $nik = trim((string)($row['nik'] ?? ''));
            $dupStmt = $pdo->prepare("SELECT id FROM siswa WHERE lembaga_id = ? AND (nis = ? OR (? != '' AND nisn = ?) OR (? != '' AND nik = ?)) LIMIT 1");
            $dupStmt->execute([$lembagaId, $nis, $nisn, $nisn, $nik, $nik]);
            if ($dupStmt->fetch()) {
                $gagal[] = "Baris $barisKe ($nama): Duplikasi NIS ($nis) / NISN / NIK sudah ada di database.";
                continue;
            }

            if ($dryRun) {
                $sukses++;
                continue;
            }

            $rowKelasId = $defaultKelasId;
            if (!empty($row['kelas'])) {
                $kName = strtolower(trim((string)$row['kelas']));
                if (isset($kelasMap[$kName])) $rowKelasId = $kelasMap[$kName];
            }

            $pdo->beginTransaction();
            try {
                $tglLahir = normalize_excel_date($row['tanggal_lahir'] ?? '');
                $tglDiterima = normalize_excel_date($row['tanggal_diterima'] ?? '') ?: date('Y-m-d');
                $tahunMasuk = trim((string)($row['tahun_masuk'] ?? date('Y')));

                $stmtS = $pdo->prepare("INSERT INTO siswa (lembaga_id, jenjang_id, kelas_id, nis, nisn, nama_lengkap, nama_panggilan, jenis_kelamin, tempat_lahir, tanggal_lahir, agama, kewarganegaraan, nik, no_kk, alamat, telepon, email, tahun_masuk, tanggal_diterima, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Aktif')");
                $stmtS->execute([
                    $lembagaId, $jenjangId, $rowKelasId, $nis, $nisn ?: null, $nama,
                    ($row['nama_panggilan'] ?? '') !== '' ? $row['nama_panggilan'] : null,
                    $jk,
                    ($row['tempat_lahir'] ?? '') !== '' ? $row['tempat_lahir'] : null,
                    $tglLahir,
                    ($row['agama'] ?? '') !== '' ? $row['agama'] : 'Islam',
                    ($row['kewarganegaraan'] ?? '') !== '' ? $row['kewarganegaraan'] : 'Indonesia',
                    $nik ?: null,
                    ($row['no_kk'] ?? '') !== '' ? $row['no_kk'] : null,
                    ($row['alamat'] ?? '') !== '' ? $row['alamat'] : null,
                    ($row['telepon'] ?? '') !== '' ? $row['telepon'] : null,
                    ($row['email'] ?? '') !== '' ? $row['email'] : null,
                    $tahunMasuk, $tglDiterima
                ]);
                $siswaId = (int)$pdo->lastInsertId();

                $stmtO = $pdo->prepare("INSERT INTO orang_tua (siswa_id, nama_ayah, nik_ayah, pekerjaan_ayah, pendidikan_ayah, penghasilan_ayah, telepon_ayah, nama_ibu, nik_ibu, pekerjaan_ibu, pendidikan_ibu, penghasilan_ibu, telepon_ibu, nama_wali, nik_wali, pekerjaan_wali, telepon_wali, alamat_ortu) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                $stmtO->execute([
                    $siswaId,
                    $row['nama_ayah'] ?? null, $row['nik_ayah'] ?? null, $row['pekerjaan_ayah'] ?? null,
                    $row['pendidikan_ayah'] ?? null, $row['penghasilan_ayah'] ?? null, $row['telepon_ayah'] ?? null,
                    $row['nama_ibu'] ?? null, $row['nik_ibu'] ?? null, $row['pekerjaan_ibu'] ?? null,
                    $row['pendidikan_ibu'] ?? null, $row['penghasilan_ibu'] ?? null, $row['telepon_ibu'] ?? null,
                    $row['nama_wali'] ?? null, $row['nik_wali'] ?? null, $row['pekerjaan_wali'] ?? null,
                    $row['telepon_wali'] ?? null, $row['alamat_ortu'] ?? null
                ]);

                $stmtR = $pdo->prepare("INSERT INTO riwayat_pendidikan (siswa_id, asal_sekolah, jenjang_sebelumnya, tahun_masuk, tanggal_diterima, kelas_awal, no_peserta_ujian, no_ijazah_sebelumnya) VALUES (?,?,?,?,?,?,?,?)");
                $stmtR->execute([
                    $siswaId, $row['asal_sekolah'] ?? null, $row['jenjang_sebelumnya'] ?? null,
                    $tahunMasuk, $tglDiterima, $row['kelas_awal'] ?? null,
                    $row['no_peserta_ujian'] ?? null, $row['no_ijazah_sebelumnya'] ?? null
                ]);

                if ($rowKelasId) {
                    $namaKelas = (string)$pdo->query("SELECT nama_kelas FROM kelas WHERE id = " . (int)$rowKelasId)->fetchColumn();
                    $ta = (string)$pdo->query("SELECT tahun_ajaran_aktif FROM lembaga WHERE id = " . (int)$lembagaId)->fetchColumn() ?: date('Y');
                    $pdo->prepare("INSERT INTO riwayat_kelas (siswa_id, kelas_tujuan_id, nama_kelas_tujuan, tahun_ajaran, jenis_perubahan, tanggal_perubahan, keterangan, created_by) VALUES (?,?,?,?, 'Masuk Awal', ?, 'Impor Excel', ?)")
                        ->execute([$siswaId, $rowKelasId, $namaKelas, $ta, $tglDiterima, current_user()['id']]);
                }

                $stmtC = $pdo->prepare("INSERT INTO siswa_custom_values (siswa_id, field_id, nilai) VALUES (?,?,?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)");
                foreach ($fields as $f) {
                    if ((int)$f['is_core'] === 0 && isset($row[$f['field_key']]) && trim((string)$row[$f['field_key']]) !== '') {
                        $stmtC->execute([$siswaId, $f['id'], trim((string)$row[$f['field_key']])]);
                    }
                }

                $pdo->commit();
                $sukses++;
            } catch (Throwable $ex) {
                $pdo->rollBack();
                $gagal[] = "Baris $barisKe ($nama): " . $ex->getMessage();
            }
        }

        if (!$dryRun) {
            log_aktivitas('IMPOR_EXCEL', 'Impor Data', "Berhasil: $sukses, Gagal: " . count($gagal));
        }
        echo json_encode(['ok' => true, 'dry_run' => $dryRun, 'sukses' => $sukses, 'gagal' => $gagal]);
        exit;
    }

    if ($action === 'grade_template_data') {
        $pdo = db();
        ensure_nilai_tables_api($pdo);
        $kelasId = (int)($_GET['kelas_id'] ?? 0);

        $sql = "SELECT s.id, s.nis, s.nama_lengkap, k.nama_kelas, p.data_json
                FROM siswa s
                LEFT JOIN kelas k ON s.kelas_id = k.id
                LEFT JOIN siswa_penilaian_induk p ON s.id = p.siswa_id
                WHERE s.lembaga_id = ?";
        $params = [$lembagaId];
        if ($kelasId > 0) {
            $sql .= " AND s.kelas_id = ?";
            $params[] = $kelasId;
        }
        $sql .= " ORDER BY k.nama_kelas ASC, s.nama_lengkap ASC";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $students = [];
        foreach ($st->fetchAll() as $row) {
            $students[] = [
                'nis' => $row['nis'],
                'nama_lengkap' => $row['nama_lengkap'],
                'kelas' => $row['nama_kelas'] ?: '',
                'nilai' => $row['data_json'] ? (json_decode($row['data_json'], true) ?: []) : []
            ];
        }

        $mpStmt = $pdo->prepare("SELECT id, kelompok, nama_mapel, kode_leger, ada_x, ada_xi, ada_xii, target_xi, target_xii, urutan FROM mata_pelajaran WHERE lembaga_id = ? AND is_active = 1 ORDER BY kelompok ASC, urutan ASC, id ASC");
        $mpStmt->execute([$lembagaId]);
        $mapel = $mpStmt->fetchAll();

        echo json_encode(['ok' => true, 'mapel' => $mapel, 'students' => $students]);
        exit;
    }

    if ($action === 'import_grades' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $pdo = db();
        ensure_nilai_tables_api($pdo);
        $rawBody = file_get_contents('php://input');
        $input = json_decode($rawBody, true);
        if (!is_array($input)) {
            throw new RuntimeException('Format payload JSON tidak valid.');
        }

        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? '');
        if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            throw new RuntimeException('Token keamanan (CSRF) tidak valid. Silakan refresh halaman ini.');
        }
        if (!has_role(['admin_utama', 'admin_lembaga', 'operator'])) {
            throw new RuntimeException('Peran Anda tidak memiliki izin untuk mengimpor nilai.');
        }

        $rows = $input['rows'] ?? [];
        $overwriteEmpty = !empty($input['overwrite_empty']);
        if (!is_array($rows) || count($rows) === 0) {
            throw new RuntimeException('Berkas Excel/CSV tidak memiliki baris data nilai.');
        }

        $findSiswa = $pdo->prepare("SELECT id, nama_lengkap FROM siswa WHERE lembaga_id = ? AND TRIM(nis) = ? LIMIT 1");
        $getOldNilai = $pdo->prepare("SELECT data_json FROM siswa_penilaian_induk WHERE siswa_id = ?");
        $saveNilai = $pdo->prepare("INSERT INTO siswa_penilaian_induk (siswa_id, data_json) VALUES (?, ?) ON DUPLICATE KEY UPDATE data_json = VALUES(data_json)");

        $sukses = 0;
        $gagal = [];

        foreach ($rows as $idx => $rawRow) {
            $barisKe = $idx + 2;
            if (!is_array($rawRow)) continue;

            $nis = '';
            foreach ($rawRow as $k => $v) {
                if (strtolower(trim((string)$k)) === 'nis') {
                    $nis = trim((string)$v);
                    break;
                }
            }
            if ($nis === '') {
                $nonEmpty = array_filter($rawRow, fn($val) => trim((string)$val) !== '');
                if (!$nonEmpty) continue;
                $gagal[] = "Baris $barisKe: Kolom NIS kosong.";
                continue;
            }

            $findSiswa->execute([$lembagaId, $nis]);
            $siswa = $findSiswa->fetch();
            if (!$siswa) {
                $gagal[] = "Baris $barisKe: Siswa dengan NIS '$nis' tidak ditemukan pada lembaga ini.";
                continue;
            }

            $sid = (int)$siswa['id'];
            $getOldNilai->execute([$sid]);
            $oldJson = $getOldNilai->fetchColumn();
            $data = $oldJson ? (json_decode($oldJson, true) ?: []) : [];
            if (!isset($data['umum'])) $data['umum'] = [];
            if (!isset($data['pilihan'])) $data['pilihan'] = [];
            if (!isset($data['mulok'])) $data['mulok'] = [];
            if (!isset($data['ekskul'])) $data['ekskul'] = [];
            if (!isset($data['absensi'])) $data['absensi'] = [];

            foreach ($rawRow as $header => $rawVal) {
                $h = trim((string)$header);
                $val = trim((string)$rawVal);
                if ($val === '' && !$overwriteEmpty) continue;

                if (preg_match('/^\[U(\d+)\].*-\s*(X1|X2|XI1|XI2|XII1|XII2|IJZ)$/i', $h, $m)) {
                    $data['umum'][(int)$m[1]][strtolower($m[2])] = $val;
                } elseif (preg_match('/^\[P(\d+)\].*-\s*(Nama|X1|X2|XI1|XI2|XII1|XII2|IJZ)$/i', $h, $m)) {
                    $data['pilihan'][(int)$m[1]][strtolower($m[2])] = $val;
                } elseif (preg_match('/^\[M(\d+)\].*-\s*(Nama|X1|X2|XI1|XI2|XII1|XII2|IJZ)$/i', $h, $m)) {
                    $data['mulok'][(int)$m[1]][strtolower($m[2])] = $val;
                } elseif (preg_match('/^\[E(\d+)\].*-\s*(Nama|X|XI|XII)$/i', $h, $m)) {
                    $data['ekskul'][(int)$m[1]][strtolower($m[2])] = $val;
                } elseif (preg_match('/^\[ABS\]\s*(Sakit|Izin|Alpa)\s*-\s*(X1|X2|XI1|XI2|XII1|XII2)$/i', $h, $m)) {
                    $jenis = ucfirst(strtolower($m[1]));
                    $data['absensi'][$jenis][strtolower($m[2])] = $val;
                }
            }

            $saveNilai->execute([$sid, json_encode($data, JSON_UNESCAPED_UNICODE)]);
            $sukses++;
        }

        log_aktivitas('IMPOR_NILAI', 'Nilai & Mapel', "Berhasil impor nilai: $sukses siswa, Gagal: " . count($gagal));
        echo json_encode(['ok' => true, 'sukses' => $sukses, 'gagal' => $gagal]);
        exit;
    }

    if ($action === 'import_legger' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $pdo = db();
        ensure_nilai_tables_api($pdo);
        $rawBody = file_get_contents('php://input');
        $input = json_decode($rawBody, true);
        if (!is_array($input)) {
            throw new RuntimeException('Format payload JSON tidak valid.');
        }

        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? '');
        if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            throw new RuntimeException('Token keamanan (CSRF) tidak valid. Silakan refresh halaman ini.');
        }
        if (!has_role(['admin_utama', 'admin_lembaga', 'operator'])) {
            throw new RuntimeException('Peran Anda tidak memiliki izin untuk mengimpor leger.');
        }

        $semesterKey = strtolower(trim((string)($input['semester'] ?? '')));
        if (!in_array($semesterKey, ['x1', 'x2', 'xi1', 'xi2', 'xii1', 'xii2', 'ijz'], true)) {
            throw new RuntimeException('Target semester tidak valid.');
        }

        $mappings = $input['mappings'] ?? [];
        $rows = $input['rows'] ?? [];
        $kelasLeger = trim((string)($input['kelas_leger'] ?? ''));

        if (!is_array($mappings) || !is_array($rows) || count($rows) === 0) {
            throw new RuntimeException('Data pemetaan atau baris nilai leger kosong.');
        }

        // Ambil daftar mapel eksisting
        $mapelRows = $pdo->query("SELECT * FROM mata_pelajaran WHERE lembaga_id = $lembagaId")->fetchAll();
        $mapelById = [];
        $mapelByCode = [];
        foreach ($mapelRows as $mr) {
            $mapelById[(int)$mr['id']] = $mr;
            if (!empty($mr['kode_leger'])) {
                $mapelByCode[strtoupper(trim($mr['kode_leger']))] = $mr;
            }
        }

        // Siapkan target mapel per kolom leger (auto-create bila dipilih auto_pilihan / auto_mulok)
        $resolvedColTargets = [];
        $insMapel = $pdo->prepare("INSERT INTO mata_pelajaran (lembaga_id, jenjang_id, kelompok, nama_mapel, kode_leger, hanya_tingkat_awal, ada_x, ada_xi, ada_xii, target_xi, target_xii, urutan, is_active) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");

        foreach ($mappings as $mp) {
            $colIdx = (int)$mp['col_idx'];
            $code = strtoupper(trim((string)($mp['code'] ?? '')));
            $target = trim((string)($mp['target'] ?? 'ignore'));
            $customName = trim((string)($mp['nama_mapel'] ?? $code));

            if ($target === 'ignore' || $target === '') continue;

            if (str_starts_with($target, 'mapel:')) {
                $mid = (int)substr($target, 6);
                if (isset($mapelById[$mid])) {
                    $mRow = $mapelById[$mid];
                    $grpKey = $mRow['kelompok'] === 'A_Umum' ? 'umum' : ($mRow['kelompok'] === 'B_Pilihan' ? 'pilihan' : 'mulok');
                    $resolvedColTargets[$colIdx] = ['group' => $grpKey, 'id' => $mid, 'nama' => $mRow['nama_mapel']];
                    // Simpan kode_leger bila belum terisi
                    if (empty($mRow['kode_leger']) && $code !== '') {
                        $pdo->prepare("UPDATE mata_pelajaran SET kode_leger = ? WHERE id = ?")->execute([$code, $mid]);
                    }
                }
            } elseif ($target === 'auto_pilihan' || $target === 'auto_mulok') {
                if (isset($mapelByCode[$code])) {
                    $mRow = $mapelByCode[$code];
                    $grpKey = $mRow['kelompok'] === 'A_Umum' ? 'umum' : ($mRow['kelompok'] === 'B_Pilihan' ? 'pilihan' : 'mulok');
                    $resolvedColTargets[$colIdx] = ['group' => $grpKey, 'id' => (int)$mRow['id'], 'nama' => $mRow['nama_mapel']];
                } else {
                    $kelompok = $target === 'auto_pilihan' ? 'B_Pilihan' : 'C_Mulok';
                    $adaX = $kelompok === 'C_Mulok' ? 1 : 0;
                    $txi = 'Umum';
                    $txii = 'Umum';
                    $nextUrutan = (int)$pdo->query("SELECT COALESCE(MAX(urutan),0)+1 FROM mata_pelajaran WHERE lembaga_id=$lembagaId AND kelompok='$kelompok'")->fetchColumn();
                    $insMapel->execute([$lembagaId, $kelompok, $customName, $code, 0, $adaX, 1, 1, $txi, $txii, $nextUrutan]);
                    $newId = (int)$pdo->lastInsertId();
                    $grpKey = $kelompok === 'B_Pilihan' ? 'pilihan' : 'mulok';
                    $newRow = ['id' => $newId, 'kelompok' => $kelompok, 'nama_mapel' => $customName, 'kode_leger' => $code];
                    $mapelById[$newId] = $newRow;
                    $mapelByCode[$code] = $newRow;
                    $resolvedColTargets[$colIdx] = ['group' => $grpKey, 'id' => $newId, 'nama' => $customName];
                }
            }
        }

        if (!$resolvedColTargets) {
            throw new RuntimeException('Tidak ada kolom mata pelajaran yang dipetakan untuk diimpor.');
        }

        $findByNis = $pdo->prepare("SELECT id, nama_lengkap FROM siswa WHERE lembaga_id = ? AND TRIM(nis) = ? LIMIT 1");
        $findByNisn = $pdo->prepare("SELECT id, nama_lengkap FROM siswa WHERE lembaga_id = ? AND TRIM(nisn) = ? LIMIT 1");
        $getOldNilai = $pdo->prepare("SELECT data_json FROM siswa_penilaian_induk WHERE siswa_id = ?");
        $saveNilai = $pdo->prepare("INSERT INTO siswa_penilaian_induk (siswa_id, data_json) VALUES (?, ?) ON DUPLICATE KEY UPDATE data_json = VALUES(data_json)");

        $sukses = 0;
        $gagal = [];

        foreach ($rows as $rowObj) {
            $rowNum = (int)($rowObj['row_num'] ?? 0);
            $nis = trim((string)($rowObj['nis'] ?? ''));
            $nisn = format_nisn((string)($rowObj['nisn'] ?? '')) ?? '';
            $namaExcel = trim((string)($rowObj['nama'] ?? ''));
            $scores = $rowObj['scores'] ?? [];

            if ($nis === '' && $nisn === '') continue;

            $siswa = null;
            if ($nis !== '') {
                $findByNis->execute([$lembagaId, $nis]);
                $siswa = $findByNis->fetch();
            }
            if (!$siswa && $nisn !== '') {
                $findByNisn->execute([$lembagaId, $nisn]);
                $siswa = $findByNisn->fetch();
            }

            if (!$siswa) {
                $gagal[] = "Baris $rowNum ($namaExcel): Siswa dengan NIS '$nis' / NISN '$nisn' belum terdaftar di Data Peserta Didik.";
                continue;
            }

            $sid = (int)$siswa['id'];
            $getOldNilai->execute([$sid]);
            $oldJson = $getOldNilai->fetchColumn();
            $data = $oldJson ? (json_decode($oldJson, true) ?: []) : [];
            if (!isset($data['umum'])) $data['umum'] = [];
            if (!isset($data['pilihan'])) $data['pilihan'] = [];
            if (!isset($data['mulok'])) $data['mulok'] = [];
            if (!isset($data['ekskul'])) $data['ekskul'] = [];
            if (!isset($data['absensi'])) $data['absensi'] = [];

            foreach ($resolvedColTargets as $colIdx => $targetInfo) {
                $val = isset($scores[(string)$colIdx]) ? trim((string)$scores[(string)$colIdx]) : '';
                if ($val === '') continue;

                $grp = $targetInfo['group'];
                $mid = $targetInfo['id'];
                if ($grp !== 'umum' && empty($data[$grp][$mid]['nama'])) {
                    $data[$grp][$mid]['nama'] = $targetInfo['nama'];
                }
                $data[$grp][$mid][$semesterKey] = $val;
            }

            $saveNilai->execute([$sid, json_encode($data, JSON_UNESCAPED_UNICODE)]);
            $sukses++;
        }

        log_aktivitas('IMPOR_LEGGER', 'Nilai & Mapel', "Leger $kelasLeger ($semesterKey): Berhasil $sukses siswa, Gagal " . count($gagal));
        echo json_encode(['ok' => true, 'sukses' => $sukses, 'gagal' => $gagal]);
        exit;
    }

    if ($action === 'export_students') {
        $jenjangId = (int)($_GET['jenjang_id'] ?? 0);
        $kelasId = (int)($_GET['kelas_id'] ?? 0);
        $tahunMasuk = trim($_GET['tahun_masuk'] ?? '');
        $status = trim($_GET['status'] ?? '');

        $sql = "SELECT s.*, j.nama_jenjang, k.nama_kelas, o.nama_ayah, o.nik_ayah, o.pekerjaan_ayah, o.telepon_ayah, o.nama_ibu, o.nik_ibu, o.pekerjaan_ibu, o.telepon_ibu, o.nama_wali, o.alamat_ortu, r.asal_sekolah, r.jenjang_sebelumnya, r.kelas_awal, r.no_peserta_ujian, r.no_ijazah_sebelumnya
                FROM siswa s
                LEFT JOIN jenjang j ON s.jenjang_id = j.id
                LEFT JOIN kelas k ON s.kelas_id = k.id
                LEFT JOIN orang_tua o ON s.id = o.siswa_id
                LEFT JOIN riwayat_pendidikan r ON s.id = r.siswa_id
                WHERE s.lembaga_id = ?";
        $params = [$lembagaId];
        if ($jenjangId) { $sql .= " AND s.jenjang_id = ?"; $params[] = $jenjangId; }
        if ($kelasId) { $sql .= " AND s.kelas_id = ?"; $params[] = $kelasId; }
        if ($tahunMasuk !== '') { $sql .= " AND s.tahun_masuk = ?"; $params[] = $tahunMasuk; }
        if ($status !== '') { $sql .= " AND s.status = ?"; $params[] = $status; }
        $sql .= " ORDER BY s.nama_lengkap ASC";

        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $customFields = db()->query("SELECT id, field_key, field_label FROM form_fields WHERE is_core = 0 AND is_active = 1 ORDER BY urutan ASC")->fetchAll();
        $customMap = [];
        if ($rows) {
            $ids = implode(',', array_map('intval', array_column($rows, 'id')));
            $cv = db()->query("SELECT siswa_id, field_id, nilai FROM siswa_custom_values WHERE siswa_id IN ($ids)")->fetchAll();
            foreach ($cv as $c) $customMap[$c['siswa_id']][$c['field_id']] = $c['nilai'];
        }
        foreach ($rows as &$r) {
            $r['nisn'] = format_nisn($r['nisn']) ?? '';
            foreach ($customFields as $cf) {
                $r[$cf['field_label']] = $customMap[$r['id']][$cf['id']] ?? '';
            }
            unset($r['id'], $r['lembaga_id'], $r['jenjang_id'], $r['kelas_id'], $r['foto']);
        }
        unset($r);

        log_aktivitas('EKSPOR_DATA', 'Ekspor Data', 'Mengekspor ' . count($rows) . ' data siswa');
        echo json_encode(['ok' => true, 'data' => $rows]);
        exit;
    }

    echo json_encode(['ok' => false, 'message' => 'Aksi tidak dikenali']);
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => $e->getMessage()]);
}