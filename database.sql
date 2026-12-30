CREATE DATABASE IF NOT EXISTS `e_buku_induk` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `e_buku_induk`;

SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS `lembaga` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nama_lembaga` VARCHAR(150) NOT NULL,
  `jenjang_utama` VARCHAR(50) NOT NULL DEFAULT 'MA',
  `npsn_nsm` VARCHAR(50) DEFAULT NULL,
  `alamat` TEXT,
  `desa` VARCHAR(100) DEFAULT NULL,
  `kecamatan` VARCHAR(100) DEFAULT NULL,
  `kabupaten` VARCHAR(100) DEFAULT NULL,
  `provinsi` VARCHAR(100) DEFAULT NULL,
  `telepon` VARCHAR(30) DEFAULT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `kepala_lembaga` VARCHAR(150) DEFAULT NULL,
  `nip_kepala` VARCHAR(50) DEFAULT NULL,
  `logo` VARCHAR(255) DEFAULT NULL,
  `tahun_ajaran_aktif` VARCHAR(20) NOT NULL DEFAULT '2026/2027',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `jenjang` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `lembaga_id` INT NOT NULL,
  `nama_jenjang` VARCHAR(100) NOT NULL,
  `kode_jenjang` VARCHAR(20) NOT NULL,
  `tingkat_list` VARCHAR(255) NOT NULL DEFAULT 'X,XI,XII',
  `tahun_ajaran` VARCHAR(20) NOT NULL DEFAULT '2026/2027',
  `keterangan` TEXT,
  FOREIGN KEY (`lembaga_id`) REFERENCES `lembaga`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `kelas` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `lembaga_id` INT NOT NULL,
  `jenjang_id` INT NOT NULL,
  `tingkat` VARCHAR(20) NOT NULL,
  `nama_kelas` VARCHAR(80) NOT NULL,
  `tahun_ajaran` VARCHAR(20) NOT NULL,
  `wali_kelas` VARCHAR(150) DEFAULT NULL,
  `kapasitas` INT DEFAULT 36,
  FOREIGN KEY (`lembaga_id`) REFERENCES `lembaga`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `siswa` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `lembaga_id` INT NOT NULL,
  `jenjang_id` INT NOT NULL,
  `kelas_id` INT DEFAULT NULL,
  `nis` VARCHAR(50) NOT NULL,
  `nisn` VARCHAR(30) DEFAULT NULL,
  `nama_lengkap` VARCHAR(150) NOT NULL,
  `nama_panggilan` VARCHAR(50) DEFAULT NULL,
  `jenis_kelamin` ENUM('L','P') NOT NULL DEFAULT 'L',
  `tempat_lahir` VARCHAR(100) DEFAULT NULL,
  `tanggal_lahir` DATE DEFAULT NULL,
  `agama` VARCHAR(30) DEFAULT 'Islam',
  `kewarganegaraan` VARCHAR(50) DEFAULT 'Indonesia',
  `nik` VARCHAR(30) DEFAULT NULL,
  `no_kk` VARCHAR(30) DEFAULT NULL,
  `alamat` TEXT,
  `telepon` VARCHAR(30) DEFAULT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `foto` VARCHAR(255) DEFAULT NULL,
  `tahun_masuk` VARCHAR(10) DEFAULT NULL,
  `tanggal_diterima` DATE DEFAULT NULL,
  `status` ENUM('Aktif','Lulus','Mutasi Keluar','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_siswa_nis` (`nis`),
  INDEX `idx_siswa_nisn` (`nisn`),
  INDEX `idx_siswa_nik` (`nik`),
  INDEX `idx_siswa_status` (`status`),
  FOREIGN KEY (`lembaga_id`) REFERENCES `lembaga`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`jenjang_id`) REFERENCES `jenjang`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`kelas_id`) REFERENCES `kelas`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `orang_tua` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `siswa_id` INT NOT NULL UNIQUE,
  `nama_ayah` VARCHAR(150) DEFAULT NULL,
  `nik_ayah` VARCHAR(30) DEFAULT NULL,
  `pekerjaan_ayah` VARCHAR(100) DEFAULT NULL,
  `pendidikan_ayah` VARCHAR(50) DEFAULT NULL,
  `penghasilan_ayah` VARCHAR(50) DEFAULT NULL,
  `telepon_ayah` VARCHAR(30) DEFAULT NULL,
  `nama_ibu` VARCHAR(150) DEFAULT NULL,
  `nik_ibu` VARCHAR(30) DEFAULT NULL,
  `pekerjaan_ibu` VARCHAR(100) DEFAULT NULL,
  `pendidikan_ibu` VARCHAR(50) DEFAULT NULL,
  `penghasilan_ibu` VARCHAR(50) DEFAULT NULL,
  `telepon_ibu` VARCHAR(30) DEFAULT NULL,
  `nama_wali` VARCHAR(150) DEFAULT NULL,
  `nik_wali` VARCHAR(30) DEFAULT NULL,
  `pekerjaan_wali` VARCHAR(100) DEFAULT NULL,
  `pendidikan_wali` VARCHAR(50) DEFAULT NULL,
  `penghasilan_wali` VARCHAR(50) DEFAULT NULL,
  `telepon_wali` VARCHAR(30) DEFAULT NULL,
  `alamat_ortu` TEXT,
  FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `riwayat_pendidikan` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `siswa_id` INT NOT NULL UNIQUE,
  `asal_sekolah` VARCHAR(150) DEFAULT NULL,
  `jenjang_sebelumnya` VARCHAR(50) DEFAULT NULL,
  `tahun_masuk` VARCHAR(10) DEFAULT NULL,
  `tanggal_diterima` DATE DEFAULT NULL,
  `kelas_awal` VARCHAR(50) DEFAULT NULL,
  `no_peserta_ujian` VARCHAR(50) DEFAULT NULL,
  `no_ijazah_sebelumnya` VARCHAR(100) DEFAULT NULL,
  `catatan_riwayat` TEXT,
  FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `riwayat_kelas` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `siswa_id` INT NOT NULL,
  `kelas_asal_id` INT DEFAULT NULL,
  `kelas_tujuan_id` INT DEFAULT NULL,
  `nama_kelas_tujuan` VARCHAR(80) DEFAULT NULL,
  `tahun_ajaran` VARCHAR(20) NOT NULL,
  `jenis_perubahan` ENUM('Masuk Awal','Kenaikan Kelas','Pindah Kelas','Tinggal Kelas') DEFAULT 'Kenaikan Kelas',
  `tanggal_perubahan` DATE NOT NULL,
  `keterangan` VARCHAR(255) DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `mutasi` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `siswa_id` INT NOT NULL,
  `lembaga_id` INT NOT NULL,
  `jenis_mutasi` ENUM('Mutasi Masuk','Mutasi Keluar') NOT NULL,
  `tanggal_mutasi` DATE NOT NULL,
  `sekolah_asal_tujuan` VARCHAR(150) DEFAULT NULL,
  `alasan` TEXT,
  `no_surat` VARCHAR(100) DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`lembaga_id`) REFERENCES `lembaga`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `kelulusan` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `siswa_id` INT NOT NULL,
  `lembaga_id` INT NOT NULL,
  `tahun_lulus` VARCHAR(10) NOT NULL,
  `tanggal_lulus` DATE DEFAULT NULL,
  `no_ijazah` VARCHAR(100) DEFAULT NULL,
  `no_skl` VARCHAR(100) DEFAULT NULL,
  `nilai_rata_rata` VARCHAR(20) DEFAULT NULL,
  `melanjutkan_ke` VARCHAR(150) DEFAULT NULL,
  `keterangan` TEXT,
  `created_by` INT DEFAULT NULL,
  FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`lembaga_id`) REFERENCES `lembaga`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `form_fields` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `lembaga_id` INT DEFAULT NULL,
  `jenjang_id` INT DEFAULT NULL,
  `kelompok` ENUM('B_Siswa','C_OrangTua','D_Riwayat','E_Tambahan') NOT NULL DEFAULT 'E_Tambahan',
  `field_key` VARCHAR(80) NOT NULL,
  `field_label` VARCHAR(150) NOT NULL,
  `field_type` ENUM('text','number','date','select','radio','checkbox','textarea','file_photo','file_doc') NOT NULL DEFAULT 'text',
  `field_options` TEXT,
  `placeholder` VARCHAR(150) DEFAULT NULL,
  `is_required` TINYINT(1) DEFAULT 0,
  `is_core` TINYINT(1) DEFAULT 0,
  `is_active` TINYINT(1) DEFAULT 1,
  `show_in_search` TINYINT(1) DEFAULT 0,
  `show_in_print` TINYINT(1) DEFAULT 1,
  `urutan` INT DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `siswa_custom_values` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `siswa_id` INT NOT NULL,
  `field_id` INT NOT NULL,
  `nilai` TEXT,
  UNIQUE KEY `uniq_siswa_field` (`siswa_id`, `field_id`),
  FOREIGN KEY (`siswa_id`) REFERENCES `siswa`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`field_id`) REFERENCES `form_fields`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `pengaturan_buku_induk` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `lembaga_id` INT NOT NULL UNIQUE,
  `judul_buku_induk` VARCHAR(200) DEFAULT 'BUKU INDUK PESERTA DIDIK',
  `subjudul` VARCHAR(200) DEFAULT 'DOKUMEN RESMI ADMINISTRASI KESISWAAN',
  `ukuran_kertas` ENUM('A4','F4','Letter') DEFAULT 'A4',
  `orientasi` ENUM('portrait','landscape') DEFAULT 'portrait',
  `margin_atas` INT DEFAULT 15,
  `margin_bawah` INT DEFAULT 15,
  `margin_kiri` INT DEFAULT 15,
  `margin_kanan` INT DEFAULT 15,
  `tampilkan_logo` TINYINT(1) DEFAULT 1,
  `tampilkan_kop` TINYINT(1) DEFAULT 1,
  `tampilkan_foto` TINYINT(1) DEFAULT 1,
  `tampilkan_nomor_halaman` TINYINT(1) DEFAULT 1,
  `tampilkan_ttd` TINYINT(1) DEFAULT 1,
  `kota_ttd` VARCHAR(100) DEFAULT 'Indonesia',
  `jabatan_ttd` VARCHAR(120) DEFAULT 'Kepala Madrasah / Sekolah',
  `bagian_tampil` TEXT,
  FOREIGN KEY (`lembaga_id`) REFERENCES `lembaga`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `pengguna` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `lembaga_id` INT DEFAULT NULL,
  `username` VARCHAR(60) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `nama_lengkap` VARCHAR(150) NOT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `role` ENUM('admin_utama','admin_lembaga','operator','terbatas') NOT NULL DEFAULT 'operator',
  `is_active` TINYINT(1) DEFAULT 1,
  `last_login` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`lembaga_id`) REFERENCES `lembaga`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `log_aktivitas` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT DEFAULT NULL,
  `username` VARCHAR(60) DEFAULT NULL,
  `lembaga_id` INT DEFAULT NULL,
  `aksi` VARCHAR(100) NOT NULL,
  `modul` VARCHAR(100) NOT NULL,
  `detail` TEXT,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `pengaturan_aplikasi` (
  `kunci` VARCHAR(80) PRIMARY KEY,
  `nilai` TEXT
) ENGINE=InnoDB;

