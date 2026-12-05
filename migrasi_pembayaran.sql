-- ReCycleHub: migrasi alur pembayaran, nota, pendapatan & penarikan kurir, foto profil.
-- Jalankan sekali di phpMyAdmin (database `recyclehub`). Aman dijalankan ulang.
-- Catatan: aplikasi juga menjalankan perubahan yang sama otomatis saat pertama kali dibuka,
-- jadi file ini hanya perlu dipakai bila ingin menyiapkan database secara manual.

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `profile_photo` varchar(255) DEFAULT NULL;

ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `payment_method` enum('Tunai','Transfer Bank','E-Wallet') NOT NULL DEFAULT 'Tunai',
  ADD COLUMN IF NOT EXISTS `payment_status` enum('Bayar di Tempat','Menunggu Verifikasi','Terkonfirmasi','Ditolak') NOT NULL DEFAULT 'Bayar di Tempat',
  ADD COLUMN IF NOT EXISTS `payment_proof` varchar(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `payment_total` int(10) UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `payment_note` varchar(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `payment_checked_by` int(10) UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `payment_checked_at` datetime DEFAULT NULL;

ALTER TABLE `order_items`
  ADD COLUMN IF NOT EXISTS `est_weight` decimal(10,2) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `price_per_kg` int(10) UNSIGNED DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `subtotal` int(10) UNSIGNED DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `courier_earnings` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `courier_id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `amount` int(10) UNSIGNED NOT NULL,
  `payment_method` varchar(20) NOT NULL DEFAULT 'Tunai',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_earning_order` (`order_id`),
  KEY `idx_earning_courier` (`courier_id`),
  CONSTRAINT `courier_earnings_ibfk_1` FOREIGN KEY (`courier_id`) REFERENCES `couriers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `courier_earnings_ibfk_2` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `courier_withdrawals` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `courier_id` int(10) UNSIGNED NOT NULL,
  `amount` int(10) UNSIGNED NOT NULL,
  `method` enum('Cash','Transfer Bank','E-Wallet') NOT NULL,
  `account_provider` varchar(50) DEFAULT NULL,
  `account_number` varchar(40) DEFAULT NULL,
  `account_holder` varchar(100) DEFAULT NULL,
  `status` enum('Menunggu','Selesai','Ditolak') NOT NULL DEFAULT 'Menunggu',
  `note` varchar(255) DEFAULT NULL,
  `processed_by` int(10) UNSIGNED DEFAULT NULL,
  `processed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_withdraw_courier` (`courier_id`),
  KEY `idx_withdraw_status` (`status`),
  CONSTRAINT `courier_withdrawals_ibfk_1` FOREIGN KEY (`courier_id`) REFERENCES `couriers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pesanan yang sudah selesai sebelum fitur ini: masukkan pendapatan kurirnya ke saldo.
INSERT IGNORE INTO `courier_earnings` (`courier_id`, `order_id`, `amount`, `payment_method`)
SELECT `courier_id`, `id`, `courier_fee`, `payment_method` FROM `orders`
WHERE `status` = 'Selesai' AND `courier_id` IS NOT NULL AND `courier_fee` > 0;

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES ('schema_payment_v1', '1');
