-- ============================================================================
-- Medical Appointment Booking System - MySQL 8.0+ Schema
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `php_clinic_api`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `php_clinic_api`;

-- ----------------------------------------------------------------------------
-- 1. users
-- Central identity & authentication table for Admin, Doctor, and Patient roles.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `mobile` VARCHAR(20) NOT NULL,
    `email` VARCHAR(150) NULL DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'doctor', 'patient') NOT NULL DEFAULT 'patient',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `active_mobile` VARCHAR(20) GENERATED ALWAYS AS (
        CASE WHEN `is_active` = 1 THEN `mobile` ELSE NULL END
    ) STORED,
    `active_email` VARCHAR(150) GENERATED ALWAYS AS (
        CASE WHEN `is_active` = 1 THEN `email` ELSE NULL END
    ) STORED,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_active_mobile` (`active_mobile`),
    UNIQUE KEY `uq_users_active_email` (`active_email`),
    KEY `idx_users_mobile` (`mobile`),
    KEY `idx_users_email` (`email`),
    KEY `idx_users_role_active` (`role`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. clinics
-- Each clinic can have multiple doctors.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `clinics` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(150) NOT NULL,
    `address` VARCHAR(500) NOT NULL,
    `phone` VARCHAR(30) NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `active_name` VARCHAR(150) GENERATED ALWAYS AS (
        CASE WHEN `is_active` = 1 THEN `name` ELSE NULL END
    ) STORED,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_clinics_active_name` (`active_name`),
    KEY `idx_clinics_name` (`name`),
    KEY `idx_clinics_is_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. doctors
-- In v1, each doctor belongs to strictly ONE clinic (clinic_id NOT NULL).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `doctors` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `clinic_id` BIGINT UNSIGNED NOT NULL,
    `specialty` VARCHAR(150) NOT NULL,
    `medical_license_number` VARCHAR(50) NOT NULL,
    `profile_image` VARCHAR(500) NULL DEFAULT NULL,
    `biography` TEXT NULL DEFAULT NULL,
    `work_experience` TEXT NULL DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `active_license` VARCHAR(50) GENERATED ALWAYS AS (
        CASE WHEN `is_active` = 1 THEN `medical_license_number` ELSE NULL END
    ) STORED,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_doctors_user_id` (`user_id`),
    UNIQUE KEY `uq_doctors_active_license` (`active_license`),
    KEY `idx_doctors_license_number` (`medical_license_number`),
    KEY `idx_doctors_clinic_active` (`clinic_id`, `is_active`),
    KEY `idx_doctors_specialty` (`specialty`),
    CONSTRAINT `fk_doctors_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_doctors_clinic`
        FOREIGN KEY (`clinic_id`) REFERENCES `clinics` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. patients
