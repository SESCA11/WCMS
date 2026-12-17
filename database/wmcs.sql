-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Oct 14, 2026 at 04:16 AM
-- Server version: 8.0.30
-- PHP Version: 8.1.10

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `wmcs`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` bigint UNSIGNED NOT NULL,
  `complaint_id` bigint UNSIGNED DEFAULT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `action` varchar(255) NOT NULL,
  `details` text,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`id`, `complaint_id`, `user_id`, `action`, `details`, `created_at`, `updated_at`) VALUES
(3, 5, 1, 'status_transition', 'Menunggu Verifikasi -> Siap Assignment: ', '2026-10-13 21:02:07', '2026-10-13 21:02:07'),
(4, 5, 1, 'status_transition', 'Siap Assignment -> Dalam Penanganan: Assignment ke IDX', '2026-10-13 21:02:07', '2026-10-13 21:02:07'),
(5, 5, 5, 'accepted', 'Complaint diterima 3PL', '2026-10-13 21:09:07', '2026-10-13 21:09:07'),
(6, 5, 5, 'status_transition', 'Dalam Penanganan -> Diajukan untuk Review VM: Hasil penanganan diajukan', '2026-10-13 21:13:10', '2026-10-13 21:13:10'),
(7, 5, 1, 'status_transition', 'Diajukan untuk Review VM -> Menunggu Follow-up Customer: BUTUH FOLLOW UP KE CUSTOMER APAKAH CUSTOMER AMAN', '2026-10-13 21:14:37', '2026-10-13 21:14:37');

-- --------------------------------------------------------

--
-- Table structure for table `cache`
--

CREATE TABLE `cache` (
  `key` varchar(255) NOT NULL,
  `value` mediumtext NOT NULL,
  `expiration` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `cache_locks`
--

CREATE TABLE `cache_locks` (
  `key` varchar(255) NOT NULL,
  `owner` varchar(255) NOT NULL,
  `expiration` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `complaints`
--

CREATE TABLE `complaints` (
  `id` bigint UNSIGNED NOT NULL,
  `ticket_no` varchar(255) NOT NULL,
  `waybill_no` varchar(255) DEFAULT NULL,
  `agent_name` varchar(255) DEFAULT NULL,
  `agent_id` varchar(255) DEFAULT NULL,
  `agent_city` varchar(255) DEFAULT NULL,
  `origin_city` varchar(255) DEFAULT NULL,
  `destination` varchar(255) DEFAULT NULL,
  `waybill_date` date DEFAULT NULL,
  `office_code` varchar(255) DEFAULT NULL,
  `last_status` varchar(255) DEFAULT NULL,
  `category` varchar(255) NOT NULL,
  `description` text NOT NULL,
  `source` varchar(255) NOT NULL DEFAULT 'CS',
  `status` varchar(255) NOT NULL DEFAULT 'Menunggu Verifikasi',
  `priority` varchar(255) DEFAULT NULL,
  `sla_deadline` datetime DEFAULT NULL,
  `vendor_id` bigint UNSIGNED DEFAULT NULL,
  `created_by` bigint UNSIGNED NOT NULL,
  `verified_by` bigint UNSIGNED DEFAULT NULL,
  `verification_note` text,
  `handling_result` text,
  `handling_action` text,
  `review_note` text,
  `follow_up_result` text,
  `closed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `third_party_waybill` varchar(255) DEFAULT NULL,
  `complaint_location` text,
  `handling_instruction` text,
  `follow_up_required` tinyint(1) NOT NULL DEFAULT '0',
  `accepted_at` datetime DEFAULT NULL,
  `accepted_by` bigint UNSIGNED DEFAULT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `submitted_by` bigint UNSIGNED DEFAULT NULL,
  `sla_status` varchar(255) NOT NULL DEFAULT 'On Track'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `complaints`
--

