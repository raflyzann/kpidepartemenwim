<?php
/**
 * Membuat database SQLite demo untuk menjalankan MVC API secara lokal
 * tanpa needing MySQL / cPanel.
 *
 * Cara: php mvc-api/tools/seed_sqlite.php
 */
$path = dirname(__DIR__) . '/storage/demo.sqlite';
if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
if (is_file($path)) unlink($path);

$pdo = new PDO('sqlite:' . $path);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$schema = <<<'SQL'
CREATE TABLE departemen (
  id_departemen VARCHAR(50) PRIMARY KEY,
  nama_departemen VARCHAR(150) NOT NULL,
  id_ketua VARCHAR(50) DEFAULT '',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE users (
  id_user VARCHAR(50) PRIMARY KEY,
  nama_lengkap VARCHAR(150) NOT NULL,
  email VARCHAR(100) NOT NULL UNIQUE,
  pin_hash VARCHAR(255) NOT NULL,
  role VARCHAR(50) NOT NULL DEFAULT 'User',
  id_departemen VARCHAR(50) DEFAULT '',
  email_notifikasi VARCHAR(100) DEFAULT '',
  is_deleted VARCHAR(10) DEFAULT 'false',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE user_sessions (
  token VARCHAR(128) PRIMARY KEY,
  id_user VARCHAR(50) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE proker (
  id_proker VARCHAR(50) PRIMARY KEY,
  id_departemen VARCHAR(50) NOT NULL,
  nama_program VARCHAR(255) NOT NULL,
  target_angka DOUBLE DEFAULT 0,
  satuan_target VARCHAR(50) DEFAULT '',
  realisasi_angka DOUBLE DEFAULT 0,
  anggaran_rencana DOUBLE DEFAULT 0,
  anggaran_realisasi DOUBLE DEFAULT 0,
  status_proker VARCHAR(50) DEFAULT 'Belum Mulai',
  file_lpj TEXT,
  catatan_admin TEXT,
  tanggal_mulai VARCHAR(50) DEFAULT '',
  tanggal_selesai VARCHAR(50) DEFAULT '',
  jadwal_rencana TEXT,
  mode_jadwal VARCHAR(50) DEFAULT 'rentang',
  kategori_target VARCHAR(50) DEFAULT 'Umum',
  is_deleted VARCHAR(10) DEFAULT 'false',
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE realisasi_log (
  id_log VARCHAR(50) PRIMARY KEY,
  id_proker VARCHAR(50) NOT NULL,
  id_departemen VARCHAR(50) NOT NULL,
  tanggal_realisasi VARCHAR(50) DEFAULT '',
  jumlah_realisasi DOUBLE DEFAULT 0,
  anggaran_realisasi DOUBLE DEFAULT 0,
  file_lpj TEXT,
  catatan TEXT,
  created_by VARCHAR(50) DEFAULT '',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  status_approval VARCHAR(50) DEFAULT 'Menunggu Persetujuan',
  catatan_admin TEXT,
  approved_by VARCHAR(50) DEFAULT '',
  approved_at VARCHAR(50) DEFAULT ''
);
CREATE TABLE evaluasi (
  id_evaluasi VARCHAR(50) PRIMARY KEY,
  id_departemen VARCHAR(50) NOT NULL,
  periode VARCHAR(50) NOT NULL,
  nilai_soliditas INT DEFAULT 0,
  nilai_kolaborasi INT DEFAULT 0,
  catatan_pimpinan TEXT,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE notifikasi (
  id_notif VARCHAR(50) PRIMARY KEY,
  id_user VARCHAR(50) NOT NULL,
  judul VARCHAR(255) NOT NULL,
  pesan TEXT,
  tipe VARCHAR(50) DEFAULT 'info',
  tautan VARCHAR(255) DEFAULT '',
  is_read VARCHAR(10) DEFAULT 'false',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE login_history (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  id_login VARCHAR(50) DEFAULT '',
  id_user VARCHAR(50) DEFAULT '',
  nama_user VARCHAR(150) DEFAULT '',
  email VARCHAR(100) DEFAULT '',
  role VARCHAR(50) DEFAULT '',
  waktu_login VARCHAR(50) DEFAULT '',
  waktu_logout VARCHAR(50) DEFAULT '',
  status VARCHAR(50) DEFAULT 'Login',
  ip_address VARCHAR(50) DEFAULT '',
  user_agent TEXT
);
CREATE TABLE audit_log (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  id_audit VARCHAR(50) DEFAULT '',
  waktu VARCHAR(50) DEFAULT '',
  id_user VARCHAR(50) DEFAULT '',
  nama_user VARCHAR(150) DEFAULT '',
  role VARCHAR(50) DEFAULT '',
  aksi VARCHAR(100) DEFAULT '',
  modul VARCHAR(100) DEFAULT '',
  catatan TEXT,
  ip_address VARCHAR(50) DEFAULT ''
);
CREATE INDEX idx_log_proker ON realisasi_log(id_proker);
CREATE INDEX idx_proker_dept ON proker(id_departemen);
SQL;
$pdo->exec($schema);

$hash = password_hash('Admin@2026', PASSWORD_DEFAULT);

$pdo->exec("INSERT INTO departemen (id_departemen, nama_departemen, id_ketua) VALUES
 ('d1','Departemen Dakwah','u2'),
 ('d2','Departemen Kaderisasi','u3')");

$stmt = $pdo->prepare("INSERT INTO users (id_user, nama_lengkap, email, pin_hash, role, id_departemen) VALUES (?, ?, ?, ?, ?, ?)");
$stmt->execute(['u0', 'Super Admin', 'superadmin', $hash, 'Super Admin', '']);
$stmt->execute(['u1', 'Admin Eksekutif', 'admin', $hash, 'Admin', '']);
$stmt->execute(['u2', 'Ketua Dakwah', 'dakwah', $hash, 'User', 'd1']);
$stmt->execute(['u3', 'Ketua Kaderisasi', 'kaderisasi', $hash, 'User', 'd2']);

$stmt = $pdo->prepare("INSERT INTO proker
 (id_proker, id_departemen, nama_program, target_angka, satuan_target, realisasi_angka, anggaran_rencana, anggaran_realisasi, status_proker, kategori_target, mode_jadwal, tanggal_mulai, tanggal_selesai, jadwal_rencana)
 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->execute(['PROK-demo1', 'd1', 'Tebar Dai Nusantara', 50, 'Titik', 45, 50000000, 45000000, 'Berjalan', 'Umum', 'rentang', '2026-01-01', '2026-06-30', '[]']);
$stmt->execute(['PROK-demo2', 'd1', 'Kajian Akbar Bulanan', 12, 'Kegiatan', 12, 15000000, 14500000, 'Disetujui', 'Primer', 'rentang', '2026-02-01', '2026-03-31', '[]']);
$stmt->execute(['PROK-demo3', 'd2', 'Daurah Murabbi Tingkat Dasar', 100, 'Peserta', 60, 25000000, 18000000, 'Berjalan', 'Umum', 'rentang', '2026-03-01', '2026-09-30', '[]']);

$stmt = $pdo->prepare("INSERT INTO realisasi_log
 (id_log, id_proker, id_departemen, tanggal_realisasi, jumlah_realisasi, anggaran_realisasi, status_approval)
 VALUES (?, ?, ?, ?, ?, ?, ?)");
$stmt->execute(['LOG-demo1', 'PROK-demo1', 'd1', '2026-03-15', 20, 20000000, 'Disetujui']);
$stmt->execute(['LOG-demo2', 'PROK-demo1', 'd1', '2026-05-20', 25, 25000000, 'Disetujui']);
$stmt->execute(['LOG-demo3', 'PROK-demo2', 'd1', '2026-03-20', 12, 14500000, 'Disetujui']);
$stmt->execute(['LOG-demo4', 'PROK-demo3', 'd2', '2026-05-10', 60, 18000000, 'Disetujui']);

$pdo->exec("INSERT INTO evaluasi (id_evaluasi, id_departemen, periode, nilai_soliditas, nilai_kolaborasi) VALUES
 ('EVAL-demo1','d1','2026-Q1',85,88), ('EVAL-demo2','d2','2026-Q1',78,81)");
$pdo->exec("INSERT INTO notifikasi (id_notif, id_user, judul, pesan) VALUES
 ('NOTIF-demo1','u1','Selamat datang di MVC API','Backend baru sudah aktif.')");

echo "SQLite demo siap: {$path}\n";
echo "Akun: admin / dakwah / kaderisasi / superadmin — password: Admin@2026\n";
