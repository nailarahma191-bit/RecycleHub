-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 10, 2026 at 04:00 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.4.26

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `recyclehub`
--

-- --------------------------------------------------------

--
-- Table structure for table `couriers`
--

CREATE TABLE `couriers` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `courier_code` varchar(10) NOT NULL,
  `vehicle` varchar(50) DEFAULT NULL,
  `work_area` varchar(100) DEFAULT NULL,
  `status` enum('Aktif','Tidak aktif') NOT NULL DEFAULT 'Aktif'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `couriers`
--

INSERT INTO `couriers` (`id`, `user_id`, `courier_code`, `vehicle`, `work_area`, `status`) VALUES
(1, 2, 'KUR-001', NULL, 'Bandung', 'Aktif'),
(2, 5, 'KUR-002', NULL, NULL, 'Aktif');

-- --------------------------------------------------------

--
-- Table structure for table `messages`
--

CREATE TABLE `messages` (
  `id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `sender_id` int(10) UNSIGNED NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `messages`
--

INSERT INTO `messages` (`id`, `order_id`, `sender_id`, `message`, `is_read`, `created_at`) VALUES
(1, 1, 2, 'saya sudah sampai buk', 0, '2026-11-10 01:27:22'),
(2, 1, 4, 'okei', 0, '2026-11-10 02:06:58'),
(3, 2, 5, 'otw ya pak!', 0, '2026-11-10 03:34:53'),
(4, 2, 5, 'sampaii pak', 0, '2026-11-10 03:36:25'),
(5, 2, 6, 'oke sip', 0, '2026-11-10 03:45:26'),
(6, 1, 2, 'udah ya buk', 0, '2026-11-10 03:58:59');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED DEFAULT NULL,
  `target_role` enum('semua','user','kurir','admin') NOT NULL DEFAULT 'semua',
  `title` varchar(150) NOT NULL,
  `message` text DEFAULT NULL,
  `type` enum('Pesanan','Pengumuman','Sistem') NOT NULL DEFAULT 'Pesanan',
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `target_role`, `title`, `message`, `type`, `is_read`, `created_at`) VALUES
(1, NULL, 'admin', 'Pesanan baru masuk', 'Pesanan RCH727063258 dari Naila Rahma', 'Pesanan', 0, '2026-11-10 01:05:06'),
(2, 4, 'user', 'Status pesanan RCH727063258', 'Status pesananmu sekarang: Ditugaskan', 'Pesanan', 0, '2026-11-10 01:06:20'),
(3, 4, 'user', 'Status pesanan RCH727063258', 'Status pesananmu sekarang: Menuju Lokasi', 'Pesanan', 0, '2026-11-10 01:08:26'),
(4, 4, 'user', 'Status pesanan RCH727063258', 'Status pesananmu sekarang: Tiba di Lokasi', 'Pesanan', 0, '2026-11-10 01:13:43'),
(5, NULL, 'admin', 'Pesanan baru masuk', 'Pesanan RCH810908413 dari Andy Gustian', 'Pesanan', 0, '2026-11-10 03:24:50'),
(6, 6, 'user', 'Status pesanan RCH810908413', 'Status pesananmu sekarang: Ditugaskan', 'Pesanan', 0, '2026-11-10 03:27:32'),
(7, 6, 'user', 'Status pesanan RCH810908413', 'Status pesananmu sekarang: Menuju Lokasi', 'Pesanan', 0, '2026-11-10 03:34:40'),
(8, 6, 'user', 'Status pesanan RCH810908413', 'Status pesananmu sekarang: Tiba di Lokasi', 'Pesanan', 0, '2026-11-10 03:35:36'),
(9, 6, 'user', 'Status pesanan RCH810908413', 'Status pesananmu sekarang: Sampah Dijemput', 'Pesanan', 0, '2026-11-10 03:36:49'),
(10, 6, 'user', 'Status pesanan RCH810908413', 'Status pesananmu sekarang: Selesai', 'Pesanan', 0, '2026-11-10 03:48:01'),
(11, 4, 'user', 'Status pesanan RCH727063258', 'Status pesananmu sekarang: Sampah Dijemput', 'Pesanan', 0, '2026-11-10 03:57:22'),
(12, 4, 'user', 'Status pesanan RCH727063258', 'Status pesananmu sekarang: Selesai', 'Pesanan', 0, '2026-11-10 03:58:49');

-- --------------------------------------------------------

--
-- Table structure for table `orders`
--

CREATE TABLE `orders` (
  `id` int(10) UNSIGNED NOT NULL,
  `order_code` varchar(20) NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `courier_id` int(10) UNSIGNED DEFAULT NULL,
  `address` varchar(255) NOT NULL,
  `district` varchar(100) NOT NULL,
  `latitude` decimal(10,7) DEFAULT NULL,
  `longitude` decimal(10,7) DEFAULT NULL,
  `distance_km` decimal(8,2) DEFAULT NULL COMMENT 'jarak penjemputan ke ReCycleHub (km)',
  `pickup_date` date NOT NULL,
  `pickup_time` varchar(20) NOT NULL,
  `notes` text DEFAULT NULL,
  `estimated_weight` decimal(8,2) NOT NULL,
  `estimated_value` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `actual_weight` decimal(8,2) DEFAULT NULL,
  `final_value` int(10) UNSIGNED DEFAULT NULL,
  `vehicle` varchar(30) DEFAULT NULL COMMENT 'kendaraan otomatis dari berat sampah',
  `pickup_fee` int(10) UNSIGNED DEFAULT NULL COMMENT 'biaya penjemputan dibayar pelanggan (Rp)',
  `courier_fee` int(10) UNSIGNED DEFAULT NULL COMMENT 'pendapatan kurir = 70 persen pickup_fee (Rp)',
  `status` enum('Menunggu Konfirmasi','Diproses','Ditugaskan','Menuju Lokasi','Tiba di Lokasi','Sampah Dijemput','Selesai','Ditolak','Dibatalkan') NOT NULL DEFAULT 'Menunggu Konfirmasi',
  `verified` enum('Menunggu','Terverifikasi') NOT NULL DEFAULT 'Menunggu',
  `reject_reason` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `orders`
--

INSERT INTO `orders` (`id`, `order_code`, `user_id`, `courier_id`, `address`, `district`, `latitude`, `longitude`, `pickup_date`, `pickup_time`, `notes`, `estimated_weight`, `estimated_value`, `actual_weight`, `final_value`, `status`, `verified`, `reject_reason`, `created_at`, `updated_at`) VALUES
(1, 'RCH727063258', 4, 1, 'Lokasi GPS: -6.423709, 106.940067', 'toko najma kp cikuda wanaherang', NULL, NULL, '2026-11-10', '08:00 - 10:00', 'sampah sudah bersih', 8.00, 20000, 9.30, 37700, 'Selesai', 'Menunggu', NULL, '2026-11-10 01:05:06', '2026-11-10 03:58:49'),
(2, 'RCH810908413', 6, 2, 'Lokasi GPS: -6.423739, 106.940056', '-6.423718720301438, 106.94008237762321', NULL, NULL, '2026-11-10', '10:00 - 12:00', '', 7.00, 14000, 7.00, 24000, 'Selesai', 'Menunggu', NULL, '2026-11-10 03:24:50', '2026-11-10 03:48:01');

-- --------------------------------------------------------

--
-- Table structure for table `order_items`
--

CREATE TABLE `order_items` (
  `id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `waste_type_id` int(10) UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `order_items`
--

INSERT INTO `order_items` (`id`, `order_id`, `waste_type_id`) VALUES
(1, 1, 1),
(2, 1, 2),
(3, 2, 5),
(4, 2, 3);

-- --------------------------------------------------------

--
-- Table structure for table `order_status_logs`
--

CREATE TABLE `order_status_logs` (
  `id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `status` varchar(30) NOT NULL,
  `changed_by` int(10) UNSIGNED DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `order_status_logs`
--

INSERT INTO `order_status_logs` (`id`, `order_id`, `status`, `changed_by`, `created_at`) VALUES
(1, 1, 'Menunggu Konfirmasi', 4, '2026-11-10 01:05:06'),
(2, 1, 'Ditugaskan', 1, '2026-11-10 01:06:20'),
(3, 1, 'Menuju Lokasi', 2, '2026-11-10 01:08:26'),
(4, 1, 'Tiba di Lokasi', 2, '2026-11-10 01:13:43'),
(5, 2, 'Menunggu Konfirmasi', 6, '2026-11-10 03:24:50'),
(6, 2, 'Ditugaskan', 1, '2026-11-10 03:27:32'),
(7, 2, 'Menuju Lokasi', 5, '2026-11-10 03:34:40'),
(8, 2, 'Tiba di Lokasi', 5, '2026-11-10 03:35:36'),
(9, 2, 'Sampah Dijemput', 5, '2026-11-10 03:36:49'),
(10, 2, 'Selesai', 5, '2026-11-10 03:48:01'),
(11, 1, 'Sampah Dijemput', 2, '2026-11-10 03:57:22'),
(12, 1, 'Selesai', 2, '2026-11-10 03:58:49');

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(10) UNSIGNED NOT NULL,
  `email` varchar(120) NOT NULL,
  `token` varchar(100) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `point_transactions`
--

CREATE TABLE `point_transactions` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED DEFAULT NULL,
  `points` int(11) NOT NULL,
  `description` varchar(150) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `point_transactions`
--

INSERT INTO `point_transactions` (`id`, `user_id`, `order_id`, `points`, `description`, `created_at`) VALUES
(1, 6, 2, 70, 'Poin penjemputan RCH810908413', '2026-11-10 03:48:01'),
(2, 4, 1, 93, 'Poin penjemputan RCH727063258', '2026-11-10 03:58:49');

-- --------------------------------------------------------

--
-- Table structure for table `reviews`
--

CREATE TABLE `reviews` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `rating` tinyint(3) UNSIGNED NOT NULL,
  `comment` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `settings`
--

CREATE TABLE `settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `settings`
--

INSERT INTO `settings` (`setting_key`, `setting_value`) VALUES
('app_name', 'ReCycleHub'),
('min_weight_kg', '1'),
('points_per_kg', '10');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(120) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `profile_photo` varchar(255) DEFAULT NULL,
  `pass` varchar(255) NOT NULL,
  `role` enum('admin','kurir','user') NOT NULL DEFAULT 'user',
  `admin_level` varchar(30) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `points` int(11) NOT NULL DEFAULT 0,
  `total_weight` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('Aktif','Nonaktif') NOT NULL DEFAULT 'Aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `phone`, `pass`, `role`, `admin_level`, `address`, `points`, `total_weight`, `status`, `created_at`) VALUES
(1, 'Admin Utama', 'admin@recyclehub.id', '0811-0000-0000', 'admin123', 'admin', 'Super Admin', NULL, 0, 0.00, 'Aktif', '2026-11-09 17:06:07'),
(2, 'Budi Santoso', 'kurir@recyclehub.id', '0812-9988-7766', 'kurir123', 'kurir', NULL, NULL, 0, 0.00, 'Aktif', '2026-11-09 17:06:07'),
(3, 'Siti Rahayu', 'user@recyclehub.id', '0813-5678-1234', 'user123', 'user', NULL, NULL, 0, 0.00, 'Aktif', '2026-11-09 17:06:07'),
(4, 'Naila Rahma', 'naila@recyclehub.com', '081324984054', '$2y$12$38WOh4ZO9kz8wcaOY1Qmh.3Y0pF1PC4HJO.vtq8xZBD7zZbujYoZm', 'user', NULL, NULL, 93, 9.30, 'Aktif', '2026-11-09 17:08:25'),
(5, 'Yayan Febrian', 'yayan@recycle.id', '082345678890', '$2y$12$75LwzRdli6ylATbq9h3fGeE6cJzzhmqqilrY6uvMxmUljzGxOrU8y', 'kurir', NULL, NULL, 0, 0.00, 'Aktif', '2026-11-10 02:18:34'),
(6, 'Andy Gustian', 'andy@recyclehub.com', '089765453123', '$2y$12$3r7U4Ot32GX9ucSi/tHoVe6j3tveMpf5vPlag6FWVBIv6G54M1w9K', 'user', NULL, NULL, 70, 7.00, 'Aktif', '2026-11-10 03:22:39');

-- --------------------------------------------------------

--
-- Table structure for table `waste_types`
--

CREATE TABLE `waste_types` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(50) NOT NULL,
  `category` varchar(50) DEFAULT NULL,
  `price_per_kg` int(10) UNSIGNED NOT NULL,
  `unit` varchar(10) NOT NULL DEFAULT 'Kg',
  `status` enum('Aktif','Nonaktif') NOT NULL DEFAULT 'Aktif'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `waste_types`
--

INSERT INTO `waste_types` (`id`, `name`, `category`, `price_per_kg`, `unit`, `status`) VALUES
(1, 'Plastik', 'Plastik', 3000, 'Kg', 'Aktif'),
(2, 'Kertas', 'Kertas', 2000, 'Kg', 'Aktif'),
(3, 'Kardus', 'Kertas', 2500, 'Kg', 'Aktif'),
(4, 'Logam', 'Logam', 4000, 'Kg', 'Aktif'),
(5, 'Kaca', 'Kaca', 1500, 'Kg', 'Aktif'),
(6, 'Elektronik', 'Elektronik', 5000, 'Kg', 'Aktif'),
(7, 'Baterai', 'B3', 8000, 'Kg', 'Aktif'),
(8, 'Lainnya', 'Lainnya', 1000, 'Kg', 'Aktif');

-- --------------------------------------------------------

--
-- Table structure for table `weighings`
--

CREATE TABLE `weighings` (
  `id` int(10) UNSIGNED NOT NULL,
  `order_id` int(10) UNSIGNED NOT NULL,
  `courier_id` int(10) UNSIGNED DEFAULT NULL,
  `waste_type_id` int(10) UNSIGNED NOT NULL,
  `weight` decimal(8,2) NOT NULL,
  `price_per_kg` int(10) UNSIGNED NOT NULL,
  `value` int(10) UNSIGNED NOT NULL,
  `weighed_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `weighings`
--

INSERT INTO `weighings` (`id`, `order_id`, `courier_id`, `waste_type_id`, `weight`, `price_per_kg`, `value`, `weighed_at`) VALUES
(1, 2, 2, 5, 3.50, 1500, 5250, '2026-11-10 03:56:32'),
(2, 2, 2, 3, 3.50, 2500, 8750, '2026-11-10 03:56:32'),
(3, 1, 1, 1, 4.65, 3000, 13950, '2026-11-10 03:58:49'),
(4, 1, 1, 2, 4.65, 2000, 9300, '2026-11-10 03:58:49');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `couriers`
--
ALTER TABLE `couriers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `user_id` (`user_id`),
  ADD UNIQUE KEY `courier_code` (`courier_code`);

--
-- Indexes for table `messages`
--
ALTER TABLE `messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `sender_id` (`sender_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `order_code` (`order_code`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `courier_id` (`courier_id`);

--
-- Indexes for table `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `waste_type_id` (`waste_type_id`);

--
-- Indexes for table `order_status_logs`
--
ALTER TABLE `order_status_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `changed_by` (`changed_by`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `email` (`email`),
  ADD KEY `token` (`token`);

--
-- Indexes for table `point_transactions`
--
ALTER TABLE `point_transactions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `order_id` (`order_id`);

--
-- Indexes for table `reviews`
--
ALTER TABLE `reviews`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `settings`
--
ALTER TABLE `settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `waste_types`
--
ALTER TABLE `waste_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `weighings`
--
ALTER TABLE `weighings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `courier_id` (`courier_id`),
  ADD KEY `waste_type_id` (`waste_type_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `couriers`
--
ALTER TABLE `couriers`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `messages`
--
ALTER TABLE `messages`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `order_items`
--
ALTER TABLE `order_items`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `order_status_logs`
--
ALTER TABLE `order_status_logs`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `point_transactions`
--
ALTER TABLE `point_transactions`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `reviews`
--
ALTER TABLE `reviews`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `waste_types`
--
ALTER TABLE `waste_types`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `weighings`
--
ALTER TABLE `weighings`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `couriers`
--
ALTER TABLE `couriers`
  ADD CONSTRAINT `couriers_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `messages`
--
ALTER TABLE `messages`
  ADD CONSTRAINT `messages_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `messages_ibfk_2` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `orders_ibfk_2` FOREIGN KEY (`courier_id`) REFERENCES `couriers` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`waste_type_id`) REFERENCES `waste_types` (`id`);

--
-- Constraints for table `order_status_logs`
--
ALTER TABLE `order_status_logs`
  ADD CONSTRAINT `order_status_logs_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `order_status_logs_ibfk_2` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `point_transactions`
--
ALTER TABLE `point_transactions`
  ADD CONSTRAINT `point_transactions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `point_transactions_ibfk_2` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `reviews`
--
ALTER TABLE `reviews`
  ADD CONSTRAINT `reviews_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `weighings`
--
ALTER TABLE `weighings`
  ADD CONSTRAINT `weighings_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `weighings_ibfk_2` FOREIGN KEY (`courier_id`) REFERENCES `couriers` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `weighings_ibfk_3` FOREIGN KEY (`waste_type_id`) REFERENCES `waste_types` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

-- ===== Migrasi alur pembayaran, penarikan kurir & foto profil =====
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


-- ============================================================
-- MIGRASI VERIFIKASI PENDAFTARAN & DISIPLIN KURIR
-- Dibuat untuk struktur ReCycleHub pada Project Re.
-- Jalankan SETELAH seluruh struktur dasar (termasuk tabel couriers)
-- dibuat dari dump ini. Aman dijalankan ulang pada MariaDB 10.4+.
-- ============================================================

-- Identitas kurir disimpan sebagai hash; alasan blokir disimpan untuk audit.
ALTER TABLE `couriers`
  MODIFY COLUMN `status` ENUM('Aktif','Tidak aktif','Diblokir') NOT NULL DEFAULT 'Aktif',
  ADD COLUMN IF NOT EXISTS `block_reason` VARCHAR(255) DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `nik_hash` CHAR(64) DEFAULT NULL;

-- Pengajuan kurir: dokumen fisik disimpan di folder private_documents,
-- sedangkan database hanya menyimpan path dan hash NIK.
CREATE TABLE IF NOT EXISTS `courier_applications` (
  `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `address` VARCHAR(255) NOT NULL,
  `nik_hash` CHAR(64) NOT NULL,
  `ktp_path` VARCHAR(255) NOT NULL,
  `kk_path` VARCHAR(255) NOT NULL,
  `pass_hash` VARCHAR(255) NOT NULL,
  `status` ENUM('Menunggu Verifikasi','Disetujui','Ditolak','Diblokir') NOT NULL DEFAULT 'Menunggu Verifikasi',
  `rejection_reason` VARCHAR(255) DEFAULT NULL,
  `user_id` INT(10) UNSIGNED DEFAULT NULL,
  `reviewed_by` INT(10) UNSIGNED DEFAULT NULL,
  `reviewed_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_application_email` (`email`),
  KEY `idx_application_nik` (`nik_hash`),
  KEY `idx_application_status` (`status`),
  KEY `idx_application_user` (`user_id`),
  CONSTRAINT `courier_app_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Status baca notifikasi per pengguna.
CREATE TABLE IF NOT EXISTS `notification_reads` (
  `notification_id` INT(10) UNSIGNED NOT NULL,
  `user_id` INT(10) UNSIGNED NOT NULL,
  `read_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notification_id`,`user_id`),
  KEY `idx_notification_reads_user` (`user_id`),
  CONSTRAINT `notification_reads_notification_fk` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notification_reads_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Penanda migrasi fitur verifikasi kurir.
INSERT INTO `settings` (`setting_key`,`setting_value`)
VALUES ('schema_courier_verification_v1','1')
ON DUPLICATE KEY UPDATE `setting_value`='1';

COMMIT;


-- ==============================================================
-- TAMBAHAN REVISI PAK YUSUF M (digabung, cukup impor file ini sekali)
-- ==============================================================
-- ReCycleHub: migrasi revisi Pak Yusuf M (tarif jarak, uang user per kg, ongkos kurir, kurir otomatis, bayar di muka).
-- Jalankan sekali di phpMyAdmin (database recyclehub) SETELAH database lengkap. Aman diulang.
-- Aplikasi juga menjalankan semuanya otomatis saat pertama kali dibuka.

-- WAJIB: tarif penjemputan disimpan sebagai JSON di settings. varchar(255) bisa memotongnya.
ALTER TABLE `settings` MODIFY COLUMN `setting_value` TEXT NULL;

-- Uang yang diterima user dari sampah (berat x harga per kg), dicatat saat pesanan Selesai.
CREATE TABLE IF NOT EXISTS `user_earnings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `order_id` INT UNSIGNED NOT NULL,
  `weight` DECIMAL(10,2) NOT NULL DEFAULT 0,
  `amount` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_user_earning_order` (`order_id`),
  KEY `idx_user_earning_user` (`user_id`),
  CONSTRAINT `user_earnings_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `user_earnings_order_fk` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabel/kolom revisi sebelumnya yang belum ada di database lengkap (dibutuhkan penugasan otomatis & fitur lain).
ALTER TABLE `orders`
  ADD COLUMN IF NOT EXISTS `cash_received_at` DATETIME NULL,
  ADD COLUMN IF NOT EXISTS `cash_received_by` INT UNSIGNED NULL;

CREATE TABLE IF NOT EXISTS `order_proofs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT NOT NULL,
  `courier_id` INT NOT NULL,
  `waste_photo` VARCHAR(255) NOT NULL,
  `scale_photo` VARCHAR(255) NULL,
  `note` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (`order_id`)
) DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `order_declines` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT UNSIGNED NOT NULL,
  `courier_id` INT UNSIGNED NOT NULL,
  `reason` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_decline_order` (`order_id`),
  CONSTRAINT `order_declines_order_fk` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `order_declines_courier_fk` FOREIGN KEY (`courier_id`) REFERENCES `couriers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `support_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `sender_role` ENUM('user','kurir','admin') NOT NULL,
  `sender_id` INT UNSIGNED NULL,
  `message` TEXT NOT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_support_user` (`user_id`),
  CONSTRAINT `support_messages_user_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reset_attempts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `ip` VARCHAR(45) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_reset_ip` (`ip`, `created_at`),
  KEY `idx_reset_email` (`email`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES ('max_pickup_km', '40');

-- ===== Revisi lanjutan: pesanan otomatis, jadwal & izin kurir, penarikan uang user =====
-- Jadwal kerja mingguan kurir (weekday ISO: 1 = Senin ... 7 = Minggu). Kurir tanpa baris jadwal dianggap tersedia setiap hari & jam.
CREATE TABLE IF NOT EXISTS `courier_schedules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `courier_id` INT UNSIGNED NOT NULL,
  `weekday` TINYINT UNSIGNED NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  UNIQUE KEY `uq_courier_weekday` (`courier_id`, `weekday`),
  CONSTRAINT `courier_schedules_fk` FOREIGN KEY (`courier_id`) REFERENCES `couriers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Sakit / izin kurir: pesanan pada rentang tanggal ini dialihkan otomatis ke kurir lain.
CREATE TABLE IF NOT EXISTS `courier_leaves` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `courier_id` INT UNSIGNED NOT NULL,
  `leave_type` ENUM('Sakit','Izin') NOT NULL,
  `date_from` DATE NOT NULL,
  `date_to` DATE NOT NULL,
  `reason` VARCHAR(255) NULL,
  `status` ENUM('Aktif','Dibatalkan') NOT NULL DEFAULT 'Aktif',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_leave_courier` (`courier_id`, `date_from`, `date_to`),
  CONSTRAINT `courier_leaves_fk` FOREIGN KEY (`courier_id`) REFERENCES `couriers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pengajuan penarikan uang dari sampah oleh user (dikonfirmasi admin).
CREATE TABLE IF NOT EXISTS `user_withdrawals` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `amount` INT UNSIGNED NOT NULL,
  `method` ENUM('Cash','Transfer Bank','E-Wallet') NOT NULL,
  `account_provider` VARCHAR(50) NULL,
  `account_number` VARCHAR(40) NULL,
  `account_holder` VARCHAR(100) NULL,
  `status` ENUM('Menunggu','Selesai','Ditolak') NOT NULL DEFAULT 'Menunggu',
  `note` VARCHAR(255) NULL,
  `processed_by` INT UNSIGNED NULL,
  `processed_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_uwd_user` (`user_id`),
  KEY `idx_uwd_status` (`status`),
  CONSTRAINT `user_withdrawals_fk` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Konsep baru: ongkos dibayar user LANGSUNG ke rekening kurir yang dipilih sistem =====
-- Rekening bank / e-wallet kurir (tujuan pembayaran ongkos). Kurir wajib mengisi minimal satu agar bisa dipilih sistem.
CREATE TABLE IF NOT EXISTS `courier_accounts` (
  `courier_id` INT UNSIGNED NOT NULL PRIMARY KEY,
  `bank_provider` VARCHAR(50) NULL, `bank_number` VARCHAR(40) NULL, `bank_holder` VARCHAR(100) NULL,
  `ew_provider` VARCHAR(50) NULL, `ew_number` VARCHAR(40) NULL, `ew_holder` VARCHAR(100) NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `courier_accounts_fk` FOREIGN KEY (`courier_id`) REFERENCES `couriers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kurir yang menerima & mengonfirmasi pembayaran ongkos (bila kurir diganti, tahu ke siapa user membayar).
ALTER TABLE `orders` ADD COLUMN IF NOT EXISTS `payment_courier_id` INT UNSIGNED NULL;

-- ===== Pendaftaran kurir: rekening bank DAN e-wallet wajib diisi =====
ALTER TABLE `courier_applications`
  ADD COLUMN IF NOT EXISTS `bank_provider` VARCHAR(50) NULL,
  ADD COLUMN IF NOT EXISTS `bank_number` VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS `bank_holder` VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS `ew_provider` VARCHAR(50) NULL,
  ADD COLUMN IF NOT EXISTS `ew_number` VARCHAR(40) NULL,
  ADD COLUMN IF NOT EXISTS `ew_holder` VARCHAR(100) NULL;


-- ===== Shift kurir yang adil & berputar (diatur otomatis oleh sistem) =====
-- Kelompok shift kurir (0 / 1). Kurir baru otomatis masuk kelompok yang lebih sedikit anggotanya; NULL akan diisi otomatis oleh aplikasi.
ALTER TABLE `couriers` ADD COLUMN IF NOT EXISTS `shift_group` TINYINT NULL;
