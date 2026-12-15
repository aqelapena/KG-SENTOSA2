-- Kampung Sentosa Issues Tracker — V2 Database Schema
-- Compatible with MariaDB 10.4+ / MySQL 8.0+ (XAMPP)

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `kg_sentosa`
--

-- --------------------------------------------------------

--
-- Table structure for table `users` (Resident - inherits Account)
--

CREATE TABLE `users` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  PRIMARY KEY (`ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`ID`, `username`, `email`, `password`) VALUES
(8, 'Afrina Raman', 'afrinan916@gmail.com', 'b95d7863eb1fa378ba72958cb78415f8'),
(10, 'nuaqilah', 'afrinan916@gmail.com', '784d5710c7d45f1d4c73055946493e61'),
(11, 'AIN ATHIRAH', 'ain@gmail.com', 'edf559915c178c96ff6cb994708c634a'),
(12, 'olivia', 'olivia@gmail.com', '5a6fdf1ec2d9b64595817887becd660d');

ALTER TABLE `users` AUTO_INCREMENT = 13;

-- --------------------------------------------------------

--
-- Table structure for table `myadmin` (Admin - inherits Account)
--

CREATE TABLE `myadmin` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `myadmin`
--

INSERT INTO `myadmin` (`id`, `username`, `email`, `password`) VALUES
(1, 'Aqilah', 'aqilah.raman@s.unikl.edu.my', '$2y$10$KcSdnBDru0aRfPpPEU54veVTdz93BRcK8SR5WvuNqSVfnrqqDWQSG'),
(2, 'Afrina', 'afrina.raman@s.unikl.edu.my', '$2y$10$WsRjj38SeDIw/h2ntBHsJuKWAU/fWqsOijq3kmrkaog0qExAqkOKK'),
(4, 'puteri', 'puteri@gamil.com', '$2y$10$0AynRUWDPy2mcvfp3HJGYeutFY02SR5EXk6.T1Krf34fRn6Swth0e'),
(5, 'faiqa94', 'faiqa@gamil.com', '$2y$10$vINZL75I11Ef3NsI.ljERu55andEUkTIRC7XYe5/dpX4sBK2F2lYK'),
(7, 'Nana', 'nana1@gmail.com', '$2y$10$hsGYgHrvEoMkS2Fb5/kubuEh3egKbIgYjEyleVQMLnlaLsYnP3T/6'),
(10, 'syahadah', 'syahadah@gmail.com', '$2y$10$EFrpZuXHxjOJDPHtkByzLe86EyfVkKmFpKO0qPY9WEPe82PGgBXsW');

ALTER TABLE `myadmin` AUTO_INCREMENT = 11;

-- --------------------------------------------------------

--
-- Table structure for table `issues` (UC-01, UC-02, UC-06)
--

CREATE TABLE `issues` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `fname` varchar(255) NOT NULL,
  `address` text NOT NULL,
  `contact` varchar(30) NOT NULL,
  `issue_type` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `status` varchar(50) NOT NULL DEFAULT 'Pending',
  `decision_date` timestamp NULL DEFAULT NULL,
  `admin_remarks` text DEFAULT NULL,
  `reviewed_by_admin_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_issues_user_id` (`user_id`),
  KEY `idx_issues_status` (`status`),
  KEY `idx_issues_reviewed_by` (`reviewed_by_admin_id`),
  CONSTRAINT `fk_issues_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`ID`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_issues_admin`
    FOREIGN KEY (`reviewed_by_admin_id`) REFERENCES `myadmin` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `issues`
--

INSERT INTO `issues` (`id`, `fname`, `address`, `contact`, `issue_type`, `description`, `photo`, `created_at`) VALUES
(3, 'FARZANAH', 'NO 33 JALAN MEGAH RIA 3, TAMAN RINTING', '0123456789', 'Others (Custom Entry)', 'Heavy rains often overwhelm the drainage systems, causing water to collect on the roads and in low-lying areas', 'uploads/flooded-stormwater-drain.jpg', '2025-01-13 14:45:38'),
(4, 'ABD RAMAN', 'NO 13 JALAN BERLIAN 25 TAMAN CAHAYA MASAI', '0197913144', 'Streetlights Issues', 'STREELIGHTS', '', '2025-01-14 10:14:53'),
(7, 'olivia rodrigo', 'Kampung sentosa', '0123456789', 'Potholes', 'potholes', NULL, '2026-11-09 13:33:55');

ALTER TABLE `issues` AUTO_INCREMENT = 8;

-- --------------------------------------------------------

--
-- Table structure for table `feedback` (UC-03, UC-07)
--

CREATE TABLE `feedback` (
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

-- --------------------------------------------------------

--
-- Table structure for table `reports` (UC-04, UC-05)
--

CREATE TABLE `reports` (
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

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
