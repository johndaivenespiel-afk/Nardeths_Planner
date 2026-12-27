-- Additive calendar migration for the configured nardeth_catering_db database.
-- This migration does not modify or copy existing booking records.
USE `nardeth_catering_db`;

CREATE TABLE IF NOT EXISTS `activity_categories` (
  `category_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_name` VARCHAR(100) NOT NULL,
  `category_group` ENUM('Customer Events','Event Preparation','Business Activities','Appointments') NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`category_id`),
  UNIQUE KEY `uq_activity_categories_name` (`category_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `calendar_activities` (
  `activity_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(160) NOT NULL,
  `description` TEXT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `booking_id` BIGINT UNSIGNED NULL,
  `activity_date` DATE NOT NULL,
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `location` VARCHAR(255) NULL,
  `status` ENUM('scheduled','ongoing','completed','cancelled') NOT NULL DEFAULT 'scheduled',
  `created_by` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`activity_id`),
  KEY `idx_calendar_activities_date_time` (`activity_date`,`start_time`),
  KEY `idx_calendar_activities_status_date` (`status`,`activity_date`),
  KEY `idx_calendar_activities_category_date` (`category_id`,`activity_date`),
  KEY `idx_calendar_activities_booking` (`booking_id`),
  KEY `idx_calendar_activities_created_by` (`created_by`),
  CONSTRAINT `chk_calendar_activities_title` CHECK (CHAR_LENGTH(TRIM(`title`)) > 0),
  CONSTRAINT `chk_calendar_activities_time` CHECK (`end_time` > `start_time`),
  CONSTRAINT `fk_calendar_activities_category` FOREIGN KEY (`category_id`)
    REFERENCES `activity_categories` (`category_id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_calendar_activities_booking` FOREIGN KEY (`booking_id`)
    REFERENCES `bookings` (`booking_id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_calendar_activities_created_by` FOREIGN KEY (`created_by`)
    REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert the requested defaults without overwriting any categories already present.
INSERT IGNORE INTO `activity_categories` (`category_name`,`category_group`) VALUES
  ('Wedding Reception','Customer Events'),
  ('Birthday Celebration','Customer Events'),
  ('Debut','Customer Events'),
  ('Anniversary','Customer Events'),
  ('Other Events','Customer Events'),
  ('Decoration Preparation','Event Preparation'),
  ('Catering Preparation','Event Preparation'),
  ('Equipment Preparation','Event Preparation'),
  ('Venue Setup','Event Preparation'),
  ('Event Coordination','Event Preparation'),
  ('Staff Meeting','Business Activities'),
  ('Supplier Meeting','Business Activities'),
  ('Business Planning','Business Activities'),
  ('Venue Inspection','Business Activities'),
  ('Other Business Activities','Business Activities'),
  ('Customer Consultation','Appointments'),
  ('Venue Inspection Appointment','Appointments'),
  ('Event Coordination Meeting','Appointments');
