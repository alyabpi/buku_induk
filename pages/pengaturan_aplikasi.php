<?php
$pdo = db();
require_role(['admin_utama']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pairs = [
        'nama_aplikasi' => trim($_POST['nama_aplikasi']),
        'tagline' => trim($_POST['tagline']),
        'tahun_ajaran_default' => trim($_POST['tahun_ajaran_default']),
        'tema_default' => $_POST['tema_default']
    ];
    $stmt = $pdo->prepare("INSERT INTO pengaturan_aplikasi (kunci, nilai) VALUES (?,?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)");
    foreach ($pairs as $k => $v) $stmt->execute([$k, $v]);
    log_aktivitas('UPDATE', 'Pengaturan Aplikasi', 'Memperbarui konfigurasi umum sistem');
    set_flash('success', 'Pengaturan aplikasi berhasil disimpan.');
    header('Location: ?page=pengaturan_aplikasi'); exit;
}
?>
<div class="page-header"><div><h1>Pengaturan Aplikasi</h1><p>Konfigurasi identitas sistem, tahun ajaran default, dan preferensi tema antarmuka.</p></div></div>

<div class="card" style="max-width:640px;">
    <form method="POST">
        <?= csrf_field() ?>
        <div class="form-group"><label>Nama Aplikasi</label><input type="text" name="nama_aplikasi" value="<?= e(get_app_setting('nama_aplikasi', 'E-BUKU INDUK DIGITAL')) ?>" required></div>
        <div class="form-group"><label>Tagline / Subjudul Sistem</label><input type="text" name="tagline" value="<?= e(get_app_setting('tagline', 'Sistem Administrasi Buku Induk Peserta Didik Terpadu')) ?>"></div>
        <div class="grid-2">
            <div class="form-group"><label>Tahun Ajaran Default</label><input type="text" name="tahun_ajaran_default" value="<?= e(get_app_setting('tahun_ajaran_default', '2026/2027')) ?>"></div>
            <div class="form-group"><label>Tema Default</label><select name="tema_default"><option value="light" <?= get_app_setting('tema_default')==='light'?'selected':'' ?>>Light Mode</option><option value="dark" <?= get_app_setting('tema_default')==='dark'?'selected':'' ?>>Dark Mode</option></select></div>
        </div>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan Pengaturan</button>
    </form>
</div>