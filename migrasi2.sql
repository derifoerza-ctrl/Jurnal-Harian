-- Upgrade ke-2: menambah peran Atasan (jalankan sekali)
USE jurnal_gtk;
ALTER TABLE users MODIFY role ENUM('admin','gtk','atasan') DEFAULT 'gtk';