INSERT INTO `complaints` (`id`, `ticket_no`, `waybill_no`, `agent_name`, `agent_id`, `agent_city`, `origin_city`, `destination`, `waybill_date`, `office_code`, `last_status`, `category`, `description`, `source`, `status`, `priority`, `sla_deadline`, `vendor_id`, `created_by`, `verified_by`, `verification_note`, `handling_result`, `handling_action`, `review_note`, `follow_up_result`, `closed_at`, `created_at`, `updated_at`, `third_party_waybill`, `complaint_location`, `handling_instruction`, `follow_up_required`, `accepted_at`, `accepted_by`, `submitted_at`, `submitted_by`, `sla_status`) VALUES
(5, 'WCM-2026-X-000001', '9912392', 'agen 4', '551', 'semarang', 'semarang', 'jakarta', '2000-09-09', '23', 'FIRST MIDDLE', 'Kurir Bermasalah', 'kurir jorok', 'CS', 'Menunggu Follow-up Customer', 'Low', '2026-10-17 04:02:07', 1, 2, 1, '', 'DIA FITNAH KURIR JOROK PADAHAL BERSIH', 'CUSTOMER SUDAH DIPUKUL DAN PINGSAN', 'BUTUH FOLLOW UP KE CUSTOMER APAKAH CUSTOMER AMAN', NULL, NULL, '2026-10-13 20:39:41', '2026-10-13 21:14:37', '0129312', NULL, 'Assignment otomatis setelah Accept VM.', 1, '2026-10-14 04:09:07', 5, '2026-10-14 04:13:10', 5, 'On Track'),
(6, 'WCM-2026-X-000002', '9912392', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'Stuck', 'paket macet', 'VM', 'Menunggu Verifikasi', NULL, NULL, NULL, 1, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '2026-10-13 20:40:09', '2026-10-13 20:40:09', '0129312', 'jakarta', NULL, 0, NULL, NULL, NULL, NULL, 'On Track');

-- --------------------------------------------------------

--
-- Table structure for table `complaint_assignments`
--

