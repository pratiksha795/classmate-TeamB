-- ClassMate - Coaching Class Management System (Team A Final Integration)
-- Safe Non-Destructive Idempotent Database Upgrade Script for `classmate_db`
-- Preserves all existing Team A tables, records, and AUTO_INCREMENT values.

USE `classmate_db`;

-- 1. Authentication & Role Users Table
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(60) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `role` ENUM('Administrator','Academic Staff','Teacher','Accountant','Staff Manager','Support Staff') NOT NULL DEFAULT 'Academic Staff',
  `teacher_code` VARCHAR(20) DEFAULT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `last_login_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_username` (`username`),
  UNIQUE KEY `uq_user_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Enhance Courses Table (add description & timestamps)
ALTER TABLE `courses`
  ADD COLUMN IF NOT EXISTS `description` TEXT NULL AFTER `course_name`,
  ADD COLUMN IF NOT EXISTS `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

-- 3. Enhance Batches Table (add start_time, end_time, status & timestamps)
ALTER TABLE `batches`
  ADD COLUMN IF NOT EXISTS `start_time` TIME NULL AFTER `timing`,
  ADD COLUMN IF NOT EXISTS `end_time` TIME NULL AFTER `start_time`,
  ADD COLUMN IF NOT EXISTS `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active' AFTER `room`,
  ADD COLUMN IF NOT EXISTS `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

-- Safely backfill NULL start_time/end_time on existing rows without altering existing `timing`
UPDATE `batches` SET `start_time` = '08:00:00', `end_time` = '10:00:00' WHERE `batch_code` = 'BAT-001' AND `start_time` IS NULL;
UPDATE `batches` SET `start_time` = '16:00:00', `end_time` = '18:00:00' WHERE `batch_code` = 'BAT-002' AND `start_time` IS NULL;
UPDATE `batches` SET `start_time` = '14:00:00', `end_time` = '16:00:00' WHERE `batch_code` = 'BAT-003' AND `start_time` IS NULL;
UPDATE `batches` SET `start_time` = '10:00:00', `end_time` = '13:00:00' WHERE `batch_code` = 'BAT-004' AND `start_time` IS NULL;

-- 4. Enhance Inquiries Table (optional linked course_code)
ALTER TABLE `inquiries`
  ADD COLUMN IF NOT EXISTS `course_code` VARCHAR(20) NULL AFTER `interested_course`;

-- 5. Enhance Students Table (email, inquiry_code linkage, updated_at)
ALTER TABLE `students`
  ADD COLUMN IF NOT EXISTS `email` VARCHAR(150) NULL AFTER `guardian_contact`,
  ADD COLUMN IF NOT EXISTS `inquiry_code` VARCHAR(20) NULL AFTER `email`,
  ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

CREATE INDEX IF NOT EXISTS `idx_student_course` ON `students` (`course_code`);
CREATE INDEX IF NOT EXISTS `idx_student_batch` ON `students` (`batch_code`);
CREATE INDEX IF NOT EXISTS `idx_student_inquiry` ON `students` (`inquiry_code`);

-- 6. Staff Compatibility Table (bridges with existing `teachers` table without duplicating/losing records)
CREATE TABLE IF NOT EXISTS `staff` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `staff_code` VARCHAR(20) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `role` ENUM('Teacher','Academic Staff','Administrator','Support Staff') NOT NULL DEFAULT 'Teacher',
  `designation` VARCHAR(100) DEFAULT 'Faculty',
  `department` VARCHAR(80) DEFAULT 'Academic Department',
  `phone` VARCHAR(15) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `subject` VARCHAR(100) DEFAULT NULL,
  `availability` VARCHAR(100) DEFAULT NULL,
  `teacher_code` VARCHAR(20) DEFAULT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_staff_code` (`staff_code`),
  KEY `idx_staff_teacher_code` (`teacher_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Normalized Teacher & Batch Assignments Table (bridges `teachers`/`staff` and `batches`, prevents duplicate assignments)
CREATE TABLE IF NOT EXISTS `teacher_batch_assignments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `teacher_code` VARCHAR(20) NOT NULL,
  `staff_code` VARCHAR(20) DEFAULT NULL,
  `batch_code` VARCHAR(20) NOT NULL,
  `course_code` VARCHAR(20) DEFAULT NULL,
  `assigned_date` DATE DEFAULT NULL,
  `role_type` ENUM('Primary','Assistant') NOT NULL DEFAULT 'Primary',
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_teacher_batch_pair` (`teacher_code`, `batch_code`),
  KEY `idx_tba_batch` (`batch_code`),
  KEY `idx_tba_course` (`course_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Enhance Tests Table (course_code, batch_code, passing_marks, duration_minutes, status)
ALTER TABLE `tests`
  ADD COLUMN IF NOT EXISTS `course_code` VARCHAR(20) NULL AFTER `test_name`,
  ADD COLUMN IF NOT EXISTS `batch_code` VARCHAR(20) NULL AFTER `course_name`,
  ADD COLUMN IF NOT EXISTS `passing_marks` INT UNSIGNED NOT NULL DEFAULT 40 AFTER `total_marks`,
  ADD COLUMN IF NOT EXISTS `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 60 AFTER `passing_marks`,
  ADD COLUMN IF NOT EXISTS `status` ENUM('Scheduled','Completed','Cancelled') NOT NULL DEFAULT 'Scheduled' AFTER `duration_minutes`;

-- Non-destructive backfill of missing relational codes & proportional 40% passing marks on existing tests
UPDATE `tests` SET `course_code` = 'CRS-001', `batch_code` = 'BAT-001' WHERE `test_code` = 'TST-001' AND `course_code` IS NULL;
UPDATE `tests` SET `course_code` = 'CRS-002', `batch_code` = 'BAT-002', `passing_marks` = 20 WHERE `test_code` = 'TST-002' AND `course_code` IS NULL;
UPDATE `tests` SET `course_code` = 'CRS-002', `batch_code` = 'BAT-003', `passing_marks` = 20 WHERE `test_code` = 'TST-003' AND `course_code` IS NULL;
UPDATE `tests` SET `course_code` = 'CRS-003', `batch_code` = 'BAT-001', `passing_marks` = 20 WHERE `test_code` = 'TST-004' AND `course_code` IS NULL;
