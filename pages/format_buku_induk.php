<?php
$pdo = db();
$lid = active_lembaga_id();
require_role(['admin_utama', 'admin_lembaga']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $bagian = json_encode($_POST['bagian_tampil'] ?? []);
    $pdo->prepare("INSERT INTO pengaturan_buku_induk (lembaga_id, judul_buku_induk, subjudul, ukuran_kertas, orientasi, margin_atas, margin_bawah, margin_kiri, margin_kanan, tampilkan_logo, tampilkan_kop, tampilkan_foto, tampilkan_nomor_halaman, tampilkan_ttd, kota_ttd, jabatan_ttd, bagian_tampil)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE judul_buku_induk=VALUES(judul_buku_induk), subjudul=VALUES(subjudul), ukuran_kertas=VALUES(ukuran_kertas), orientasi=VALUES(orientasi),
                   margin_atas=VALUES(margin_atas), margin_bawah=VALUES(margin_bawah), margin_kiri=VALUES(margin_kiri), margin_kanan=VALUES(margin_kanan),
                   tampilkan_logo=VALUES(tampilkan_logo), tampilkan_kop=VALUES(tampilkan_kop), tampilkan_foto=VALUES(tampilkan_foto), tampilkan_nomor_halaman=VALUES(tampilkan_nomor_halaman),
                   tampilkan_ttd=VALUES(tampilkan_ttd), kota_ttd=VALUES(kota_ttd), jabatan_ttd=VALUES(jabatan_ttd), bagian_tampil=VALUES(bagian_tampil)")
        ->execute([
            $lid, trim($_POST['judul_buku_induk']), trim($_POST['subjudul']), $_POST['ukuran_kertas'], $_POST['orientasi'],
            (int)$_POST['margin_atas'], (int)$_POST['margin_bawah'], (int)$_POST['margin_kiri'], (int)$_POST['margin_kanan'],
            isset($_POST['tampilkan_logo'])?1:0, isset($_POST['tampilkan_kop'])?1:0, isset($_POST['tampilkan_foto'])?1:0,
            isset($_POST['tampilkan_nomor_halaman'])?1:0, isset($_POST['tampilkan_ttd'])?1:0,
            trim($_POST['kota_ttd']), trim($_POST['jabatan_ttd']), $bagian
        ]);
    log_aktivitas('UPDATE', 'Format Buku Induk', 'Memperbarui format cetak lembaga');
    set_flash('success', 'Pengaturan format buku induk berhasil disimpan.');
    header('Location: ?page=format_buku_induk'); exit;
}

$cfg = $pdo->query("SELECT * FROM pengaturan_buku_induk WHERE lembaga_id = $lid")->fetch() ?: [
    'judul_buku_induk'=>'BUKU INDUK PESERTA DIDIK', 'subjudul'=>'REGISTER INDUK SISWA', 'ukuran_kertas'=>'A4', 'orientasi'=>'portrait',
    'margin_atas'=>15,'margin_bawah'=>15,'margin_kiri'=>15,'margin_kanan'=>15,'tampilkan_logo'=>1,'tampilkan_kop'=>1,'tampilkan_foto'=>1,
    'tampilkan_nomor_halaman'=>1,'tampilkan_ttd'=>1,'kota_ttd'=>'Indonesia','jabatan_ttd'=>'Kepala Madrasah / Sekolah',
    'bagian_tampil'=>'["A_Lembaga","B_Siswa","C_OrangTua","D_Riwayat","E_Tambahan","Riwayat_Kelas","Mutasi_Kelulusan"]'
];
$activeSections = json_decode($cfg['bagian_tampil'] ?: '[]', true) ?: [];
$allSections = [
    'A_Lembaga' => 'A. Identitas Lembaga',
    'B_Siswa' => 'B. Identitas Peserta Didik',
    'C_OrangTua' => 'C. Data Orang Tua & Wali',
    'D_Riwayat' => 'D. Riwayat Pendidikan Awal',
    'E_Tambahan' => 'E. Data Tambahan & Kustom',
    'Riwayat_Kelas' => 'F. Riwayat Kenaikan / Pindah Kelas',
    'Mutasi_Kelulusan' => 'G. Catatan Mutasi & Kelulusan'
];
?>
<div class="page-header"><div><h1>Pengaturan Format Buku Induk</h1><p>Kustomisasi ukuran kertas, margin, kop surat, susunan bagian, nomor halaman, dan tanda tangan.</p></div></div>

<div class="card">
    <form method="POST">
        <?= csrf_field() ?>
        <div class="grid-2">
            <div class="form-group"><label>Judul Buku Induk</label><input type="text" name="judul_buku_induk" value="<?= e($cfg['judul_buku_induk']) ?>"></div>
            <div class="form-group"><label>Subjudul</label><input type="text" name="subjudul" value="<?= e($cfg['subjudul']) ?>"></div>
            <div class="form-group"><label>Ukuran Kertas</label><select name="ukuran_kertas"><option value="A4" <?= $cfg['ukuran_kertas']==='A4'?'selected':'' ?>>A4 (210 x 297 mm)</option><option value="F4" <?= $cfg['ukuran_kertas']==='F4'?'selected':'' ?>>F4 / Folio (215 x 330 mm)</option><option value="Letter" <?= $cfg['ukuran_kertas']==='Letter'?'selected':'' ?>>Letter</option></select></div>
            <div class="form-group"><label>Orientasi</label><select name="orientasi"><option value="portrait" <?= $cfg['orientasi']==='portrait'?'selected':'' ?>>Portrait (Tegak)</option><option value="landscape" <?= $cfg['orientasi']==='landscape'?'selected':'' ?>>Landscape (Mendatar)</option></select></div>
        </div>
        <div class="grid-3" style="grid-template-columns:repeat(4,1fr);">
            <div class="form-group"><label>Margin Atas (mm)</label><input type="number" name="margin_atas" value="<?= (int)$cfg['margin_atas'] ?>"></div>
            <div class="form-group"><label>Margin Bawah (mm)</label><input type="number" name="margin_bawah" value="<?= (int)$cfg['margin_bawah'] ?>"></div>
            <div class="form-group"><label>Margin Kiri (mm)</label><input type="number" name="margin_kiri" value="<?= (int)$cfg['margin_kiri'] ?>"></div>
            <div class="form-group"><label>Margin Kanan (mm)</label><input type="number" name="margin_kanan" value="<?= (int)$cfg['margin_kanan'] ?>"></div>
        </div>
        <div class="grid-2">
            <div class="form-group"><label>Kota Tanda Tangan</label><input type="text" name="kota_ttd" value="<?= e($cfg['kota_ttd']) ?>"></div>
            <div class="form-group"><label>Jabatan Penandatangan</label><input type="text" name="jabatan_ttd" value="<?= e($cfg['jabatan_ttd']) ?>"></div>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:18px;margin:14px 0;">
            <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="tampilkan_kop" <?= $cfg['tampilkan_kop']?'checked':'' ?> style="width:auto;"> Tampilkan Kop Lembaga</label>
            <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="tampilkan_logo" <?= $cfg['tampilkan_logo']?'checked':'' ?> style="width:auto;"> Tampilkan Logo</label>
            <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="tampilkan_foto" <?= $cfg['tampilkan_foto']?'checked':'' ?> style="width:auto;"> Tampilkan Foto Siswa</label>
            <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="tampilkan_nomor_halaman" <?= $cfg['tampilkan_nomor_halaman']?'checked':'' ?> style="width:auto;"> Tampilkan Nomor Halaman</label>
            <label style="display:flex;align-items:center;gap:6px;"><input type="checkbox" name="tampilkan_ttd" <?= $cfg['tampilkan_ttd']?'checked':'' ?> style="width:auto;"> Tampilkan Tanda Tangan Kepala</label>
        </div>

        <div class="form-group">
            <label>Kelompok Data yang Dicetak pada Buku Induk</label>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;padding:12px;border:1px solid var(--border);border-radius:10px;">
                <?php foreach ($allSections as $secKey => $secLabel): ?>
                    <label style="display:flex;align-items:center;gap:8px;font-weight:500;">
                        <input type="checkbox" name="bagian_tampil[]" value="<?= $secKey ?>" <?= in_array($secKey, $activeSections, true)?'checked':'' ?> style="width:auto;">
                        <?= e($secLabel) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Format Buku Induk</button>
    </form>
</div>