CREATE TABLE `complaint_assignments` (
  `id` bigint UNSIGNED NOT NULL,
  `complaint_id` bigint UNSIGNED NOT NULL,
  `vendor_id` bigint UNSIGNED NOT NULL,
  `assigned_by` bigint UNSIGNED NOT NULL,
  `instruction` text NOT NULL,
  `assigned_at` datetime NOT NULL,
  `deadline` datetime NOT NULL,
  `sla_hours` int UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `complaint_assignments`
--

INSERT INTO `complaint_assignments` (`id`, `complaint_id`, `vendor_id`, `assigned_by`, `instruction`, `assigned_at`, `deadline`, `sla_hours`, `created_at`, `updated_at`) VALUES
(1, 5, 1, 1, 'Assignment otomatis setelah Accept VM.', '2026-10-14 04:02:07', '2026-10-17 04:02:07', 72, '2026-10-13 21:02:07', '2026-10-13 21:02:07');

-- --------------------------------------------------------

--
-- Table structure for table `complaint_categories`
--

CREATE TABLE `complaint_categories` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `default_sla_hours` int NOT NULL DEFAULT '24',
  `evidence_required` tinyint(1) NOT NULL DEFAULT '1',
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `complaint_categories`
--

INSERT INTO `complaint_categories` (`id`, `name`, `default_sla_hours`, `evidence_required`, `active`, `created_at`, `updated_at`) VALUES
(1, 'Partial Lost', 24, 1, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08'),
(2, 'Lost Seluruhnya', 12, 1, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08'),
(3, 'Fake POD', 24, 1, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08'),
(4, 'Kurir Bermasalah', 12, 1, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08'),
(5, 'Revisi Alamat', 24, 1, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08'),
(6, 'Stuck', 12, 1, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08'),
(7, 'Push Delivery', 8, 1, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08'),
(8, 'Damage', 24, 1, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08');

-- --------------------------------------------------------

--
-- Table structure for table `complaint_closures`
--

CREATE TABLE `complaint_closures` (
  `id` bigint UNSIGNED NOT NULL,
  `complaint_id` bigint UNSIGNED NOT NULL,
  `closed_by` bigint UNSIGNED NOT NULL,
  `evaluation` text NOT NULL,
  `closing_note` text NOT NULL,
  `closed_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `complaint_handlings`
--

CREATE TABLE `complaint_handlings` (
  `id` bigint UNSIGNED NOT NULL,
  `complaint_id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `version` int NOT NULL DEFAULT '1',
  `investigation` text NOT NULL,
  `action` text NOT NULL,
  `action_detail` text,
  `action_other` varchar(500) DEFAULT NULL,
  `follow_up` text,
  `checklist` json DEFAULT NULL,
  `obstacle` text,
  `status` varchar(255) NOT NULL,
  `submitted_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `complaint_handlings`
--

INSERT INTO `complaint_handlings` (`id`, `complaint_id`, `user_id`, `version`, `investigation`, `action`, `obstacle`, `status`, `submitted_at`, `created_at`, `updated_at`) VALUES
(1, 5, 5, 1, 'DIA FITNAH KURIR JOROK PADAHAL BERSIH', 'CUSTOMER SUDAH DIPUKUL DAN PINGSAN', 'GA ADA', 'Submitted', '2026-10-14 04:13:10', '2026-10-13 21:13:10', '2026-10-13 21:13:10');

-- --------------------------------------------------------

--
-- Table structure for table `complaint_messages`
--

CREATE TABLE `complaint_messages` (
  `id` bigint UNSIGNED NOT NULL,
  `complaint_id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `body` text NOT NULL,
  `internal` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `complaint_revisions`
--

CREATE TABLE `complaint_revisions` (
  `id` bigint UNSIGNED NOT NULL,
  `complaint_id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `type` varchar(255) NOT NULL,
  `reason` text NOT NULL,
  `fields` text,
  `status` varchar(255) NOT NULL DEFAULT 'Open',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `customer_follow_ups`
--

CREATE TABLE `customer_follow_ups` (
  `id` bigint UNSIGNED NOT NULL,
  `complaint_id` bigint UNSIGNED NOT NULL,
  `created_by` bigint UNSIGNED NOT NULL,
  `method` varchar(255) NOT NULL,
  `contacted_at` datetime DEFAULT NULL,
  `result` text NOT NULL,
  `status` varchar(255) NOT NULL DEFAULT 'Open',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `evidences`
--

CREATE TABLE `evidences` (
  `id` bigint UNSIGNED NOT NULL,
  `complaint_id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text,
  `path` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `evidences`
--

INSERT INTO `evidences` (`id`, `complaint_id`, `user_id`, `title`, `description`, `path`, `created_at`, `updated_at`) VALUES
(1, 5, 5, 'INI SUDAH DIBENARKAN', NULL, 'evidence/2Pe4BSTjZ9mTol9QR69esOXFb0cCZukZzjjhrupV.png', '2026-10-13 21:09:44', '2026-10-13 21:09:44');

-- --------------------------------------------------------

--
-- Table structure for table `failed_jobs`
--

CREATE TABLE `failed_jobs` (
  `id` bigint UNSIGNED NOT NULL,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `jobs`
--

CREATE TABLE `jobs` (
  `id` bigint UNSIGNED NOT NULL,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint UNSIGNED NOT NULL,
  `reserved_at` int UNSIGNED DEFAULT NULL,
  `available_at` int UNSIGNED NOT NULL,
  `created_at` int UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `job_batches`
--

CREATE TABLE `job_batches` (
  `id` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext NOT NULL,
  `options` mediumtext,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `migrations`
--

CREATE TABLE `migrations` (
  `id` int UNSIGNED NOT NULL,
  `migration` varchar(255) NOT NULL,
  `batch` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `migrations`
--

INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES
(1, '0001_01_01_000000_create_users_table', 1),
(2, '0001_01_01_000001_create_cache_table', 1),
(3, '0001_01_01_000002_create_jobs_table', 1),
(4, '2026_10_13_000003_create_wcms_tables', 1),
(5, '2026_10_13_000004_create_workflow_tables', 1),
(6, '2026_10_13_000005_complete_wcms_schema', 1),
(7, '2026_10_13_000006_make_waybill_optional_for_cs', 1),
(8, '2026_10_14_000007_add_logo_to_vendors', 2);

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` char(36) NOT NULL,
  `type` varchar(255) NOT NULL,
  `notifiable_type` varchar(255) NOT NULL,
  `notifiable_id` bigint UNSIGNED NOT NULL,
  `data` text NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `type`, `notifiable_type`, `notifiable_id`, `data`, `read_at`, `created_at`, `updated_at`) VALUES
('03a8a520-60b1-4de0-8b34-92fc20fc6226', 'App\\Notifications\\ComplaintNotification', 'App\\Models\\User', 1, '{\"title\":\"Tiket baru\",\"message\":\"WCM-2026-000001\",\"complaint_id\":3,\"url\":\"http:\\/\\/127.0.0.1:8000\\/complaints\\/3\"}', NULL, '2026-10-13 20:35:53', '2026-10-13 20:35:53'),
('3cb0580b-9d1c-4d5b-92b5-0e9e3e385b07', 'App\\Notifications\\ComplaintNotification', 'App\\Models\\User', 1, '{\"title\":\"Tiket baru\",\"message\":\"WCM-2026-X-000002\",\"complaint_id\":6,\"url\":\"http:\\/\\/127.0.0.1:8000\\/complaints\\/6\"}', NULL, '2026-10-13 20:40:09', '2026-10-13 20:40:09'),
('5a1f88e8-f1f2-4911-961c-6dae0e8e26a6', 'App\\Notifications\\ComplaintNotification', 'App\\Models\\User', 3, '{\"title\":\"Assignment baru\",\"message\":\"WCM-2026-X-000001\",\"complaint_id\":5,\"url\":\"http:\\/\\/127.0.0.1:8000\\/complaints\\/5\"}', NULL, '2026-10-13 21:02:07', '2026-10-13 21:02:07'),
('7280d8e1-2892-4094-9bf3-627088bcb04a', 'App\\Notifications\\ComplaintNotification', 'App\\Models\\User', 1, '{\"title\":\"Review diperlukan\",\"message\":\"WCM-2026-X-000001\",\"complaint_id\":5,\"url\":\"http:\\/\\/127.0.0.1:8000\\/complaints\\/5\"}', NULL, '2026-10-13 21:13:10', '2026-10-13 21:13:10'),
('75296324-0557-4f07-8c01-9f9ece90a8b6', 'App\\Notifications\\ComplaintNotification', 'App\\Models\\User', 1, '{\"title\":\"Tiket baru\",\"message\":\"WCM-2026-X-000001\",\"complaint_id\":5,\"url\":\"http:\\/\\/127.0.0.1:8000\\/complaints\\/5\"}', NULL, '2026-10-13 20:39:41', '2026-10-13 20:39:41'),
('7ccfadc8-28a5-4c76-8242-5956e6acae05', 'App\\Notifications\\ComplaintNotification', 'App\\Models\\User', 1, '{\"title\":\"Tiket baru\",\"message\":\"WCM-2026-000001\",\"complaint_id\":1,\"url\":\"http:\\/\\/127.0.0.1:8000\\/complaints\\/1\"}', NULL, '2026-10-13 19:02:25', '2026-10-13 19:02:25'),
('ca7b2e48-51c6-4825-9711-4ee5126c94ff', 'App\\Notifications\\ComplaintNotification', 'App\\Models\\User', 1, '{\"title\":\"Tiket baru\",\"message\":\"WCM-2026-000002\",\"complaint_id\":2,\"url\":\"http:\\/\\/127.0.0.1:8000\\/complaints\\/2\"}', NULL, '2026-10-13 19:29:17', '2026-10-13 19:29:17'),
('d1b8e041-db4d-40b6-9731-b8ce54482887', 'App\\Notifications\\ComplaintNotification', 'App\\Models\\User', 5, '{\"title\":\"Assignment baru\",\"message\":\"WCM-2026-X-000001\",\"complaint_id\":5,\"url\":\"http:\\/\\/127.0.0.1:8000\\/complaints\\/5\"}', NULL, '2026-10-13 21:02:07', '2026-10-13 21:02:07'),
('f59b4acd-fabe-488c-9c14-b50793f44845', 'App\\Notifications\\ComplaintNotification', 'App\\Models\\User', 1, '{\"title\":\"Tiket baru\",\"message\":\"WCM-2026-000004\",\"complaint_id\":4,\"url\":\"http:\\/\\/127.0.0.1:8000\\/complaints\\/4\"}', NULL, '2026-10-13 20:36:20', '2026-10-13 20:36:20');

-- --------------------------------------------------------

--
-- Table structure for table `password_reset_tokens`
--

CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `sessions`
--

CREATE TABLE `sessions` (
  `id` varchar(255) NOT NULL,
  `user_id` bigint UNSIGNED DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text,
  `payload` longtext NOT NULL,
  `last_activity` int NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `sessions`
--

INSERT INTO `sessions` (`id`, `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity`) VALUES
('gOAp8hEVHmXQL5umltgzk8pnQLHvHNMGvFKZlYwI', 5, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/155.0.0.0 Safari/537.36 Edg/155.0.0.0', 'YTo0OntzOjY6Il90b2tlbiI7czo0MDoiREEzNFhGOGNaczRJak1LYmYwWHlLOXBsZWhkRm5sOXhlZUZ5c056MiI7czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo5OiJfcHJldmlvdXMiO2E6MTp7czozOiJ1cmwiO3M6MzE6Imh0dHA6Ly8xMjcuMC4wLjE6ODAwMC9kYXNoYm9hcmQiO31zOjUwOiJsb2dpbl93ZWJfNTliYTM2YWRkYzJiMmY5NDAxNTgwZjAxNGM3ZjU4ZWE0ZTMwOTg5ZCI7aTo1O30=', 1791951381),
('VlvcnmK27tY4quA7fh7iu4E4LONYm2yfC18MrAdS', 2, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', 'YTo1OntzOjY6Il90b2tlbiI7czo0MDoiSUZUZjRtdHdmYVpWV0ZRemkxQm1vTmw5aEdKbWVONmhyTnBhS01BTSI7czozOiJ1cmwiO2E6MTp7czo4OiJpbnRlbmRlZCI7czo0MzoiaHR0cDovLzEyNy4wLjAuMTo4MDAwL2NvbXBsYWludHMvbW9uaXRvcmluZyI7fXM6OToiX3ByZXZpb3VzIjthOjE6e3M6MzoidXJsIjtzOjMxOiJodHRwOi8vMTI3LjAuMC4xOjgwMDAvZGFzaGJvYXJkIjt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6Mjt9', 1791951383),
('YM8vAQCYxQgbKWVfQj6bNXjdJ61YFGR4255Y2PGe', 1, '127.0.0.1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/154.0.0.0 Safari/537.36', 'YTo1OntzOjY6Il90b2tlbiI7czo0MDoiZUx2eEtEYnRpRGhtOUIxNWZiSE5ieWFyNXV4VVB6S0VUTUY2UHVqbyI7czozOiJ1cmwiO2E6MTp7czo4OiJpbnRlbmRlZCI7czozMToiaHR0cDovLzEyNy4wLjAuMTo4MDAwL2Rhc2hib2FyZCI7fXM6OToiX3ByZXZpb3VzIjthOjE6e3M6MzoidXJsIjtzOjM0OiJodHRwOi8vMTI3LjAuMC4xOjgwMDAvY29tcGxhaW50cy81Ijt9czo2OiJfZmxhc2giO2E6Mjp7czozOiJvbGQiO2E6MDp7fXM6MzoibmV3IjthOjA6e319czo1MDoibG9naW5fd2ViXzU5YmEzNmFkZGMyYjJmOTQwMTU4MGYwMTRjN2Y1OGVhNGUzMDk4OWQiO2k6MTt9', 1791951278);

-- --------------------------------------------------------

--
-- Table structure for table `sla_configurations`
--

CREATE TABLE `sla_configurations` (
  `id` bigint UNSIGNED NOT NULL,
  `priority` varchar(255) NOT NULL,
  `hours` int NOT NULL,
  `warning_hours` int NOT NULL DEFAULT '4',
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `sla_configurations`
--

INSERT INTO `sla_configurations` (`id`, `priority`, `hours`, `warning_hours`, `active`, `created_at`, `updated_at`) VALUES
(1, 'Low', 72, 4, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08'),
(2, 'Medium', 48, 4, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08'),
(3, 'High', 24, 4, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08'),
(4, 'Critical', 8, 4, 1, '2026-10-13 19:00:08', '2026-10-13 19:00:08');

-- --------------------------------------------------------

--
-- Table structure for table `status_histories`
--

CREATE TABLE `status_histories` (
  `id` bigint UNSIGNED NOT NULL,
  `complaint_id` bigint UNSIGNED NOT NULL,
  `user_id` bigint UNSIGNED NOT NULL,
  `from_status` varchar(255) DEFAULT NULL,
  `to_status` varchar(255) NOT NULL,
  `note` text,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `status_histories`
--

INSERT INTO `status_histories` (`id`, `complaint_id`, `user_id`, `from_status`, `to_status`, `note`, `created_at`, `updated_at`) VALUES
(7, 5, 2, NULL, 'Menunggu Verifikasi', 'Tiket dibuat', '2026-10-13 20:39:41', '2026-10-13 20:39:41'),
(8, 6, 1, NULL, 'Menunggu Verifikasi', 'Tiket dibuat', '2026-10-13 20:40:09', '2026-10-13 20:40:09'),
(9, 5, 1, 'Menunggu Verifikasi', 'Siap Assignment', '', '2026-10-13 21:02:07', '2026-10-13 21:02:07'),
(10, 5, 1, 'Siap Assignment', 'Dalam Penanganan', 'Assignment ke IDX', '2026-10-13 21:02:07', '2026-10-13 21:02:07'),
(11, 5, 5, 'Dalam Penanganan', 'Diajukan untuk Review VM', 'Hasil penanganan diajukan', '2026-10-13 21:13:10', '2026-10-13 21:13:10'),
(12, 5, 1, 'Diajukan untuk Review VM', 'Menunggu Follow-up Customer', 'BUTUH FOLLOW UP KE CUSTOMER APAKAH CUSTOMER AMAN', '2026-10-13 21:14:37', '2026-10-13 21:14:37');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `role` varchar(255) NOT NULL DEFAULT 'cs',
  `vendor_id` bigint UNSIGNED DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `email_verified_at`, `password`, `remember_token`, `created_at`, `updated_at`, `role`, `vendor_id`, `active`) VALUES
(1, 'VM Admin', 'vm@wcms.test', NULL, '$2y$12$gm.Kh2MUjBv7uI9tCRy3wufLyG7VZLXVTmrq3/N3Osno8pefyzKyW', NULL, '2026-10-13 19:00:08', '2026-10-13 19:00:08', 'vm', NULL, 1),
(2, 'CS User', 'cs@wcms.test', NULL, '$2y$12$ptvdK7znfJEkP3.dMw8iqO75DC8pASSdq5/g5u3vXqHsEkNhOEHxS', NULL, '2026-10-13 19:00:08', '2026-10-13 19:00:08', 'cs', NULL, 1),
(3, '3PL IDX', '3pl@wcms.test', NULL, '$2y$12$gci66WbwiB1Mte39i75Rme8Uis5WZgEkT9hbcODB87NPQDzXDSMaO', NULL, '2026-10-13 19:00:08', '2026-10-13 20:58:44', '3pl', 1, 1),
(4, 'Test User', 'test@example.com', '2026-10-13 19:00:09', '$2y$12$Cv7hKf68V.l/2zb9Fpzzaenu4gqvXh0tL6wFJJiwkwgv3ymHDecdO', 'Z756EImkOw', '2026-10-13 19:00:09', '2026-10-13 19:00:09', 'cs', NULL, 1),
(5, '3PL IDX', 'idx@wcms.test', NULL, '$2y$12$wSjEDnPj5TciZyB/H/MVQeAdKuN7miLLonhgVrAJhzLAmb8hVOCqO', NULL, '2026-10-13 19:53:13', '2026-10-13 20:58:44', '3pl', 1, 1),
(6, '3PL SiCepat', 'sicepat@wcms.test', NULL, '$2y$12$1bulSRvFNUF7erRS95F3n.qvP8B2qpPN2sKyxNE4mrZFzcGqEfwdW', NULL, '2026-10-13 19:53:13', '2026-10-13 19:53:13', '3pl', 2, 1),
(7, '3PL J&T', 'jnt@wcms.test', NULL, '$2y$12$/t2Edv0gtDQJY3b79AhTdeIYxudtkMeaJdlQTrBwEWGiseNGypQte', NULL, '2026-10-13 19:53:14', '2026-10-13 19:53:14', '3pl', 3, 1),
(8, '3PL SPX', 'spx@wcms.test', NULL, '$2y$12$2K9D0rHsKWrlD8dZXo/J8u2mJD7yzlTjVS15wST.ktL3f6TQ6Upny', NULL, '2026-10-13 19:53:14', '2026-10-13 19:53:14', '3pl', 4, 1);

-- --------------------------------------------------------

--
-- Table structure for table `vendors`
--

CREATE TABLE `vendors` (
  `id` bigint UNSIGNED NOT NULL,
  `name` varchar(255) NOT NULL,
  `code` varchar(255) NOT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `vendors`
--

INSERT INTO `vendors` (`id`, `name`, `code`, `logo_path`, `active`, `created_at`, `updated_at`) VALUES
(1, 'IDX', 'IDX', 'vendors/mpg5VsQgUw6uMUek2s8NtFBeXioVfUYgQF42aL6W.png', 1, '2026-10-13 19:00:07', '2026-10-13 20:58:44'),
(2, 'SiCepat', 'SICEPAT', NULL, 1, NULL, NULL),
(3, 'J&T', 'JNT', NULL, 1, NULL, NULL),
(4, 'SPX', 'SPX', NULL, 1, '2026-10-13 19:34:41', '2026-10-13 19:34:41');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `activity_logs_complaint_id_foreign` (`complaint_id`),
  ADD KEY `activity_logs_user_id_foreign` (`user_id`);

--
-- Indexes for table `cache`
--
ALTER TABLE `cache`
  ADD PRIMARY KEY (`key`);

--
-- Indexes for table `cache_locks`
--
ALTER TABLE `cache_locks`
  ADD PRIMARY KEY (`key`);

--
-- Indexes for table `complaints`
--
ALTER TABLE `complaints`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `complaints_ticket_no_unique` (`ticket_no`),
  ADD KEY `complaints_vendor_id_foreign` (`vendor_id`),
  ADD KEY `complaints_created_by_foreign` (`created_by`),
  ADD KEY `complaints_verified_by_foreign` (`verified_by`),
  ADD KEY `complaints_waybill_no_index` (`waybill_no`),
  ADD KEY `complaints_status_index` (`status`),
  ADD KEY `complaints_sla_deadline_index` (`sla_deadline`),
  ADD KEY `complaints_accepted_by_foreign` (`accepted_by`),
  ADD KEY `complaints_submitted_by_foreign` (`submitted_by`),
  ADD KEY `complaints_third_party_waybill_index` (`third_party_waybill`),
  ADD KEY `complaints_sla_status_index` (`sla_status`);

--
-- Indexes for table `complaint_assignments`
--
ALTER TABLE `complaint_assignments`
  ADD PRIMARY KEY (`id`),
  ADD KEY `complaint_assignments_complaint_id_foreign` (`complaint_id`),
  ADD KEY `complaint_assignments_vendor_id_foreign` (`vendor_id`),
  ADD KEY `complaint_assignments_assigned_by_foreign` (`assigned_by`);

--
-- Indexes for table `complaint_categories`
--
ALTER TABLE `complaint_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `complaint_categories_name_unique` (`name`);

--
-- Indexes for table `complaint_closures`
--
ALTER TABLE `complaint_closures`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `complaint_closures_complaint_id_unique` (`complaint_id`),
  ADD KEY `complaint_closures_closed_by_foreign` (`closed_by`);

--
-- Indexes for table `complaint_handlings`
--
ALTER TABLE `complaint_handlings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `complaint_handlings_complaint_id_foreign` (`complaint_id`),
  ADD KEY `complaint_handlings_user_id_foreign` (`user_id`);

--
-- Indexes for table `complaint_messages`
--
ALTER TABLE `complaint_messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `complaint_messages_complaint_id_foreign` (`complaint_id`),
  ADD KEY `complaint_messages_user_id_foreign` (`user_id`);

--
-- Indexes for table `complaint_revisions`
--
ALTER TABLE `complaint_revisions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `complaint_revisions_complaint_id_foreign` (`complaint_id`),
  ADD KEY `complaint_revisions_user_id_foreign` (`user_id`);

--
-- Indexes for table `customer_follow_ups`
--
ALTER TABLE `customer_follow_ups`
  ADD PRIMARY KEY (`id`),
  ADD KEY `customer_follow_ups_complaint_id_foreign` (`complaint_id`),
  ADD KEY `customer_follow_ups_created_by_foreign` (`created_by`);

--
-- Indexes for table `evidences`
--
ALTER TABLE `evidences`
  ADD PRIMARY KEY (`id`),
  ADD KEY `evidences_complaint_id_foreign` (`complaint_id`),
  ADD KEY `evidences_user_id_foreign` (`user_id`);

--
-- Indexes for table `failed_jobs`
--
ALTER TABLE `failed_jobs`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`);

--
-- Indexes for table `jobs`
--
ALTER TABLE `jobs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `jobs_queue_index` (`queue`);

--
-- Indexes for table `job_batches`
--
ALTER TABLE `job_batches`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `migrations`
--
ALTER TABLE `migrations`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`);

--
-- Indexes for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  ADD PRIMARY KEY (`email`);

--
-- Indexes for table `sessions`
--
ALTER TABLE `sessions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `sessions_user_id_index` (`user_id`),
  ADD KEY `sessions_last_activity_index` (`last_activity`);

--
-- Indexes for table `sla_configurations`
--
ALTER TABLE `sla_configurations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sla_configurations_priority_unique` (`priority`);

--
-- Indexes for table `status_histories`
--
ALTER TABLE `status_histories`
  ADD PRIMARY KEY (`id`),
  ADD KEY `status_histories_complaint_id_foreign` (`complaint_id`),
  ADD KEY `status_histories_user_id_foreign` (`user_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `users_email_unique` (`email`),
  ADD KEY `users_vendor_id_foreign` (`vendor_id`),
  ADD KEY `users_role_index` (`role`),
  ADD KEY `users_active_index` (`active`);

--
-- Indexes for table `vendors`
--
ALTER TABLE `vendors`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `vendors_code_unique` (`code`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `complaints`
--
ALTER TABLE `complaints`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `complaint_assignments`
--
ALTER TABLE `complaint_assignments`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `complaint_categories`
--
ALTER TABLE `complaint_categories`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `complaint_closures`
--
ALTER TABLE `complaint_closures`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `complaint_handlings`
--
ALTER TABLE `complaint_handlings`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `complaint_messages`
--
ALTER TABLE `complaint_messages`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `complaint_revisions`
--
ALTER TABLE `complaint_revisions`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `customer_follow_ups`
--
ALTER TABLE `customer_follow_ups`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `evidences`
--
ALTER TABLE `evidences`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `failed_jobs`
--
ALTER TABLE `failed_jobs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `jobs`
--
ALTER TABLE `jobs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `migrations`
--
ALTER TABLE `migrations`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `sla_configurations`
--
ALTER TABLE `sla_configurations`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `status_histories`
--
ALTER TABLE `status_histories`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `vendors`
--
ALTER TABLE `vendors`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_complaint_id_foreign` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `activity_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `complaints`
--
ALTER TABLE `complaints`
  ADD CONSTRAINT `complaints_accepted_by_foreign` FOREIGN KEY (`accepted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `complaints_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `complaints_submitted_by_foreign` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `complaints_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `complaints_verified_by_foreign` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `complaint_assignments`
--
ALTER TABLE `complaint_assignments`
  ADD CONSTRAINT `complaint_assignments_assigned_by_foreign` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `complaint_assignments_complaint_id_foreign` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `complaint_assignments_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`);

--
-- Constraints for table `complaint_closures`
--
ALTER TABLE `complaint_closures`
  ADD CONSTRAINT `complaint_closures_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `complaint_closures_complaint_id_foreign` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `complaint_handlings`
--
ALTER TABLE `complaint_handlings`
  ADD CONSTRAINT `complaint_handlings_complaint_id_foreign` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `complaint_handlings_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `complaint_messages`
--
ALTER TABLE `complaint_messages`
  ADD CONSTRAINT `complaint_messages_complaint_id_foreign` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `complaint_messages_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `complaint_revisions`
--
ALTER TABLE `complaint_revisions`
  ADD CONSTRAINT `complaint_revisions_complaint_id_foreign` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `complaint_revisions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `customer_follow_ups`
--
ALTER TABLE `customer_follow_ups`
  ADD CONSTRAINT `customer_follow_ups_complaint_id_foreign` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `customer_follow_ups_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`);

--
-- Constraints for table `evidences`
--
ALTER TABLE `evidences`
  ADD CONSTRAINT `evidences_complaint_id_foreign` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `evidences_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `status_histories`
--
ALTER TABLE `status_histories`
  ADD CONSTRAINT `status_histories_complaint_id_foreign` FOREIGN KEY (`complaint_id`) REFERENCES `complaints` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `status_histories_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_vendor_id_foreign` FOREIGN KEY (`vendor_id`) REFERENCES `vendors` (`id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
