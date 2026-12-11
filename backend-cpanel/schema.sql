-- ====================================================================
-- KPI DEPARTEMEN WAHDAH ISLAMIYAH - DATABASE SCHEMA (MySQL / MariaDB)
-- Siap dieksekusi di phpMyAdmin cPanel
-- ====================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabel Departemen
CREATE TABLE IF NOT EXISTS `departemen` (
  `id_departemen` VARCHAR(50) NOT NULL,
  `nama_departemen` VARCHAR(150) NOT NULL,
  `id_ketua` VARCHAR(50) DEFAULT '',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_departemen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Users
CREATE TABLE IF NOT EXISTS `users` (
  `id_user` VARCHAR(50) NOT NULL,
  `nama_lengkap` VARCHAR(150) NOT NULL,
  `email` VARCHAR(100) NOT NULL,
  `pin_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('Super Admin', 'Admin', 'User') NOT NULL DEFAULT 'User',
  `id_departemen` VARCHAR(50) DEFAULT '',
  `email_notifikasi` VARCHAR(100) DEFAULT '',
  `is_deleted` VARCHAR(10) DEFAULT 'false',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_user`),
  UNIQUE KEY `idx_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Sesi Login (Token Authentication)
CREATE TABLE IF NOT EXISTS `user_sessions` (
  `token` VARCHAR(128) NOT NULL,
  `id_user` VARCHAR(50) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`token`),
  KEY `idx_session_user` (`id_user`),
  KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Proker (Program Kerja)
CREATE TABLE IF NOT EXISTS `proker` (
  `id_proker` VARCHAR(50) NOT NULL,
  `id_departemen` VARCHAR(50) NOT NULL,
  `nama_program` VARCHAR(255) NOT NULL,
  `target_angka` DOUBLE DEFAULT 0,
  `satuan_target` VARCHAR(50) DEFAULT '',
  `realisasi_angka` DOUBLE DEFAULT 0,
  `anggaran_rencana` DOUBLE DEFAULT 0,
  `anggaran_realisasi` DOUBLE DEFAULT 0,
  `status_proker` VARCHAR(50) DEFAULT 'Belum Mulai',
  `file_lpj` TEXT,
  `catatan_admin` TEXT,
  `tanggal_mulai` VARCHAR(50) DEFAULT '',
  `tanggal_selesai` VARCHAR(50) DEFAULT '',
  `jadwal_rencana` LONGTEXT,
  `mode_jadwal` VARCHAR(50) DEFAULT 'rentang',
  `kategori_target` VARCHAR(50) DEFAULT 'Umum',
  `is_deleted` VARCHAR(10) DEFAULT 'false',
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_proker`),
  KEY `idx_proker_dept` (`id_departemen`),
  KEY `idx_proker_status` (`status_proker`),
  KEY `idx_proker_deleted` (`is_deleted`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Realisasi Log
CREATE TABLE IF NOT EXISTS `realisasi_log` (
  `id_log` VARCHAR(50) NOT NULL,
  `id_proker` VARCHAR(50) NOT NULL,
  `id_departemen` VARCHAR(50) NOT NULL,
  `tanggal_realisasi` VARCHAR(50) DEFAULT '',
  `jumlah_realisasi` DOUBLE DEFAULT 0,
  `anggaran_realisasi` DOUBLE DEFAULT 0,
  `file_lpj` TEXT,
  `catatan` TEXT,
  `created_by` VARCHAR(50) DEFAULT '',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `status_approval` VARCHAR(50) DEFAULT 'Menunggu Persetujuan',
  `catatan_admin` TEXT,
  `approved_by` VARCHAR(50) DEFAULT '',
  `approved_at` VARCHAR(50) DEFAULT '',
  PRIMARY KEY (`id_log`),
  KEY `idx_log_proker` (`id_proker`),
  KEY `idx_log_dept` (`id_departemen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Evaluasi
CREATE TABLE IF NOT EXISTS `evaluasi` (
  `id_evaluasi` VARCHAR(50) NOT NULL,
  `id_departemen` VARCHAR(50) NOT NULL,
  `periode` VARCHAR(50) NOT NULL,
  `nilai_soliditas` INT DEFAULT 0,
  `nilai_kolaborasi` INT DEFAULT 0,
  `catatan_pimpinan` TEXT,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_evaluasi`),
  KEY `idx_eval_dept` (`id_departemen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel Notifikasi
CREATE TABLE IF NOT EXISTS `notifikasi` (
  `id_notif` VARCHAR(50) NOT NULL,
  `id_user` VARCHAR(50) NOT NULL,
  `judul` VARCHAR(255) NOT NULL,
  `pesan` TEXT,
  `tipe` VARCHAR(50) DEFAULT 'info',
  `tautan` VARCHAR(255) DEFAULT '',
  `is_read` VARCHAR(10) DEFAULT 'false',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_notif`),
  KEY `idx_notif_user` (`id_user`),
  KEY `idx_notif_read` (`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel Login History
CREATE TABLE IF NOT EXISTS `login_history` (
  `id` INT AUTO_INCREMENT NOT NULL,
  `id_login` VARCHAR(50) DEFAULT '',
  `id_user` VARCHAR(50) DEFAULT '',
  `nama_user` VARCHAR(150) DEFAULT '',
  `email` VARCHAR(100) DEFAULT '',
  `role` VARCHAR(50) DEFAULT '',
  `waktu_login` VARCHAR(50) DEFAULT '',
  `waktu_logout` VARCHAR(50) DEFAULT '',
  `status` VARCHAR(50) DEFAULT 'Login',
  `ip_address` VARCHAR(50) DEFAULT '',
  `user_agent` TEXT,
  PRIMARY KEY (`id`),
  KEY `idx_lh_user` (`id_user`),
  KEY `idx_lh_waktu` (`waktu_login`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tabel Audit Log
CREATE TABLE IF NOT EXISTS `audit_log` (
  `id` INT AUTO_INCREMENT NOT NULL,
  `id_audit` VARCHAR(50) DEFAULT '',
  `waktu` VARCHAR(50) DEFAULT '',
  `id_user` VARCHAR(50) DEFAULT '',
  `nama_user` VARCHAR(150) DEFAULT '',
  `role` VARCHAR(50) DEFAULT '',
  `aksi` VARCHAR(100) DEFAULT '',
  `modul` VARCHAR(100) DEFAULT '',
  `catatan` TEXT,
  `ip_address` VARCHAR(50) DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`id_user`),
  KEY `idx_audit_waktu` (`waktu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ====================================================================
-- SEED DATA AWAL (Opsional / Akun Default)
-- Password default: Admin@2026
-- Hash menggunakan bcrypt standar PHP password_hash('Admin@2026', PASSWORD_DEFAULT)
-- ====================================================================

INSERT INTO `departemen` (`id_departemen`, `nama_departemen`, `id_ketua`) VALUES
('d1', 'Departemen Dakwah', 'u2'),
('d2', 'Departemen Kaderisasi', 'u3')
ON DUPLICATE KEY UPDATE `nama_departemen` = VALUES(`nama_departemen`);

INSERT INTO `users` (`id_user`, `nama_lengkap`, `email`, `pin_hash`, `role`, `id_departemen`, `email_notifikasi`, `is_deleted`) VALUES
('u0', 'Super Admin', 'superadmin', '$2y$12$CYA5JrwZ.3Aamu2zsdvhretV.8deVyYZ9Ra8wQYsZ2Wwi973WpKRG', 'Super Admin', '', '', 'false'),
('u1', 'Admin Eksekutif', 'admin', '$2y$12$CYA5JrwZ.3Aamu2zsdvhretV.8deVyYZ9Ra8wQYsZ2Wwi973WpKRG', 'Admin', '', '', 'false'),
('u2', 'Ketua Dakwah', 'dakwah', '$2y$12$CYA5JrwZ.3Aamu2zsdvhretV.8deVyYZ9Ra8wQYsZ2Wwi973WpKRG', 'User', 'd1', '', 'false'),
('u3', 'Ketua Kaderisasi', 'kaderisasi', '$2y$12$CYA5JrwZ.3Aamu2zsdvhretV.8deVyYZ9Ra8wQYsZ2Wwi973WpKRG', 'User', 'd2', '', 'false')
ON DUPLICATE KEY UPDATE `nama_lengkap` = VALUES(`nama_lengkap`);

INSERT INTO `proker` (`id_proker`, `id_departemen`, `nama_program`, `target_angka`, `satuan_target`, `realisasi_angka`, `anggaran_rencana`, `anggaran_realisasi`, `status_proker`, `kategori_target`, `mode_jadwal`, `is_deleted`) VALUES
('PROK-demo1', 'd1', 'Tebar Dai Nusantara', 50, 'Titik', 45, 50000000, 45000000, 'Berjalan', 'Umum', 'rentang', 'false'),
('PROK-demo2', 'd1', 'Kajian Akbar Bulanan', 12, 'Kegiatan', 12, 15000000, 14500000, 'Disetujui', 'Primer', 'rentang', 'false'),
('PROK-demo3', 'd2', 'Daurah Murabbi Tingkat Dasar', 100, 'Peserta', 60, 25000000, 18000000, 'Berjalan', 'Umum', 'rentang', 'false')
ON DUPLICATE KEY UPDATE `nama_program` = VALUES(`nama_program`);

SET FOREIGN_KEY_CHECKS = 1;
