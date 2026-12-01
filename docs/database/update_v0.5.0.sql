-- Pembaruan database SIMPRES yang SUDAH berjalan (lokal atau hosting) untuk versi 0.5.0.
-- Database baru tidak perlu file ini, karena simpres.sql sudah berisi perubahan yang sama.
-- Jalankan sekali saja, misalnya lewat phpMyAdmin (tab SQL).
--
-- Foto wajah (selfie) saat absen sebagai bukti kehadiran (bukan pengenalan wajah otomatis):
-- 1. users.photo_consent_at: kapan pegawai menyetujui pengambilan foto.
-- 2. attendances.check_in_photo_path / check_out_photo_path: lokasi file foto di storage private.
--    Database hanya menyimpan path, file fotonya disimpan di storage/app/private/absen-foto.

ALTER TABLE users
  ADD COLUMN photo_consent_at TIMESTAMP NULL AFTER photo_path;

ALTER TABLE attendances
  ADD COLUMN check_in_photo_path VARCHAR(255) NULL AFTER check_in_distance_m,
  ADD COLUMN check_out_photo_path VARCHAR(255) NULL AFTER check_out_distance_m;
