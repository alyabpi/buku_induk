<?php
$pdo = db();
require_role(['admin_utama']);

if (isset($_GET['download_backup'])) {
    ob_end_clean();
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $sqlDump = "-- E-BUKU INDUK DIGITAL SQL BACKUP\n-- Tanggal: " . date('Y-m-d H:i:s') . "\n\nSET FOREIGN_KEY_CHECKS = 0;\n\n";

    foreach ($tables as $tbl) {
        $create = $pdo->query("SHOW CREATE TABLE `$tbl`")->fetch();
        $sqlDump .= "DROP TABLE IF EXISTS `$tbl`;\n" . $create['Create Table'] . ";\n\n";
        $rows = $pdo->query("SELECT * FROM `$tbl`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $cols = array_map(fn($c) => "`$c`", array_keys($row));
            $vals = array_map(fn($v) => $v === null ? "NULL" : $pdo->quote((string)$v), array_values($row));
            $sqlDump .= "INSERT INTO `$tbl` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n";
        }
        $sqlDump .= "\n";
    }
    $sqlDump .= "SET FOREIGN_KEY_CHECKS = 1;\n";

    log_aktivitas('BACKUP_DB', 'Backup Database', 'Mengunduh file backup SQL');
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="backup_ebuku_induk_' . date('Ymd_His') . '.sql"');
    echo $sqlDump;
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'restore') {
    verify_csrf();
    if (!empty($_FILES['sql_file']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['sql_file']['name'], PATHINFO_EXTENSION));
        if ($ext !== 'sql') {
            set_flash('error', 'Berkas harus berekstensi .sql');
        } else {
            $content = file_get_contents($_FILES['sql_file']['tmp_name']);
            try {
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
                $statements = array_filter(array_map('trim', preg_split('/;\s*[\r\n]+/', $content)));
                foreach ($statements as $st) {
                    if ($st !== '' && !str_starts_with($st, '--')) {
                        $pdo->exec($st);
                    }
                }
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
                log_aktivitas('RESTORE_DB', 'Restore Database', 'Berhasil merestore database dari SQL');
                set_flash('success', 'Database berhasil direstore sepenuhnya!');
            } catch (Throwable $e) {
                set_flash('error', 'Gagal restore: ' . $e->getMessage());
            }
        }
    }
    header('Location: ?page=backup'); exit;
}
?>
<div class="page-header"><div><h1>Backup & Restore Database</h1><p>Cadangkan seluruh tabel MySQL ke berkas `.sql` atau pulihkan database dari berkas cadangan.</p></div></div>

<div class="grid-2">
    <div class="card">
        <div class="card-header"><div class="card-title"><i class="fa-solid fa-cloud-arrow-down"></i> Backup Database (.SQL)</div></div>
        <p style="margin-bottom:16px;color:var(--text-muted);">Unduh salinan lengkap seluruh struktur tabel dan data (lembaga, jenjang, kelas, siswa, orang tua, riwayat, konfigurasi formulir, pengguna, dan log).</p>
        <a href="?page=backup&download_backup=1" class="btn btn-success"><i class="fa-solid fa-download"></i> Unduh Backup SQL Sekarang</a>
    </div>

    <div class="card">
        <div class="card-header"><div class="card-title"><i class="fa-solid fa-cloud-arrow-up"></i> Restore Database (.SQL)</div></div>
        <div class="alert alert-danger"><i class="fa-solid fa-triangle-exclamation"></i> Perhatian: Proses restore akan menimpa data saat ini dengan isi berkas `.sql` yang diunggah.</div>
        <form method="POST" enctype="multipart/form-data" data-confirm="Yakin ingin menimpa database dengan berkas SQL ini?">
            <?= csrf_field() ?><input type="hidden" name="act" value="restore">
            <div class="form-group"><label>Pilih Berkas Backup (.sql)</label><input type="file" name="sql_file" accept=".sql" required></div>
            <button type="submit" class="btn btn-danger"><i class="fa-solid fa-rotate-left"></i> Jalankan Restore Database</button>
        </form>
    </div>
</div>