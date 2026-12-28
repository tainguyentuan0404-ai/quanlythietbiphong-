
/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activity_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `actor_id` bigint unsigned DEFAULT NULL,
  `subject_type` varchar(32) NOT NULL,
  `subject_id` bigint unsigned NOT NULL,
  `action` varchar(32) NOT NULL,
  `details_json` json DEFAULT NULL,
  `happened_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `actor_id` (`actor_id`),
  KEY `subject_type` (`subject_type`,`subject_id`,`happened_at`),
  CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `borrow_appeals` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `borrower_id` bigint unsigned NOT NULL,
  `reason` varchar(1000) NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'pending',
  `decided_by` bigint unsigned DEFAULT NULL,
  `decision_note` varchar(500) DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `decided_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `borrow_appeals_decided_by_foreign` (`decided_by`),
  KEY `borrow_appeals_borrower_id_status_index` (`borrower_id`,`status`),
  KEY `borrow_appeals_status_created_at_index` (`status`,`created_at`),
  CONSTRAINT `borrow_appeals_borrower_id_foreign` FOREIGN KEY (`borrower_id`) REFERENCES `users` (`id`),
  CONSTRAINT `borrow_appeals_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `users` (`id`),
  CONSTRAINT `chk_borrow_appeals_decision` CHECK ((((`status` = _utf8mb4'pending') = (`decided_by` is null)) and ((`status` = _utf8mb4'pending') = (`decided_at` is null)))),
  CONSTRAINT `chk_borrow_appeals_status` CHECK ((`status` in (_utf8mb4'pending',_utf8mb4'approved',_utf8mb4'rejected')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `borrow_reminders` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `request_id` bigint unsigned NOT NULL,
  `kind` varchar(16) NOT NULL,
  `sent_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `borrow_reminders_request_id_kind_unique` (`request_id`,`kind`),
  CONSTRAINT `borrow_reminders_request_id_foreign` FOREIGN KEY (`request_id`) REFERENCES `borrow_requests` (`id`),
  CONSTRAINT `chk_borrow_reminders_kind` CHECK ((`kind` in (_utf8mb4'due_soon',_utf8mb4'overdue')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `borrow_request_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `request_id` bigint unsigned NOT NULL,
  `equipment_type_id` bigint unsigned NOT NULL,
  `source_location_id` bigint unsigned NOT NULL,
  `quantity` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `request_id` (`request_id`,`equipment_type_id`,`source_location_id`),
  KEY `equipment_type_id` (`equipment_type_id`),
  KEY `source_location_id` (`source_location_id`),
  CONSTRAINT `borrow_request_items_ibfk_1` FOREIGN KEY (`request_id`) REFERENCES `borrow_requests` (`id`),
  CONSTRAINT `borrow_request_items_ibfk_2` FOREIGN KEY (`equipment_type_id`) REFERENCES `equipment_types` (`id`),
  CONSTRAINT `borrow_request_items_ibfk_3` FOREIGN KEY (`source_location_id`) REFERENCES `locations` (`id`),
  CONSTRAINT `borrow_request_items_chk_1` CHECK ((`quantity` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `borrow_requests` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `borrower_id` bigint unsigned NOT NULL,
  `pickup_at` datetime NOT NULL,
  `due_at` datetime NOT NULL,
  `purpose` varchar(32) NOT NULL,
  `purpose_confirmed_at` datetime NOT NULL,
  `status` varchar(32) NOT NULL,
  `submitted_at` datetime NOT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `rejection_reason` text,
  `usage_room_id` bigint unsigned DEFAULT NULL,
  `session_start_at` datetime DEFAULT NULL,
  `session_end_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `reviewed_by` (`reviewed_by`),
  KEY `borrower_id` (`borrower_id`,`submitted_at`),
  KEY `status` (`status`,`due_at`),
  KEY `borrow_requests_usage_room_id_foreign` (`usage_room_id`),
  KEY `borrow_requests_session_start_at_session_end_at_index` (`session_start_at`,`session_end_at`),
  KEY `borrow_requests_submitted_at_id_index` (`submitted_at`,`id`),
  CONSTRAINT `borrow_requests_ibfk_1` FOREIGN KEY (`borrower_id`) REFERENCES `users` (`id`),
  CONSTRAINT `borrow_requests_ibfk_2` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`),
  CONSTRAINT `borrow_requests_usage_room_id_foreign` FOREIGN KEY (`usage_room_id`) REFERENCES `rooms` (`id`),
  CONSTRAINT `borrow_requests_chk_1` CHECK ((`purpose` in (_utf8mb4'teaching',_utf8mb4'practice'))),
  CONSTRAINT `borrow_requests_chk_2` CHECK ((`status` in (_utf8mb4'submitted',_utf8mb4'approved',_utf8mb4'rejected',_utf8mb4'cancelled',_utf8mb4'handed_over'))),
  CONSTRAINT `borrow_requests_chk_3` CHECK ((`due_at` > `pickup_at`)),
  CONSTRAINT `borrow_requests_chk_4` CHECK (((`status` <> _utf8mb4'rejected') or ((`rejection_reason` is not null) and (char_length(trim(`rejection_reason`)) > 0)))),
  CONSTRAINT `borrow_requests_chk_5` CHECK (((`status` not in (_utf8mb4'approved',_utf8mb4'rejected',_utf8mb4'handed_over')) or ((`reviewed_by` is not null) and (`reviewed_at` is not null)))),
  CONSTRAINT `chk_borrow_requests_session` CHECK ((((`usage_room_id` is null) and (`session_start_at` is null) and (`session_end_at` is null)) or ((`usage_room_id` is not null) and (`session_start_at` is not null) and (`session_end_at` is not null) and (`session_start_at` < `session_end_at`) and (`session_start_at` >= `pickup_at`) and (`session_end_at` <= `due_at`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `damage_reports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `equipment_type_id` bigint unsigned NOT NULL,
  `quantity` int unsigned NOT NULL,
  `source_balance_id` bigint unsigned DEFAULT NULL,
  `handover_item_id` bigint unsigned DEFAULT NULL,
  `return_item_id` bigint unsigned DEFAULT NULL,
  `reporter_id` bigint unsigned NOT NULL,
  `description` text NOT NULL,
  `status` varchar(32) NOT NULL,
  `reported_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `equipment_type_id` (`equipment_type_id`),
  KEY `source_balance_id` (`source_balance_id`),
  KEY `handover_item_id` (`handover_item_id`),
  KEY `return_item_id` (`return_item_id`),
  KEY `reporter_id` (`reporter_id`),
  KEY `damage_reports_status_reported_at_index` (`status`,`reported_at`),
  CONSTRAINT `damage_reports_ibfk_1` FOREIGN KEY (`equipment_type_id`) REFERENCES `equipment_types` (`id`),
  CONSTRAINT `damage_reports_ibfk_2` FOREIGN KEY (`source_balance_id`) REFERENCES `stock_balances` (`id`),
  CONSTRAINT `damage_reports_ibfk_3` FOREIGN KEY (`handover_item_id`) REFERENCES `handover_items` (`id`),
  CONSTRAINT `damage_reports_ibfk_4` FOREIGN KEY (`return_item_id`) REFERENCES `return_items` (`id`),
  CONSTRAINT `damage_reports_ibfk_5` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`),
  CONSTRAINT `damage_reports_chk_1` CHECK ((`quantity` > 0)),
  CONSTRAINT `damage_reports_chk_2` CHECK (((`source_balance_id` is not null) or (`handover_item_id` is not null) or (`return_item_id` is not null)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `email_otps` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(254) COLLATE utf8mb4_unicode_ci NOT NULL,
  `purpose` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `code_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `verified_at` datetime DEFAULT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `email_otps_email_purpose_created_at_index` (`email`,`purpose`,`created_at`),
  CONSTRAINT `chk_email_otps_purpose` CHECK ((`purpose` in (_utf8mb4'register',_utf8mb4'password_reset',_utf8mb4'password_change')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `equipment_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `equipment_categories_name_unique` (`name`),
  CONSTRAINT `chk_equipment_categories_is_active` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `equipment_types` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(64) NOT NULL,
  `name` varchar(255) NOT NULL,
  `category_id` bigint unsigned DEFAULT NULL,
  `specification` text,
  `qr_code` varchar(128) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  UNIQUE KEY `qr_code` (`qr_code`),
  KEY `equipment_types_category_id_foreign` (`category_id`),
  CONSTRAINT `equipment_types_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `equipment_categories` (`id`),
  CONSTRAINT `equipment_types_chk_1` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) NOT NULL,
  `connection` text NOT NULL,
  `queue` text NOT NULL,
  `payload` longtext NOT NULL,
  `exception` longtext NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `handover_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `handover_id` bigint unsigned NOT NULL,
  `request_item_id` bigint unsigned NOT NULL,
  `source_balance_id` bigint unsigned NOT NULL,
  `quantity` int unsigned NOT NULL,
  `condition_at_handover` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `request_item_id` (`request_item_id`),
  KEY `handover_id` (`handover_id`),
  KEY `source_balance_id` (`source_balance_id`),
  CONSTRAINT `handover_items_ibfk_1` FOREIGN KEY (`handover_id`) REFERENCES `handovers` (`id`),
  CONSTRAINT `handover_items_ibfk_2` FOREIGN KEY (`request_item_id`) REFERENCES `borrow_request_items` (`id`),
  CONSTRAINT `handover_items_ibfk_3` FOREIGN KEY (`source_balance_id`) REFERENCES `stock_balances` (`id`),
  CONSTRAINT `handover_items_chk_1` CHECK ((`quantity` > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `handovers` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `request_id` bigint unsigned NOT NULL,
  `handed_by` bigint unsigned NOT NULL,
  `received_by` bigint unsigned NOT NULL,
  `handed_at` datetime NOT NULL,
  `status` varchar(32) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `request_id` (`request_id`),
  KEY `handed_by` (`handed_by`),
  KEY `received_by` (`received_by`),
  CONSTRAINT `handovers_ibfk_1` FOREIGN KEY (`request_id`) REFERENCES `borrow_requests` (`id`),
  CONSTRAINT `handovers_ibfk_2` FOREIGN KEY (`handed_by`) REFERENCES `users` (`id`),
  CONSTRAINT `handovers_ibfk_3` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_id` bigint unsigned NOT NULL,
  `equipment_type_id` bigint unsigned NOT NULL,
  `physical_condition` varchar(32) NOT NULL,
  `expected_quantity` int unsigned NOT NULL,
  `counted_quantity` int unsigned DEFAULT NULL,
  `counted_by` bigint unsigned DEFAULT NULL,
  `counted_at` datetime DEFAULT NULL,
  `resolution_status` varchar(255) NOT NULL,
  `resolved_by` bigint unsigned DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `session_id` (`session_id`,`equipment_type_id`,`physical_condition`),
  KEY `equipment_type_id` (`equipment_type_id`),
  KEY `counted_by` (`counted_by`),
  KEY `resolved_by` (`resolved_by`),
  CONSTRAINT `inventory_items_ibfk_1` FOREIGN KEY (`session_id`) REFERENCES `inventory_sessions` (`id`),
  CONSTRAINT `inventory_items_ibfk_2` FOREIGN KEY (`equipment_type_id`) REFERENCES `equipment_types` (`id`),
  CONSTRAINT `inventory_items_ibfk_3` FOREIGN KEY (`counted_by`) REFERENCES `users` (`id`),
  CONSTRAINT `inventory_items_ibfk_4` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`),
  CONSTRAINT `inventory_items_chk_1` CHECK ((`physical_condition` in (_utf8mb4'good',_utf8mb4'damaged',_utf8mb4'unknown'))),
  CONSTRAINT `inventory_items_chk_2` CHECK ((((`counted_quantity` is null) and (`counted_at` is null) and (`counted_by` is null)) or ((`counted_quantity` is not null) and (`counted_at` is not null) and (`counted_by` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `inventory_sessions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `location_id` bigint unsigned NOT NULL,
  `created_by` bigint unsigned NOT NULL,
  `started_at` datetime NOT NULL,
  `closed_at` datetime DEFAULT NULL,
  `status` varchar(32) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `created_by` (`created_by`),
  KEY `location_id` (`location_id`,`started_at`),
  CONSTRAINT `inventory_sessions_ibfk_1` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`),
  CONSTRAINT `inventory_sessions_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `inventory_sessions_chk_1` CHECK ((((`status` = _utf8mb4'draft') and (`closed_at` is null)) or ((`status` = _utf8mb4'closed') and (`closed_at` is not null) and (`closed_at` >= `started_at`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `locations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `room_id` bigint unsigned NOT NULL,
  `code` varchar(64) NOT NULL,
  `name` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `room_id` (`room_id`,`code`),
  CONSTRAINT `locations_ibfk_1` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`),
  CONSTRAINT `locations_chk_1` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `loss_cases` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `return_item_id` bigint unsigned NOT NULL,
  `quantity` int unsigned NOT NULL,
  `status` varchar(32) NOT NULL,
  `recovered_quantity` int unsigned NOT NULL DEFAULT '0',
  `written_off_quantity` int unsigned NOT NULL DEFAULT '0',
  `resolved_by` bigint unsigned DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `return_item_id` (`return_item_id`),
  KEY `resolved_by` (`resolved_by`),
  CONSTRAINT `loss_cases_ibfk_1` FOREIGN KEY (`return_item_id`) REFERENCES `return_items` (`id`),
  CONSTRAINT `loss_cases_ibfk_2` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`),
  CONSTRAINT `loss_cases_chk_1` CHECK ((`quantity` > 0)),
  CONSTRAINT `loss_cases_chk_2` CHECK (((`recovered_quantity` + `written_off_quantity`) <= `quantity`)),
  CONSTRAINT `loss_cases_chk_3` CHECK (((`status` <> _utf8mb4'closed') or (((`recovered_quantity` + `written_off_quantity`) = `quantity`) and (`resolved_at` is not null) and (`resolved_by` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `maintenance_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `damage_report_id` bigint unsigned NOT NULL,
  `equipment_type_id` bigint unsigned NOT NULL,
  `source_balance_id` bigint unsigned DEFAULT NULL,
  `quantity` int unsigned NOT NULL,
  `technician_id` bigint unsigned DEFAULT NULL,
  `planned_at` datetime DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `accepted_at` datetime DEFAULT NULL,
  `status` varchar(32) NOT NULL,
  `repaired_quantity` int unsigned NOT NULL DEFAULT '0',
  `damaged_quantity` int unsigned NOT NULL DEFAULT '0',
  `retired_quantity` int unsigned NOT NULL DEFAULT '0',
  `cost_amount` decimal(12,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `damage_report_id` (`damage_report_id`),
  KEY `equipment_type_id` (`equipment_type_id`),
  KEY `source_balance_id` (`source_balance_id`),
  KEY `technician_id` (`technician_id`),
  CONSTRAINT `maintenance_jobs_ibfk_1` FOREIGN KEY (`damage_report_id`) REFERENCES `damage_reports` (`id`),
  CONSTRAINT `maintenance_jobs_ibfk_2` FOREIGN KEY (`equipment_type_id`) REFERENCES `equipment_types` (`id`),
  CONSTRAINT `maintenance_jobs_ibfk_3` FOREIGN KEY (`source_balance_id`) REFERENCES `stock_balances` (`id`),
  CONSTRAINT `maintenance_jobs_ibfk_4` FOREIGN KEY (`technician_id`) REFERENCES `users` (`id`),
  CONSTRAINT `maintenance_jobs_chk_1` CHECK ((`quantity` > 0)),
  CONSTRAINT `maintenance_jobs_chk_2` CHECK ((((`repaired_quantity` + `damaged_quantity`) + `retired_quantity`) <= `quantity`)),
  CONSTRAINT `maintenance_jobs_chk_3` CHECK (((`accepted_at` is null) or ((`started_at` is not null) and (`accepted_at` >= `started_at`) and (((`repaired_quantity` + `damaged_quantity`) + `retired_quantity`) = `quantity`)))),
  CONSTRAINT `maintenance_jobs_chk_4` CHECK (((`cost_amount` is null) or (`cost_amount` >= 0)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `kind` varchar(32) NOT NULL,
  `title` varchar(255) NOT NULL,
  `body` varchar(255) DEFAULT NULL,
  `url` varchar(255) NOT NULL,
  `dedupe_key` varchar(64) DEFAULT NULL,
  `read_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notifications_dedupe_key_unique` (`dedupe_key`),
  KEY `notifications_user_id_read_at_index` (`user_id`,`read_at`),
  KEY `notifications_created_at_index` (`created_at`),
  CONSTRAINT `notifications_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `otp_sandbox_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(254) COLLATE utf8mb4_unicode_ci NOT NULL,
  `purpose` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(6) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `otp_sandbox_messages_created_at_index` (`created_at`),
  CONSTRAINT `chk_otp_sandbox_purpose` CHECK ((`purpose` in (_utf8mb4'register',_utf8mb4'password_reset',_utf8mb4'password_change')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `registration_invitations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `school_code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(254) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_type` varchar(16) COLLATE utf8mb4_unicode_ci NOT NULL,
  `activation_hash` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `issued_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `used_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `registration_invitations_school_code_unique` (`school_code`),
  UNIQUE KEY `registration_invitations_email_unique` (`email`),
  UNIQUE KEY `registration_invitations_user_id_unique` (`user_id`),
  CONSTRAINT `registration_invitations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `chk_registration_invitations_type` CHECK ((`account_type` in (_utf8mb4'student',_utf8mb4'lecturer')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `return_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `return_record_id` bigint unsigned NOT NULL,
  `handover_item_id` bigint unsigned NOT NULL,
  `good_quantity` int unsigned NOT NULL DEFAULT '0',
  `damaged_quantity` int unsigned NOT NULL DEFAULT '0',
  `missing_quantity` int unsigned NOT NULL DEFAULT '0',
  `destination_location_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `handover_item_id` (`handover_item_id`),
  KEY `return_record_id` (`return_record_id`),
  KEY `destination_location_id` (`destination_location_id`),
  CONSTRAINT `return_items_ibfk_1` FOREIGN KEY (`return_record_id`) REFERENCES `return_records` (`id`),
  CONSTRAINT `return_items_ibfk_2` FOREIGN KEY (`handover_item_id`) REFERENCES `handover_items` (`id`),
  CONSTRAINT `return_items_ibfk_3` FOREIGN KEY (`destination_location_id`) REFERENCES `locations` (`id`),
  CONSTRAINT `return_items_chk_1` CHECK ((((`good_quantity` + `damaged_quantity`) + `missing_quantity`) > 0)),
  CONSTRAINT `return_items_chk_2` CHECK ((((`good_quantity` + `damaged_quantity`) = 0) or (`destination_location_id` is not null)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `return_records` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `handover_id` bigint unsigned NOT NULL,
  `requested_by` bigint unsigned NOT NULL,
  `requested_at` datetime NOT NULL,
  `received_by` bigint unsigned DEFAULT NULL,
  `received_at` datetime DEFAULT NULL,
  `status` varchar(32) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `handover_id` (`handover_id`),
  KEY `requested_by` (`requested_by`),
  KEY `received_by` (`received_by`),
  KEY `return_records_status_requested_at_index` (`status`,`requested_at`),
  CONSTRAINT `return_records_ibfk_1` FOREIGN KEY (`handover_id`) REFERENCES `handovers` (`id`),
  CONSTRAINT `return_records_ibfk_2` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`),
  CONSTRAINT `return_records_ibfk_3` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`),
  CONSTRAINT `return_records_chk_1` CHECK ((`status` in (_utf8mb4'requested',_utf8mb4'confirmed'))),
  CONSTRAINT `return_records_chk_2` CHECK ((((`status` = _utf8mb4'requested') and (`received_by` is null) and (`received_at` is null)) or ((`status` = _utf8mb4'confirmed') and (`received_by` is not null) and (`received_at` is not null))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(64) NOT NULL,
  `name` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `rooms` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(64) NOT NULL,
  `name` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`),
  CONSTRAINT `rooms_chk_1` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_balances` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `equipment_type_id` bigint unsigned NOT NULL,
  `location_id` bigint unsigned NOT NULL,
  `physical_condition` varchar(32) NOT NULL,
  `use_state` varchar(32) NOT NULL,
  `quantity` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `equipment_type_id` (`equipment_type_id`,`location_id`,`physical_condition`,`use_state`),
  KEY `location_id` (`location_id`),
  CONSTRAINT `stock_balances_ibfk_1` FOREIGN KEY (`equipment_type_id`) REFERENCES `equipment_types` (`id`),
  CONSTRAINT `stock_balances_ibfk_2` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`),
  CONSTRAINT `stock_balances_chk_1` CHECK ((`physical_condition` in (_utf8mb4'good',_utf8mb4'damaged',_utf8mb4'unknown'))),
  CONSTRAINT `stock_balances_chk_2` CHECK ((`use_state` in (_utf8mb4'ready',_utf8mb4'blocked',_utf8mb4'maintenance',_utf8mb4'retired'))),
  CONSTRAINT `stock_balances_chk_3` CHECK (((`use_state` <> _utf8mb4'ready') or (`physical_condition` = _utf8mb4'good')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_movements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `from_balance_id` bigint unsigned DEFAULT NULL,
  `to_balance_id` bigint unsigned DEFAULT NULL,
  `quantity` int unsigned NOT NULL,
  `event_kind` varchar(32) NOT NULL,
  `handover_item_id` bigint unsigned DEFAULT NULL,
  `return_item_id` bigint unsigned DEFAULT NULL,
  `damage_report_id` bigint unsigned DEFAULT NULL,
  `maintenance_job_id` bigint unsigned DEFAULT NULL,
  `inventory_item_id` bigint unsigned DEFAULT NULL,
  `actor_id` bigint unsigned NOT NULL,
  `idempotency_key` varchar(255) NOT NULL,
  `happened_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idempotency_key` (`idempotency_key`),
  KEY `from_balance_id` (`from_balance_id`),
  KEY `to_balance_id` (`to_balance_id`),
  KEY `handover_item_id` (`handover_item_id`),
  KEY `return_item_id` (`return_item_id`),
  KEY `damage_report_id` (`damage_report_id`),
  KEY `maintenance_job_id` (`maintenance_job_id`),
  KEY `inventory_item_id` (`inventory_item_id`),
  KEY `actor_id` (`actor_id`),
  KEY `happened_at` (`happened_at`),
  CONSTRAINT `stock_movements_ibfk_1` FOREIGN KEY (`from_balance_id`) REFERENCES `stock_balances` (`id`),
  CONSTRAINT `stock_movements_ibfk_2` FOREIGN KEY (`to_balance_id`) REFERENCES `stock_balances` (`id`),
  CONSTRAINT `stock_movements_ibfk_3` FOREIGN KEY (`handover_item_id`) REFERENCES `handover_items` (`id`),
  CONSTRAINT `stock_movements_ibfk_4` FOREIGN KEY (`return_item_id`) REFERENCES `return_items` (`id`),
  CONSTRAINT `stock_movements_ibfk_5` FOREIGN KEY (`damage_report_id`) REFERENCES `damage_reports` (`id`),
  CONSTRAINT `stock_movements_ibfk_6` FOREIGN KEY (`maintenance_job_id`) REFERENCES `maintenance_jobs` (`id`),
  CONSTRAINT `stock_movements_ibfk_7` FOREIGN KEY (`inventory_item_id`) REFERENCES `inventory_items` (`id`),
  CONSTRAINT `stock_movements_ibfk_8` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`),
  CONSTRAINT `stock_movements_chk_1` CHECK ((`quantity` > 0)),
  CONSTRAINT `stock_movements_chk_2` CHECK (((`from_balance_id` is not null) or (`to_balance_id` is not null))),
  CONSTRAINT `stock_movements_chk_3` CHECK (((`from_balance_id` is null) or (`to_balance_id` is null) or (`from_balance_id` <> `to_balance_id`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `role_id` bigint unsigned NOT NULL,
  `login` varchar(64) NOT NULL,
  `full_name` varchar(255) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `email` varchar(254) DEFAULT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `login` (`login`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `role_id` (`role_id`),
  CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`),
  CONSTRAINT `chk_users_must_change_password` CHECK ((`must_change_password` in (0,1))),
  CONSTRAINT `users_chk_1` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