INSERT IGNORE INTO `lembaga` (`id`, `nama_lembaga`, `jenjang_utama`, `npsn_nsm`, `alamat`, `kecamatan`, `kabupaten`, `provinsi`, `kepala_lembaga`, `tahun_ajaran_aktif`) VALUES
(1, 'Madrasah Aliyah Negeri / Swasta Default', 'MA', '131100000001', 'Jl. Pendidikan No. 1', 'Kecamatan Pusat', 'Kabupaten Pendidikan', 'Jawa Barat', 'Drs. Kepala Madrasah, M.Pd', '2026/2027');

INSERT IGNORE INTO `jenjang` (`id`, `lembaga_id`, `nama_jenjang`, `kode_jenjang`, `tingkat_list`, `tahun_ajaran`, `keterangan`) VALUES
(1, 1, 'Madrasah Aliyah', 'MA', 'X,XI,XII', '2026/2027', 'Jenjang Pendidikan Menengah Atas Berciri Khas Islam');

INSERT IGNORE INTO `kelas` (`id`, `lembaga_id`, `jenjang_id`, `tingkat`, `nama_kelas`, `tahun_ajaran`, `wali_kelas`, `kapasitas`) VALUES
(1, 1, 1, 'X', 'X IPA 1', '2026/2027', 'Wali Kelas X', 36),
(2, 1, 1, 'XI', 'XI IPA 1', '2026/2027', 'Wali Kelas XI', 36),
(3, 1, 1, 'XII', 'XII IPA 1', '2026/2027', 'Wali Kelas XII', 36);

