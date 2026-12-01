-- Pembaruan database SIMPRES yang SUDAH berjalan (lokal atau hosting) untuk versi 0.4.0.
-- Database baru tidak perlu file ini, karena simpres.sql sudah berisi perubahan yang sama.
-- Jalankan sekali saja, misalnya lewat phpMyAdmin (tab SQL).
--
-- 1. Jenis kerja tinggal Non-shift dan Shift. Petugas lapangan menjadi Non-shift
--    (Tugas Lapangan sekarang bisa diajukan semua pegawai).
-- 2. Non-shift selalu memakai shift Pagi.
-- 3. Kolom Unit dihapus.
-- 4. Shift baru: Tengah Malam.

UPDATE users SET work_type = 'non_shift' WHERE work_type = 'petugas_lapangan';

ALTER TABLE users
  DROP COLUMN unit,
  MODIFY work_type ENUM('non_shift','shift') NOT NULL DEFAULT 'non_shift';

UPDATE users u
  JOIN (SELECT id FROM shifts WHERE name = 'Pagi' ORDER BY id LIMIT 1) pagi
  SET u.default_shift_id = pagi.id
  WHERE u.role = 'pegawai' AND u.work_type = 'non_shift';

INSERT INTO shifts (name, start_time, end_time, late_tolerance_min, created_at, updated_at)
SELECT 'Tengah Malam', '00:00:00', '07:30:00', 10, NOW(), NOW()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM shifts WHERE name = 'Tengah Malam');
