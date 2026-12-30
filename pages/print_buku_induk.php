<?php
require_once __DIR__ . '/config/database.php';
require_login();

$pdo = db();
$lid = active_lembaga_id();

// Pastikan tabel nilai buku induk tersedia otomatis
$pdo->exec("CREATE TABLE IF NOT EXISTS `siswa_penilaian_induk` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `siswa_id` INT NOT NULL UNIQUE,
  `data_json` LONGTEXT,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB");

$lembaga = $pdo->query("SELECT * FROM lembaga WHERE id = $lid")->fetch();
$cfg = $pdo->query("SELECT * FROM pengaturan_buku_induk WHERE lembaga_id = $lid")->fetch() ?: [
    'judul_buku_induk' => 'BUKU INDUK SISWA',
    'subjudul' => '',
    'ukuran_kertas' => 'F4',
    'orientasi' => 'portrait',
    'margin_atas' => 10,
    'margin_bawah' => 10,
    'margin_kiri' => 12,
    'margin_kanan' => 12,
    'tampilkan_logo' => 1,
    'tampilkan_kop' => 1,
    'tampilkan_foto' => 1,
    'tampilkan_nomor_halaman' => 1,
    'tampilkan_ttd' => 1,
    'kota_ttd' => 'Pandeglang',
    'jabatan_ttd' => 'Kepala Madrasah'
];

$sql = "SELECT s.*, j.nama_jenjang, k.nama_kelas, o.*, r.*,
        s.id AS sid, s.tahun_masuk AS s_tahun_masuk, s.tanggal_diterima AS s_tgl_diterima
        FROM siswa s
        LEFT JOIN jenjang j ON s.jenjang_id = j.id
        LEFT JOIN kelas k ON s.kelas_id = k.id
        LEFT JOIN orang_tua o ON s.id = o.siswa_id
        LEFT JOIN riwayat_pendidikan r ON s.id = r.siswa_id
        WHERE s.lembaga_id = ?";
$params = [$lid];

if (!empty($_GET['ids'])) {
    $idArr = array_filter(array_map('intval', explode(',', $_GET['ids'])));
    if ($idArr) {
        $sql .= " AND s.id IN (" . implode(',', $idArr) . ")";
    }
} else {
    $mode = $_GET['mode'] ?? 'all';
    if ($mode === 'kelas' && !empty($_GET['kelas_id'])) {
        $sql .= " AND s.kelas_id = ?";
        $params[] = (int)$_GET['kelas_id'];
    } elseif ($mode === 'jenjang' && !empty($_GET['jenjang_id'])) {
        $sql .= " AND s.jenjang_id = ?";
        $params[] = (int)$_GET['jenjang_id'];
    } elseif ($mode === 'tahun' && !empty($_GET['tahun_masuk'])) {
        $sql .= " AND s.tahun_masuk = ?";
        $params[] = trim($_GET['tahun_masuk']);
    }
}
$sql .= " ORDER BY s.nis ASC, s.nama_lengkap ASC";
$st = $pdo->prepare($sql);
$st->execute($params);
$students = $st->fetchAll();

$paperSize = $cfg['ukuran_kertas'] === 'F4' ? '215mm 330mm' : $cfg['ukuran_kertas'];
log_aktivitas('CETAK_BUKU_INDUK', 'Cetak Buku Induk', 'Mencetak ' . count($students) . ' data siswa (Format Resmi)');

$mapelUmum = [
    1 => ["Al Qur'an Hadits", false],
    2 => ["Akidah Akhlak", false],
    3 => ["Fikih", false],
    4 => ["Sejarah Kebudayaan Islam", false],
    5 => ["Bahasa Arab", false],
    6 => ["Pendidikan Pancasila", false],
    7 => ["Bahasa Indonesia", false],
    8 => ["Matematika", false],
    9 => ["Ilmu Pengetahuan Alam (IPA)", true],   // Hanya Kelas X (Fase E)
    10 => ["Ilmu Pengetahuan Sosial (IPS)", true], // Hanya Kelas X (Fase E)
    11 => ["Bahasa Inggris", false],
    12 => ["Penjaskes", false],
    13 => ["Sejarah", false],
    14 => ["Seni Budaya", false],
    15 => ["Prakarya dan Kewirausahaan", false],
];

function fmt_tgl_indo(?string $tgl): string {
    if (!$tgl || $tgl === '0000-00-00') return '-';
    $bulan = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $ts = strtotime($tgl);
    if (!$ts) return $tgl;
    return date('d', $ts) . ' ' . $bulan[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Cetak Buku Induk - <?= e($lembaga['nama_lembaga']) ?></title>
    <style>
        @page {
            size: <?= e($paperSize) ?> <?= e($cfg['orientasi']) ?>;
            margin: <?= (int)$cfg['margin_atas'] ?>mm <?= (int)$cfg['margin_kanan'] ?>mm <?= (int)$cfg['margin_bawah'] ?>mm <?= (int)$cfg['margin_kiri'] ?>mm;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 9.5pt; color: #000; background: #cbd5e1; line-height: 1.3; }
        .no-print {
            position: sticky; top: 0; z-index: 100; background: #0f172a; color: #fff;
            padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; gap: 12px;
        }
        .btn-print { background: #10b981; color: #fff; border: none; padding: 9px 18px; border-radius: 8px; font-weight: 700; cursor: pointer; }
        .sheet-wrap {
            background: #fff; width: 215mm; margin: 18px auto; padding: 12mm 14mm;
            box-shadow: 0 10px 30px rgba(0,0,0,0.18); page-break-after: always;
        }
        .sheet-wrap:last-child { page-break-after: auto; }
        .page-break { page-break-before: always; margin-top: 10px; }

        .doc-header {
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            border-bottom: 2.5px solid #000; padding-bottom: 8px; margin-bottom: 12px;
        }
        .doc-header-logo { width: 68px; flex-shrink: 0; display: flex; align-items: center; justify-content: flex-start; }
        .doc-header-logo img.logo-lembaga { height: 60px; width: auto; max-width: 68px; object-fit: contain; }
        .doc-header-text { flex: 1; text-align: center; line-height: 1.3; }
        .doc-header-text h1 { font-size: 13pt; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; margin: 0; }
        .doc-header-text h2 { font-size: 12pt; font-weight: 800; text-transform: uppercase; margin: 2px 0 0; }
        .doc-header-text h3 { font-size: 10.5pt; font-weight: 700; text-transform: uppercase; margin: 2px 0 0; }

        /* Bagian A - D sesuai grid Excel */
        table.bio-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.bio-table td { padding: 2.5px 4px; vertical-align: top; font-size: 9.5pt; }
        .sec-code { width: 22px; font-weight: 700; }
        .photo-col { width: 105px; text-align: center; vertical-align: top !important; padding-right: 10px !important; }
        .photo-frame {
            width: 28mm; height: 36mm; border: 1px solid #333; display: flex; align-items: center;
            justify-content: center; overflow: hidden; background: #f8fafc; font-size: 8pt; color: #64748b; margin-top: 4px;
        }
        .photo-frame img { width: 100%; height: 100%; object-fit: cover; }
        .sec-heading { font-weight: 700; text-transform: uppercase; padding-top: 6px !important; padding-bottom: 4px !important; }
        .num-col { width: 22px; text-align: center; }
        .lbl-col { width: 180px; }
        .colon-col { width: 12px; text-align: center; }
        .val-col { border-bottom: 1px dotted #cbd5e1; }
        .val-multiline { min-height: 34px; border-bottom: 1px dotted #cbd5e1; }

        /* Bagian E Tabel Penilaian */
        .sec-e-title { font-weight: 700; text-transform: uppercase; margin: 8px 0 6px; font-size: 10pt; }
        table.nilai-tbl { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.nilai-tbl th, table.nilai-tbl td {
            border: 1px solid #000; padding: 2.5px 5px; font-size: 8.5pt; vertical-align: middle;
        }
        table.nilai-tbl th { background: #f2f2f2; font-weight: 700; text-align: center; }
        .tc { text-align: center; }
        .tr { text-align: right; }
        .grp-row td { font-weight: 700; background: #fafafa; }
        .disabled-cell { background: #e5e7eb; }

        .ijazah-tbl { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .ijazah-tbl td { border: 1px solid #000; padding: 3.5px 7px; font-size: 8.8pt; }
        .ijazah-lbl { width: 28%; font-weight: 700; background: #f9fafb; }

        .ttd-wrap { display: flex; justify-content: flex-end; margin-top: 16px; page-break-inside: avoid; }
        .ttd-box { width: 240px; font-size: 9pt; line-height: 1.35; }
        .page-footer { text-align: right; font-size: 8pt; color: #475569; margin-top: 8px; }

        @media print {
            body { background: #fff; }
            .no-print { display: none; }
            .sheet-wrap { width: auto; margin: 0; padding: 0; box-shadow: none; }
        }
    </style>
</head>
<body>
<div class="no-print">
    <div><strong>Pratinjau Buku Induk Resmi</strong> (<?= count($students) ?> peserta didik) — Klik tombol cetak lalu pilih <em>Save as PDF</em> atau Printer.</div>
    <div style="display:flex;gap:10px;align-items:center;">
        <label style="font-size:13px;display:flex;align-items:center;gap:6px;cursor:pointer;">
            <input type="checkbox" id="togglePageBreak" checked onchange="document.querySelectorAll('.nilai-break').forEach(el=>el.classList.toggle('page-break', this.checked))">
            Pisahkan Bagian E (Nilai) ke Halaman 2
        </label>
        <button class="btn-print" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
</div>

<?php if (!$students): ?>
    <div class="sheet-wrap"><p style="text-align:center;padding:40px;">Tidak ada data peserta didik yang sesuai kriteria cetak.</p></div>
<?php else:
    $total = count($students);
    foreach ($students as $idx => $s):
        $sid = (int)$s['sid'];

        // Ambil nilai custom field berdasarkan field_key
        $cvStmt = $pdo->prepare("SELECT ff.field_key, ff.field_label, scv.nilai FROM siswa_custom_values scv JOIN form_fields ff ON scv.field_id = ff.id WHERE scv.siswa_id = ?");
        $cvStmt->execute([$sid]);
        $customByKey = [];
        foreach ($cvStmt->fetchAll() as $c) $customByKey[$c['field_key']] = $c['nilai'];

        // Mutasi Masuk & Mutasi Keluar
        $mutMasuk = $pdo->query("SELECT * FROM mutasi WHERE siswa_id=$sid AND jenis_mutasi='Mutasi Masuk' ORDER BY id DESC LIMIT 1")->fetch();
        $mutKeluar = $pdo->query("SELECT * FROM mutasi WHERE siswa_id=$sid AND jenis_mutasi='Mutasi Keluar' ORDER BY id DESC LIMIT 1")->fetch();
        $lul = $pdo->query("SELECT * FROM kelulusan WHERE siswa_id=$sid ORDER BY id DESC LIMIT 1")->fetch();

        // Data Penilaian Hasil Belajar
        $nRow = $pdo->query("SELECT data_json FROM siswa_penilaian_induk WHERE siswa_id=$sid")->fetchColumn();
        $nData = $nRow ? (json_decode($nRow, true) ?: []) : [];
        $umum = $nData['umum'] ?? [];
        $pilihan = $nData['pilihan'] ?? [];
        $mulok = $nData['mulok'] ?? [];
        $ekskul = $nData['ekskul'] ?? [];
        $absensi = $nData['absensi'] ?? [];

        $ttl = trim(($s['tempat_lahir'] ?: '') . ($s['tanggal_lahir'] ? ', ' . fmt_tgl_indo($s['tanggal_lahir']) : ''), ', ');
        $jkLabel = $s['jenis_kelamin'] === 'P' ? 'Perempuan' : 'Laki-Laki';
        $diterimaTgl = $s['s_tgl_diterima'] ?: ($mutMasuk['tanggal_mutasi'] ?? '');
?>
<div class="sheet-wrap">
    <?php if ($cfg['tampilkan_kop']): ?>
    <div class="doc-header">
        <div class="doc-header-logo">
            <?php if ($cfg['tampilkan_logo'] && !empty($lembaga['logo'])): ?>
                <img src="file.php?path=<?= urlencode($lembaga['logo']) ?>" class="logo-lembaga" alt="Logo">
            <?php endif; ?>
        </div>
        <div class="doc-header-text">
            <h1><?= e($cfg['judul_buku_induk']) ?></h1>
            <h2><?= e($lembaga['nama_lembaga']) ?></h2>
            <h3>TAHUN PELAJARAN <?= e($lembaga['tahun_ajaran_aktif']) ?></h3>
        </div>
        <div class="doc-header-logo"></div>
    </div>
    <?php endif; ?>

    <!-- BAGIAN A: SISWA -->
    <table class="bio-table">
        <tr>
            <td class="sec-code">A.</td>
            <td class="photo-col" rowspan="9">
                <?php if ($cfg['tampilkan_foto']): ?>
                <div class="photo-frame">
                    <?php if ($s['foto']): ?>
                        <img src="file.php?path=<?= urlencode($s['foto']) ?>" alt="Foto Siswa">
                    <?php else: ?>
                        <span>Foto 3x4</span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </td>
            <td colspan="4" class="sec-heading">SISWA</td>
        </tr>
        <tr><td class="sec-code"></td><td class="num-col">1</td><td class="lbl-col">NIS / NISN</td><td class="colon-col">:</td><td class="val-col"><strong><?= e($s['nis']) ?></strong> / <?= e(format_nisn($s['nisn']) ?: '-') ?></td></tr>
        <tr><td class="sec-code"></td><td class="num-col">2</td><td class="lbl-col">NAMA</td><td class="colon-col">:</td><td class="val-col"><strong><?= e($s['nama_lengkap']) ?></strong></td></tr>
        <tr><td class="sec-code"></td><td class="num-col">3</td><td class="lbl-col">Jenis Kelamin</td><td class="colon-col">:</td><td class="val-col"><?= e($jkLabel) ?></td></tr>
        <tr><td class="sec-code"></td><td class="num-col">4</td><td class="lbl-col">Tempat Tanggal Lahir</td><td class="colon-col">:</td><td class="val-col"><?= e($ttl ?: '-') ?></td></tr>
        <tr><td class="sec-code"></td><td class="num-col">5</td><td class="lbl-col">Anak ke</td><td class="colon-col">:</td><td class="val-col"><?= e($customByKey['anak_ke'] ?? '-') ?></td></tr>
        <tr><td class="sec-code"></td><td class="num-col">6</td><td class="lbl-col">Status</td><td class="colon-col">:</td><td class="val-col"><?= e($s['status']) ?></td></tr>
        <tr><td class="sec-code"></td><td class="num-col">7</td><td class="lbl-col">No HP</td><td class="colon-col">:</td><td class="val-col"><?= e($s['telepon'] ?: '-') ?></td></tr>
        <tr><td class="sec-code"></td><td class="num-col">8</td><td class="lbl-col">Alamat</td><td class="colon-col">:</td><td class="val-col val-multiline"><?= e($s['alamat'] ?: '-') ?></td></tr>

        <!-- BAGIAN B: ORANGTUA / WALI -->
        <tr><td class="sec-code" style="padding-top:10px;">B.</td><td class="photo-col"></td><td colspan="4" class="sec-heading" style="padding-top:10px !important;">ORANGTUA / WALI</td></tr>
        <tr><td></td><td></td><td class="num-col">1</td><td class="lbl-col">Nama Ayah</td><td class="colon-col">:</td><td class="val-col"><?= e($s['nama_ayah'] ?: '-') ?></td></tr>
        <tr><td></td><td></td><td class="num-col">2</td><td class="lbl-col">Pekerjaan Ayah</td><td class="colon-col">:</td><td class="val-col"><?= e($s['pekerjaan_ayah'] ?: '-') ?></td></tr>
        <tr><td></td><td></td><td class="num-col">3</td><td class="lbl-col">Agama Ayah</td><td class="colon-col">:</td><td class="val-col"><?= e($customByKey['agama_ayah'] ?? ($s['agama'] ?: '-')) ?></td></tr>
        <tr><td></td><td></td><td class="num-col">4</td><td class="lbl-col">Nama Ibu</td><td class="colon-col">:</td><td class="val-col"><?= e($s['nama_ibu'] ?: '-') ?></td></tr>
        <tr><td></td><td></td><td class="num-col">5</td><td class="lbl-col">Pekerjaan Ibu</td><td class="colon-col">:</td><td class="val-col"><?= e($s['pekerjaan_ibu'] ?: '-') ?></td></tr>
        <tr><td></td><td></td><td class="num-col">6</td><td class="lbl-col">Agama Ibu</td><td class="colon-col">:</td><td class="val-col"><?= e($customByKey['agama_ibu'] ?? ($s['agama'] ?: '-')) ?></td></tr>
        <tr><td></td><td></td><td class="num-col">7</td><td class="lbl-col">Nama Wali</td><td class="colon-col">:</td><td class="val-col"><?= e($s['nama_wali'] ?: '-') ?></td></tr>
        <tr><td></td><td></td><td class="num-col">8</td><td class="lbl-col">Alamat Wali</td><td class="colon-col">:</td><td class="val-col val-multiline"><?= e($s['alamat_ortu'] ?: '-') ?></td></tr>

        <!-- BAGIAN C: MUTASI MASUK -->
        <tr><td class="sec-code" style="padding-top:10px;">C.</td><td class="photo-col"></td><td colspan="4" class="sec-heading" style="padding-top:10px !important;">MUTASI MASUK <?= e($lembaga['nama_lembaga']) ?></td></tr>
        <tr><td></td><td></td><td class="num-col">1</td><td class="lbl-col">Asal Madrasah / Sekolah</td><td class="colon-col">:</td><td class="val-col"><?= e($s['asal_sekolah'] ?: ($mutMasuk['sekolah_asal_tujuan'] ?? '-')) ?></td></tr>
        <tr><td></td><td></td><td class="num-col">2</td><td class="lbl-col">Diterima Tanggal</td><td class="colon-col">:</td><td class="val-col"><?= e($diterimaTgl ? fmt_tgl_indo($diterimaTgl) : '-') ?></td></tr>
        <tr><td></td><td></td><td class="num-col">3</td><td class="lbl-col">Diterima di Kelas</td><td class="colon-col">:</td><td class="val-col"><?= e($s['kelas_awal'] ?: ($s['nama_kelas'] ?: '-')) ?></td></tr>

        <!-- BAGIAN D: MUTASI KELUAR -->
        <tr><td class="sec-code" style="padding-top:10px;">D.</td><td class="photo-col"></td><td colspan="4" class="sec-heading" style="padding-top:10px !important;">MUTASI KELUAR DARI <?= e($lembaga['nama_lembaga']) ?></td></tr>
        <tr><td></td><td></td><td class="num-col">1</td><td class="lbl-col">Tanggal mutasi keluar</td><td class="colon-col">:</td><td class="val-col"><?= e(!empty($mutKeluar['tanggal_mutasi']) ? fmt_tgl_indo($mutKeluar['tanggal_mutasi']) : '-') ?></td></tr>
        <tr><td></td><td></td><td class="num-col">2</td><td class="lbl-col">Mutasi dari kelas</td><td class="colon-col">:</td><td class="val-col"><?= e($mutKeluar ? ($s['nama_kelas'] ?: '-') : '-') ?></td></tr>
        <tr><td></td><td></td><td class="num-col">3</td><td class="lbl-col">Mutasi ke</td><td class="colon-col">:</td><td class="val-col"><?= e($mutKeluar['sekolah_asal_tujuan'] ?? '-') ?></td></tr>
        <tr><td></td><td></td><td class="num-col">4</td><td class="lbl-col">Alasan Mutasi</td><td class="colon-col">:</td><td class="val-col"><?= e($mutKeluar['alasan'] ?? '-') ?></td></tr>
    </table>

    <!-- BAGIAN E: PENILAIAN HASIL BELAJAR -->
    <div class="nilai-break page-break">
        <div class="sec-e-title">E. PENILAIAN HASIL BELAJAR <small style="font-weight:400;">(<?= e($s['nis']) ?> - <?= e($s['nama_lengkap']) ?>)</small></div>

        <table class="nilai-tbl">
            <thead>
                <tr>
                    <th rowspan="3" style="width:28px;">No</th>
                    <th rowspan="3">Mata Pelajaran</th>
                    <th colspan="7">Nilai Perolehan</th>
                </tr>
                <tr>
                    <th colspan="2">KELAS X</th>
                    <th colspan="2">KELAS XI</th>
                    <th colspan="2">KELAS XII</th>
                    <th rowspan="2" style="width:52px;">Ijazah</th>
                </tr>
                <tr>
                    <th style="width:46px;">Ganjil</th><th style="width:46px;">Genap</th>
                    <th style="width:46px;">Ganjil</th><th style="width:46px;">Genap</th>
                    <th style="width:46px;">Ganjil</th><th style="width:46px;">Genap</th>
                </tr>
            </thead>
            <tbody>
                <tr class="grp-row"><td class="tc">A</td><td colspan="8">MATA PELAJARAN UMUM</td></tr>
                <?php foreach ($mapelUmum as $no => [$namaMapel, $xOnly]):
                    $rowVal = $umum[$no] ?? [];
                ?>
                <tr>
                    <td class="tc"><?= $no ?></td>
                    <td><?= e($namaMapel) ?></td>
                    <td class="tc"><?= e($rowVal['x1'] ?? '') ?></td>
                    <td class="tc"><?= e($rowVal['x2'] ?? '') ?></td>
                    <td class="tc <?= $xOnly ? 'disabled-cell' : '' ?>"><?= $xOnly ? '' : e($rowVal['xi1'] ?? '') ?></td>
                    <td class="tc <?= $xOnly ? 'disabled-cell' : '' ?>"><?= $xOnly ? '' : e($rowVal['xi2'] ?? '') ?></td>
                    <td class="tc <?= $xOnly ? 'disabled-cell' : '' ?>"><?= $xOnly ? '' : e($rowVal['xii1'] ?? '') ?></td>
                    <td class="tc <?= $xOnly ? 'disabled-cell' : '' ?>"><?= $xOnly ? '' : e($rowVal['xii2'] ?? '') ?></td>
                    <td class="tc"><?= e($rowVal['ijz'] ?? '') ?></td>
                </tr>
                <?php endforeach; ?>

                <tr class="grp-row"><td class="tc">B</td><td colspan="8">MATA PELAJARAN PILIHAN</td></tr>
                <?php for ($i = 1; $i <= 5; $i++):
                    $pVal = $pilihan[$i] ?? [];
                ?>
                <tr>
                    <td class="tc"><?= $i ?></td>
                    <td><?= e($pVal['nama'] ?? '') ?></td>
                    <td class="disabled-cell"></td>
                    <td class="disabled-cell"></td>
                    <td class="tc"><?= e($pVal['xi1'] ?? '') ?></td>
                    <td class="tc"><?= e($pVal['xi2'] ?? '') ?></td>
                    <td class="tc"><?= e($pVal['xii1'] ?? '') ?></td>
                    <td class="tc"><?= e($pVal['xii2'] ?? '') ?></td>
                    <td class="tc"><?= e($pVal['ijz'] ?? '') ?></td>
                </tr>
                <?php endfor; ?>

                <tr class="grp-row"><td class="tc">C</td><td colspan="8">MUATAN LOKAL</td></tr>
                <?php for ($i = 1; $i <= 2; $i++):
                    $mVal = $mulok[$i] ?? [];
                ?>
                <tr>
                    <td class="tc"><?= $i ?></td>
                    <td><?= e($mVal['nama'] ?? '') ?></td>
                    <td class="tc"><?= e($mVal['x1'] ?? '') ?></td>
                    <td class="tc"><?= e($mVal['x2'] ?? '') ?></td>
                    <td class="tc"><?= e($mVal['xi1'] ?? '') ?></td>
                    <td class="tc"><?= e($mVal['xi2'] ?? '') ?></td>
                    <td class="tc"><?= e($mVal['xii1'] ?? '') ?></td>
                    <td class="tc"><?= e($mVal['xii2'] ?? '') ?></td>
                    <td class="tc"><?= e($mVal['ijz'] ?? '') ?></td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <!-- Ekstrakurikuler -->
        <table class="nilai-tbl">
            <tbody>
                <?php for ($i = 1; $i <= 4; $i++):
                    $ek = $ekskul[$i] ?? [];
                ?>
                <tr>
                    <?php if ($i === 1): ?>
                        <td rowspan="4" style="width:140px;font-weight:700;background:#f2f2f2;">Kegiatan Ekstrakurikuler</td>
                    <?php endif; ?>
                    <td class="tc" style="width:26px;"><?= $i ?></td>
                    <td><?= e($ek['nama'] ?? '') ?></td>
                    <td class="tc" style="width:92px;"><?= e($ek['x'] ?? '') ?></td>
                    <td class="tc" style="width:92px;"><?= e($ek['xi'] ?? '') ?></td>
                    <td class="tc" style="width:92px;"><?= e($ek['xii'] ?? '') ?></td>
                    <td style="width:52px;"></td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <!-- Ketidakhadiran -->
        <table class="nilai-tbl">
            <tbody>
                <?php foreach (['Sakit', 'Izin', 'Alpa'] as $kIdx => $absJenis):
                    $ab = $absensi[$absJenis] ?? [];
                ?>
                <tr>
                    <?php if ($kIdx === 0): ?>
                        <td rowspan="3" style="width:140px;font-weight:700;background:#f2f2f2;">Ketidakhadiran</td>
                    <?php endif; ?>
                    <td style="width:130px;"><?= $absJenis ?></td>
                    <td class="tc" style="width:46px;"><?= e($ab['x1'] ?? '') ?></td>
                    <td class="tc" style="width:46px;"><?= e($ab['x2'] ?? '') ?></td>
                    <td class="tc" style="width:46px;"><?= e($ab['xi1'] ?? '') ?></td>
                    <td class="tc" style="width:46px;"><?= e($ab['xi2'] ?? '') ?></td>
                    <td class="tc" style="width:46px;"><?= e($ab['xii1'] ?? '') ?></td>
                    <td class="tc" style="width:46px;"><?= e($ab['xii2'] ?? '') ?></td>
                    <td style="width:52px;"></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Ijazah -->
        <table class="ijazah-tbl">
            <tr><td class="ijazah-lbl">Nomor Ijazah</td><td><?= e($lul['no_ijazah'] ?? '') ?></td></tr>
            <tr><td class="ijazah-lbl">Tanggal Ijazah</td><td><?= e(!empty($lul['tanggal_lulus']) ? fmt_tgl_indo($lul['tanggal_lulus']) : '') ?></td></tr>
            <tr><td class="ijazah-lbl">Diberikan tanggal</td><td><?= e(!empty($lul['tanggal_lulus']) ? fmt_tgl_indo($lul['tanggal_lulus']) : '') ?></td></tr>
        </table>

        <?php if ($cfg['tampilkan_ttd']): ?>
        <div class="ttd-wrap">
            <div class="ttd-box">
                <div><?= e($cfg['kota_ttd']) ?>, <?= fmt_tgl_indo(date('Y-m-d')) ?></div>
                <div><?= e($cfg['jabatan_ttd']) ?></div>
                <div style="height:48px;"></div>
                <strong><u><?= e($lembaga['kepala_lembaga'] ?: '........................') ?></u></strong><br>
                <small>NIP. <?= e($lembaga['nip_kepala'] ?: '-') ?></small>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($cfg['tampilkan_nomor_halaman']): ?>
        <div class="page-footer">Peserta Didik <?= ($idx + 1) ?> dari <?= $total ?></div>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; endif; ?>
</body>
</html>