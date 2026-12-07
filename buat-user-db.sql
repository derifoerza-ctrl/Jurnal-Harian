-- Membuat user MySQL khusus untuk aplikasi (lebih aman daripada root tanpa password).
-- 1) GANTI 'GANTI_PASSWORD_KUAT' di bawah dengan password Anda sendiri.
-- 2) phpMyAdmin -> tab SQL -> tempel & jalankan.
-- 3) Salin config.local.contoh.php menjadi config.local.php, isi password yang sama.
CREATE USER IF NOT EXISTS 'jurnal'@'localhost' IDENTIFIED BY 'GANTI_PASSWORD_KUAT';
GRANT SELECT, INSERT, UPDATE, DELETE ON jurnal_gtk.* TO 'jurnal'@'localhost';
FLUSH PRIVILEGES;