-- Patient profile linked 1-to-1 with users (role = 'patient').
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `patients` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `registered_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_patients_user_id` (`user_id`),
    CONSTRAINT `fk_patients_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. doctor_working_hours
-- Weekly recurring schedule per doctor inside their clinic.
-- day_of_week: 0 = Sunday, 1 = Monday, ..., 6 = Saturday (PHP date('w'))
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `doctor_working_hours` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `doctor_id` BIGINT UNSIGNED NOT NULL,
    `clinic_id` BIGINT UNSIGNED NOT NULL,
    `day_of_week` TINYINT UNSIGNED NOT NULL COMMENT '0=Sun, 1=Mon, 2=Tue, 3=Wed, 4=Thu, 5=Fri, 6=Sat',
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `slot_duration_minutes` SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `active_flag` TINYINT(1) GENERATED ALWAYS AS (
        CASE WHEN `is_active` = 1 THEN 1 ELSE NULL END
    ) STORED,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_working_hours_active_window` (`doctor_id`, `day_of_week`, `start_time`, `end_time`, `active_flag`),
    KEY `idx_working_hours_doctor_day` (`doctor_id`, `day_of_week`, `is_active`),
    KEY `idx_working_hours_clinic` (`clinic_id`),
    CONSTRAINT `chk_wh_day_of_week` CHECK (`day_of_week` BETWEEN 0 AND 6),
    CONSTRAINT `chk_wh_time_order` CHECK (`end_time` > `start_time`),
    CONSTRAINT `chk_wh_slot_duration` CHECK (`slot_duration_minutes` BETWEEN 5 AND 240),
    CONSTRAINT `fk_working_hours_doctor`
        FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_working_hours_clinic`
        FOREIGN KEY (`clinic_id`) REFERENCES `clinics` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. appointment_slots
-- Concrete bookable time slots generated for specific dates.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointment_slots` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `doctor_id` BIGINT UNSIGNED NOT NULL,
    `clinic_id` BIGINT UNSIGNED NOT NULL,
    `working_hour_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `slot_date` DATE NOT NULL,
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `status` ENUM('available', 'booked', 'blocked') NOT NULL DEFAULT 'available',
    `block_reason` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_slots_doctor_datetime` (`doctor_id`, `slot_date`, `start_time`, `end_time`),
    KEY `idx_slots_doctor_date_status` (`doctor_id`, `slot_date`, `status`),
    KEY `idx_slots_clinic_date` (`clinic_id`, `slot_date`),
    KEY `idx_slots_working_hour` (`working_hour_id`),
    CONSTRAINT `chk_slots_time_order` CHECK (`end_time` > `start_time`),
    CONSTRAINT `fk_slots_doctor`
        FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_slots_clinic`
        FOREIGN KEY (`clinic_id`) REFERENCES `clinics` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_slots_working_hour`
        FOREIGN KEY (`working_hour_id`) REFERENCES `doctor_working_hours` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. appointments
-- Booked appointments. Cancellation NEVER deletes the row (status='Cancelled').
-- active_slot_id generated column enforces at DB level that two non-cancelled
-- appointments can NEVER occupy the same slot concurrently.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `appointments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `patient_id` BIGINT UNSIGNED NOT NULL,
    `doctor_id` BIGINT UNSIGNED NOT NULL,
    `clinic_id` BIGINT UNSIGNED NOT NULL,
    `slot_id` BIGINT UNSIGNED NOT NULL,
    `appointment_date` DATE NOT NULL,
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `status` ENUM('Pending', 'Confirmed', 'Cancelled', 'Completed') NOT NULL DEFAULT 'Confirmed',
    `notes` TEXT NULL DEFAULT NULL,
    `cancellation_reason` VARCHAR(255) NULL DEFAULT NULL,
    `cancelled_by_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `cancelled_at` DATETIME NULL DEFAULT NULL,
    `active_slot_id` BIGINT UNSIGNED GENERATED ALWAYS AS (
        CASE WHEN `status` <> 'Cancelled' THEN `slot_id` ELSE NULL END
    ) STORED,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_appointments_active_slot` (`active_slot_id`),
    KEY `idx_appointments_patient_status` (`patient_id`, `status`),
    KEY `idx_appointments_doctor_date_status` (`doctor_id`, `appointment_date`, `status`),
    KEY `idx_appointments_clinic_date` (`clinic_id`, `appointment_date`),
    KEY `idx_appointments_slot_id` (`slot_id`),
    KEY `idx_appointments_cancelled_by` (`cancelled_by_user_id`),
    CONSTRAINT `chk_appointments_time_order` CHECK (`end_time` > `start_time`),
    CONSTRAINT `fk_appointments_patient`
        FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_appointments_doctor`
        FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_appointments_clinic`
        FOREIGN KEY (`clinic_id`) REFERENCES `clinics` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_appointments_slot`
        FOREIGN KEY (`slot_id`) REFERENCES `appointment_slots` (`id`)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT `fk_appointments_cancelled_by`
        FOREIGN KEY (`cancelled_by_user_id`) REFERENCES `users` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. personal_access_tokens
-- Stores SHA-256 hashes of opaque API Bearer tokens (never plaintext tokens).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `personal_access_tokens` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `token_name` VARCHAR(100) NOT NULL DEFAULT 'api-token',
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `last_used_at` DATETIME NULL DEFAULT NULL,
    `revoked_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_tokens_token_hash` (`token_hash`),
    KEY `idx_tokens_user_active` (`user_id`, `revoked_at`, `expires_at`),
    CONSTRAINT `fk_tokens_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
