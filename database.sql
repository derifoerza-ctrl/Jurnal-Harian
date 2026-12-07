CREATE DATABASE IF NOT EXISTS jurnal_gtk CHARACTER SET utf8mb4;
USE jurnal_gtk;
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  nip VARCHAR(30) DEFAULT '',
  jabatan VARCHAR(100) DEFAULT '',
  kategori ENUM('Pendidik','Kependidikan') DEFAULT 'Pendidik',
  username VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','gtk','atasan') DEFAULT 'gtk',
  must_change TINYINT DEFAULT 0,
  aktif TINYINT NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS jurnal (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  tanggal DATE NOT NULL,
  jam_mulai TIME NOT NULL,
  jam_selesai TIME NOT NULL,
  kegiatan TEXT NOT NULL,
  hasil VARCHAR(255) DEFAULT '',
  keterangan VARCHAR(255) DEFAULT '',
  kategori VARCHAR(30) NOT NULL DEFAULT 'Lainnya',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_user_tgl (user_id, tanggal),
  INDEX idx_tgl (tanggal),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS pengaturan (
  k VARCHAR(30) PRIMARY KEY, v VARCHAR(150)
);
CREATE TABLE IF NOT EXISTS login_gagal (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  username VARCHAR(50) NOT NULL DEFAULT '',
  waktu TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ip_waktu (ip, username, waktu),
  INDEX idx_user_waktu (username, waktu)
);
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
