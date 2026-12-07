-- UPGRADE dari versi mana pun (aman dijalankan berulang). Khusus MariaDB/XAMPP.
-- PERHATIAN: kolom "paraf" DIHAPUS (fitur paraf sudah dihilangkan). Cadangkan database dulu!
-- Cara: phpMyAdmin -> pilih database jurnal_gtk -> Import -> migrasi.sql
USE jurnal_gtk;
ALTER TABLE jurnal ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP;
ALTER TABLE jurnal ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE jurnal ADD COLUMN IF NOT EXISTS kategori VARCHAR(30) NOT NULL DEFAULT 'Lainnya';
ALTER TABLE jurnal DROP COLUMN IF EXISTS paraf;
ALTER TABLE jurnal ADD INDEX IF NOT EXISTS idx_user_tgl (user_id, tanggal);
ALTER TABLE jurnal ADD INDEX IF NOT EXISTS idx_tgl (tanggal);
ALTER TABLE users MODIFY role ENUM('admin','gtk','atasan') DEFAULT 'gtk';
ALTER TABLE users ADD COLUMN IF NOT EXISTS must_change TINYINT DEFAULT 0;
ALTER TABLE users ADD COLUMN IF NOT EXISTS aktif TINYINT NOT NULL DEFAULT 1;
CREATE TABLE IF NOT EXISTS login_gagal (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  username VARCHAR(50) NOT NULL DEFAULT '',
  waktu TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ip_waktu (ip, username, waktu)
);
ALTER TABLE login_gagal ADD INDEX IF NOT EXISTS idx_user_waktu (username, waktu);
CREATE TABLE IF NOT EXISTS libur (
  tanggal DATE PRIMARY KEY,
  keterangan VARCHAR(100) NOT NULL DEFAULT 'Libur'
);
CREATE TABLE IF NOT EXISTS periode_kunci (
  bulan CHAR(7) PRIMARY KEY,
  waktu TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  oleh INT NULL
);
CREATE TABLE IF NOT EXISTS audit (
  id INT AUTO_INCREMENT PRIMARY KEY,
  waktu TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  user_id INT NOT NULL DEFAULT 0,
  nama VARCHAR(100) NOT NULL DEFAULT '',
  aksi VARCHAR(40) NOT NULL,
  detail VARCHAR(255) NOT NULL DEFAULT '',
  INDEX idx_waktu (waktu)
);
INSERT IGNORE INTO pengaturan VALUES
('sekolah','SMKN PP Padang Mengatas'),('kop1','PEMERINTAH PROVINSI SUMATERA BARAT'),('kop2','DINAS PENDIDIKAN'),
('kota','Padang Mengatas'),('kepsek',''),('nip_kepsek',''),('target_jam','8'),('hari_kerja','5'),('batas_mundur','0'),('jam_mulai','07:30'),('jam_selesai','15:30');
