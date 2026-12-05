-- Migrasi revisi: Pusat Bantuan, penolakan penugasan kurir, reset sandi tanpa email, batas jarak.
-- Opsional dijalankan manual: aplikasi juga membuat tabel ini otomatis saat pertama kali dibuka.
USE recyclehub;

CREATE TABLE IF NOT EXISTS support_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  sender_role ENUM('user','kurir','admin') NOT NULL,
  sender_id INT UNSIGNED NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_support_user (user_id),
  CONSTRAINT support_messages_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_declines (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  courier_id INT UNSIGNED NOT NULL,
  reason VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_decline_order (order_id),
  CONSTRAINT order_declines_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
  CONSTRAINT order_declines_courier_fk FOREIGN KEY (courier_id) REFERENCES couriers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reset_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  email VARCHAR(120) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_reset_ip (ip, created_at),
  KEY idx_reset_email (email, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Radius maksimal penjemputan (km, garis lurus dari ReCycleHub). Ubah angkanya untuk memperluas/mempersempit area.
INSERT INTO settings (setting_key, setting_value) VALUES ('max_pickup_km', '40')
  ON DUPLICATE KEY UPDATE setting_key = setting_key;
