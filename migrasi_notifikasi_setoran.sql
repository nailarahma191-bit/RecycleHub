-- ReCycleHub: notifikasi per-akun & pencatatan setoran tunai.
-- Jalankan sekali di phpMyAdmin (database `recyclehub`). Aman dijalankan ulang (MariaDB).
-- Catatan: aplikasi juga membuat tabel/kolom ini otomatis saat pertama kali dibuka.

CREATE TABLE IF NOT EXISTS `notification_reads` (
  `notification_id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `read_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`notification_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `cash_received_at` datetime DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `cash_received_by` int(10) UNSIGNED DEFAULT NULL;
