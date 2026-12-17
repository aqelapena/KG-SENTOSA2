-- Kampung Sentosa Issues Tracker — V1 to V2 Migration Script
-- Safe to run on an existing `kg_sentosa` V1 database in phpMyAdmin without losing data.

-- 1. Update `issues` table with V2 status & review columns
ALTER TABLE `issues`
  ADD COLUMN IF NOT EXISTS `user_id` int(11) DEFAULT NULL AFTER `id`,
  MODIFY COLUMN `contact` varchar(30) NOT NULL,
  ADD COLUMN IF NOT EXISTS `status` varchar(50) NOT NULL DEFAULT 'Pending' AFTER `photo`,
  ADD COLUMN IF NOT EXISTS `decision_date` timestamp NULL DEFAULT NULL AFTER `status`,
  ADD COLUMN IF NOT EXISTS `admin_remarks` text DEFAULT NULL AFTER `decision_date`,
  ADD COLUMN IF NOT EXISTS `reviewed_by_admin_id` int(11) DEFAULT NULL AFTER `admin_remarks`,
  ADD KEY IF NOT EXISTS `idx_issues_user_id` (`user_id`),
  ADD KEY IF NOT EXISTS `idx_issues_status` (`status`),
  ADD KEY IF NOT EXISTS `idx_issues_reviewed_by` (`reviewed_by_admin_id`);

-- Clean up any orphaned user_id values before adding foreign keys
UPDATE `issues` i
LEFT JOIN `users` u ON i.user_id = u.ID
SET i.user_id = NULL
WHERE i.user_id IS NOT NULL AND u.ID IS NULL;

ALTER TABLE `issues`
  ADD CONSTRAINT `fk_issues_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`ID`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_issues_admin`
    FOREIGN KEY (`reviewed_by_admin_id`) REFERENCES `myadmin` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

-- 2. Create `feedback` table (UC-03, UC-07)
CREATE TABLE IF NOT EXISTS `feedback` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `issue_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `submission_type` varchar(50) NOT NULL,
  `rating` tinyint(1) NOT NULL,
  `comments` text NOT NULL,
  `attachment_path` varchar(255) DEFAULT NULL,
  `status` varchar(50) NOT NULL DEFAULT 'Open',
  `admin_response` text DEFAULT NULL,
  `responded_by_admin_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_feedback_issue_id` (`issue_id`),
  KEY `idx_feedback_user_id` (`user_id`),
  KEY `idx_feedback_admin_id` (`responded_by_admin_id`),
  KEY `idx_feedback_status` (`status`),
  CONSTRAINT `chk_feedback_rating` CHECK (`rating` BETWEEN 1 AND 5),
  CONSTRAINT `fk_feedback_issue`
    FOREIGN KEY (`issue_id`) REFERENCES `issues` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_feedback_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`ID`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_feedback_admin`
    FOREIGN KEY (`responded_by_admin_id`) REFERENCES `myadmin` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 3. Create `reports` table (UC-04, UC-05)
CREATE TABLE IF NOT EXISTS `reports` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) NOT NULL,
  `report_type` varchar(50) NOT NULL DEFAULT 'Issues',
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `output_format` varchar(20) NOT NULL DEFAULT 'CSV',
  `generated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_reports_admin_id` (`admin_id`),
  KEY `idx_reports_generated_at` (`generated_at`),
  CONSTRAINT `fk_reports_admin`
    FOREIGN KEY (`admin_id`) REFERENCES `myadmin` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
