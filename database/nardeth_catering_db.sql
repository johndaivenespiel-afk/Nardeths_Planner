-- Nardeth's Planner MySQL bootstrap schema
-- Target: XAMPP MySQL/MariaDB, InnoDB, utf8mb4
-- Safe bootstrap: no DROP statements and no customer/booking/payment seed data.
-- Import into a fresh database for a complete installation. CREATE IF NOT EXISTS
-- does not upgrade tables that already exist with a different structure.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE DATABASE IF NOT EXISTS `nardeth_catering_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `nardeth_catering_db`;

CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(254) NOT NULL,
  `username` VARCHAR(80) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  `full_name` VARCHAR(120) NULL,
  `phone` VARCHAR(30) NULL,
  `position` VARCHAR(120) NULL,
  `profile_picture` VARCHAR(255) NULL,
  `is_active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `is_sample` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `last_login` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  UNIQUE KEY `uq_users_username` (`username`),
  KEY `idx_users_role_active` (`role`,`is_active`),
  KEY `idx_users_sample` (`is_sample`),
  CONSTRAINT `chk_users_active` CHECK (`is_active` IN (0,1)),
  CONSTRAINT `chk_users_sample` CHECK (`is_sample` IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `customers` (
  `customer_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(30) NULL,
  `address` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`customer_id`),
  UNIQUE KEY `uq_customers_user` (`user_id`),
  KEY `idx_customers_name` (`full_name`),
  KEY `idx_customers_created` (`created_at`),
  CONSTRAINT `fk_customers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `packages` (
  `package_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `description` TEXT NULL,
  `image_path` VARCHAR(255) NULL,
  `price` DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `is_active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`package_id`),
  UNIQUE KEY `uq_packages_name` (`name`),
  KEY `idx_packages_active_price` (`is_active`,`price`),
  CONSTRAINT `chk_packages_price` CHECK (`price` >= 0),
  CONSTRAINT `chk_packages_active` CHECK (`is_active` IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `services` (
  `service_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `description` TEXT NULL,
  `category` VARCHAR(80) NULL,
  `price` DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `is_active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `is_customer_selectable` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  `is_sample` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `image_path` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`service_id`),
  UNIQUE KEY `uq_services_name` (`name`),
  KEY `idx_services_catalog` (`is_active`,`is_customer_selectable`,`is_sample`,`category`,`name`),
  CONSTRAINT `chk_services_price` CHECK (`price` >= 0),
  CONSTRAINT `chk_services_active` CHECK (`is_active` IN (0,1)),
  CONSTRAINT `chk_services_customer_selectable` CHECK (`is_customer_selectable` IN (0,1)),
  CONSTRAINT `chk_services_sample` CHECK (`is_sample` IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `package_services` (
  `package_id` BIGINT UNSIGNED NOT NULL,
  `service_id` BIGINT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `inclusion_details` VARCHAR(500) NULL,
  PRIMARY KEY (`package_id`,`service_id`),
  KEY `idx_package_services_service` (`service_id`),
  CONSTRAINT `chk_package_services_quantity` CHECK (`quantity` > 0),
  CONSTRAINT `fk_package_services_package` FOREIGN KEY (`package_id`) REFERENCES `packages` (`package_id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_package_services_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`service_id`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bookings` (
  `booking_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` BIGINT UNSIGNED NOT NULL,
  `package_id` BIGINT UNSIGNED NULL,
  `package_name_snapshot` VARCHAR(80) NOT NULL DEFAULT 'No Package Required',
  `package_price_snapshot` DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `service_selection_mode` ENUM('custom','package_offer') NOT NULL DEFAULT 'custom',
  `event_name` VARCHAR(160) NOT NULL,
  `event_type` ENUM('birthday','debut','wedding','fiesta','others') NOT NULL,
  `event_date` DATE NOT NULL,
  `event_location` VARCHAR(255) NOT NULL,
  `guest_count` SMALLINT UNSIGNED NOT NULL,
  `needs_early_setup` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `total_amount` DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `status` ENUM('pending','approved','declined','completed','cancelled') NOT NULL DEFAULT 'pending',
  `payment_status` ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  `payment_due_date` DATE NULL,
  `decline_reason` VARCHAR(500) NULL,
  `special_requests` TEXT NULL,
  `is_sample` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`booking_id`),
  UNIQUE KEY `uq_bookings_id_customer` (`booking_id`,`customer_id`),
  KEY `idx_bookings_customer_created` (`customer_id`,`created_at`),
  KEY `idx_bookings_status_date` (`status`,`event_date`),
  KEY `idx_bookings_sample_created` (`is_sample`,`created_at`),
  KEY `idx_bookings_payment_due` (`payment_due_date`,`payment_status`),
  KEY `idx_bookings_package` (`package_id`),
  CONSTRAINT `chk_bookings_package_price` CHECK (`package_price_snapshot` >= 0),
  CONSTRAINT `chk_bookings_total` CHECK (`total_amount` >= 0),
  CONSTRAINT `chk_bookings_guests` CHECK (`guest_count` BETWEEN 1 AND 500),
  CONSTRAINT `chk_bookings_setup` CHECK (`needs_early_setup` IN (0,1)),
  CONSTRAINT `chk_bookings_sample` CHECK (`is_sample` IN (0,1)),
  CONSTRAINT `chk_bookings_package_event` CHECK (`package_id` IS NULL OR `event_type` = 'wedding'),
  CONSTRAINT `chk_bookings_package_offer` CHECK (`service_selection_mode` <> 'package_offer' OR (`package_id` IS NOT NULL AND `event_type` = 'wedding')),
  CONSTRAINT `fk_bookings_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_bookings_package` FOREIGN KEY (`package_id`) REFERENCES `packages` (`package_id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `booking_services` (
  `booking_service_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` BIGINT UNSIGNED NOT NULL,
  `service_id` BIGINT UNSIGNED NULL,
  `service_name_snapshot` VARCHAR(120) NOT NULL,
  `description_snapshot` TEXT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `inclusion_details_snapshot` VARCHAR(500) NULL,
  `is_package_inclusion` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `price_at_booking` DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`booking_service_id`),
  UNIQUE KEY `uq_booking_services_booking_service` (`booking_id`,`service_id`),
  KEY `idx_booking_services_service` (`service_id`),
  KEY `idx_booking_services_name` (`service_name_snapshot`),
  CONSTRAINT `chk_booking_services_quantity` CHECK (`quantity` > 0),
  CONSTRAINT `chk_booking_services_inclusion` CHECK (`is_package_inclusion` IN (0,1)),
  CONSTRAINT `chk_booking_services_price` CHECK (`price_at_booking` >= 0),
  CONSTRAINT `fk_booking_services_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`booking_id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_booking_services_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`service_id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payments` (
  `payment_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `booking_id` BIGINT UNSIGNED NOT NULL,
  `customer_id` BIGINT UNSIGNED NOT NULL,
  `amount` DECIMAL(12,2) UNSIGNED NOT NULL,
  `payment_method` ENUM('cash','gcash') NOT NULL,
  `payment_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `payment_status` ENUM('completed','refunded') NOT NULL DEFAULT 'completed',
  `reference_note` VARCHAR(255) NULL,
  `recorded_by` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`payment_id`),
  KEY `idx_payments_booking_status` (`booking_id`,`payment_status`),
  KEY `idx_payments_customer_date` (`customer_id`,`payment_date`),
  KEY `idx_payments_status_date` (`payment_status`,`payment_date`),
  KEY `idx_payments_recorded_by` (`recorded_by`),
  CONSTRAINT `chk_payments_amount` CHECK (`amount` > 0),
  CONSTRAINT `fk_payments_booking_customer` FOREIGN KEY (`booking_id`,`customer_id`)
    REFERENCES `bookings` (`booking_id`,`customer_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_payments_recorded_by` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `appointments` (
  `appointment_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` BIGINT UNSIGNED NOT NULL,
  `reference_number` VARCHAR(32) NOT NULL,
  `appointment_purpose` ENUM('wedding_consultation','catering_inquiry','decoration_consultation','package_inquiry','event_planning','other') NOT NULL,
  `appointment_purpose_custom` VARCHAR(120) NULL,
  `contact_number` VARCHAR(30) NOT NULL,
  `appointment_date` DATE NOT NULL,
  `appointment_time` TIME NOT NULL,
  `appointment_type` ENUM('in_person','online') NOT NULL,
  `event_type` VARCHAR(40) NOT NULL DEFAULT 'other',
  `estimated_guests` SMALLINT UNSIGNED NOT NULL,
  `customer_message` TEXT NULL,
  `status` ENUM('pending','approved','declined','completed','cancelled') NOT NULL DEFAULT 'pending',
  `admin_message` VARCHAR(1000) NULL,
  `is_sample` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`appointment_id`),
  UNIQUE KEY `uq_appointments_reference` (`reference_number`),
  KEY `idx_appointments_customer_created` (`customer_id`,`created_at`),
  KEY `idx_appointments_schedule_status` (`appointment_date`,`appointment_time`,`status`),
  KEY `idx_appointments_sample_created` (`is_sample`,`created_at`),
  CONSTRAINT `chk_appointments_guests` CHECK (`estimated_guests` BETWEEN 1 AND 500),
  CONSTRAINT `chk_appointments_sample` CHECK (`is_sample` IN (0,1)),
  CONSTRAINT `fk_appointments_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
  `notification_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `recipient_user_id` BIGINT UNSIGNED NOT NULL,
  `booking_id` BIGINT UNSIGNED NULL,
  `appointment_id` BIGINT UNSIGNED NULL,
  `payment_id` BIGINT UNSIGNED NULL,
  `title` VARCHAR(160) NOT NULL,
  `message` TEXT NOT NULL,
  `notification_type` VARCHAR(64) NOT NULL,
  `is_read` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `is_sample` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`notification_id`),
  KEY `idx_notifications_recipient_unread` (`recipient_user_id`,`is_read`,`is_sample`,`created_at`),
  KEY `idx_notifications_booking` (`booking_id`),
  KEY `idx_notifications_appointment` (`appointment_id`),
  KEY `idx_notifications_payment` (`payment_id`),
  CONSTRAINT `chk_notifications_read` CHECK (`is_read` IN (0,1)),
  CONSTRAINT `chk_notifications_sample` CHECK (`is_sample` IN (0,1)),
  CONSTRAINT `fk_notifications_recipient` FOREIGN KEY (`recipient_user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_notifications_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`booking_id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_notifications_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`appointment_id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_notifications_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`payment_id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_tokens` (
  `token_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `token_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`token_id`),
  UNIQUE KEY `uq_api_tokens_hash` (`token_hash`),
  KEY `idx_api_tokens_user_expiry` (`user_id`,`expires_at`,`revoked_at`),
  CONSTRAINT `fk_api_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- These three catalog rows are taken from the existing public package cards.
-- INSERT IGNORE makes repeat imports non-destructive to any edited catalog row.
INSERT IGNORE INTO `packages` (`name`,`price`,`image_path`,`is_active`) VALUES
  ('Basic Package',180000.00,'Assets/imagess/Basic.jpg',1),
  ('Standard Package',250000.00,'Assets/imagess/Standard.jpg',1),
  ('Premium Package',350000.00,'Assets/imagess/Premium.jpg',1);