INSERT IGNORE INTO `pengaturan_buku_induk` (`lembaga_id`, `bagian_tampil`) VALUES
(1, '["A_Lembaga","B_Siswa","C_OrangTua","D_Riwayat","E_Tambahan","Riwayat_Kelas","Mutasi_Kelulusan"]');

INSERT IGNORE INTO `pengaturan_aplikasi` (`kunci`, `nilai`) VALUES
('nama_aplikasi', 'E-BUKU INDUK DIGITAL'),
('tagline', 'Sistem Administrasi Buku Induk Peserta Didik Terpadu'),
('tahun_ajaran_default', '2026/2027'),
('tema_default', 'light');

INSERT INTO `form_fields` (`kelompok`, `field_key`, `field_label`, `field_type`, `field_options`, `is_required`, `is_core`, `is_active`, `show_in_search`, `show_in_print`, `urutan`) VALUES
('B_Siswa', 'nis', 'Nomor Induk Siswa (NIS)', 'text', NULL, 1, 1, 1, 1, 1, 1),
('B_Siswa', 'nisn', 'NISN', 'text', NULL, 0, 1, 1, 1, 1, 2),
('B_Siswa', 'nama_lengkap', 'Nama Lengkap', 'text', NULL, 1, 1, 1, 1, 1, 3),
('B_Siswa', 'nama_panggilan', 'Nama Panggilan', 'text', NULL, 0, 1, 1, 0, 1, 4),
('B_Siswa', 'jenis_kelamin', 'Jenis Kelamin', 'radio', 'L,P', 1, 1, 1, 0, 1, 5),
('B_Siswa', 'tempat_lahir', 'Tempat Lahir', 'text', NULL, 0, 1, 1, 0, 1, 6),
('B_Siswa', 'tanggal_lahir', 'Tanggal Lahir', 'date', NULL, 0, 1, 1, 0, 1, 7),
('B_Siswa', 'agama', 'Agama', 'select', 'Islam,Kristen,Katolik,Hindu,Buddha,Konghucu', 0, 1, 1, 0, 1, 8),
('B_Siswa', 'kewarganegaraan', 'Kewarganegaraan', 'text', NULL, 0, 1, 1, 0, 1, 9),
('B_Siswa', 'nik', 'Nomor NIK', 'text', NULL, 0, 1, 1, 1, 1, 10),
('B_Siswa', 'no_kk', 'Nomor Kartu Keluarga (KK)', 'text', NULL, 0, 1, 1, 0, 1, 11),
('B_Siswa', 'alamat', 'Alamat Lengkap', 'textarea', NULL, 0, 1, 1, 0, 1, 12),
('B_Siswa', 'telepon', 'Nomor Telepon / HP', 'text', NULL, 0, 1, 1, 0, 1, 13),
('B_Siswa', 'email', 'Email Siswa', 'text', NULL, 0, 1, 1, 0, 1, 14),
('B_Siswa', 'foto', 'Foto Peserta Didik', 'file_photo', NULL, 0, 1, 1, 0, 1, 15),
('C_OrangTua', 'nama_ayah', 'Nama Ayah Kandung', 'text', NULL, 0, 1, 1, 0, 1, 16),
('C_OrangTua', 'nik_ayah', 'NIK Ayah', 'text', NULL, 0, 1, 1, 0, 1, 17),
('C_OrangTua', 'pekerjaan_ayah', 'Pekerjaan Ayah', 'text', NULL, 0, 1, 1, 0, 1, 18),
('C_OrangTua', 'pendidikan_ayah', 'Pendidikan Terakhir Ayah', 'select', 'Tidak Sekolah,SD/MI,SMP/MTs,SMA/MA/SMK,D3,S1,S2,S3', 0, 1, 1, 0, 1, 19),
('C_OrangTua', 'penghasilan_ayah', 'Penghasilan Ayah', 'select', '< Rp 1 Juta,Rp 1 - 3 Juta,Rp 3 - 5 Juta,> Rp 5 Juta', 0, 1, 1, 0, 1, 20),
('C_OrangTua', 'telepon_ayah', 'Telepon Ayah', 'text', NULL, 0, 1, 1, 0, 1, 21),
('C_OrangTua', 'nama_ibu', 'Nama Ibu Kandung', 'text', NULL, 0, 1, 1, 0, 1, 22),
('C_OrangTua', 'nik_ibu', 'NIK Ibu', 'text', NULL, 0, 1, 1, 0, 1, 23),
('C_OrangTua', 'pekerjaan_ibu', 'Pekerjaan Ibu', 'text', NULL, 0, 1, 1, 0, 1, 24),
('C_OrangTua', 'pendidikan_ibu', 'Pendidikan Terakhir Ibu', 'select', 'Tidak Sekolah,SD/MI,SMP/MTs,SMA/MA/SMK,D3,S1,S2,S3', 0, 1, 1, 0, 1, 25),
('C_OrangTua', 'penghasilan_ibu', 'Penghasilan Ibu', 'select', 'Tidak Berpenghasilan,< Rp 1 Juta,Rp 1 - 3 Juta,Rp 3 - 5 Juta,> Rp 5 Juta', 0, 1, 1, 0, 1, 26),
('C_OrangTua', 'telepon_ibu', 'Telepon Ibu', 'text', NULL, 0, 1, 1, 0, 1, 27),
('C_OrangTua', 'nama_wali', 'Nama Wali', 'text', NULL, 0, 1, 1, 0, 1, 28),
('C_OrangTua', 'nik_wali', 'NIK Wali', 'text', NULL, 0, 1, 1, 0, 1, 29),
('C_OrangTua', 'pekerjaan_wali', 'Pekerjaan Wali', 'text', NULL, 0, 1, 1, 0, 1, 30),
('C_OrangTua', 'telepon_wali', 'Telepon Wali', 'text', NULL, 0, 1, 1, 0, 1, 31),
('C_OrangTua', 'alamat_ortu', 'Alamat Orang Tua / Wali', 'textarea', NULL, 0, 1, 1, 0, 1, 32),
('D_Riwayat', 'asal_sekolah', 'Asal Sekolah / Madrasah', 'text', NULL, 0, 1, 1, 0, 1, 33),
('D_Riwayat', 'jenjang_sebelumnya', 'Jenjang Sebelumnya', 'select', 'TK/RA,SD/MI,SMP/MTs,Paket A/B,Lainnya', 0, 1, 1, 0, 1, 34),
('D_Riwayat', 'tahun_masuk', 'Tahun Masuk', 'text', NULL, 0, 1, 1, 1, 1, 35),
('D_Riwayat', 'tanggal_diterima', 'Tanggal Diterima', 'date', NULL, 0, 1, 1, 0, 1, 36),
('D_Riwayat', 'kelas_awal', 'Kelas Awal Diterima', 'text', NULL, 0, 1, 1, 0, 1, 37),
('D_Riwayat', 'no_peserta_ujian', 'Nomor Peserta Ujian Sebelumnya', 'text', NULL, 0, 1, 1, 0, 1, 38),
('D_Riwayat', 'no_ijazah_sebelumnya', 'Nomor Ijazah / SKL Sebelumnya', 'text', NULL, 0, 1, 1, 0, 1, 39),
('E_Tambahan', 'no_kip', 'Nomor KIP (Kartu Indonesia Pintar)', 'text', NULL, 0, 0, 1, 1, 1, 40),
('E_Tambahan', 'no_kks', 'Nomor KKS', 'text', NULL, 0, 0, 1, 0, 1, 41),
('E_Tambahan', 'data_beasiswa', 'Riwayat Beasiswa', 'textarea', NULL, 0, 0, 1, 0, 1, 42),
('E_Tambahan', 'prestasi_siswa', 'Prestasi Siswa', 'textarea', NULL, 0, 0, 1, 0, 1, 43),
('E_Tambahan', 'catatan_kesehatan', 'Data Kesehatan / Golongan Darah', 'text', NULL, 0, 0, 1, 0, 1, 44),
('E_Tambahan', 'catatan_khusus', 'Catatan Khusus', 'textarea', NULL, 0, 0, 1, 0, 1, 45);

SET FOREIGN_KEY_CHECKS = 1;