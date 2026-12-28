-- MySQL dump 10.13  Distrib 8.0.45, for Win64 (x86_64)
--
-- Host: 127.0.0.1    Database: lvtn_integration
-- ------------------------------------------------------
-- Server version	8.0.45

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

--
-- Table structure for table `activity_logs`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=356 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `activity_logs`
--

LOCK TABLES `activity_logs` WRITE;
/*!40000 ALTER TABLE `activity_logs` DISABLE KEYS */;
INSERT INTO `activity_logs` VALUES (1,1,'stock_balance',1,'opening',NULL,'2026-11-26 09:41:03'),(2,1,'stock_balance',2,'opening',NULL,'2026-11-26 09:41:03'),(3,1,'stock_balance',3,'opening',NULL,'2026-11-26 09:41:03'),(4,2,'inventory_session',1,'create','{\"token\": \"01M8SGX7ZHFD9MFZ5YQC8WZF2Z\", \"item_count\": 2, \"location_id\": 1, \"total_expected\": 12}','2026-12-01 19:22:15'),(5,2,'inventory_session',1,'close','{\"location_id\": 1, \"total_items\": 2, \"discrepancy_items\": 1}','2026-12-01 19:23:34'),(6,2,'equipment_type',3,'create','{\"quantity\": 6, \"location_id\": 3}','2026-11-21 11:01:48'),(7,2,'equipment_type',3,'receipt','{\"token\": \"01M92XW24CWD79F1ZHWTDQ2792\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 2, \"location_id\": 20}','2026-11-21 11:06:48'),(8,2,'equipment_type',4,'create','{\"quantity\": 8, \"location_id\": 3}','2026-11-21 12:01:48'),(9,2,'equipment_type',4,'receipt','{\"token\": \"01M92XW24NVGAJYQB45SM5908W\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 2, \"location_id\": 20}','2026-11-21 12:06:48'),(10,2,'equipment_type',5,'create','{\"quantity\": 10, \"location_id\": 3}','2026-11-21 13:01:48'),(11,2,'equipment_type',5,'receipt','{\"token\": \"01M92XW24REBKJGNGZ8MVKWGGP\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 3, \"location_id\": 8}','2026-11-21 13:06:48'),(12,2,'equipment_type',6,'create','{\"quantity\": 6, \"location_id\": 4}','2026-11-21 14:01:48'),(13,2,'equipment_type',6,'receipt','{\"token\": \"01M92XW24VHE8BRBGH21VBYHY2\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 2, \"location_id\": 16}','2026-11-21 14:06:48'),(14,2,'equipment_type',7,'create','{\"quantity\": 4, \"location_id\": 4}','2026-11-21 15:01:48'),(15,2,'equipment_type',8,'create','{\"quantity\": 14, \"location_id\": 5}','2026-11-21 16:01:48'),(16,2,'equipment_type',8,'receipt','{\"token\": \"01M92XW252PTXMJPZRAAQ6Q98R\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 10, \"location_id\": 21}','2026-11-21 16:06:48'),(17,2,'equipment_type',9,'create','{\"quantity\": 18, \"location_id\": 5}','2026-11-21 17:01:48'),(18,2,'equipment_type',9,'receipt','{\"token\": \"01M92XW255F6D73RV97EAR1B2Y\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 6, \"location_id\": 21}','2026-11-21 17:06:48'),(19,2,'equipment_type',10,'create','{\"quantity\": 16, \"location_id\": 5}','2026-11-21 18:01:48'),(20,2,'equipment_type',11,'create','{\"quantity\": 30, \"location_id\": 5}','2026-11-21 19:01:48'),(21,2,'equipment_type',11,'receipt','{\"token\": \"01M92XW25AKMYEJ5MYXJSFCQCC\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 20, \"location_id\": 21}','2026-11-21 19:06:48'),(22,2,'equipment_type',12,'create','{\"quantity\": 5, \"location_id\": 6}','2026-11-21 20:01:48'),(23,2,'equipment_type',12,'receipt','{\"token\": \"01M92XW25EHJ5S5P9912EA1CYW\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 2, \"location_id\": 20}','2026-11-21 20:06:48'),(24,2,'equipment_type',13,'create','{\"quantity\": 15, \"location_id\": 6}','2026-11-21 21:01:48'),(25,2,'equipment_type',13,'receipt','{\"token\": \"01M92XW25JRV50HM1G8K2XMXHG\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 5, \"location_id\": 18}','2026-11-21 21:06:48'),(26,2,'equipment_type',14,'create','{\"quantity\": 8, \"location_id\": 6}','2026-11-21 22:01:48'),(27,2,'equipment_type',15,'create','{\"quantity\": 25, \"location_id\": 7}','2026-11-21 23:01:48'),(28,2,'equipment_type',15,'receipt','{\"token\": \"01M92XW25QD4EK5DDQFR6YDK0B\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 10, \"location_id\": 22}','2026-11-21 23:06:48'),(29,2,'equipment_type',16,'create','{\"quantity\": 28, \"location_id\": 7}','2026-11-22 00:01:48'),(30,2,'equipment_type',16,'receipt','{\"token\": \"01M92XW25T57V7Z6PGR6HNM3DK\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 12, \"location_id\": 22}','2026-11-22 00:06:48'),(31,2,'equipment_type',17,'create','{\"quantity\": 18, \"location_id\": 7}','2026-11-22 01:01:48'),(32,2,'equipment_type',18,'create','{\"quantity\": 12, \"location_id\": 8}','2026-11-22 02:01:48'),(33,2,'equipment_type',18,'receipt','{\"token\": \"01M92XW2615YN7922CGGCA3F5F\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 3, \"location_id\": 20}','2026-11-22 02:06:48'),(34,2,'equipment_type',19,'create','{\"quantity\": 5, \"location_id\": 8}','2026-11-22 03:01:48'),(35,2,'equipment_type',20,'create','{\"quantity\": 10, \"location_id\": 8}','2026-11-22 04:01:48'),(36,2,'equipment_type',21,'create','{\"quantity\": 24, \"location_id\": 9}','2026-11-22 05:01:48'),(37,2,'equipment_type',21,'receipt','{\"token\": \"01M92XW267QHEEMM1DPG0C1W40\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 8, \"location_id\": 19}','2026-11-22 05:06:48'),(38,2,'equipment_type',22,'create','{\"quantity\": 22, \"location_id\": 9}','2026-11-22 06:01:48'),(39,2,'equipment_type',23,'create','{\"quantity\": 26, \"location_id\": 9}','2026-11-22 07:01:48'),(40,2,'equipment_type',24,'create','{\"quantity\": 16, \"location_id\": 9}','2026-11-22 08:01:48'),(41,2,'equipment_type',25,'create','{\"quantity\": 15, \"location_id\": 9}','2026-11-22 09:01:48'),(42,2,'equipment_type',26,'create','{\"quantity\": 25, \"location_id\": 7}','2026-11-22 10:01:48'),(43,2,'equipment_type',26,'receipt','{\"token\": \"01M92XW26RGQ7WWD55WTFGKX0Z\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 12, \"location_id\": 19}','2026-11-22 10:06:48'),(44,2,'equipment_type',27,'create','{\"quantity\": 8, \"location_id\": 10}','2026-11-22 11:01:48'),(45,2,'equipment_type',27,'receipt','{\"token\": \"01M92XW26W5YQK884VBRB5JJDP\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 4, \"location_id\": 17}','2026-11-22 11:06:48'),(46,2,'equipment_type',28,'create','{\"quantity\": 12, \"location_id\": 10}','2026-11-22 12:01:48'),(47,2,'equipment_type',28,'receipt','{\"token\": \"01M92XW270MMMGQHQ24E11CEXM\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 4, \"location_id\": 19}','2026-11-22 12:06:48'),(48,2,'equipment_type',29,'create','{\"quantity\": 10, \"location_id\": 10}','2026-11-22 13:01:48'),(49,2,'equipment_type',29,'receipt','{\"token\": \"01M92XW274ZPB4T94SBV3W4307\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 10, \"location_id\": 18}','2026-11-22 13:06:48'),(50,2,'equipment_type',30,'create','{\"quantity\": 6, \"location_id\": 17}','2026-11-22 14:01:48'),(51,2,'equipment_type',30,'receipt','{\"token\": \"01M92XW2774VCHSMKVP26KN5Z4\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 2, \"location_id\": 10}','2026-11-22 14:06:48'),(52,2,'equipment_type',31,'create','{\"quantity\": 5, \"location_id\": 17}','2026-11-22 15:01:48'),(53,2,'equipment_type',32,'create','{\"quantity\": 10, \"location_id\": 18}','2026-11-22 16:01:48'),(54,2,'equipment_type',33,'create','{\"quantity\": 8, \"location_id\": 19}','2026-11-22 17:01:48'),(55,2,'equipment_type',34,'create','{\"quantity\": 16, \"location_id\": 11}','2026-11-22 18:01:48'),(56,2,'equipment_type',34,'receipt','{\"token\": \"01M92XW27J0Y5AX56YRCHBMV75\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 4, \"location_id\": 22}','2026-11-22 18:06:48'),(57,2,'equipment_type',35,'create','{\"quantity\": 14, \"location_id\": 12}','2026-11-22 19:01:48'),(58,2,'equipment_type',36,'create','{\"quantity\": 12, \"location_id\": 12}','2026-11-22 20:01:48'),(59,2,'equipment_type',36,'receipt','{\"token\": \"01M92XW27RJDWWJRBSY9V7VE7W\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 4, \"location_id\": 21}','2026-11-22 20:06:48'),(60,2,'equipment_type',37,'create','{\"quantity\": 20, \"location_id\": 12}','2026-11-22 21:01:48'),(61,2,'equipment_type',37,'receipt','{\"token\": \"01M92XW27VG3TQAA05PAH932CT\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 6, \"location_id\": 20}','2026-11-22 21:06:48'),(62,2,'equipment_type',38,'create','{\"quantity\": 14, \"location_id\": 13}','2026-11-22 22:01:48'),(63,2,'equipment_type',38,'receipt','{\"token\": \"01M92XW27Y3ERT8M0V7R6AQN45\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 4, \"location_id\": 18}','2026-11-22 22:06:48'),(64,2,'equipment_type',39,'create','{\"quantity\": 6, \"location_id\": 13}','2026-11-22 23:01:48'),(65,2,'equipment_type',40,'create','{\"quantity\": 16, \"location_id\": 13}','2026-11-23 00:01:48'),(66,2,'equipment_type',41,'create','{\"quantity\": 4, \"location_id\": 14}','2026-11-23 01:01:48'),(67,2,'equipment_type',41,'receipt','{\"token\": \"01M92XW2871T8WZN7Y9MD21QCJ\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 2, \"location_id\": 20}','2026-11-23 01:06:48'),(68,2,'equipment_type',42,'create','{\"quantity\": 10, \"location_id\": 14}','2026-11-23 02:01:48'),(69,2,'equipment_type',42,'receipt','{\"token\": \"01M92XW28AMDH8Z3V3P0QAHD6B\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 4, \"location_id\": 20}','2026-11-23 02:06:48'),(70,2,'equipment_type',43,'create','{\"quantity\": 8, \"location_id\": 15}','2026-11-23 03:01:48'),(71,2,'equipment_type',43,'receipt','{\"token\": \"01M92XW28EJBYAYD72RK7M7W3H\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 2, \"location_id\": 8}','2026-11-23 03:06:48'),(72,2,'equipment_type',44,'create','{\"quantity\": 5, \"location_id\": 15}','2026-11-23 04:01:48'),(73,2,'equipment_type',45,'create','{\"quantity\": 12, \"location_id\": 16}','2026-11-23 05:01:48'),(74,2,'equipment_type',45,'receipt','{\"token\": \"01M92XW28M50GPGBW660J30B7H\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 8, \"location_id\": 21}','2026-11-23 05:06:48'),(75,2,'equipment_type',46,'create','{\"quantity\": 14, \"location_id\": 14}','2026-11-23 06:01:48'),(76,2,'equipment_type',46,'receipt','{\"token\": \"01M92XW28SFV198WJBEKHGZAG0\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 12, \"location_id\": 21}','2026-11-23 06:06:48'),(77,2,'equipment_type',47,'create','{\"quantity\": 10, \"location_id\": 16}','2026-11-23 07:01:48'),(78,2,'equipment_type',47,'receipt','{\"token\": \"01M92XW28WJPFBE6FJSX9RY6Y6\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 6, \"location_id\": 21}','2026-11-23 07:06:48'),(79,2,'equipment_type',48,'create','{\"quantity\": 12, \"location_id\": 20}','2026-11-23 08:01:48'),(80,2,'equipment_type',48,'receipt','{\"token\": \"01M92XW290EQ25TWE0JK4FCA0N\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 4, \"location_id\": 11}','2026-11-23 08:06:48'),(81,2,'equipment_type',49,'create','{\"quantity\": 6, \"location_id\": 16}','2026-11-23 09:01:48'),(82,2,'equipment_type',49,'receipt','{\"token\": \"01M92XW2940M0V41ACDTG18DWS\", \"reason\": \"Phân bổ tồn kho ban đầu tại tủ phụ\", \"quantity\": 2, \"location_id\": 20}','2026-11-23 09:06:48'),(83,2,'equipment_type',50,'create','{\"quantity\": 14, \"location_id\": 9}','2026-11-23 10:01:48'),(84,2,'equipment_type',51,'create','{\"quantity\": 0, \"location_id\": 22}','2026-11-23 11:01:48'),(85,2,'equipment_type',52,'create','{\"quantity\": 0, \"location_id\": 22}','2026-11-23 12:01:48'),(86,5,'borrow_request',1,'submit','{\"token\": \"01M9NQ5KY9R583JNFNWHV34VS4\", \"payload_hash\": \"540528d3c1f766650bd317d00339747f9507bc8ced223e44d73bf12d5934ef02\"}','2026-12-12 18:10:26'),(87,5,'borrow_request',2,'submit','{\"token\": \"01M9NQ65NAJAWXCH6PNJ09P0AN\", \"payload_hash\": \"5b5291cb48e0f62c573ea22652c146eb4a84860b2b122191ec393ac24c8f6cb6\"}','2026-12-12 18:10:35'),(88,4,'borrow_request',1,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 7, \"equipment_type_id\": 15, \"available_quantity\": 25, \"peak_approved_quantity\": 0}]}','2026-12-12 18:10:56'),(89,4,'borrow_request',2,'reject','{\"rejection_reason\": \"Trùng lịch thực hành của lớp khác\"}','2026-12-12 18:11:07'),(90,4,'handover',1,'handover','{\"items\": [{\"quantity\": 2, \"request_item_id\": 1, \"handover_item_id\": 1, \"source_balance_id\": 25, \"condition_at_handover\": \"Hoạt động bình thường, đủ cáp USB\"}], \"request_id\": 1, \"received_by\": 5}','2026-12-12 18:11:24'),(91,5,'return_record',1,'return','{\"status\": \"requested\", \"request_id\": 1, \"handover_id\": 1}','2026-12-12 22:04:59'),(92,5,'borrow_request',3,'submit','{\"token\": \"01M9P4KNG5F1TTJJ5F4VC565T8\", \"payload_hash\": \"3aace690cb18fcf94708a373f94b43dc77f778c3388eb171ad5e16378a7f84bf\"}','2026-12-12 22:05:11'),(93,4,'damage_report',1,'report','{\"quantity\": 1, \"return_item_id\": 1, \"source_balance_id\": 84, \"previously_reported_quantity\": 0}','2026-12-12 22:05:34'),(94,4,'return_record',1,'return_confirm','{\"items\": [{\"loss_case_id\": null, \"good_quantity\": 1, \"return_item_id\": 1, \"damage_report_id\": 1, \"damaged_quantity\": 1, \"handover_item_id\": 1, \"missing_quantity\": 0, \"destination_location_id\": 7}], \"request_id\": 1, \"handover_id\": 1}','2026-12-12 22:05:34'),(95,4,'borrow_request',3,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-12 22:05:41'),(96,4,'handover',2,'handover','{\"items\": [{\"quantity\": 1, \"request_item_id\": 3, \"handover_item_id\": 2, \"source_balance_id\": 46, \"condition_at_handover\": \"Đo bình thường, đủ que đo\"}], \"request_id\": 3, \"received_by\": 5}','2026-12-12 22:05:47'),(97,4,'damage_report',1,'accept','{\"quantity\": 1, \"maintenance_job_id\": 1}','2026-12-12 23:07:46'),(98,4,'maintenance_job',1,'schedule','{\"quantity\": 1, \"planned_at\": \"2026-12-14 02:00:00\", \"technician_id\": 4, \"damage_report_id\": 1, \"submission_token\": \"01M9P86900KDNN8BD2N6Z47858\", \"source_balance_id\": 84}','2026-12-12 23:07:46'),(99,4,'maintenance_job',1,'start','{\"quantity\": 1, \"source_balance_id\": 84, \"stock_movement_id\": 86, \"maintenance_balance_id\": 85}','2026-12-12 23:07:53'),(100,4,'maintenance_job',1,'progress','{\"current\": {\"cost_amount\": \"50000\", \"damaged_quantity\": 0, \"retired_quantity\": 0, \"repaired_quantity\": 1}, \"previous\": {\"cost_amount\": null, \"damaged_quantity\": 0, \"retired_quantity\": 0, \"repaired_quantity\": 0}}','2026-12-12 23:08:02'),(101,4,'damage_report',1,'close','{\"report_quantity\": 1, \"maintenance_job_id\": 1, \"processed_quantity\": 1}','2026-12-12 23:08:08'),(102,4,'maintenance_job',1,'accept','{\"quantity\": 1, \"cost_amount\": \"50000.00\", \"damaged_quantity\": 0, \"retired_quantity\": 0, \"repaired_quantity\": 1, \"stock_movement_ids\": [87]}','2026-12-12 23:08:08'),(103,4,'inventory_session',2,'create','{\"token\": \"01M9P87AENPYHG8YCP3YRTR1JD\", \"item_count\": 4, \"location_id\": 10, \"total_expected\": 31}','2026-12-12 23:08:25'),(104,4,'inventory_session',2,'close','{\"location_id\": 10, \"total_items\": 4, \"discrepancy_items\": 1}','2026-12-12 23:08:38'),(105,7,'borrow_request',4,'submit','{\"token\": \"01M9QKYQJKQVGWQR5MTT7QYV3R\", \"payload_hash\": \"29c229b37b07ab3848c25b2d3c740e82dd57ea0c00f2a3aabfd4888ae19df672\"}','2026-12-13 11:52:55'),(106,4,'borrow_request',4,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 7, \"equipment_type_id\": 16, \"available_quantity\": 28, \"peak_approved_quantity\": 0}]}','2026-12-13 11:59:18'),(107,4,'handover',3,'handover','{\"items\": [{\"quantity\": 2, \"request_item_id\": 4, \"handover_item_id\": 3, \"source_balance_id\": 27, \"condition_at_handover\": \"Hoạt động bình thường, đủ cáp USB\"}], \"request_id\": 4, \"received_by\": 7}','2026-12-13 11:59:48'),(108,5,'return_record',2,'return','{\"status\": \"requested\", \"request_id\": 3, \"handover_id\": 2}','2026-12-13 12:01:17'),(109,6,'return_record',2,'return_confirm','{\"items\": [{\"loss_case_id\": null, \"good_quantity\": 1, \"return_item_id\": 2, \"damage_report_id\": null, \"damaged_quantity\": 0, \"handover_item_id\": 2, \"missing_quantity\": 0, \"destination_location_id\": 10}], \"request_id\": 3, \"handover_id\": 2}','2026-12-13 12:01:54'),(110,9,'borrow_request',5,'submit','{\"token\": \"01M9R0D177TB9D9WBWZADJJFT9\", \"payload_hash\": \"f253c10085d7c1439bbfd6ef93fb8f2ab437a27dd5a163a1929c915721be9882\"}','2026-12-13 15:30:57'),(111,9,'borrow_request',5,'update','{\"purpose\": \"practice\", \"item_count\": 2, \"usage_room_id\": 5}','2026-12-13 15:31:21'),(112,9,'borrow_request',6,'submit','{\"token\": \"01M9R0FJ3Q558EXVEBGFQ1DAQ9\", \"payload_hash\": \"2a6f3b4edb2569a26c63b2f65c3069eabbe5505d63df70934cfcb64cef78509d\"}','2026-12-13 15:31:33'),(113,9,'borrow_request',6,'cancel','{\"previous_status\": \"submitted\"}','2026-12-13 15:31:41'),(114,8,'borrow_request',5,'approve','{\"capacity\": [{\"quantity\": 8, \"location_id\": 21, \"equipment_type_id\": 45, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 3, \"location_id\": 16, \"equipment_type_id\": 47, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-13 15:32:36'),(115,8,'handover',4,'handover','{\"items\": [{\"quantity\": 8, \"request_item_id\": 7, \"handover_item_id\": 4, \"source_balance_id\": 72, \"condition_at_handover\": \"Bình thường, đủ cáp\"}, {\"quantity\": 3, \"request_item_id\": 8, \"handover_item_id\": 5, \"source_balance_id\": 75, \"condition_at_handover\": \"Bình thường\"}], \"request_id\": 5, \"received_by\": 9}','2026-12-13 15:32:47'),(116,8,'return_record',3,'return','{\"status\": \"requested\", \"request_id\": 5, \"handover_id\": 4}','2026-12-13 15:32:58'),(117,8,'damage_report',2,'report','{\"quantity\": 1, \"return_item_id\": 3, \"source_balance_id\": 86, \"previously_reported_quantity\": 0}','2026-12-13 15:33:27'),(118,8,'return_record',3,'return_confirm','{\"items\": [{\"loss_case_id\": null, \"good_quantity\": 7, \"return_item_id\": 3, \"damage_report_id\": 2, \"damaged_quantity\": 1, \"handover_item_id\": 4, \"missing_quantity\": 0, \"destination_location_id\": 21}, {\"loss_case_id\": null, \"good_quantity\": 3, \"return_item_id\": 4, \"damage_report_id\": null, \"damaged_quantity\": 0, \"handover_item_id\": 5, \"missing_quantity\": 0, \"destination_location_id\": 16}], \"request_id\": 5, \"handover_id\": 4}','2026-12-13 15:33:27'),(119,8,'damage_report',2,'accept','{\"quantity\": 1, \"maintenance_job_id\": 2}','2026-12-13 15:33:50'),(120,8,'maintenance_job',2,'schedule','{\"quantity\": 1, \"planned_at\": \"2026-12-14 02:00:00\", \"technician_id\": 8, \"damage_report_id\": 2, \"submission_token\": \"01M9R0KN6QJ8KGZ502Y7PQRN64\", \"source_balance_id\": 86}','2026-12-13 15:33:50'),(121,8,'maintenance_job',2,'start','{\"quantity\": 1, \"source_balance_id\": 86, \"stock_movement_id\": 95, \"maintenance_balance_id\": 87}','2026-12-13 15:33:58'),(122,8,'maintenance_job',2,'progress','{\"current\": {\"cost_amount\": \"50000\", \"damaged_quantity\": 0, \"retired_quantity\": 0, \"repaired_quantity\": 1}, \"previous\": {\"cost_amount\": null, \"damaged_quantity\": 0, \"retired_quantity\": 0, \"repaired_quantity\": 0}}','2026-12-13 15:34:02'),(123,8,'damage_report',2,'close','{\"report_quantity\": 1, \"maintenance_job_id\": 2, \"processed_quantity\": 1}','2026-12-13 15:34:07'),(124,8,'maintenance_job',2,'accept','{\"quantity\": 1, \"cost_amount\": \"50000.00\", \"damaged_quantity\": 0, \"retired_quantity\": 0, \"repaired_quantity\": 1, \"stock_movement_ids\": [96]}','2026-12-13 15:34:07'),(125,10,'borrow_request',7,'submit','{\"token\": \"01M9R0P8B3ZX51A02T1N44BX5K\", \"payload_hash\": \"a76383520114c1f10bc44da806ca0cb4763a16888ba697cbc004a2b4eb94e89a\"}','2026-12-13 15:35:08'),(126,11,'borrow_request',8,'submit','{\"token\": \"01M9R0QWYZETG4R5R9748WZ5N8\", \"payload_hash\": \"a2c1597ad9cb061f58fbf8c7e97e44e1f9c1afd7319facecb82c7519bd1620e0\"}','2026-12-13 15:36:02'),(127,8,'borrow_request',7,'approve','{\"capacity\": [{\"quantity\": 4, \"location_id\": 14, \"equipment_type_id\": 41, \"available_quantity\": 4, \"peak_approved_quantity\": 0}]}','2026-12-13 15:36:57'),(128,8,'borrow_request',8,'reject','{\"rejection_reason\": \"Tủ máy chiếu đã giao hết cho buổi dạy cùng giờ. Em đăng ký lại 2 máy ở Kệ Dự phòng nhé.\"}','2026-12-13 15:37:19'),(129,11,'borrow_request',9,'submit','{\"token\": \"01M9R0V8Z5JQNKVT03XH4W364F\", \"payload_hash\": \"1d72ac22e8703c435056016c804fff3319444b2740ef6884b575b965218ac08b\"}','2026-12-13 15:37:52'),(130,8,'borrow_request',9,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 20, \"equipment_type_id\": 41, \"available_quantity\": 2, \"peak_approved_quantity\": 0}]}','2026-12-14 10:40:46'),(131,8,'handover',5,'handover','{\"items\": [{\"quantity\": 2, \"request_item_id\": 13, \"handover_item_id\": 6, \"source_balance_id\": 65, \"condition_at_handover\": \"Hoạt động bình thường, đầy đủ phụ kiện\"}], \"request_id\": 9, \"received_by\": 11}','2026-12-14 10:41:02'),(132,8,'return_record',4,'return','{\"status\": \"requested\", \"request_id\": 9, \"handover_id\": 5}','2026-12-14 10:41:13'),(133,8,'damage_report',3,'report','{\"quantity\": 1, \"return_item_id\": 5, \"source_balance_id\": 88, \"previously_reported_quantity\": 0}','2026-12-14 10:41:28'),(134,8,'return_record',4,'return_confirm','{\"items\": [{\"loss_case_id\": null, \"good_quantity\": 1, \"return_item_id\": 5, \"damage_report_id\": 3, \"damaged_quantity\": 1, \"handover_item_id\": 6, \"missing_quantity\": 0, \"destination_location_id\": 20}], \"request_id\": 9, \"handover_id\": 5}','2026-12-14 10:41:28'),(135,8,'damage_report',3,'accept','{\"quantity\": 1, \"maintenance_job_id\": 3}','2026-12-14 10:41:49'),(136,8,'maintenance_job',3,'schedule','{\"quantity\": 1, \"planned_at\": \"2026-12-14 11:00:00\", \"technician_id\": 8, \"damage_report_id\": 3, \"submission_token\": \"01M9T29PKDGNBZFD8YWBHMJ8CG\", \"source_balance_id\": 88}','2026-12-14 10:41:49'),(137,8,'maintenance_job',3,'start','{\"quantity\": 1, \"source_balance_id\": 88, \"stock_movement_id\": 100, \"maintenance_balance_id\": 89}','2026-12-14 10:41:56'),(138,8,'maintenance_job',3,'progress','{\"current\": {\"cost_amount\": null, \"damaged_quantity\": 0, \"retired_quantity\": 0, \"repaired_quantity\": 0}, \"previous\": {\"cost_amount\": null, \"damaged_quantity\": 0, \"retired_quantity\": 0, \"repaired_quantity\": 0}}','2026-12-14 10:42:00'),(139,8,'maintenance_job',3,'progress','{\"current\": {\"cost_amount\": null, \"damaged_quantity\": 0, \"retired_quantity\": 0, \"repaired_quantity\": 1}, \"previous\": {\"cost_amount\": null, \"damaged_quantity\": 0, \"retired_quantity\": 0, \"repaired_quantity\": 0}}','2026-12-14 10:42:04'),(140,8,'damage_report',3,'close','{\"report_quantity\": 1, \"maintenance_job_id\": 3, \"processed_quantity\": 1}','2026-12-14 10:42:04'),(141,8,'maintenance_job',3,'accept','{\"quantity\": 1, \"cost_amount\": null, \"damaged_quantity\": 0, \"retired_quantity\": 0, \"repaired_quantity\": 1, \"stock_movement_ids\": [101]}','2026-12-14 10:42:04'),(142,11,'borrow_request',10,'submit','{\"token\": \"01M9TQJAJD1DNZA8K4TVAJB9WD\", \"payload_hash\": \"1c4fc2f32c9da7d1c387feba88f89f83205dbbcbae88af2268899e18014598d7\"}','2026-12-14 16:53:41'),(143,8,'borrow_request',10,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 14, \"equipment_type_id\": 41, \"available_quantity\": 4, \"peak_approved_quantity\": 0}]}','2026-12-14 16:54:12'),(144,8,'handover',6,'handover','{\"items\": [{\"quantity\": 1, \"request_item_id\": 14, \"handover_item_id\": 7, \"source_balance_id\": 64, \"condition_at_handover\": \"Hoạt động bình thường, đầy đủ phụ kiện\"}], \"request_id\": 10, \"received_by\": 11}','2026-12-14 16:54:20'),(145,8,'return_record',5,'return','{\"status\": \"requested\", \"request_id\": 10, \"handover_id\": 6}','2026-12-14 16:55:08'),(146,8,'return_record',5,'return_confirm','{\"items\": [{\"loss_case_id\": null, \"good_quantity\": 1, \"return_item_id\": 6, \"damage_report_id\": null, \"damaged_quantity\": 0, \"handover_item_id\": 7, \"missing_quantity\": 0, \"destination_location_id\": 14}], \"request_id\": 10, \"handover_id\": 6}','2026-12-14 16:55:22'),(147,11,'borrow_request',11,'submit','{\"token\": \"01M9TYGHXFVQ1KXDKTF3VXGE2X\", \"payload_hash\": \"4b02e7af7aed85f6d5144341ae8f8ddfa18f1c616bdd4f2fcd524311a63bea93\"}','2026-12-14 18:54:54'),(148,8,'borrow_request',11,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 14, \"equipment_type_id\": 41, \"available_quantity\": 4, \"peak_approved_quantity\": 0}]}','2026-12-14 18:55:12'),(149,8,'handover',7,'handover','{\"items\": [{\"quantity\": 1, \"request_item_id\": 15, \"handover_item_id\": 8, \"source_balance_id\": 64, \"condition_at_handover\": \"Hoạt động bình thường, đầy đủ phụ kiện\"}], \"request_id\": 11, \"received_by\": 11}','2026-12-14 18:55:20'),(150,8,'return_record',6,'return','{\"status\": \"requested\", \"request_id\": 11, \"handover_id\": 7}','2026-12-14 18:55:28'),(151,8,'return_record',6,'return_confirm','{\"items\": [{\"loss_case_id\": null, \"good_quantity\": 1, \"return_item_id\": 7, \"damage_report_id\": null, \"damaged_quantity\": 0, \"handover_item_id\": 8, \"missing_quantity\": 0, \"destination_location_id\": 14}], \"request_id\": 11, \"handover_id\": 7}','2026-12-14 18:55:38'),(172,7,'borrow_request',22,'submit','{\"token\": \"01MAF7X24V80NDEW6FKQGMKMHG\", \"payload_hash\": \"6114bb0f2e7648349e252fd20ab642dfb4286699ebcf9f8c4bd900e2d1615ef9\"}','2026-12-22 16:03:42'),(173,2,'borrow_request',22,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 21, \"equipment_type_id\": 8, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 9, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 20, \"equipment_type_id\": 37, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(174,11,'borrow_request',23,'submit','{\"token\": \"01MAF7X260XEJWZ0R12ZECCGYE\", \"payload_hash\": \"aef65265b35a972bd42ae21c7384373f77754463fd2658714a6d95232b91382f\"}','2026-12-22 16:03:42'),(175,2,'borrow_request',23,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 7, \"equipment_type_id\": 15, \"available_quantity\": 25, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 8, \"equipment_type_id\": 18, \"available_quantity\": 12, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(176,9,'borrow_request',24,'submit','{\"token\": \"01MAF7X273270A2MXC458FNJZY\", \"payload_hash\": \"21bf2597db77ebf24c130cc47a21ccfa0ef23ad413eb9ea1c48359d9b138a0e3\"}','2026-12-22 16:03:42'),(177,2,'borrow_request',24,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 3, \"equipment_type_id\": 3, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 5, \"equipment_type_id\": 8, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 5, \"equipment_type_id\": 11, \"available_quantity\": 30, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(178,5,'borrow_request',25,'submit','{\"token\": \"01MAF7X288EKQS9TJ2W24ZDJ3B\", \"payload_hash\": \"d50aefd7465cc37588ed4a4dd211d9d0a5abdcd6e71f3ee010c634ac7fee2849\"}','2026-12-22 16:03:42'),(179,2,'borrow_request',25,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 7, \"equipment_type_id\": 15, \"available_quantity\": 25, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 8, \"equipment_type_id\": 18, \"available_quantity\": 12, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(180,11,'borrow_request',26,'submit','{\"token\": \"01MAF7X298YXA1ZM190H7YG2MD\", \"payload_hash\": \"ae37c73f91c7d2b0b574c25257849ccdfe93d501e4fe8e585f5a411a779272d6\"}','2026-12-22 16:03:42'),(181,2,'borrow_request',26,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 7, \"equipment_type_id\": 15, \"available_quantity\": 25, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 7, \"equipment_type_id\": 17, \"available_quantity\": 18, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 8, \"equipment_type_id\": 18, \"available_quantity\": 12, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(182,9,'borrow_request',27,'submit','{\"token\": \"01MAF7X2ACHEPAYNFRHBWB1EXV\", \"payload_hash\": \"7eb80bf441a96afea8a44fd5fb09d5e97f3758dbaa7d4b3bb645c4fcd043bbdf\"}','2026-12-22 16:03:42'),(183,2,'borrow_request',27,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 3, \"equipment_type_id\": 3, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 5, \"equipment_type_id\": 8, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 5, \"equipment_type_id\": 11, \"available_quantity\": 30, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(184,7,'borrow_request',28,'submit','{\"token\": \"01MAF7X2BFVQT1R96TD2ABJ0ZD\", \"payload_hash\": \"6f02de3e590b421f3f6791661c6d297bbefc263d34d29a3d399c33906b2c3d83\"}','2026-12-22 16:03:42'),(185,2,'borrow_request',28,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 11, \"equipment_type_id\": 34, \"available_quantity\": 16, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 36, \"available_quantity\": 12, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(186,11,'borrow_request',29,'submit','{\"token\": \"01MAF7X2CM972PY3N06Z8KWX2F\", \"payload_hash\": \"d893853f27ebd30accca66e610d7a0ddec1c2f3252557a534cb48020f6d07f71\"}','2026-12-22 16:03:42'),(187,2,'borrow_request',29,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 9, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 21, \"equipment_type_id\": 11, \"available_quantity\": 20, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 20, \"equipment_type_id\": 37, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(188,10,'borrow_request',30,'submit','{\"token\": \"01MAF7X2DS6YSQ2GRMA7DQCG03\", \"payload_hash\": \"10dbaa4feb7653309ab5c696bed3c0ed01b3a299f8d1725485cbe0ad34347aa8\"}','2026-12-22 16:03:42'),(189,2,'borrow_request',30,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 10, \"equipment_type_id\": 27, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 17, \"equipment_type_id\": 30, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(190,11,'borrow_request',31,'submit','{\"token\": \"01MAF7X2F1FTHQTHMN0MFRB28J\", \"payload_hash\": \"05d1cc76ad6482a02e7522609b455da4406827a9b484e2b81207b634d9f26ae4\"}','2026-12-22 16:03:42'),(191,2,'borrow_request',31,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 5, \"equipment_type_id\": 8, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 5, \"equipment_type_id\": 11, \"available_quantity\": 30, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(192,9,'borrow_request',32,'submit','{\"token\": \"01MAF7X2G4EW0CPPJTW2GQ5ASW\", \"payload_hash\": \"ab6e8295679c6841b62d2aa6019025fbf431f9e6ec50d0459d1a89af8dc44214\"}','2026-12-22 16:03:42'),(193,2,'borrow_request',32,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 17, \"equipment_type_id\": 30, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(194,7,'borrow_request',33,'submit','{\"token\": \"01MAF7X2H704QFAH9MFBJJC8B0\", \"payload_hash\": \"a9a9684f15852923fb9b1388df8894a379ecfbc6bd7b9742d9c98d39a41d82d6\"}','2026-12-22 16:03:42'),(195,2,'borrow_request',33,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 11, \"equipment_type_id\": 34, \"available_quantity\": 16, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 36, \"available_quantity\": 12, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(196,10,'borrow_request',34,'submit','{\"token\": \"01MAF7X2JEW15V3EASMW89H3QB\", \"payload_hash\": \"2048d3da008ad5f98f5f8d4f26ab7205c68b2e212ecab7432dfd58c47c069db0\"}','2026-12-22 16:03:42'),(197,2,'borrow_request',34,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 21, \"equipment_type_id\": 8, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 11, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(198,7,'borrow_request',35,'submit','{\"token\": \"01MAF7X2NGD31EYXSKFSNTMP90\", \"payload_hash\": \"a231663ce387a4f83913133e076961d24649e2b74c387abbc301631c5e00fc9c\"}','2026-12-22 16:03:42'),(199,2,'borrow_request',35,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 36, \"available_quantity\": 12, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(200,11,'borrow_request',36,'submit','{\"token\": \"01MAF7X2PMDH3Q0F5M7D3HQA80\", \"payload_hash\": \"7c1b684ff057659aae980f2bb5729ced4fa1303ace96d5f5a3787523aec48614\"}','2026-12-22 16:03:42'),(201,2,'borrow_request',36,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 21, \"equipment_type_id\": 8, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 9, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(202,5,'borrow_request',37,'submit','{\"token\": \"01MAF7X2QQBHKF59AT37Q61H7P\", \"payload_hash\": \"da2279083d076b95c84497651eb8199fbc29a9db2c36b7023b2a39de83e725c5\"}','2026-12-22 16:03:42'),(203,2,'borrow_request',37,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 3, \"equipment_type_id\": 5, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:42'),(204,7,'borrow_request',38,'submit','{\"token\": \"01MAF7X2RQM8XG3FJWZJHQ7D7H\", \"payload_hash\": \"33b92fbdcc039de75a6bfb0ea15ffd2bbeae78c93b8702afeb8379e6502eb807\"}','2026-12-22 16:03:43'),(205,2,'borrow_request',38,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 9, \"equipment_type_id\": 21, \"available_quantity\": 24, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 9, \"equipment_type_id\": 23, \"available_quantity\": 26, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 9, \"equipment_type_id\": 24, \"available_quantity\": 16, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(206,10,'borrow_request',39,'submit','{\"token\": \"01MAF7X2SV35EADM0PG71Z26NR\", \"payload_hash\": \"10c3996f8fbe2f7f7dda2ac85927f9f26b21149408ff4983ff6c759d31d164c7\"}','2026-12-22 16:03:43'),(207,2,'borrow_request',39,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 11, \"equipment_type_id\": 34, \"available_quantity\": 16, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(208,11,'borrow_request',40,'submit','{\"token\": \"01MAF7X2TZ9MS6YH7D99YS94J5\", \"payload_hash\": \"1ad80e83a32fa102b2e5c9f22d74ef5c3dbe0369fec09335f5917ff7c91c3c15\"}','2026-12-22 16:03:43'),(209,2,'borrow_request',40,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(210,5,'borrow_request',41,'submit','{\"token\": \"01MAF7X2VYCBGHRR7YVB69DBRY\", \"payload_hash\": \"e9f73a7eb7504a5f9dba1c59a3df16b7939dc06a85456316edd7eaae72a2a78a\"}','2026-12-22 16:03:43'),(211,2,'borrow_request',41,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 7, \"equipment_type_id\": 17, \"available_quantity\": 18, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 9, \"equipment_type_id\": 22, \"available_quantity\": 22, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(212,10,'borrow_request',42,'submit','{\"token\": \"01MAF7X2X0DTVWJN7A27GY05FG\", \"payload_hash\": \"e974911f28348bccf4ed040d6a1d5342da1ea8a16fdbaeac83f0226a4a1f423b\"}','2026-12-22 16:03:43'),(213,2,'borrow_request',42,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 27, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 17, \"equipment_type_id\": 30, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(214,7,'borrow_request',43,'submit','{\"token\": \"01MAF7X2Y0AQAFG7F19SQMK4JA\", \"payload_hash\": \"cc203b870773e2997cb9153c1062f95142a721289dc34c0a20c496bab9d45ad7\"}','2026-12-22 16:03:43'),(215,2,'borrow_request',43,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 3, \"equipment_type_id\": 3, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 5, \"equipment_type_id\": 9, \"available_quantity\": 18, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 5, \"equipment_type_id\": 11, \"available_quantity\": 30, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(216,11,'borrow_request',44,'submit','{\"token\": \"01MAF7X2Z3S5389RP3JA94WB7W\", \"payload_hash\": \"d6a608496bdad45483ac698bd8d400df64bbe482539aca5541a0070091abd48b\"}','2026-12-22 16:03:43'),(217,2,'borrow_request',44,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 36, \"available_quantity\": 12, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(218,9,'borrow_request',45,'submit','{\"token\": \"01MAF7X3039ADHJATQBVJRKX53\", \"payload_hash\": \"4ba727c524610c92b2a9c3546ff297e6561a9aa0f96444e022437fcd91733caf\"}','2026-12-22 16:03:43'),(219,2,'borrow_request',45,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 5, \"equipment_type_id\": 8, \"available_quantity\": 14, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(220,11,'borrow_request',46,'submit','{\"token\": \"01MAF7X312HKAEHNVA680TG4QJ\", \"payload_hash\": \"3b2c2cf18124b43136218bb645686624732bb06d057eead67df9d7230257fc67\"}','2026-12-22 16:03:43'),(221,2,'borrow_request',46,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 7, \"equipment_type_id\": 15, \"available_quantity\": 25, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 7, \"equipment_type_id\": 16, \"available_quantity\": 26, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(222,10,'borrow_request',47,'submit','{\"token\": \"01MAF7X322FAFY4CQ88VFQVVY8\", \"payload_hash\": \"d8ad595a60e3e8ea4681b6eacc21b804e151e15cd3ef849cce1517c966e5b921\"}','2026-12-22 16:03:43'),(223,2,'borrow_request',47,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(224,5,'borrow_request',48,'submit','{\"token\": \"01MAF7X333JRWPMJQZ21BFC2BT\", \"payload_hash\": \"76748e9aec4024b81801aee8773ecdc8efba79b24209a0a2e276ea652c3e4ef6\"}','2026-12-22 16:03:43'),(225,2,'borrow_request',48,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 3, \"equipment_type_id\": 3, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 3, \"equipment_type_id\": 4, \"available_quantity\": 8, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(226,11,'borrow_request',49,'submit','{\"token\": \"01MAF7X344WC35RQN51WDH4HWR\", \"payload_hash\": \"94348e1db9ad0d26515a72af1a791d63ed92cc9937fcdd2929380478c25ca616\"}','2026-12-22 16:03:43'),(227,2,'borrow_request',49,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 8, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 21, \"equipment_type_id\": 9, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(228,7,'borrow_request',50,'submit','{\"token\": \"01MAF7X3566GR1X5BG21TY88W7\", \"payload_hash\": \"78a3be25d7c82ad437001346c13589a47713c1f4dc996ea687caac80f8510e2e\"}','2026-12-22 16:03:43'),(229,2,'borrow_request',50,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 7, \"equipment_type_id\": 15, \"available_quantity\": 25, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 7, \"equipment_type_id\": 17, \"available_quantity\": 18, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 9, \"equipment_type_id\": 23, \"available_quantity\": 26, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(230,10,'borrow_request',51,'submit','{\"token\": \"01MAF7X368X1W2WVNPP9BKVJ7T\", \"payload_hash\": \"c2d3edb1e47cd0ce19a264232cd5b4f909197362ba3154c5165dfc4d5bc7ce12\"}','2026-12-22 16:03:43'),(231,2,'borrow_request',51,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 3, \"equipment_type_id\": 3, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(232,5,'borrow_request',52,'submit','{\"token\": \"01MAF7X3772XBB8SB9ND5RX58V\", \"payload_hash\": \"615b8c14df75d4e3258ae7c733bd50124b1454500ef15b7ab33b679b00d7152d\"}','2026-12-22 16:03:43'),(233,2,'borrow_request',52,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 8, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 20, \"equipment_type_id\": 37, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(234,7,'borrow_request',53,'submit','{\"token\": \"01MAF7X38892HGSFSP8454R0R0\", \"payload_hash\": \"bdd89f953df4d2aaa4c787206de958cc658f4a67b14d2dc91ebefedd9e943b7b\"}','2026-12-22 16:03:43'),(235,2,'borrow_request',53,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 9, \"equipment_type_id\": 22, \"available_quantity\": 22, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 9, \"equipment_type_id\": 23, \"available_quantity\": 26, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 9, \"equipment_type_id\": 25, \"available_quantity\": 15, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(236,7,'borrow_request',54,'submit','{\"token\": \"01MAF7X39BWSK7XRA9NXXW4CZA\", \"payload_hash\": \"ecf81c44c0cfd676f5e97b2880491459188e2ae7f37448ed75372b4b0a01ac13\"}','2026-12-22 16:03:43'),(237,2,'borrow_request',54,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 36, \"available_quantity\": 12, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(238,10,'borrow_request',55,'submit','{\"token\": \"01MAF7X3ACVK8AW8A725YEHAV9\", \"payload_hash\": \"c381e88b7f97e3096903c92d79e9f28538ba18914da354b14009c460acd9c97f\"}','2026-12-22 16:03:43'),(239,2,'borrow_request',55,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 8, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 21, \"equipment_type_id\": 9, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(240,5,'borrow_request',56,'submit','{\"token\": \"01MAF7X3BE81NXGJPJAKZYDYGT\", \"payload_hash\": \"5accd52dc9cd4e3ce055d73d33022462025a9c51eed5334677e26412c4e26982\"}','2026-12-22 16:03:43'),(241,2,'borrow_request',56,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(242,9,'borrow_request',57,'submit','{\"token\": \"01MAF7X3CETNA6BANQC77N3P9H\", \"payload_hash\": \"8d954a40228629ec3d6dec609286b92832f226fb3a45408a423fa55cd054da19\"}','2026-12-22 16:03:43'),(243,2,'borrow_request',57,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 11, \"available_quantity\": 20, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 20, \"equipment_type_id\": 37, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(244,10,'borrow_request',58,'submit','{\"token\": \"01MAF7X3DEK125QX175SE8P5AT\", \"payload_hash\": \"909e336e7e6e4ce10a98e8df00a185c4375b42054db27b4d759b221ea8dfaab8\"}','2026-12-22 16:03:43'),(245,2,'borrow_request',58,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 8, \"equipment_type_id\": 18, \"available_quantity\": 12, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 9, \"equipment_type_id\": 24, \"available_quantity\": 16, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(246,9,'borrow_request',59,'submit','{\"token\": \"01MAF7X3EHCH621Z5DKDG7Y82D\", \"payload_hash\": \"7ea29b5011b9159914553fd899566b9904443e59b321965486db6b1ab268f597\"}','2026-12-22 16:03:43'),(247,2,'borrow_request',59,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 10, \"equipment_type_id\": 27, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 28, \"available_quantity\": 12, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(248,11,'borrow_request',60,'submit','{\"token\": \"01MAF7X3FKRK8GEKEX1RR7CE49\", \"payload_hash\": \"99bb7eff6483e53f0675cdbdfead444dce24a1e072cb7387a21ad2ba02de6078\"}','2026-12-22 16:03:43'),(249,2,'borrow_request',60,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 9, \"equipment_type_id\": 23, \"available_quantity\": 26, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(250,10,'borrow_request',61,'submit','{\"token\": \"01MAF7X3GHYMD064V0NRYBYJZB\", \"payload_hash\": \"8697a8ed14b76be72deae61cdbc071d884a3344cda9ce89dcdf3fc072f85a5c4\"}','2026-12-22 16:03:43'),(251,2,'borrow_request',61,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(252,11,'borrow_request',62,'submit','{\"token\": \"01MAF7X3HKTQVV0Z7QH60VYQT7\", \"payload_hash\": \"5ac7f9e1fd5f22d30021583a76a3b054213d6fa276731024c458a4d440050d5e\"}','2026-12-22 16:03:43'),(253,2,'borrow_request',62,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 7, \"equipment_type_id\": 16, \"available_quantity\": 26, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 9, \"equipment_type_id\": 21, \"available_quantity\": 24, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(254,9,'borrow_request',63,'submit','{\"token\": \"01MAF7X3JNXF6FVN2333PE1BGM\", \"payload_hash\": \"9892c1964bdc5d757606a6a76ed216c3e419660183191d849499482f07c67384\"}','2026-12-22 16:03:43'),(255,2,'borrow_request',63,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 3, \"equipment_type_id\": 4, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 3, \"equipment_type_id\": 5, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 5, \"equipment_type_id\": 8, \"available_quantity\": 14, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(256,9,'borrow_request',64,'submit','{\"token\": \"01MAF7X3KP3800CNK9B52K6EJW\", \"payload_hash\": \"83dbacf4bf95e43ca65bb0f0764d7eb3e1f504ee2b0779740d3fcdb0abc46e95\"}','2026-12-22 16:03:43'),(257,2,'borrow_request',64,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 27, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 17, \"equipment_type_id\": 30, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(258,10,'borrow_request',65,'submit','{\"token\": \"01MAF7X3MT80MP71WR5Y48A3FD\", \"payload_hash\": \"ed325c0e10f4f855560a7340ba5913328e37ab290fab96aa6b4bcca613753390\"}','2026-12-22 16:03:43'),(259,2,'borrow_request',65,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 36, \"available_quantity\": 12, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(260,11,'borrow_request',66,'submit','{\"token\": \"01MAF7X3NSN48NZD14JBYKAW8Q\", \"payload_hash\": \"fd29e2607263d19110aca36c0e88f3a1bb84e8afe2dc819ac668521f183a76db\"}','2026-12-22 16:03:43'),(261,2,'borrow_request',66,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 3, \"equipment_type_id\": 4, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 3, \"equipment_type_id\": 5, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 5, \"equipment_type_id\": 8, \"available_quantity\": 14, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(262,11,'borrow_request',67,'submit','{\"token\": \"01MAF7X3PWTAXZ35Q7VNZJQBX2\", \"payload_hash\": \"f73adb503905fe08929bf6497cf81fdf533d8fd008f875cbc4faf07f704de7b6\"}','2026-12-22 16:03:43'),(263,2,'borrow_request',67,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 11, \"equipment_type_id\": 34, \"available_quantity\": 16, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 36, \"available_quantity\": 12, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:43'),(264,10,'borrow_request',68,'submit','{\"token\": \"01MAF7X3R1ZQY7KSFC9MKTYP68\", \"payload_hash\": \"545ef6a5fac9434e3ee942272f20068a28ef557e7b9c8ff32e5752f8b06387b2\"}','2026-12-22 16:03:44'),(265,2,'borrow_request',68,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 3, \"equipment_type_id\": 5, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 5, \"equipment_type_id\": 8, \"available_quantity\": 14, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(266,5,'borrow_request',69,'submit','{\"token\": \"01MAF7X3S38TNA0SR7PWZJHKHN\", \"payload_hash\": \"9123fb3f2dc99cec82c4063944d55b9c9c7e4325ff739b81c8eb66a90434c45f\"}','2026-12-22 16:03:44'),(267,2,'borrow_request',69,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(268,7,'borrow_request',70,'submit','{\"token\": \"01MAF7X3T2RWESEB2PG3TQ8JTW\", \"payload_hash\": \"e58f535b8bf627f7d34e5e8e3750bf7abea3e46d543663d294ec7d8fb767fd5f\"}','2026-12-22 16:03:44'),(269,2,'borrow_request',70,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 8, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 21, \"equipment_type_id\": 9, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 20, \"equipment_type_id\": 37, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(270,11,'borrow_request',71,'submit','{\"token\": \"01MAF7X3V4EJJFZP3560BMVC1J\", \"payload_hash\": \"e8b5085b22ba19bda6f307472ba6e6633e8524d80eba73c940a486d416860d0c\"}','2026-12-22 16:03:44'),(271,2,'borrow_request',71,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 36, \"available_quantity\": 12, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(272,10,'borrow_request',72,'submit','{\"token\": \"01MAF7X3W7XY522SBV1EN61YBV\", \"payload_hash\": \"5ab6a3ceed74724e6292f6b0434e715c9c760deaa595afbcbb991f6c91bb8bf4\"}','2026-12-22 16:03:44'),(273,2,'borrow_request',72,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 8, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 21, \"equipment_type_id\": 9, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 21, \"equipment_type_id\": 11, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(274,11,'borrow_request',73,'submit','{\"token\": \"01MAF7X3XCF6KX7YSFNNMXQR0B\", \"payload_hash\": \"896e5423dec6467a43c25d51acab5b369ba3a49fcb09285d36451f0a1ec1c448\"}','2026-12-22 16:03:44'),(275,2,'borrow_request',73,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(276,5,'borrow_request',74,'submit','{\"token\": \"01MAF7X3YCGQKC0V7WH9QBHBN9\", \"payload_hash\": \"fe91720a92e3192ab77c02e7bd7f03ca8d2d3c361b569707427975af526d9a29\"}','2026-12-22 16:03:44'),(277,2,'borrow_request',74,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 7, \"equipment_type_id\": 17, \"available_quantity\": 18, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(278,5,'borrow_request',75,'submit','{\"token\": \"01MAF7X3ZCW566MR8HESD48KQX\", \"payload_hash\": \"59accabc952d3c2823452f7141c3d45312b5087db7c9934625e2b4c29fb443cb\"}','2026-12-22 16:03:44'),(279,2,'borrow_request',75,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 10, \"equipment_type_id\": 27, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 17, \"equipment_type_id\": 30, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(280,10,'borrow_request',76,'submit','{\"token\": \"01MAF7X40J9SN4RGBSGXB31105\", \"payload_hash\": \"baf75bc20cca49d305c48e74f61b9449c678474f8b2a121fe26fad76818f48d4\"}','2026-12-22 16:03:44'),(281,2,'borrow_request',76,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 3, \"equipment_type_id\": 4, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 5, \"equipment_type_id\": 8, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 5, \"equipment_type_id\": 11, \"available_quantity\": 30, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(282,9,'borrow_request',77,'submit','{\"token\": \"01MAF7X41NWQZGXFQ9HNSW4WQS\", \"payload_hash\": \"548a4d2087a31dd2cd28238e8753a228c5fff2efd0599dff2b2caf91232a02a5\"}','2026-12-22 16:03:44'),(283,2,'borrow_request',77,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 11, \"equipment_type_id\": 34, \"available_quantity\": 16, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(284,11,'borrow_request',78,'submit','{\"token\": \"01MAF7X42RTY4BJDZGRCEBQM1V\", \"payload_hash\": \"a59061309db810e6fb98134e762c46f633a106cd7fe764244fa3152b18447efe\"}','2026-12-22 16:03:44'),(285,2,'borrow_request',78,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 28, \"available_quantity\": 12, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(286,11,'borrow_request',79,'submit','{\"token\": \"01MAF7X43THN9A439T367QE1SK\", \"payload_hash\": \"2e07185fa973fdaf391564f758711fdf6d0917edbcfcc1f0546fc9e766a38b1e\"}','2026-12-22 16:03:44'),(287,2,'borrow_request',79,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 11, \"available_quantity\": 20, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 20, \"equipment_type_id\": 37, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(288,9,'borrow_request',80,'submit','{\"token\": \"01MAF7X44WXG8YTCXKD26C8Q9E\", \"payload_hash\": \"fe96c8395a28dfc4ed702708bb097086032c08d2f5b51d68084958a7d8530a01\"}','2026-12-22 16:03:44'),(289,2,'borrow_request',80,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 3, \"equipment_type_id\": 3, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 3, \"equipment_type_id\": 4, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 5, \"equipment_type_id\": 11, \"available_quantity\": 30, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(290,5,'borrow_request',81,'submit','{\"token\": \"01MAF7X45X7J60PQF9Z5VVNC2M\", \"payload_hash\": \"7b77c75d27f83d10d07547f2f3cab3c208345cedfcfb73feac68bd5e17c5c366\"}','2026-12-22 16:03:44'),(291,2,'borrow_request',81,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 27, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 17, \"equipment_type_id\": 30, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(292,5,'borrow_request',82,'submit','{\"token\": \"01MAF7X46ZKCX5VYMSJSF5JKVM\", \"payload_hash\": \"be3a2cff0890757af538ea27d2be2b177ab4176d803f6681a443b9e3ef973e4d\"}','2026-12-22 16:03:44'),(293,2,'borrow_request',82,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 3, \"equipment_type_id\": 5, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(294,10,'borrow_request',83,'submit','{\"token\": \"01MAF7X47YBEBXXS1P43QMC2DZ\", \"payload_hash\": \"edac0ca868a0b94e656e4816b9d49011da54061e7f1f385e044bf5a57d852605\"}','2026-12-22 16:03:44'),(295,2,'borrow_request',83,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 27, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 17, \"equipment_type_id\": 30, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(296,11,'borrow_request',84,'submit','{\"token\": \"01MAF7X491CVV0TR0784RJ91XP\", \"payload_hash\": \"548f7dcae233e3fcb133d54e7d29c11b5de0aba9341a9b012e98860800c00b20\"}','2026-12-22 16:03:44'),(297,2,'borrow_request',84,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 7, \"equipment_type_id\": 16, \"available_quantity\": 26, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(298,9,'borrow_request',85,'submit','{\"token\": \"01MAF7X4A53XA1PP826Q0WJ0JM\", \"payload_hash\": \"c1994d762fdfda9de26f13e8d54b1125ee386c49a12e56e86cacc81b84e64a3c\"}','2026-12-22 16:03:44'),(299,2,'borrow_request',85,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 17, \"equipment_type_id\": 30, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(300,10,'borrow_request',86,'submit','{\"token\": \"01MAF7X4B8806D30F0B0M1BG18\", \"payload_hash\": \"af13b576ba73d590c5e4ce748b8c52b88a6f5d91728753446cc9fb0d546872fb\"}','2026-12-22 16:03:44'),(301,2,'borrow_request',86,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 36, \"available_quantity\": 12, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(302,5,'borrow_request',87,'submit','{\"token\": \"01MAF7X4CDNHER66RTSEX6TD76\", \"payload_hash\": \"1a3a7e892b4d688dffbbc2bb23a750e0bceb2f892bdb8db1ec79d0c6a907fdf3\"}','2026-12-22 16:03:44'),(303,2,'borrow_request',87,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 11, \"available_quantity\": 20, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 20, \"equipment_type_id\": 37, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(304,10,'borrow_request',88,'submit','{\"token\": \"01MAF7X4DE229XRPGYRXPYMKGP\", \"payload_hash\": \"ec7aa878978e3a87432771857a8c16a6aa5767948ec650dc1e471bc66817f330\"}','2026-12-22 16:03:44'),(305,2,'borrow_request',88,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 7, \"equipment_type_id\": 15, \"available_quantity\": 25, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 9, \"equipment_type_id\": 23, \"available_quantity\": 26, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(306,7,'borrow_request',89,'submit','{\"token\": \"01MAF7X4EFGY2F4G7MFWEEDWD6\", \"payload_hash\": \"4636ed320ec7257891491704479e1e7916afd9265183ebe931ad4e40ea9b8624\"}','2026-12-22 16:03:44'),(307,2,'borrow_request',89,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 3, \"equipment_type_id\": 5, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(308,5,'borrow_request',90,'submit','{\"token\": \"01MAF7X4FGYPJWNNKZ54JTS6WS\", \"payload_hash\": \"78aa8294e80b33db97b03cb313035ba3f7f8d8f82468b2c1dad54273e0131eb7\"}','2026-12-22 16:03:44'),(309,2,'borrow_request',90,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 7, \"equipment_type_id\": 17, \"available_quantity\": 18, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 9, \"equipment_type_id\": 21, \"available_quantity\": 24, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 9, \"equipment_type_id\": 23, \"available_quantity\": 26, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(310,7,'borrow_request',91,'submit','{\"token\": \"01MAF7X4GJ33XQMME6BKV7B5XT\", \"payload_hash\": \"88fd5d1742d614622c4957f5c2e9a198ad9b32623b3b0d046d4ffb8a95ded344\"}','2026-12-22 16:03:44'),(311,2,'borrow_request',91,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 3, \"equipment_type_id\": 3, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 3, \"equipment_type_id\": 4, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 5, \"equipment_type_id\": 8, \"available_quantity\": 14, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(312,11,'borrow_request',92,'submit','{\"token\": \"01MAF7X4JFJ5VQ6F6E016H0DGM\", \"payload_hash\": \"85868029cd95a97d55c4a6efa5e31585a8a5f1c79a94adeb0329db30fd58e9f5\"}','2026-12-22 16:03:44'),(313,2,'borrow_request',92,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(314,10,'borrow_request',93,'submit','{\"token\": \"01MAF7X4KEWA0W3Z2RBYWD00J9\", \"payload_hash\": \"51bd6aa734ed8867a016a5c0bd7dd0351ff319a83f6fce6a39b82c8156a5afb0\"}','2026-12-22 16:03:44'),(315,2,'borrow_request',93,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 21, \"equipment_type_id\": 8, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(316,5,'borrow_request',94,'submit','{\"token\": \"01MAF7X4MDXAET7SN909HPJ72J\", \"payload_hash\": \"a775d9fa3e0ac8453ef1890bc7c11df5869d60a4d9ba82530e27484371a9e371\"}','2026-12-22 16:03:44'),(317,2,'borrow_request',94,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(318,9,'borrow_request',95,'submit','{\"token\": \"01MAF7X4NCPMVE9GB4D3F05M2P\", \"payload_hash\": \"35b5db0f951dbf13a671e9b80f189758f70a7aa15bf96e20eaf730f8761fd65a\"}','2026-12-22 16:03:44'),(319,2,'borrow_request',95,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 7, \"equipment_type_id\": 16, \"available_quantity\": 26, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 9, \"equipment_type_id\": 22, \"available_quantity\": 22, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 9, \"equipment_type_id\": 24, \"available_quantity\": 16, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(320,11,'borrow_request',96,'submit','{\"token\": \"01MAF7X4PCW0MNVT2Q19Z2ZESZ\", \"payload_hash\": \"ecfa0c44b398bc05dbb141e2dd0d9e42106172b862420bee7e1eba9cc6935257\"}','2026-12-22 16:03:44'),(321,2,'borrow_request',96,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 11, \"equipment_type_id\": 34, \"available_quantity\": 16, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 36, \"available_quantity\": 12, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:44'),(322,9,'borrow_request',97,'submit','{\"token\": \"01MAF7X4QFWZ5H02HMXS964KB0\", \"payload_hash\": \"666bcd4ccabae8041736d40619baa0bcab85916a37a423af342a86f45ec37420\"}','2026-12-22 16:03:45'),(323,2,'borrow_request',97,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 10, \"equipment_type_id\": 28, \"available_quantity\": 12, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(324,7,'borrow_request',98,'submit','{\"token\": \"01MAF7X4RH13QSM6GXHMPRW6SE\", \"payload_hash\": \"52964cbc4e114ef2c980ce8fd9fbeb3474640b1ab77551b0ee7d36c6da2c09a5\"}','2026-12-22 16:03:45'),(325,2,'borrow_request',98,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 7, \"equipment_type_id\": 16, \"available_quantity\": 26, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 9, \"equipment_type_id\": 24, \"available_quantity\": 16, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(326,5,'borrow_request',99,'submit','{\"token\": \"01MAF7X4SJRH7EARACJVKMXNM3\", \"payload_hash\": \"73d32ecf22bb82f3328fc0a397e8a5a6c617ab339bb885f8b952a4ac66b23da1\"}','2026-12-22 16:03:45'),(327,2,'borrow_request',99,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 3, \"equipment_type_id\": 3, \"available_quantity\": 6, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 5, \"equipment_type_id\": 8, \"available_quantity\": 14, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(328,9,'borrow_request',100,'submit','{\"token\": \"01MAF7X4TMRVH0JPRSH8KPXKMP\", \"payload_hash\": \"c31fab401e37172b1fc35c9b7c79305870e70a9965eed428266464c1b5fed4d3\"}','2026-12-22 16:03:45'),(329,2,'borrow_request',100,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 7, \"equipment_type_id\": 15, \"available_quantity\": 25, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 9, \"equipment_type_id\": 22, \"available_quantity\": 22, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 9, \"equipment_type_id\": 24, \"available_quantity\": 16, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(330,7,'borrow_request',101,'submit','{\"token\": \"01MAF7X4VNE80BAZVZ5M5VPB37\", \"payload_hash\": \"6121d1f8728c98767749a039f01ba8bee27e4697df172791f605f4f87b52dcf8\"}','2026-12-22 16:03:45'),(331,2,'borrow_request',101,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 11, \"equipment_type_id\": 34, \"available_quantity\": 16, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(332,9,'borrow_request',102,'submit','{\"token\": \"01MAF7X4WV5A2DEC8Z6ZYW55PY\", \"payload_hash\": \"ff1b79adde9db5e75cd96217a539e74549f6f3d10f6cef5abdb844de616c3e77\"}','2026-12-22 16:03:45'),(333,2,'borrow_request',102,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(334,10,'borrow_request',103,'submit','{\"token\": \"01MAF7X4XVY3GDFHY6ENYF8KDA\", \"payload_hash\": \"5de5e92392760784d67d1986266fa50dee1a084e194e67cfa1aa37b28e63792c\"}','2026-12-22 16:03:45'),(335,2,'borrow_request',103,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 21, \"equipment_type_id\": 11, \"available_quantity\": 20, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 20, \"equipment_type_id\": 37, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(336,5,'borrow_request',104,'submit','{\"token\": \"01MAF7X4YXWVCYKPR9TD6S9MPW\", \"payload_hash\": \"6632975057d7b0e6b8bdda07d046ca9e1fdb31461916c143dbf3704a424eb5d6\"}','2026-12-22 16:03:45'),(337,2,'borrow_request',104,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 7, \"equipment_type_id\": 16, \"available_quantity\": 26, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 7, \"equipment_type_id\": 17, \"available_quantity\": 18, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 9, \"equipment_type_id\": 21, \"available_quantity\": 24, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(338,5,'borrow_request',105,'submit','{\"token\": \"01MAF7X500F3R7TAYE1CXSXGCQ\", \"payload_hash\": \"c472ceba66e192e6170d86283330eefef39f5810f0e05d22dd5750d709874400\"}','2026-12-22 16:03:45'),(339,2,'borrow_request',105,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 21, \"equipment_type_id\": 8, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 20, \"equipment_type_id\": 37, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(340,11,'borrow_request',106,'submit','{\"token\": \"01MAF7X514X5F6ZF6PS7VNK774\", \"payload_hash\": \"b5a739c7fd4bfd4f647a6d4013187f2fce89bf398c77948a63cf35171994d9e1\"}','2026-12-22 16:03:45'),(341,2,'borrow_request',106,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(342,9,'borrow_request',107,'submit','{\"token\": \"01MAF7X52AE095S2M5H6MFM53Q\", \"payload_hash\": \"878937da439f551b2e6bf8487a62f563a487a746fb7ac338580e34929711c986\"}','2026-12-22 16:03:45'),(343,2,'borrow_request',107,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(344,5,'borrow_request',108,'submit','{\"token\": \"01MAF7X53AHMGNV7SX8XRA96W0\", \"payload_hash\": \"f1d269629a74986c4a440a46d5e3609744a6a68057ef96591803d8a7f37802d7\"}','2026-12-22 16:03:45'),(345,2,'borrow_request',108,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 20, \"equipment_type_id\": 37, \"available_quantity\": 6, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(346,7,'borrow_request',109,'submit','{\"token\": \"01MAF7X54B386R6SDN4G09V2MB\", \"payload_hash\": \"2a494301a2cf6b3d6344e2b8a5a024d37432afc36194b05942c84e46266a16b3\"}','2026-12-22 16:03:45'),(347,2,'borrow_request',109,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 10, \"equipment_type_id\": 29, \"available_quantity\": 10, \"peak_approved_quantity\": 0}, {\"quantity\": 1, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(348,10,'borrow_request',110,'submit','{\"token\": \"01MAF7X55D2G7JMEFHBHQSXR1Q\", \"payload_hash\": \"da76537eae5953803f0173b8e808d713a59f8f20f5bb56e0722bf701b22432c5\"}','2026-12-22 16:03:45'),(349,2,'borrow_request',110,'approve','{\"capacity\": [{\"quantity\": 1, \"location_id\": 3, \"equipment_type_id\": 4, \"available_quantity\": 8, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 5, \"equipment_type_id\": 9, \"available_quantity\": 18, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(350,10,'borrow_request',111,'submit','{\"token\": \"01MAF7X56FK5AYJEXW3DD9WB1T\", \"payload_hash\": \"1cdf6510985dd7b03929b2c62915d5ab728518ffb94de3abb3b350add8c5dbb7\"}','2026-12-22 16:03:45'),(351,2,'borrow_request',111,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 5, \"equipment_type_id\": 9, \"available_quantity\": 18, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 5, \"equipment_type_id\": 11, \"available_quantity\": 30, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(352,11,'borrow_request',112,'submit','{\"token\": \"01MAF7X57E70Q0MVMEE8DQH7M8\", \"payload_hash\": \"3ed9be183b5fb09e2c9ed4a464e0c546d4a774f06e91f0c98d1f78614da41e81\"}','2026-12-22 16:03:45'),(353,2,'borrow_request',112,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 35, \"available_quantity\": 14, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 36, \"available_quantity\": 12, \"peak_approved_quantity\": 0}, {\"quantity\": 2, \"location_id\": 12, \"equipment_type_id\": 37, \"available_quantity\": 20, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45'),(354,9,'borrow_request',113,'submit','{\"token\": \"01MAF7X58KYJR403M24FD1FQE3\", \"payload_hash\": \"33d855669d9462c9f43eb81dee5dafcff2334903bfb2a6f8206db962594bafa6\"}','2026-12-22 16:03:45'),(355,2,'borrow_request',113,'approve','{\"capacity\": [{\"quantity\": 2, \"location_id\": 18, \"equipment_type_id\": 32, \"available_quantity\": 10, \"peak_approved_quantity\": 0}]}','2026-12-22 16:03:45');
/*!40000 ALTER TABLE `activity_logs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `borrow_appeals`
--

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

--
-- Dumping data for table `borrow_appeals`
--

LOCK TABLES `borrow_appeals` WRITE;
/*!40000 ALTER TABLE `borrow_appeals` DISABLE KEYS */;
/*!40000 ALTER TABLE `borrow_appeals` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `borrow_reminders`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `borrow_reminders`
--

LOCK TABLES `borrow_reminders` WRITE;
/*!40000 ALTER TABLE `borrow_reminders` DISABLE KEYS */;
INSERT INTO `borrow_reminders` VALUES (1,3,'due_soon','2026-12-12 22:05:54');
/*!40000 ALTER TABLE `borrow_reminders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `borrow_request_items`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=239 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `borrow_request_items`
--

LOCK TABLES `borrow_request_items` WRITE;
/*!40000 ALTER TABLE `borrow_request_items` DISABLE KEYS */;
INSERT INTO `borrow_request_items` VALUES (1,1,15,7,2),(2,2,16,7,1),(3,3,29,10,1),(4,4,16,7,2),(7,5,45,21,8),(8,5,47,16,3),(9,6,45,21,8),(10,6,47,16,3),(11,7,41,14,4),(12,8,41,14,4),(13,9,41,20,2),(14,10,41,14,1),(15,11,41,14,1),(36,22,8,21,1),(37,22,9,21,2),(38,22,37,20,1),(39,23,15,7,2),(40,23,18,8,1),(41,24,3,3,2),(42,24,8,5,1),(43,24,11,5,1),(44,25,15,7,2),(45,25,18,8,1),(46,26,15,7,1),(47,26,17,7,1),(48,26,18,8,2),(49,27,3,3,2),(50,27,8,5,2),(51,27,11,5,2),(52,28,34,11,1),(53,28,35,12,2),(54,28,36,12,2),(55,29,9,21,2),(56,29,11,21,1),(57,29,37,20,2),(58,30,27,10,1),(59,30,30,17,1),(60,30,32,18,1),(61,31,8,5,2),(62,31,11,5,1),(63,32,29,10,2),(64,32,30,17,2),(65,33,34,11,1),(66,33,35,12,2),(67,33,36,12,1),(68,34,8,21,1),(69,34,11,21,2),(70,35,35,12,1),(71,35,36,12,2),(72,36,8,21,1),(73,36,9,21,2),(74,37,5,3,1),(75,38,21,9,1),(76,38,23,9,1),(77,38,24,9,1),(78,39,34,11,1),(79,39,35,12,2),(80,39,37,12,1),(81,40,29,10,2),(82,41,17,7,2),(83,41,22,9,2),(84,42,27,10,2),(85,42,30,17,2),(86,42,32,18,2),(87,43,3,3,1),(88,43,9,5,1),(89,43,11,5,2),(90,44,36,12,1),(91,45,8,5,2),(92,46,15,7,2),(93,46,16,7,2),(94,47,37,12,2),(95,48,3,3,2),(96,48,4,3,1),(97,49,8,21,2),(98,49,9,21,1),(99,50,15,7,1),(100,50,17,7,1),(101,50,23,9,2),(102,51,3,3,2),(103,52,8,21,2),(104,52,37,20,2),(105,53,22,9,2),(106,53,23,9,1),(107,53,25,9,1),(108,54,35,12,2),(109,54,36,12,1),(110,55,8,21,2),(111,55,9,21,1),(112,56,37,12,1),(113,57,11,21,2),(114,57,37,20,1),(115,58,18,8,1),(116,58,24,9,2),(117,59,27,10,1),(118,59,28,10,2),(119,59,29,10,2),(120,60,23,9,2),(121,61,35,12,2),(122,61,37,12,2),(123,62,16,7,1),(124,62,21,9,1),(125,63,4,3,2),(126,63,5,3,2),(127,63,8,5,1),(128,64,27,10,2),(129,64,30,17,1),(130,64,32,18,2),(131,65,36,12,2),(132,65,37,12,1),(133,66,4,3,2),(134,66,5,3,1),(135,66,8,5,1),(136,67,34,11,1),(137,67,36,12,1),(138,67,37,12,2),(139,68,5,3,2),(140,68,8,5,2),(141,69,29,10,2),(142,70,8,21,2),(143,70,9,21,1),(144,70,37,20,1),(145,71,35,12,2),(146,71,36,12,2),(147,71,37,12,1),(148,72,8,21,2),(149,72,9,21,1),(150,72,11,21,1),(151,73,29,10,1),(152,73,32,18,1),(153,74,17,7,2),(154,75,27,10,1),(155,75,29,10,1),(156,75,30,17,2),(157,76,4,3,1),(158,76,8,5,1),(159,76,11,5,2),(160,77,34,11,2),(161,77,35,12,2),(162,77,37,12,2),(163,78,28,10,2),(164,78,29,10,2),(165,78,32,18,2),(166,79,11,21,2),(167,79,37,20,2),(168,80,3,3,2),(169,80,4,3,1),(170,80,11,5,1),(171,81,27,10,2),(172,81,29,10,2),(173,81,30,17,2),(174,82,5,3,1),(175,83,27,10,2),(176,83,30,17,1),(177,83,32,18,1),(178,84,16,7,1),(179,85,29,10,2),(180,85,30,17,1),(181,85,32,18,1),(182,86,35,12,2),(183,86,36,12,1),(184,86,37,12,2),(185,87,11,21,2),(186,87,37,20,1),(187,88,15,7,1),(188,88,23,9,2),(189,89,5,3,1),(190,90,17,7,1),(191,90,21,9,1),(192,90,23,9,1),(193,91,3,3,1),(194,91,4,3,1),(195,91,8,5,1),(196,92,29,10,1),(197,93,8,21,1),(198,94,32,18,2),(199,95,16,7,1),(200,95,22,9,2),(201,95,24,9,1),(202,96,34,11,2),(203,96,35,12,2),(204,96,36,12,2),(205,97,28,10,1),(206,97,32,18,2),(207,98,16,7,1),(208,98,24,9,2),(209,99,3,3,2),(210,99,8,5,2),(211,100,15,7,2),(212,100,22,9,2),(213,100,24,9,1),(214,101,34,11,2),(215,101,35,12,2),(216,101,37,12,1),(217,102,35,12,1),(218,102,37,12,2),(219,103,11,21,1),(220,103,37,20,2),(221,104,16,7,1),(222,104,17,7,2),(223,104,21,9,1),(224,105,8,21,2),(225,105,37,20,1),(226,106,32,18,1),(227,107,37,12,1),(228,108,37,20,2),(229,109,29,10,2),(230,109,32,18,1),(231,110,4,3,1),(232,110,9,5,2),(233,111,9,5,2),(234,111,11,5,2),(235,112,35,12,2),(236,112,36,12,2),(237,112,37,12,2),(238,113,32,18,2);
/*!40000 ALTER TABLE `borrow_request_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `borrow_requests`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=114 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `borrow_requests`
--

LOCK TABLES `borrow_requests` WRITE;
/*!40000 ALTER TABLE `borrow_requests` DISABLE KEYS */;
INSERT INTO `borrow_requests` VALUES (1,5,'2026-12-14 00:30:00','2026-12-14 10:00:00','practice','2026-12-12 18:10:26','handed_over','2026-12-12 18:10:26',4,'2026-12-12 18:10:56',NULL,3,'2026-12-14 01:00:00','2026-12-14 03:30:00'),(2,5,'2026-12-15 00:30:00','2026-12-15 10:00:00','practice','2026-12-12 18:10:35','rejected','2026-12-12 18:10:35',4,'2026-12-12 18:11:07','Trùng lịch thực hành của lớp khác',3,'2026-12-15 06:00:00','2026-12-15 08:30:00'),(3,5,'2026-12-13 01:00:00','2026-12-13 13:00:00','practice','2026-12-12 22:05:11','handed_over','2026-12-12 22:05:11',4,'2026-12-12 22:05:41',NULL,3,'2026-12-13 01:30:00','2026-12-13 04:00:00'),(4,7,'2026-12-16 02:00:00','2026-12-16 10:00:00','practice','2026-12-13 11:52:55','handed_over','2026-12-13 11:52:55',4,'2026-12-13 11:59:18',NULL,3,'2026-12-16 02:00:00','2026-12-16 04:00:00'),(5,9,'2026-12-15 00:00:00','2026-12-15 04:30:00','practice','2026-12-13 15:31:21','handed_over','2026-12-13 15:30:57',8,'2026-12-13 15:32:36',NULL,5,'2026-12-15 00:30:00','2026-12-15 04:00:00'),(6,9,'2026-12-15 00:00:00','2026-12-15 04:30:00','practice','2026-12-13 15:31:33','cancelled','2026-12-13 15:31:33',NULL,NULL,NULL,2,'2026-12-15 00:30:00','2026-12-15 04:00:00'),(7,10,'2026-12-16 05:45:00','2026-12-16 10:00:00','teaching','2026-12-13 15:35:08','approved','2026-12-13 15:35:08',8,'2026-12-13 15:36:57',NULL,5,'2026-12-16 06:00:00','2026-12-16 09:30:00'),(8,11,'2026-12-16 05:30:00','2026-12-16 10:00:00','practice','2026-12-13 15:36:02','rejected','2026-12-13 15:36:02',8,'2026-12-13 15:37:19','Tủ máy chiếu đã giao hết cho buổi dạy cùng giờ. Em đăng ký lại 2 máy ở Kệ Dự phòng nhé.',5,'2026-12-16 06:00:00','2026-12-16 09:30:00'),(9,11,'2026-12-16 05:30:00','2026-12-16 10:00:00','practice','2026-12-13 15:37:52','handed_over','2026-12-13 15:37:52',8,'2026-12-14 10:40:46',NULL,5,'2026-12-16 06:00:00','2026-12-16 09:30:00'),(10,11,'2026-12-15 00:00:00','2026-12-15 04:30:00','teaching','2026-12-14 16:53:41','handed_over','2026-12-14 16:53:41',8,'2026-12-14 16:54:12',NULL,7,'2026-12-15 00:00:00','2026-12-15 04:30:00'),(11,11,'2026-12-16 00:00:00','2026-12-16 04:30:00','teaching','2026-12-14 18:54:54','handed_over','2026-12-14 18:54:54',8,'2026-12-14 18:55:12',NULL,7,'2026-12-16 00:00:00','2026-12-16 04:30:00'),(22,7,'2026-12-28 08:00:00','2026-12-28 10:30:00','teaching','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,5,'2026-12-28 08:30:00','2026-12-28 10:00:00'),(23,11,'2026-12-28 05:30:00','2026-12-28 09:00:00','practice','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,3,'2026-12-28 06:00:00','2026-12-28 08:30:00'),(24,9,'2026-12-29 08:00:00','2026-12-29 10:30:00','practice','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,2,'2026-12-29 08:30:00','2026-12-29 10:00:00'),(25,5,'2026-12-29 05:30:00','2026-12-29 09:00:00','practice','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,3,'2026-12-29 06:00:00','2026-12-29 08:30:00'),(26,11,'2026-12-30 05:30:00','2026-12-30 09:00:00','practice','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,3,'2026-12-30 06:00:00','2026-12-30 08:30:00'),(27,9,'2026-12-30 02:00:00','2026-12-30 05:00:00','teaching','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,2,'2026-12-30 02:30:00','2026-12-30 04:30:00'),(28,7,'2026-12-31 00:00:00','2026-12-31 03:30:00','teaching','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,4,'2026-12-31 00:30:00','2026-12-31 03:00:00'),(29,11,'2026-12-31 02:00:00','2026-12-31 05:00:00','practice','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,5,'2026-12-31 02:30:00','2026-12-31 04:30:00'),(30,10,'2027-01-02 02:00:00','2027-01-02 05:00:00','teaching','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,6,'2027-01-02 02:30:00','2027-01-02 04:30:00'),(31,11,'2027-01-04 08:00:00','2027-01-04 10:30:00','practice','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,2,'2027-01-04 08:30:00','2027-01-04 10:00:00'),(32,9,'2027-01-04 00:00:00','2027-01-04 03:30:00','practice','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,6,'2027-01-04 00:30:00','2027-01-04 03:00:00'),(33,7,'2027-01-04 05:30:00','2027-01-04 09:00:00','teaching','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,4,'2027-01-04 06:00:00','2027-01-04 08:30:00'),(34,10,'2027-01-05 02:00:00','2027-01-05 05:00:00','practice','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,5,'2027-01-05 02:30:00','2027-01-05 04:30:00'),(35,7,'2027-01-05 00:00:00','2027-01-05 03:30:00','practice','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,4,'2027-01-05 00:30:00','2027-01-05 03:00:00'),(36,11,'2027-01-06 02:00:00','2027-01-06 05:00:00','practice','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,5,'2027-01-06 02:30:00','2027-01-06 04:30:00'),(37,5,'2027-01-06 08:00:00','2027-01-06 10:30:00','teaching','2026-12-22 16:03:42','approved','2026-12-22 16:03:42',2,'2026-12-22 16:03:42',NULL,2,'2027-01-06 08:30:00','2027-01-06 10:00:00'),(38,7,'2027-01-07 05:30:00','2027-01-07 09:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,3,'2027-01-07 06:00:00','2027-01-07 08:30:00'),(39,10,'2027-01-07 00:00:00','2027-01-07 03:30:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,4,'2027-01-07 00:30:00','2027-01-07 03:00:00'),(40,11,'2027-01-07 02:00:00','2027-01-07 05:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,6,'2027-01-07 02:30:00','2027-01-07 04:30:00'),(41,5,'2027-01-08 08:00:00','2027-01-08 10:30:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,3,'2027-01-08 08:30:00','2027-01-08 10:00:00'),(42,10,'2027-01-08 00:00:00','2027-01-08 03:30:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,6,'2027-01-08 00:30:00','2027-01-08 03:00:00'),(43,7,'2027-01-09 08:00:00','2027-01-09 10:30:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,2,'2027-01-09 08:30:00','2027-01-09 10:00:00'),(44,11,'2027-01-09 05:30:00','2027-01-09 09:00:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,4,'2027-01-09 06:00:00','2027-01-09 08:30:00'),(45,9,'2027-01-11 05:30:00','2027-01-11 09:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,2,'2027-01-11 06:00:00','2027-01-11 08:30:00'),(46,11,'2027-01-11 02:00:00','2027-01-11 05:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,3,'2027-01-11 02:30:00','2027-01-11 04:30:00'),(47,10,'2027-01-11 08:00:00','2027-01-11 10:30:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,4,'2027-01-11 08:30:00','2027-01-11 10:00:00'),(48,5,'2027-01-12 05:30:00','2027-01-12 09:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,2,'2027-01-12 06:00:00','2027-01-12 08:30:00'),(49,11,'2027-01-12 08:00:00','2027-01-12 10:30:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,5,'2027-01-12 08:30:00','2027-01-12 10:00:00'),(50,7,'2027-01-12 02:00:00','2027-01-12 05:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,3,'2027-01-12 02:30:00','2027-01-12 04:30:00'),(51,10,'2027-01-13 05:30:00','2027-01-13 09:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,2,'2027-01-13 06:00:00','2027-01-13 08:30:00'),(52,5,'2027-01-13 08:00:00','2027-01-13 10:30:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,5,'2027-01-13 08:30:00','2027-01-13 10:00:00'),(53,7,'2027-01-13 02:00:00','2027-01-13 05:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,3,'2027-01-13 02:30:00','2027-01-13 04:30:00'),(54,7,'2027-01-14 08:00:00','2027-01-14 10:30:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,4,'2027-01-14 08:30:00','2027-01-14 10:00:00'),(55,10,'2027-01-14 02:00:00','2027-01-14 05:00:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,5,'2027-01-14 02:30:00','2027-01-14 04:30:00'),(56,5,'2027-01-15 05:30:00','2027-01-15 09:00:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,4,'2027-01-15 06:00:00','2027-01-15 08:30:00'),(57,9,'2027-01-15 00:00:00','2027-01-15 03:30:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,5,'2027-01-15 00:30:00','2027-01-15 03:00:00'),(58,10,'2027-01-15 02:00:00','2027-01-15 05:00:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,3,'2027-01-15 02:30:00','2027-01-15 04:30:00'),(59,9,'2027-01-16 02:00:00','2027-01-16 05:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,6,'2027-01-16 02:30:00','2027-01-16 04:30:00'),(60,11,'2027-01-16 05:30:00','2027-01-16 09:00:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,3,'2027-01-16 06:00:00','2027-01-16 08:30:00'),(61,10,'2027-01-18 05:30:00','2027-01-18 09:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,4,'2027-01-18 06:00:00','2027-01-18 08:30:00'),(62,11,'2027-01-18 02:00:00','2027-01-18 05:00:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,3,'2027-01-18 02:30:00','2027-01-18 04:30:00'),(63,9,'2027-01-18 00:00:00','2027-01-18 03:30:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,2,'2027-01-18 00:30:00','2027-01-18 03:00:00'),(64,9,'2027-01-19 02:00:00','2027-01-19 05:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,6,'2027-01-19 02:30:00','2027-01-19 04:30:00'),(65,10,'2027-01-19 00:00:00','2027-01-19 03:30:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,4,'2027-01-19 00:30:00','2027-01-19 03:00:00'),(66,11,'2027-01-19 05:30:00','2027-01-19 09:00:00','practice','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,2,'2027-01-19 06:00:00','2027-01-19 08:30:00'),(67,11,'2027-01-20 05:30:00','2027-01-20 09:00:00','teaching','2026-12-22 16:03:43','approved','2026-12-22 16:03:43',2,'2026-12-22 16:03:43',NULL,4,'2027-01-20 06:00:00','2027-01-20 08:30:00'),(68,10,'2027-01-20 02:00:00','2027-01-20 05:00:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,2,'2027-01-20 02:30:00','2027-01-20 04:30:00'),(69,5,'2027-01-21 02:00:00','2027-01-21 05:00:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,6,'2027-01-21 02:30:00','2027-01-21 04:30:00'),(70,7,'2027-01-21 08:00:00','2027-01-21 10:30:00','practice','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,5,'2027-01-21 08:30:00','2027-01-21 10:00:00'),(71,11,'2027-01-21 00:00:00','2027-01-21 03:30:00','practice','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,4,'2027-01-21 00:30:00','2027-01-21 03:00:00'),(72,10,'2027-01-22 08:00:00','2027-01-22 10:30:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,5,'2027-01-22 08:30:00','2027-01-22 10:00:00'),(73,11,'2027-01-22 02:00:00','2027-01-22 05:00:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,6,'2027-01-22 02:30:00','2027-01-22 04:30:00'),(74,5,'2027-01-22 00:00:00','2027-01-22 03:30:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,3,'2027-01-22 00:30:00','2027-01-22 03:00:00'),(75,5,'2027-01-23 05:30:00','2027-01-23 09:00:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,6,'2027-01-23 06:00:00','2027-01-23 08:30:00'),(76,10,'2027-01-25 08:00:00','2027-01-25 10:30:00','practice','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,2,'2027-01-25 08:30:00','2027-01-25 10:00:00'),(77,9,'2027-01-25 00:00:00','2027-01-25 03:30:00','practice','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,4,'2027-01-25 00:30:00','2027-01-25 03:00:00'),(78,11,'2027-01-25 05:30:00','2027-01-25 09:00:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,6,'2027-01-25 06:00:00','2027-01-25 08:30:00'),(79,11,'2027-01-26 00:00:00','2027-01-26 03:30:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,5,'2027-01-26 00:30:00','2027-01-26 03:00:00'),(80,9,'2027-01-26 05:30:00','2027-01-26 09:00:00','practice','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,2,'2027-01-26 06:00:00','2027-01-26 08:30:00'),(81,5,'2027-01-26 08:00:00','2027-01-26 10:30:00','practice','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,6,'2027-01-26 08:30:00','2027-01-26 10:00:00'),(82,5,'2027-01-27 02:00:00','2027-01-27 05:00:00','practice','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,2,'2027-01-27 02:30:00','2027-01-27 04:30:00'),(83,10,'2027-01-27 08:00:00','2027-01-27 10:30:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,6,'2027-01-27 08:30:00','2027-01-27 10:00:00'),(84,11,'2027-01-27 05:30:00','2027-01-27 09:00:00','practice','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,3,'2027-01-27 06:00:00','2027-01-27 08:30:00'),(85,9,'2027-01-28 00:00:00','2027-01-28 03:30:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,6,'2027-01-28 00:30:00','2027-01-28 03:00:00'),(86,10,'2027-01-28 08:00:00','2027-01-28 10:30:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,4,'2027-01-28 08:30:00','2027-01-28 10:00:00'),(87,5,'2027-01-29 02:00:00','2027-01-29 05:00:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,5,'2027-01-29 02:30:00','2027-01-29 04:30:00'),(88,10,'2027-01-29 05:30:00','2027-01-29 09:00:00','practice','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,3,'2027-01-29 06:00:00','2027-01-29 08:30:00'),(89,7,'2027-01-29 00:00:00','2027-01-29 03:30:00','practice','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,2,'2027-01-29 00:30:00','2027-01-29 03:00:00'),(90,5,'2027-01-30 05:30:00','2027-01-30 09:00:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,3,'2027-01-30 06:00:00','2027-01-30 08:30:00'),(91,7,'2027-02-01 05:30:00','2027-02-01 09:00:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,2,'2027-02-01 06:00:00','2027-02-01 08:30:00'),(92,11,'2027-02-01 08:00:00','2027-02-01 10:30:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,6,'2027-02-01 08:30:00','2027-02-01 10:00:00'),(93,10,'2027-02-01 02:00:00','2027-02-01 05:00:00','practice','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,5,'2027-02-01 02:30:00','2027-02-01 04:30:00'),(94,5,'2027-02-02 02:00:00','2027-02-02 05:00:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,6,'2027-02-02 02:30:00','2027-02-02 04:30:00'),(95,9,'2027-02-02 00:00:00','2027-02-02 03:30:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,3,'2027-02-02 00:30:00','2027-02-02 03:00:00'),(96,11,'2027-02-02 05:30:00','2027-02-02 09:00:00','teaching','2026-12-22 16:03:44','approved','2026-12-22 16:03:44',2,'2026-12-22 16:03:44',NULL,4,'2027-02-02 06:00:00','2027-02-02 08:30:00'),(97,9,'2027-02-03 05:30:00','2027-02-03 09:00:00','teaching','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,6,'2027-02-03 06:00:00','2027-02-03 08:30:00'),(98,7,'2027-02-03 08:00:00','2027-02-03 10:30:00','teaching','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,3,'2027-02-03 08:30:00','2027-02-03 10:00:00'),(99,5,'2027-02-04 02:00:00','2027-02-04 05:00:00','teaching','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,2,'2027-02-04 02:30:00','2027-02-04 04:30:00'),(100,9,'2027-02-04 08:00:00','2027-02-04 10:30:00','teaching','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,3,'2027-02-04 08:30:00','2027-02-04 10:00:00'),(101,7,'2027-02-04 00:00:00','2027-02-04 03:30:00','teaching','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,4,'2027-02-04 00:30:00','2027-02-04 03:00:00'),(102,9,'2027-02-05 00:00:00','2027-02-05 03:30:00','teaching','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,4,'2027-02-05 00:30:00','2027-02-05 03:00:00'),(103,10,'2027-02-05 02:00:00','2027-02-05 05:00:00','practice','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,5,'2027-02-05 02:30:00','2027-02-05 04:30:00'),(104,5,'2027-02-05 05:30:00','2027-02-05 09:00:00','practice','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,3,'2027-02-05 06:00:00','2027-02-05 08:30:00'),(105,5,'2027-02-06 08:00:00','2027-02-06 10:30:00','practice','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,5,'2027-02-06 08:30:00','2027-02-06 10:00:00'),(106,11,'2027-02-08 02:00:00','2027-02-08 05:00:00','teaching','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,6,'2027-02-08 02:30:00','2027-02-08 04:30:00'),(107,9,'2027-02-08 05:30:00','2027-02-08 09:00:00','teaching','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,4,'2027-02-08 06:00:00','2027-02-08 08:30:00'),(108,5,'2027-02-08 08:00:00','2027-02-08 10:30:00','practice','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,5,'2027-02-08 08:30:00','2027-02-08 10:00:00'),(109,7,'2027-02-09 08:00:00','2027-02-09 10:30:00','teaching','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,6,'2027-02-09 08:30:00','2027-02-09 10:00:00'),(110,10,'2027-02-09 02:00:00','2027-02-09 05:00:00','teaching','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,2,'2027-02-09 02:30:00','2027-02-09 04:30:00'),(111,10,'2027-02-10 02:00:00','2027-02-10 05:00:00','practice','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,2,'2027-02-10 02:30:00','2027-02-10 04:30:00'),(112,11,'2027-02-10 08:00:00','2027-02-10 10:30:00','practice','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,4,'2027-02-10 08:30:00','2027-02-10 10:00:00'),(113,9,'2027-02-10 00:00:00','2027-02-10 03:30:00','teaching','2026-12-22 16:03:45','approved','2026-12-22 16:03:45',2,'2026-12-22 16:03:45',NULL,6,'2027-02-10 00:30:00','2027-02-10 03:00:00');
/*!40000 ALTER TABLE `borrow_requests` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `damage_reports`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `damage_reports`
--

LOCK TABLES `damage_reports` WRITE;
/*!40000 ALTER TABLE `damage_reports` DISABLE KEYS */;
INSERT INTO `damage_reports` VALUES (1,15,1,84,NULL,1,4,'Cổng USB lỏng, không nạp được chương trình','closed','2026-12-12 22:05:34'),(2,45,1,86,NULL,3,8,'Cổng HDMI không lên hình, đã thử 2 máy','closed','2026-12-13 15:33:27'),(3,41,1,88,NULL,5,8,'Không lên nguồn khi bật.','closed','2026-12-14 10:41:28');
/*!40000 ALTER TABLE `damage_reports` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `email_otps`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `email_otps` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `purpose` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `code_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `verified_at` datetime DEFAULT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `email_otps_email_purpose_created_at_index` (`email`,`purpose`,`created_at`),
  CONSTRAINT `chk_email_otps_purpose` CHECK ((`purpose` in (_utf8mb4'register',_utf8mb4'password_reset',_utf8mb4'password_change')))
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `email_otps`
--

LOCK TABLES `email_otps` WRITE;
/*!40000 ALTER TABLE `email_otps` DISABLE KEYS */;
INSERT INTO `email_otps` VALUES (1,'accbancsgolegit@gmail.com','register','9f04eaaf48c7d08be690e0dd5220faa985610c45542ce627bb6370af2fb30be8','2026-12-12 18:14:47',1,'2026-12-12 18:10:06','2026-12-12 18:10:06','2026-12-12 18:09:47'),(2,'dhsv00000003@gmail.com','register','ee7415e47908fa52fc449518efc33d6619aad9a973edbc7476f6ec6c82d2afae','2026-12-13 11:56:33',2,'2026-12-13 11:52:01','2026-12-13 11:52:01','2026-12-13 11:51:33'),(3,'dhsv00000004@gmail.com','register','8de7cb0be7844182b19c4a7ebd29764334fee7934020d6286a51284997c0c2ea','2026-12-13 15:34:34',1,'2026-12-13 15:29:50','2026-12-13 15:29:50','2026-12-13 15:29:34'),(4,'dhgv0000002@gmail.com','register','8e16d9ca52137ce75f09eac148b84cc3149fa45a201e0bfbaf70ca21183afebd','2026-12-13 15:39:33',1,'2026-12-13 15:34:46','2026-12-13 15:34:47','2026-12-13 15:34:33'),(5,'dhsv00000005@gmail.com','register','a328750ca6730e103bd517d1fc762e956b8d9a75d9f6e3e5549fa3ec70dc07be','2026-12-13 15:40:33',2,'2026-12-13 15:35:49','2026-12-13 15:35:49','2026-12-13 15:35:33');
/*!40000 ALTER TABLE `email_otps` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_categories`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `equipment_categories` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `equipment_categories_name_unique` (`name`),
  CONSTRAINT `chk_equipment_categories_is_active` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_categories`
--

LOCK TABLES `equipment_categories` WRITE;
/*!40000 ALTER TABLE `equipment_categories` DISABLE KEYS */;
INSERT INTO `equipment_categories` VALUES (1,'Thiết bị âm thanh',1),(2,'Phụ kiện kết nối',1),(3,'Thiết bị mạng',1),(4,'Cáp & Phụ kiện kết nối',1),(5,'Thiết bị đo kiểm & Hàn',1),(6,'Vi điều khiển & IoT',1),(7,'Cảm biến & Module IoT',1),(8,'Phần cứng máy tính',1),(9,'Trình chiếu & Âm thanh',1);
/*!40000 ALTER TABLE `equipment_categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `equipment_types`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=53 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `equipment_types`
--

LOCK TABLES `equipment_types` WRITE;
/*!40000 ALTER TABLE `equipment_types` DISABLE KEYS */;
INSERT INTO `equipment_types` VALUES (1,'TB-L001','Micro không dây cầm tay',1,NULL,'TB-L001',1),(2,'TB-L002','Đầu chuyển USB-C sang USB-A',2,NULL,'TB-L002',1),(3,'TB-L003','Bộ định tuyến Cisco ISR 1100',3,'4 cổng GE WAN/LAN, hỗ trợ OSPF, BGP, NAT và VPN IPsec phục vụ bài thực hành định tuyến.','TB-L003',1),(4,'TB-L004','Switch Cisco Catalyst 2960-X 24 cổng',3,'24 cổng Gigabit Ethernet, 4 khe SFP uplink 1G, hỗ trợ VLAN 802.1Q, STP và Port Security.','TB-L004',1),(5,'TB-L005','Switch MikroTik CSS326 PoE 8 cổng',3,'8 cổng Gigabit PoE Out 802.3af/at, 2 khe SFP+, nguồn DC 24V/48V kèm adapter.','TB-L005',1),(6,'TB-L006','Thiết bị phát Wi-Fi Aruba Instant On AP22',3,'Chuẩn Wi-Fi 6 (802.11ax) Dual-band 2x2 MIMO, cấp nguồn PoE 802.3af hoặc DC 12V.','TB-L006',1),(7,'TB-L007','Thiết bị tường lửa FortiGate 40F',3,'5 cổng GE RJ45 (1 WAN, 4 internal), thực hành Firewall Policy, IPSec và NAT.','TB-L007',1),(8,'TB-L008','Bộ chuyển đổi USB sang RJ45 Gigabit',3,'Chuẩn USB 3.0 Type-A/C sang LAN 1000Mbps, tương thích Windows, macOS và Linux.','TB-L008',1),(9,'TB-L009','Cáp console Cisco USB to RJ45 1.8m',3,'Chip FTDI FT232RL ổn định trên Windows 11/Linux, dùng cấu hình router và switch qua CLI.','TB-L009',1),(10,'TB-L010','Module quang SFP 1.25G Multimode LC',3,'Bước sóng 850nm, khoảng cách tối đa 550m trên cáp quang OM2/OM3, đầu nối Dual LC.','TB-L010',1),(11,'TB-L011','Dây nhảy mạng Cat6 bấm sẵn 2m',4,'Cáp đồng nguyên chất 24AWG chuẩn T568B, đầu bấm RJ45 mạ vàng, hỗ trợ băng thông 1Gbps.','TB-L011',1),(12,'TB-L012','Máy kiểm tra dây mạng Fluke MicroScanner2',5,'Kiểm tra thông mạch, chéo cặp, đo chiều dài cáp UTP/STP và phát hiện nguồn PoE.','TB-L012',1),(13,'TB-L013','Kìm bấm cáp mạng đa năng RJ45/RJ11',5,'Bấm đầu RJ45 Cat5e/Cat6 xuyên thấu và thường, tích hợp lưỡi tuốt và cắt cáp.','TB-L013',1),(14,'TB-L014','Bộ phát và dò tín hiệu cáp mạng NF-8108M',5,'Dò dây trong bó cáp, kiểm tra thứ tự 8 sợi mạng và xác định cổng switch nhấp nháy.','TB-L014',1),(15,'TB-L015','Bo mạch Arduino Uno R3 DIP + Cáp USB',6,'Vi điều khiển ATmega328P, 14 chân Digital I/O, 6 chân Analog, kèm cáp USB Type-B.','TB-L015',1),(16,'TB-L016','Bo mạch ESP32-WROOM-32 DevKit v1',6,'Wi-Fi 2.4GHz + Bluetooth BLE, dual-core 240MHz, cổng nạp MicroUSB CP2102 30 chân.','TB-L016',1),(17,'TB-L017','Bo mạch STM32F103C8T6 Blue Pill + ST-Link V2',6,'ARM Cortex-M3 72MHz, 64KB Flash, kèm mạch nạp USB ST-Link V2 và 4 dây cắm cái-cái.','TB-L017',1),(18,'TB-L018','Kit Raspberry Pi 4 Model B 4GB',6,'CPU ARM Cortex-A72 4 nhân, RAM 4GB LPDDR4, kèm vỏ tản nhiệt, thẻ nhớ 32GB và nguồn USB-C 5V/3A.','TB-L018',1),(19,'TB-L019','Bộ kit NVIDIA Jetson Nano Developer 4GB',6,'GPU 128-core Maxwell phục vụ bài toán thị giác máy tính biên, kèm nguồn DC 5V/4A và quạt tản.','TB-L019',1),(20,'TB-L020','Camera Raspberry Pi Module V2 8MP',6,'Cảm biến Sony IMX219 8MP, kèm cáp FFC 15cm kết nối cổng CSI cho Raspberry Pi và Jetson.','TB-L020',1),(21,'TB-L021','Màn hình OLED 0.96 inch I2C 128x64',7,'Giao tiếp I2C 4 chân (VCC, GND, SCL, SDA), điện áp 3.3V–5V, chip điều khiển SSD1306.','TB-L021',1),(22,'TB-L022','Cảm biến nhiệt độ độ ẩm DHT22 (AM2302)',7,'Dải đo -40 đến 80°C sai số ±0.5°C, độ ẩm 0–100% RH, đã hàn điện trở kéo lên trên PCB.','TB-L022',1),(23,'TB-L023','Cảm biến khoảng cách siêu âm HC-SR04',7,'Dải đo 2cm đến 400cm, điện áp hoạt động 5V DC, góc quét hiệu dụng 15 độ.','TB-L023',1),(24,'TB-L024','Module đọc thẻ RFID RC522 13.56MHz',7,'Giao tiếp SPI 3.3V, kèm 1 thẻ trắng Mifare và 1 móc khóa RFID phục vụ bài kiểm soát vào ra.','TB-L024',1),(25,'TB-L025','Module Relay 4 kênh 5V kích mức thấp có opto',7,'4 relay 10A/250VAC cách ly quang PC817, ngõ vào tương thích Arduino, ESP32 và PLC mini.','TB-L025',1),(26,'TB-L026','Bộ hộp linh kiện Breadboard 830 lỗ + Dây cắm',7,'1 test board MB-102 830 điểm cùng 65 dây cắm đực-đực, 40 dây đực-cái và nguồn breadboard 3.3V/5V.','TB-L026',1),(27,'TB-L027','Bộ nguồn DC điều chỉnh tuyến tính 0-30V 5A',5,'Hiển thị LED kép dòng và áp, chế độ bảo vệ quá dòng CC/CV, kèm cặp dây kẹp cá sấu.','TB-L027',1),(28,'TB-L028','Máy phân tích logic USB 8 kênh 24MHz',5,'Giải mã giao thức UART, I2C, SPI, CAN qua phần mềm PulseView/Saleae, kèm bộ kẹp test.','TB-L028',1),(29,'TB-L029','Đồng hồ vạn năng số Fluke 101',5,'Đo điện áp AC/DC đến 600V, điện trở, tụ điện, tần số và thông mạch, tự động chọn thang đo.','TB-L029',1),(30,'TB-L030','Máy hiện sóng số Rigol DS1102Z-E 100MHz',5,'2 kênh Analog băng thông 100MHz, tốc độ lấy mẫu 1GSa/s, màn hình LCD 7 inch kèm 2 que đo.','TB-L030',1),(31,'TB-L031','Máy phát xung hàm Uni-T UTG932E 30MHz',5,'2 kênh độc lập phát sóng sin, vuông, tam giác, xung PWM; tần số lấy mẫu 200MSa/s.','TB-L031',1),(32,'TB-L032','Trạm hàn điều chỉnh nhiệt Hakko FX-888D',5,'Công suất 70W, điều chỉnh nhiệt 200°C–480°C hiển thị số, kèm gác mỏ hàn và bọt biển vệ sinh mũi.','TB-L032',1),(33,'TB-L033','Bo mạch thực hành FPGA Xilinx Basys 3',6,'Chip Artix-7 XC7A35T, 16 công tắc gạt, 16 LED đơn, 4 LED 7 đoạn, cổng VGA và USB-JTAG.','TB-L033',1),(34,'TB-L034','Kit thanh RAM DDR4 8GB Bus 3200MHz Desktop',8,'Chuẩn UDIMM 288-pin dùng cho bài thực hành lắp ráp PC, kiểm tra POST và nâng cấp phần cứng.','TB-L034',1),(35,'TB-L035','Ổ cứng SSD SATA 2.5 inch 240GB thực hành',8,'Chuẩn SATA III 6Gb/s chứa phân vùng cài đặt Windows/Ubuntu cho môn Hệ điều hành.','TB-L035',1),(36,'TB-L036','Hộp đựng ổ cứng gắn ngoài ORICO USB 3.0 SATA',8,'Hỗ trợ ổ 2.5 inch SATA I/II/III chuẩn UASP, kèm cáp USB-A sang Micro-B 3.0.','TB-L036',1),(37,'TB-L037','USB cài đặt hệ điều hành Sandisk 32GB USB 3.2',8,'Đã tạo sẵn đa phân vùng boot Ventoy (Ubuntu LTS, Windows PE, MemTest86+).','TB-L037',1),(38,'TB-L038','Bộ tua vít chính xác 48 chi tiết từ tính',8,'Đầu vít hợp kim S2 chuẩn PH, Torx, Hex dùng tháo lắp laptop, mainboard và thiết bị nhúng.','TB-L038',1),(39,'TB-L039','Thiết bị kiểm tra nguồn máy tính ATX Digital',8,'Đo điện áp các đường +3.3V, +5V, +12V, -12V và tín hiệu PG với màn hình LCD và còi báo.','TB-L039',1),(40,'TB-L040','Keo tản nhiệt & Vòng tay chống tĩnh điện ESD',8,'Bộ dụng cụ bảo vệ tĩnh điện khi thao tác CPU/RAM kèm kẹp gắp linh kiện.','TB-L040',1),(41,'TB-L041','Máy chiếu di động Epson EB-E01 XGA 3300 Lumens',9,'Độ sáng 3300 ANSI Lumens, cổng HDMI và VGA, kèm điều khiển từ xa và túi chống sốc.','TB-L041',1),(42,'TB-L042','Bút trình chiếu Logitech R400 không dây',9,'Con trỏ laser đỏ, đầu thu USB 2.4GHz phạm vi 15m, dùng 2 pin AAA.','TB-L042',1),(43,'TB-L043','Webcam Logitech C920e Full HD 1080p',9,'Độ phân giải 1080p@30fps, micro kép khử ồn, chân kẹp màn hình và ren gắn tripod.','TB-L043',1),(44,'TB-L044','Loa hội nghị Bluetooth & USB Jabra Speak 510',9,'Micro thu âm 360 độ kết nối USB/Bluetooth cho phòng họp nhóm và bảo vệ đồ án trực tuyến.','TB-L044',1),(45,'TB-L045','Bộ chia Hub USB-C 6 trong 1 (HDMI 4K, LAN, PD)',4,'1 cổng HDMI 4K@30Hz, 1 LAN Gigabit, 2 USB-A 3.0, khe thẻ SD/TF và cổng sạc PD 100W.','TB-L045',1),(46,'TB-L046','Cáp HDMI 2.0 bọc lưới chống nhiễu 3m',4,'Hỗ trợ 4K@60Hz và truyền âm thanh ARC, đầu bọc hợp kim nhôm dùng nối máy chiếu và màn hình.','TB-L046',1),(47,'TB-L047','Bộ chuyển đổi HDMI sang VGA kèm dây âm thanh',4,'Hỗ trợ độ phân giải tối đa 1920x1080@60Hz, có cổng âm thanh 3.5mm và nguồn phụ MicroUSB.','TB-L047',1),(48,'TB-L048','Ổ cắm điện kéo dài 6 lỗ có công tắc chống quá tải',4,'Dây dài 5m lõi đồng 1.5mm², công suất tối đa 2500W kèm CB tự ngắt.','TB-L048',1),(49,'TB-L049','Laptop Dell Latitude 5430 phục vụ kiểm thử thực hành',8,'Intel Core i5-1235U, RAM 16GB, SSD 512GB NVMe, cổng LAN RJ45 và HDMI tích hợp.','TB-L049',1),(50,'TB-L050','Bộ thu phát LoRa SX1278 433MHz + Anten SMA',7,'Khoảng cách truyền lý thuyết đến 3km, giao tiếp SPI 3.3V dùng cho bài tập mạng cảm biến không dây.','TB-L050',1),(51,'TB-L051','Switch Cisco Catalyst 2950 24 cổng (đời cũ)',3,'24 cổng Fast Ethernet 10/100Mbps, đã chuyển sang dòng Gigabit 2960-X.','TB-L051',0),(52,'TB-L052','Máy chiếu Panasonic PT-LB280 (ngừng cấp phát)',9,'Độ phân giải XGA 2800 Lumens, bóng đèn hết giờ sử dụng, giữ lại làm mẫu đối chiếu.','TB-L052',0);
/*!40000 ALTER TABLE `equipment_types` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `failed_jobs`
--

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

--
-- Dumping data for table `failed_jobs`
--

LOCK TABLES `failed_jobs` WRITE;
/*!40000 ALTER TABLE `failed_jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `failed_jobs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `handover_items`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `handover_items`
--

LOCK TABLES `handover_items` WRITE;
/*!40000 ALTER TABLE `handover_items` DISABLE KEYS */;
INSERT INTO `handover_items` VALUES (1,1,1,25,2,'Hoạt động bình thường, đủ cáp USB'),(2,2,3,46,1,'Đo bình thường, đủ que đo'),(3,3,4,27,2,'Hoạt động bình thường, đủ cáp USB'),(4,4,7,72,8,'Bình thường, đủ cáp'),(5,4,8,75,3,'Bình thường'),(6,5,13,65,2,'Hoạt động bình thường, đầy đủ phụ kiện'),(7,6,14,64,1,'Hoạt động bình thường, đầy đủ phụ kiện'),(8,7,15,64,1,'Hoạt động bình thường, đầy đủ phụ kiện');
/*!40000 ALTER TABLE `handover_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `handovers`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `handovers`
--

LOCK TABLES `handovers` WRITE;
/*!40000 ALTER TABLE `handovers` DISABLE KEYS */;
INSERT INTO `handovers` VALUES (1,1,4,5,'2026-12-12 18:11:24','handed_over'),(2,3,4,5,'2026-12-12 22:05:47','handed_over'),(3,4,4,7,'2026-12-13 11:59:48','handed_over'),(4,5,8,9,'2026-12-13 15:32:47','handed_over'),(5,9,8,11,'2026-12-14 10:41:02','handed_over'),(6,10,8,11,'2026-12-14 16:54:20','handed_over'),(7,11,8,11,'2026-12-14 18:55:20','handed_over');
/*!40000 ALTER TABLE `handovers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_items`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_items`
--

LOCK TABLES `inventory_items` WRITE;
/*!40000 ALTER TABLE `inventory_items` DISABLE KEYS */;
INSERT INTO `inventory_items` VALUES (1,1,1,'good',7,6,2,'2026-12-01 19:23:16','discrepancy',NULL,NULL),(2,1,2,'good',5,5,2,'2026-12-01 19:23:32','matched',NULL,NULL),(3,2,27,'good',8,8,4,'2026-12-12 23:08:31','matched',NULL,NULL),(4,2,28,'good',12,11,4,'2026-12-12 23:08:32','discrepancy',NULL,NULL),(5,2,29,'good',9,9,4,'2026-12-12 23:08:33','matched',NULL,NULL),(6,2,30,'good',2,2,4,'2026-12-12 23:08:33','matched',NULL,NULL);
/*!40000 ALTER TABLE `inventory_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `inventory_sessions`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `inventory_sessions`
--

LOCK TABLES `inventory_sessions` WRITE;
/*!40000 ALTER TABLE `inventory_sessions` DISABLE KEYS */;
INSERT INTO `inventory_sessions` VALUES (1,1,2,'2026-12-01 19:22:15','2026-12-01 19:23:34','closed'),(2,10,4,'2026-12-12 23:08:25','2026-12-12 23:08:38','closed');
/*!40000 ALTER TABLE `inventory_sessions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `jobs`
--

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

--
-- Dumping data for table `jobs`
--

LOCK TABLES `jobs` WRITE;
/*!40000 ALTER TABLE `jobs` DISABLE KEYS */;
/*!40000 ALTER TABLE `jobs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `locations`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `locations`
--

LOCK TABLES `locations` WRITE;
/*!40000 ALTER TABLE `locations` DISABLE KEYS */;
INSERT INTO `locations` VALUES (1,1,'TU-A','Tủ A',1),(2,1,'TU-B','Tủ B',1),(3,2,'TU-A1','Tủ Rack Switch & Router',1),(4,2,'TU-A2','Tủ Access Point & Tường lửa',1),(5,2,'TU-A3','Tủ Dây nhảy & Module quang',1),(6,2,'KE-A4','Kệ Dụng cụ bấm cáp & Đo mạng',1),(7,3,'TU-B1','Tủ Kit Arduino & ESP32',1),(8,3,'TU-B2','Tủ Kit Raspberry Pi & AI Edge',1),(9,3,'TU-B3','Tủ Cảm biến & Cơ cấu chấp hành',1),(10,3,'TU-B4','Tủ Nguồn DC & Dao động ký mini',1),(11,4,'TU-C1','Tủ Linh kiện Thử nghiệm PC',1),(12,4,'TU-C2','Tủ Thiết bị Lưu trữ & Box SSD',1),(13,4,'TU-C3','Tủ Bộ công cụ Tháo lắp & Test nguồn',1),(14,5,'TU-D1','Tủ Máy chiếu & Bộ trình chiếu',1),(15,5,'TU-D2','Tủ Âm thanh & Ghi hình',1),(16,5,'TU-D3','Tủ Phụ kiện Laptop & Màn hình',1),(17,6,'TU-E1','Tủ Máy phát xung & Hiện sóng',1),(18,6,'TU-E2','Tủ Đồng hồ đo & Trạm hàn',1),(19,6,'TU-E3','Tủ Bo mạch Thực hành Tín hiệu số',1),(20,7,'KE-K1','Kệ Thiết bị Dự phòng Cấp phát',1),(21,7,'KE-K2','Kệ Cáp kết nối & Hub mở rộng',1),(22,7,'TU-K3','Tủ Thiết bị Dự trữ Linh kiện',1);
/*!40000 ALTER TABLE `locations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `loss_cases`
--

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

--
-- Dumping data for table `loss_cases`
--

LOCK TABLES `loss_cases` WRITE;
/*!40000 ALTER TABLE `loss_cases` DISABLE KEYS */;
/*!40000 ALTER TABLE `loss_cases` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `maintenance_jobs`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `maintenance_jobs`
--

LOCK TABLES `maintenance_jobs` WRITE;
/*!40000 ALTER TABLE `maintenance_jobs` DISABLE KEYS */;
INSERT INTO `maintenance_jobs` VALUES (1,1,15,84,1,4,'2026-12-14 02:00:00','2026-12-12 23:07:53','2026-12-12 23:08:08','accepted',1,0,0,50000.00),(2,2,45,86,1,8,'2026-12-14 02:00:00','2026-12-13 15:33:58','2026-12-13 15:34:07','accepted',1,0,0,50000.00),(3,3,41,88,1,8,'2026-12-14 11:00:00','2026-12-14 10:41:56','2026-12-14 10:42:04','accepted',1,0,0,NULL);
/*!40000 ALTER TABLE `maintenance_jobs` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `migrations`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `migrations`
--

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'2026_11_26_000001_create_foundation_tables',1),(2,'2026_11_26_000002_create_equipment_and_stock_tables',1),(3,'2026_11_26_000003_create_borrowing_and_return_tables',1),(4,'2026_11_26_000004_create_maintenance_tables',1),(5,'2026_11_26_000005_create_inventory_and_audit_tables',1),(6,'2026_12_03_000001_add_email_to_users',2),(7,'2026_12_05_000001_create_registration_invitations_table',3),(8,'2026_12_05_000002_make_registration_activation_hash_nullable',4),(9,'2026_12_05_000003_add_usage_session_to_borrow_requests',5),(10,'2026_12_10_000001_create_email_otps_tables',6),(11,'2026_12_09_000001_add_list_page_indexes',7),(12,'2026_12_21_000001_create_borrow_reminders_table',8),(13,'2026_12_22_000001_create_equipment_categories_table',9),(14,'2026_12_22_000002_add_must_change_password_to_users',10),(15,'2026_12_22_000003_create_notifications_table',11),(16,'2026_12_22_000004_create_borrow_appeals_table',12),(17,'2026_12_28_000001_create_jobs_tables',13);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notifications`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=103 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notifications`
--

LOCK TABLES `notifications` WRITE;
/*!40000 ALTER TABLE `notifications` DISABLE KEYS */;
INSERT INTO `notifications` VALUES (11,7,'approved','Phiếu #22 đã được duyệt','Hẹn nhận lúc 28/12/2026 15:00','/muon-thiet-bi/phieu/22','borrow-approved-22','2026-12-23 11:36:48','2026-12-22 16:03:42'),(12,11,'approved','Phiếu #23 đã được duyệt','Hẹn nhận lúc 28/12/2026 12:30','/muon-thiet-bi/phieu/23','borrow-approved-23',NULL,'2026-12-22 16:03:42'),(13,9,'approved','Phiếu #24 đã được duyệt','Hẹn nhận lúc 29/12/2026 15:00','/muon-thiet-bi/phieu/24','borrow-approved-24',NULL,'2026-12-22 16:03:42'),(14,5,'approved','Phiếu #25 đã được duyệt','Hẹn nhận lúc 29/12/2026 12:30','/muon-thiet-bi/phieu/25','borrow-approved-25','2026-12-28 06:41:49','2026-12-22 16:03:42'),(15,11,'approved','Phiếu #26 đã được duyệt','Hẹn nhận lúc 30/12/2026 12:30','/muon-thiet-bi/phieu/26','borrow-approved-26',NULL,'2026-12-22 16:03:42'),(16,9,'approved','Phiếu #27 đã được duyệt','Hẹn nhận lúc 30/12/2026 09:00','/muon-thiet-bi/phieu/27','borrow-approved-27',NULL,'2026-12-22 16:03:42'),(17,7,'approved','Phiếu #28 đã được duyệt','Hẹn nhận lúc 31/12/2026 07:00','/muon-thiet-bi/phieu/28','borrow-approved-28','2026-12-23 11:36:48','2026-12-22 16:03:42'),(18,11,'approved','Phiếu #29 đã được duyệt','Hẹn nhận lúc 31/12/2026 09:00','/muon-thiet-bi/phieu/29','borrow-approved-29',NULL,'2026-12-22 16:03:42'),(19,10,'approved','Phiếu #30 đã được duyệt','Hẹn nhận lúc 02/01/2027 09:00','/muon-thiet-bi/phieu/30','borrow-approved-30',NULL,'2026-12-22 16:03:42'),(20,11,'approved','Phiếu #31 đã được duyệt','Hẹn nhận lúc 04/01/2027 15:00','/muon-thiet-bi/phieu/31','borrow-approved-31',NULL,'2026-12-22 16:03:42'),(21,9,'approved','Phiếu #32 đã được duyệt','Hẹn nhận lúc 04/01/2027 07:00','/muon-thiet-bi/phieu/32','borrow-approved-32',NULL,'2026-12-22 16:03:42'),(22,7,'approved','Phiếu #33 đã được duyệt','Hẹn nhận lúc 04/01/2027 12:30','/muon-thiet-bi/phieu/33','borrow-approved-33','2026-12-23 11:36:48','2026-12-22 16:03:42'),(23,10,'approved','Phiếu #34 đã được duyệt','Hẹn nhận lúc 05/01/2027 09:00','/muon-thiet-bi/phieu/34','borrow-approved-34',NULL,'2026-12-22 16:03:42'),(24,7,'approved','Phiếu #35 đã được duyệt','Hẹn nhận lúc 05/01/2027 07:00','/muon-thiet-bi/phieu/35','borrow-approved-35','2026-12-23 11:36:48','2026-12-22 16:03:42'),(25,11,'approved','Phiếu #36 đã được duyệt','Hẹn nhận lúc 06/01/2027 09:00','/muon-thiet-bi/phieu/36','borrow-approved-36',NULL,'2026-12-22 16:03:42'),(26,5,'approved','Phiếu #37 đã được duyệt','Hẹn nhận lúc 06/01/2027 15:00','/muon-thiet-bi/phieu/37','borrow-approved-37','2026-12-28 06:41:49','2026-12-22 16:03:42'),(27,7,'approved','Phiếu #38 đã được duyệt','Hẹn nhận lúc 07/01/2027 12:30','/muon-thiet-bi/phieu/38','borrow-approved-38','2026-12-23 11:36:48','2026-12-22 16:03:43'),(28,10,'approved','Phiếu #39 đã được duyệt','Hẹn nhận lúc 07/01/2027 07:00','/muon-thiet-bi/phieu/39','borrow-approved-39',NULL,'2026-12-22 16:03:43'),(29,11,'approved','Phiếu #40 đã được duyệt','Hẹn nhận lúc 07/01/2027 09:00','/muon-thiet-bi/phieu/40','borrow-approved-40',NULL,'2026-12-22 16:03:43'),(30,5,'approved','Phiếu #41 đã được duyệt','Hẹn nhận lúc 08/01/2027 15:00','/muon-thiet-bi/phieu/41','borrow-approved-41','2026-12-28 06:41:49','2026-12-22 16:03:43'),(31,10,'approved','Phiếu #42 đã được duyệt','Hẹn nhận lúc 08/01/2027 07:00','/muon-thiet-bi/phieu/42','borrow-approved-42',NULL,'2026-12-22 16:03:43'),(32,7,'approved','Phiếu #43 đã được duyệt','Hẹn nhận lúc 09/01/2027 15:00','/muon-thiet-bi/phieu/43','borrow-approved-43','2026-12-23 11:36:48','2026-12-22 16:03:43'),(33,11,'approved','Phiếu #44 đã được duyệt','Hẹn nhận lúc 09/01/2027 12:30','/muon-thiet-bi/phieu/44','borrow-approved-44',NULL,'2026-12-22 16:03:43'),(34,9,'approved','Phiếu #45 đã được duyệt','Hẹn nhận lúc 11/01/2027 12:30','/muon-thiet-bi/phieu/45','borrow-approved-45',NULL,'2026-12-22 16:03:43'),(35,11,'approved','Phiếu #46 đã được duyệt','Hẹn nhận lúc 11/01/2027 09:00','/muon-thiet-bi/phieu/46','borrow-approved-46',NULL,'2026-12-22 16:03:43'),(36,10,'approved','Phiếu #47 đã được duyệt','Hẹn nhận lúc 11/01/2027 15:00','/muon-thiet-bi/phieu/47','borrow-approved-47',NULL,'2026-12-22 16:03:43'),(37,5,'approved','Phiếu #48 đã được duyệt','Hẹn nhận lúc 12/01/2027 12:30','/muon-thiet-bi/phieu/48','borrow-approved-48','2026-12-28 06:41:49','2026-12-22 16:03:43'),(38,11,'approved','Phiếu #49 đã được duyệt','Hẹn nhận lúc 12/01/2027 15:00','/muon-thiet-bi/phieu/49','borrow-approved-49',NULL,'2026-12-22 16:03:43'),(39,7,'approved','Phiếu #50 đã được duyệt','Hẹn nhận lúc 12/01/2027 09:00','/muon-thiet-bi/phieu/50','borrow-approved-50','2026-12-23 11:36:48','2026-12-22 16:03:43'),(40,10,'approved','Phiếu #51 đã được duyệt','Hẹn nhận lúc 13/01/2027 12:30','/muon-thiet-bi/phieu/51','borrow-approved-51',NULL,'2026-12-22 16:03:43'),(41,5,'approved','Phiếu #52 đã được duyệt','Hẹn nhận lúc 13/01/2027 15:00','/muon-thiet-bi/phieu/52','borrow-approved-52','2026-12-28 06:41:49','2026-12-22 16:03:43'),(42,7,'approved','Phiếu #53 đã được duyệt','Hẹn nhận lúc 13/01/2027 09:00','/muon-thiet-bi/phieu/53','borrow-approved-53','2026-12-23 11:36:48','2026-12-22 16:03:43'),(43,7,'approved','Phiếu #54 đã được duyệt','Hẹn nhận lúc 14/01/2027 15:00','/muon-thiet-bi/phieu/54','borrow-approved-54','2026-12-23 11:36:48','2026-12-22 16:03:43'),(44,10,'approved','Phiếu #55 đã được duyệt','Hẹn nhận lúc 14/01/2027 09:00','/muon-thiet-bi/phieu/55','borrow-approved-55',NULL,'2026-12-22 16:03:43'),(45,5,'approved','Phiếu #56 đã được duyệt','Hẹn nhận lúc 15/01/2027 12:30','/muon-thiet-bi/phieu/56','borrow-approved-56','2026-12-28 06:41:49','2026-12-22 16:03:43'),(46,9,'approved','Phiếu #57 đã được duyệt','Hẹn nhận lúc 15/01/2027 07:00','/muon-thiet-bi/phieu/57','borrow-approved-57',NULL,'2026-12-22 16:03:43'),(47,10,'approved','Phiếu #58 đã được duyệt','Hẹn nhận lúc 15/01/2027 09:00','/muon-thiet-bi/phieu/58','borrow-approved-58',NULL,'2026-12-22 16:03:43'),(48,9,'approved','Phiếu #59 đã được duyệt','Hẹn nhận lúc 16/01/2027 09:00','/muon-thiet-bi/phieu/59','borrow-approved-59',NULL,'2026-12-22 16:03:43'),(49,11,'approved','Phiếu #60 đã được duyệt','Hẹn nhận lúc 16/01/2027 12:30','/muon-thiet-bi/phieu/60','borrow-approved-60',NULL,'2026-12-22 16:03:43'),(50,10,'approved','Phiếu #61 đã được duyệt','Hẹn nhận lúc 18/01/2027 12:30','/muon-thiet-bi/phieu/61','borrow-approved-61',NULL,'2026-12-22 16:03:43'),(51,11,'approved','Phiếu #62 đã được duyệt','Hẹn nhận lúc 18/01/2027 09:00','/muon-thiet-bi/phieu/62','borrow-approved-62',NULL,'2026-12-22 16:03:43'),(52,9,'approved','Phiếu #63 đã được duyệt','Hẹn nhận lúc 18/01/2027 07:00','/muon-thiet-bi/phieu/63','borrow-approved-63',NULL,'2026-12-22 16:03:43'),(53,9,'approved','Phiếu #64 đã được duyệt','Hẹn nhận lúc 19/01/2027 09:00','/muon-thiet-bi/phieu/64','borrow-approved-64',NULL,'2026-12-22 16:03:43'),(54,10,'approved','Phiếu #65 đã được duyệt','Hẹn nhận lúc 19/01/2027 07:00','/muon-thiet-bi/phieu/65','borrow-approved-65',NULL,'2026-12-22 16:03:43'),(55,11,'approved','Phiếu #66 đã được duyệt','Hẹn nhận lúc 19/01/2027 12:30','/muon-thiet-bi/phieu/66','borrow-approved-66',NULL,'2026-12-22 16:03:43'),(56,11,'approved','Phiếu #67 đã được duyệt','Hẹn nhận lúc 20/01/2027 12:30','/muon-thiet-bi/phieu/67','borrow-approved-67',NULL,'2026-12-22 16:03:43'),(57,10,'approved','Phiếu #68 đã được duyệt','Hẹn nhận lúc 20/01/2027 09:00','/muon-thiet-bi/phieu/68','borrow-approved-68',NULL,'2026-12-22 16:03:44'),(58,5,'approved','Phiếu #69 đã được duyệt','Hẹn nhận lúc 21/01/2027 09:00','/muon-thiet-bi/phieu/69','borrow-approved-69','2026-12-28 06:41:49','2026-12-22 16:03:44'),(59,7,'approved','Phiếu #70 đã được duyệt','Hẹn nhận lúc 21/01/2027 15:00','/muon-thiet-bi/phieu/70','borrow-approved-70','2026-12-23 11:36:48','2026-12-22 16:03:44'),(60,11,'approved','Phiếu #71 đã được duyệt','Hẹn nhận lúc 21/01/2027 07:00','/muon-thiet-bi/phieu/71','borrow-approved-71',NULL,'2026-12-22 16:03:44'),(61,10,'approved','Phiếu #72 đã được duyệt','Hẹn nhận lúc 22/01/2027 15:00','/muon-thiet-bi/phieu/72','borrow-approved-72',NULL,'2026-12-22 16:03:44'),(62,11,'approved','Phiếu #73 đã được duyệt','Hẹn nhận lúc 22/01/2027 09:00','/muon-thiet-bi/phieu/73','borrow-approved-73',NULL,'2026-12-22 16:03:44'),(63,5,'approved','Phiếu #74 đã được duyệt','Hẹn nhận lúc 22/01/2027 07:00','/muon-thiet-bi/phieu/74','borrow-approved-74','2026-12-28 06:41:49','2026-12-22 16:03:44'),(64,5,'approved','Phiếu #75 đã được duyệt','Hẹn nhận lúc 23/01/2027 12:30','/muon-thiet-bi/phieu/75','borrow-approved-75','2026-12-28 06:41:49','2026-12-22 16:03:44'),(65,10,'approved','Phiếu #76 đã được duyệt','Hẹn nhận lúc 25/01/2027 15:00','/muon-thiet-bi/phieu/76','borrow-approved-76',NULL,'2026-12-22 16:03:44'),(66,9,'approved','Phiếu #77 đã được duyệt','Hẹn nhận lúc 25/01/2027 07:00','/muon-thiet-bi/phieu/77','borrow-approved-77',NULL,'2026-12-22 16:03:44'),(67,11,'approved','Phiếu #78 đã được duyệt','Hẹn nhận lúc 25/01/2027 12:30','/muon-thiet-bi/phieu/78','borrow-approved-78',NULL,'2026-12-22 16:03:44'),(68,11,'approved','Phiếu #79 đã được duyệt','Hẹn nhận lúc 26/01/2027 07:00','/muon-thiet-bi/phieu/79','borrow-approved-79',NULL,'2026-12-22 16:03:44'),(69,9,'approved','Phiếu #80 đã được duyệt','Hẹn nhận lúc 26/01/2027 12:30','/muon-thiet-bi/phieu/80','borrow-approved-80',NULL,'2026-12-22 16:03:44'),(70,5,'approved','Phiếu #81 đã được duyệt','Hẹn nhận lúc 26/01/2027 15:00','/muon-thiet-bi/phieu/81','borrow-approved-81','2026-12-28 06:41:49','2026-12-22 16:03:44'),(71,5,'approved','Phiếu #82 đã được duyệt','Hẹn nhận lúc 27/01/2027 09:00','/muon-thiet-bi/phieu/82','borrow-approved-82','2026-12-28 06:41:49','2026-12-22 16:03:44'),(72,10,'approved','Phiếu #83 đã được duyệt','Hẹn nhận lúc 27/01/2027 15:00','/muon-thiet-bi/phieu/83','borrow-approved-83',NULL,'2026-12-22 16:03:44'),(73,11,'approved','Phiếu #84 đã được duyệt','Hẹn nhận lúc 27/01/2027 12:30','/muon-thiet-bi/phieu/84','borrow-approved-84',NULL,'2026-12-22 16:03:44'),(74,9,'approved','Phiếu #85 đã được duyệt','Hẹn nhận lúc 28/01/2027 07:00','/muon-thiet-bi/phieu/85','borrow-approved-85',NULL,'2026-12-22 16:03:44'),(75,10,'approved','Phiếu #86 đã được duyệt','Hẹn nhận lúc 28/01/2027 15:00','/muon-thiet-bi/phieu/86','borrow-approved-86',NULL,'2026-12-22 16:03:44'),(76,5,'approved','Phiếu #87 đã được duyệt','Hẹn nhận lúc 29/01/2027 09:00','/muon-thiet-bi/phieu/87','borrow-approved-87','2026-12-28 06:41:49','2026-12-22 16:03:44'),(77,10,'approved','Phiếu #88 đã được duyệt','Hẹn nhận lúc 29/01/2027 12:30','/muon-thiet-bi/phieu/88','borrow-approved-88',NULL,'2026-12-22 16:03:44'),(78,7,'approved','Phiếu #89 đã được duyệt','Hẹn nhận lúc 29/01/2027 07:00','/muon-thiet-bi/phieu/89','borrow-approved-89','2026-12-23 11:36:48','2026-12-22 16:03:44'),(79,5,'approved','Phiếu #90 đã được duyệt','Hẹn nhận lúc 30/01/2027 12:30','/muon-thiet-bi/phieu/90','borrow-approved-90','2026-12-28 06:41:49','2026-12-22 16:03:44'),(80,7,'approved','Phiếu #91 đã được duyệt','Hẹn nhận lúc 01/02/2027 12:30','/muon-thiet-bi/phieu/91','borrow-approved-91','2026-12-23 11:36:48','2026-12-22 16:03:44'),(81,11,'approved','Phiếu #92 đã được duyệt','Hẹn nhận lúc 01/02/2027 15:00','/muon-thiet-bi/phieu/92','borrow-approved-92',NULL,'2026-12-22 16:03:44'),(82,10,'approved','Phiếu #93 đã được duyệt','Hẹn nhận lúc 01/02/2027 09:00','/muon-thiet-bi/phieu/93','borrow-approved-93',NULL,'2026-12-22 16:03:44'),(83,5,'approved','Phiếu #94 đã được duyệt','Hẹn nhận lúc 02/02/2027 09:00','/muon-thiet-bi/phieu/94','borrow-approved-94','2026-12-28 06:41:49','2026-12-22 16:03:44'),(84,9,'approved','Phiếu #95 đã được duyệt','Hẹn nhận lúc 02/02/2027 07:00','/muon-thiet-bi/phieu/95','borrow-approved-95',NULL,'2026-12-22 16:03:44'),(85,11,'approved','Phiếu #96 đã được duyệt','Hẹn nhận lúc 02/02/2027 12:30','/muon-thiet-bi/phieu/96','borrow-approved-96',NULL,'2026-12-22 16:03:44'),(86,9,'approved','Phiếu #97 đã được duyệt','Hẹn nhận lúc 03/02/2027 12:30','/muon-thiet-bi/phieu/97','borrow-approved-97',NULL,'2026-12-22 16:03:45'),(87,7,'approved','Phiếu #98 đã được duyệt','Hẹn nhận lúc 03/02/2027 15:00','/muon-thiet-bi/phieu/98','borrow-approved-98','2026-12-23 11:36:48','2026-12-22 16:03:45'),(88,5,'approved','Phiếu #99 đã được duyệt','Hẹn nhận lúc 04/02/2027 09:00','/muon-thiet-bi/phieu/99','borrow-approved-99','2026-12-28 06:41:49','2026-12-22 16:03:45'),(89,9,'approved','Phiếu #100 đã được duyệt','Hẹn nhận lúc 04/02/2027 15:00','/muon-thiet-bi/phieu/100','borrow-approved-100',NULL,'2026-12-22 16:03:45'),(90,7,'approved','Phiếu #101 đã được duyệt','Hẹn nhận lúc 04/02/2027 07:00','/muon-thiet-bi/phieu/101','borrow-approved-101','2026-12-23 11:36:48','2026-12-22 16:03:45'),(91,9,'approved','Phiếu #102 đã được duyệt','Hẹn nhận lúc 05/02/2027 07:00','/muon-thiet-bi/phieu/102','borrow-approved-102',NULL,'2026-12-22 16:03:45'),(92,10,'approved','Phiếu #103 đã được duyệt','Hẹn nhận lúc 05/02/2027 09:00','/muon-thiet-bi/phieu/103','borrow-approved-103',NULL,'2026-12-22 16:03:45'),(93,5,'approved','Phiếu #104 đã được duyệt','Hẹn nhận lúc 05/02/2027 12:30','/muon-thiet-bi/phieu/104','borrow-approved-104','2026-12-28 06:41:49','2026-12-22 16:03:45'),(94,5,'approved','Phiếu #105 đã được duyệt','Hẹn nhận lúc 06/02/2027 15:00','/muon-thiet-bi/phieu/105','borrow-approved-105','2026-12-28 06:41:49','2026-12-22 16:03:45'),(95,11,'approved','Phiếu #106 đã được duyệt','Hẹn nhận lúc 08/02/2027 09:00','/muon-thiet-bi/phieu/106','borrow-approved-106',NULL,'2026-12-22 16:03:45'),(96,9,'approved','Phiếu #107 đã được duyệt','Hẹn nhận lúc 08/02/2027 12:30','/muon-thiet-bi/phieu/107','borrow-approved-107',NULL,'2026-12-22 16:03:45'),(97,5,'approved','Phiếu #108 đã được duyệt','Hẹn nhận lúc 08/02/2027 15:00','/muon-thiet-bi/phieu/108','borrow-approved-108','2026-12-28 06:41:49','2026-12-22 16:03:45'),(98,7,'approved','Phiếu #109 đã được duyệt','Hẹn nhận lúc 09/02/2027 15:00','/muon-thiet-bi/phieu/109','borrow-approved-109','2026-12-23 11:36:48','2026-12-22 16:03:45'),(99,10,'approved','Phiếu #110 đã được duyệt','Hẹn nhận lúc 09/02/2027 09:00','/muon-thiet-bi/phieu/110','borrow-approved-110',NULL,'2026-12-22 16:03:45'),(100,10,'approved','Phiếu #111 đã được duyệt','Hẹn nhận lúc 10/02/2027 09:00','/muon-thiet-bi/phieu/111','borrow-approved-111',NULL,'2026-12-22 16:03:45'),(101,11,'approved','Phiếu #112 đã được duyệt','Hẹn nhận lúc 10/02/2027 15:00','/muon-thiet-bi/phieu/112','borrow-approved-112',NULL,'2026-12-22 16:03:45'),(102,9,'approved','Phiếu #113 đã được duyệt','Hẹn nhận lúc 10/02/2027 07:00','/muon-thiet-bi/phieu/113','borrow-approved-113',NULL,'2026-12-22 16:03:45');
/*!40000 ALTER TABLE `notifications` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `otp_sandbox_messages`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `otp_sandbox_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `purpose` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(6) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `otp_sandbox_messages_created_at_index` (`created_at`),
  CONSTRAINT `chk_otp_sandbox_purpose` CHECK ((`purpose` in (_utf8mb4'register',_utf8mb4'password_reset',_utf8mb4'password_change')))
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `otp_sandbox_messages`
--

LOCK TABLES `otp_sandbox_messages` WRITE;
/*!40000 ALTER TABLE `otp_sandbox_messages` DISABLE KEYS */;
INSERT INTO `otp_sandbox_messages` VALUES (2,'dhsv00000004@gmail.com','register','193538','2026-12-13 15:29:36'),(3,'dhgv0000002@gmail.com','register','555277','2026-12-13 15:34:34'),(4,'dhsv00000005@gmail.com','register','428620','2026-12-13 15:35:33');
/*!40000 ALTER TABLE `otp_sandbox_messages` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `registration_invitations`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `registration_invitations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `school_code` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_type` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `activation_hash` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `issued_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `used_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `registration_invitations_school_code_unique` (`school_code`),
  UNIQUE KEY `registration_invitations_email_unique` (`email`),
  UNIQUE KEY `registration_invitations_user_id_unique` (`user_id`),
  CONSTRAINT `registration_invitations_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `chk_registration_invitations_type` CHECK ((`account_type` in (_utf8mb4'student',_utf8mb4'lecturer')))
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `registration_invitations`
--

LOCK TABLES `registration_invitations` WRITE;
/*!40000 ALTER TABLE `registration_invitations` DISABLE KEYS */;
INSERT INTO `registration_invitations` VALUES (1,'DHSV00000001','accbancsgolegit@gmail.com','student','$2y$12$39F9a0s/N2SL9g8Fm3aCreesIGZdt26BSQGMmT4jX9Rewr084NZCO',5,'2026-12-05 11:07:21','2026-12-12 11:10:06'),(2,'DHSV00000002','dhsv00000002@gmail.com','student','$2y$12$282MByZ8mR9h9Zwb6LE3l.ScH2Wk9fFioRlrX8pbB4B/EeZ790UYi',3,'2026-12-05 11:07:21','2026-12-05 04:07:57'),(3,'DHSV00000003','dhsv00000003@gmail.com','student','$2y$12$kVKbVaqyOby/aI24urXeFOd.oy598d9xhRZ0Rfua0ZtaZFls0znmS',7,'2026-12-05 11:07:21','2026-12-13 04:52:01'),(4,'DHSV00000004','dhsv00000004@gmail.com','student','$2y$12$oxxi8mYYg3T32JbRgLXGqOBgbmXmf3GSIz.IFMbiABGa5bZ6gMDuS',9,'2026-12-05 11:07:21','2026-12-13 08:29:50'),(5,'DHSV00000005','dhsv00000005@gmail.com','student','$2y$12$D03DmN3LZuPVW68wkIcioeRPAAG4e4XDJ488DJwosDzZFCsAonCuC',11,'2026-12-05 11:07:21','2026-12-13 08:35:49'),(6,'DHSV00000006','dhsv00000006@gmail.com','student','$2y$12$JgEoA8/olDIdhqbf6NkIceoThPrehyFIDHWMYUTrYABv16iPgtMi2',NULL,'2026-12-05 11:07:22',NULL),(7,'DHSV00000007','dhsv00000007@gmail.com','student','$2y$12$Zkf6JYUXkGxaooGZiA7D9uiuBUhN6R0uUeAkPfGRJ9YweaqzFiXHa',NULL,'2026-12-05 11:07:22',NULL),(8,'DHSV00000008','dhsv00000008@gmail.com','student','$2y$12$9ng7Wo5hUcvS8TvD3SHxMeyz0WZPLJ8UxxmogXUDJd3SzKxpij8Ka',NULL,'2026-12-05 11:07:22',NULL),(9,'DHSV00000009','dhsv00000009@gmail.com','student','$2y$12$9h4BG/MVHxLyDPtZnqWuC.kZXfy97JMsXxAyY10A6eibCcibc8a8u',NULL,'2026-12-05 11:07:22',NULL),(10,'DHSV00000010','dhsv00000010@gmail.com','student','$2y$12$U5AnhGQaKOLk7XjgI2nObu6HKnAUQs2c/MVjnfm4NZEtnDp0uYx6.',NULL,'2026-12-05 11:07:23',NULL),(11,'DHGV0000001','khangkecodoc@gmail.com','lecturer','$2y$12$Llpd1bbny5Mqd.sHJ2EcrehpOGMnIBO.fGGbFBaRGCuioeMR2l1sO',NULL,'2026-12-05 11:07:23',NULL),(12,'DHGV0000002','dhgv0000002@gmail.com','lecturer','$2y$12$w4l9AFOuG2jXJ3AZAL2CJe17DcB1c5hqaZm9eh.3HG/c3zpUG7t0G',10,'2026-12-05 11:07:23','2026-12-13 08:34:47'),(13,'DHGV0000003','dhgv0000003@gmail.com','lecturer','$2y$12$560lZ1clCHlgEVpRRsZJ8O7t29aWPvNX/jcDkTn37w6VXeCqM8X7m',NULL,'2026-12-05 11:07:23',NULL),(14,'DHGV0000004','dhgv0000004@gmail.com','lecturer','$2y$12$GARtfZ3NXKnnbQmGQt9MpuALFoQEoJp0Jb5dog8jKJZP8IqUBPLgy',NULL,'2026-12-05 11:07:24',NULL),(15,'DHGV0000005','dhgv0000005@gmail.com','lecturer','$2y$12$gjg6l1ING0QAXXl.0kuZqOI23eZRTZ2R3NHfcNnFxiuXtQPGoooMu',NULL,'2026-12-05 11:07:24',NULL);
/*!40000 ALTER TABLE `registration_invitations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `return_items`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `return_items`
--

LOCK TABLES `return_items` WRITE;
/*!40000 ALTER TABLE `return_items` DISABLE KEYS */;
INSERT INTO `return_items` VALUES (1,1,1,1,1,0,7),(2,2,2,1,0,0,10),(3,3,4,7,1,0,21),(4,3,5,3,0,0,16),(5,4,6,1,1,0,20),(6,5,7,1,0,0,14),(7,6,8,1,0,0,14);
/*!40000 ALTER TABLE `return_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `return_records`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `return_records`
--

LOCK TABLES `return_records` WRITE;
/*!40000 ALTER TABLE `return_records` DISABLE KEYS */;
INSERT INTO `return_records` VALUES (1,1,5,'2026-12-12 22:04:59',4,'2026-12-12 22:05:34','confirmed'),(2,2,5,'2026-12-13 12:01:17',6,'2026-12-13 12:01:54','confirmed'),(3,4,8,'2026-12-13 15:32:58',8,'2026-12-13 15:33:27','confirmed'),(4,5,8,'2026-12-14 10:41:13',8,'2026-12-14 10:41:28','confirmed'),(5,6,8,'2026-12-14 16:55:08',8,'2026-12-14 16:55:22','confirmed'),(6,7,8,'2026-12-14 18:55:28',8,'2026-12-14 18:55:38','confirmed');
/*!40000 ALTER TABLE `return_records` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `roles`
--

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `roles` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(64) NOT NULL,
  `name` varchar(255) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `code` (`code`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `roles`
--

LOCK TABLES `roles` WRITE;
/*!40000 ALTER TABLE `roles` DISABLE KEYS */;
INSERT INTO `roles` VALUES (1,'staff','Người phụ trách'),(2,'borrower','Người mượn');
/*!40000 ALTER TABLE `roles` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `rooms`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=8 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `rooms`
--

LOCK TABLES `rooms` WRITE;
/*!40000 ALTER TABLE `rooms` DISABLE KEYS */;
INSERT INTO `rooms` VALUES (1,'P-MAU','Phòng thực hành mẫu',1),(2,'P-A101','Phòng Thực hành Mạng máy tính',1),(3,'P-A102','Phòng Thực hành Vi điều khiển & IoT',1),(4,'P-B201','Phòng Thực hành Phần cứng & Hệ điều hành',1),(5,'P-B202','Phòng Máy Giảng dạy & Đa phương tiện',1),(6,'P-C301','Phòng Lab Điện tử & Viễn thông',1),(7,'KHO-TT','Kho Thiết bị Trung tâm Thực hành',1);
/*!40000 ALTER TABLE `rooms` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_balances`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=90 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_balances`
--

LOCK TABLES `stock_balances` WRITE;
/*!40000 ALTER TABLE `stock_balances` DISABLE KEYS */;
INSERT INTO `stock_balances` VALUES (1,1,1,'good','ready',7),(2,1,2,'good','ready',3),(3,2,1,'good','ready',5),(4,3,3,'good','ready',6),(5,3,20,'good','ready',2),(6,4,3,'good','ready',8),(7,4,20,'good','ready',2),(8,5,3,'good','ready',10),(9,5,8,'good','ready',3),(10,6,4,'good','ready',6),(11,6,16,'good','ready',2),(12,7,4,'good','ready',4),(13,8,5,'good','ready',14),(14,8,21,'good','ready',10),(15,9,5,'good','ready',18),(16,9,21,'good','ready',6),(17,10,5,'good','ready',16),(18,11,5,'good','ready',30),(19,11,21,'good','ready',20),(20,12,6,'good','ready',5),(21,12,20,'good','ready',2),(22,13,6,'good','ready',15),(23,13,18,'good','ready',5),(24,14,6,'good','ready',8),(25,15,7,'good','ready',25),(26,15,22,'good','ready',10),(27,16,7,'good','ready',26),(28,16,22,'good','ready',12),(29,17,7,'good','ready',18),(30,18,8,'good','ready',12),(31,18,20,'good','ready',3),(32,19,8,'good','ready',5),(33,20,8,'good','ready',10),(34,21,9,'good','ready',24),(35,21,19,'good','ready',8),(36,22,9,'good','ready',22),(37,23,9,'good','ready',26),(38,24,9,'good','ready',16),(39,25,9,'good','ready',15),(40,26,7,'good','ready',25),(41,26,19,'good','ready',12),(42,27,10,'good','ready',8),(43,27,17,'good','ready',4),(44,28,10,'good','ready',12),(45,28,19,'good','ready',4),(46,29,10,'good','ready',10),(47,29,18,'good','ready',10),(48,30,17,'good','ready',6),(49,30,10,'good','ready',2),(50,31,17,'good','ready',5),(51,32,18,'good','ready',10),(52,33,19,'good','ready',8),(53,34,11,'good','ready',16),(54,34,22,'good','ready',4),(55,35,12,'good','ready',14),(56,36,12,'good','ready',12),(57,36,21,'good','ready',4),(58,37,12,'good','ready',20),(59,37,20,'good','ready',6),(60,38,13,'good','ready',14),(61,38,18,'good','ready',4),(62,39,13,'good','ready',6),(63,40,13,'good','ready',16),(64,41,14,'good','ready',4),(65,41,20,'good','ready',2),(66,42,14,'good','ready',10),(67,42,20,'good','ready',4),(68,43,15,'good','ready',8),(69,43,8,'good','ready',2),(70,44,15,'good','ready',5),(71,45,16,'good','ready',12),(72,45,21,'good','ready',8),(73,46,14,'good','ready',14),(74,46,21,'good','ready',12),(75,47,16,'good','ready',10),(76,47,21,'good','ready',6),(77,48,20,'good','ready',12),(78,48,11,'good','ready',4),(79,49,16,'good','ready',6),(80,49,20,'good','ready',2),(81,50,9,'good','ready',14),(82,51,22,'good','ready',0),(83,52,22,'good','ready',0),(84,15,7,'damaged','blocked',0),(85,15,7,'damaged','maintenance',0),(86,45,21,'damaged','blocked',0),(87,45,21,'damaged','maintenance',0),(88,41,20,'damaged','blocked',0),(89,41,20,'damaged','maintenance',0);
/*!40000 ALTER TABLE `stock_balances` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stock_movements`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=106 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stock_movements`
--

LOCK TABLES `stock_movements` WRITE;
/*!40000 ALTER TABLE `stock_movements` DISABLE KEYS */;
INSERT INTO `stock_movements` VALUES (1,NULL,1,7,'opening',NULL,NULL,NULL,NULL,NULL,1,'sample-opening-1','2026-11-26 09:41:03'),(2,NULL,2,3,'opening',NULL,NULL,NULL,NULL,NULL,1,'sample-opening-2','2026-11-26 09:41:03'),(3,NULL,3,5,'opening',NULL,NULL,NULL,NULL,NULL,1,'sample-opening-3','2026-11-26 09:41:03'),(4,NULL,4,6,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L003','2026-11-21 11:01:48'),(5,NULL,5,2,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW24CWD79F1ZHWTDQ2792','2026-11-21 11:06:48'),(6,NULL,6,8,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L004','2026-11-21 12:01:48'),(7,NULL,7,2,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW24NVGAJYQB45SM5908W','2026-11-21 12:06:48'),(8,NULL,8,10,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L005','2026-11-21 13:01:48'),(9,NULL,9,3,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW24REBKJGNGZ8MVKWGGP','2026-11-21 13:06:48'),(10,NULL,10,6,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L006','2026-11-21 14:01:48'),(11,NULL,11,2,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW24VHE8BRBGH21VBYHY2','2026-11-21 14:06:48'),(12,NULL,12,4,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L007','2026-11-21 15:01:48'),(13,NULL,13,14,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L008','2026-11-21 16:01:48'),(14,NULL,14,10,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW252PTXMJPZRAAQ6Q98R','2026-11-21 16:06:48'),(15,NULL,15,18,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L009','2026-11-21 17:01:48'),(16,NULL,16,6,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW255F6D73RV97EAR1B2Y','2026-11-21 17:06:48'),(17,NULL,17,16,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L010','2026-11-21 18:01:48'),(18,NULL,18,30,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L011','2026-11-21 19:01:48'),(19,NULL,19,20,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW25AKMYEJ5MYXJSFCQCC','2026-11-21 19:06:48'),(20,NULL,20,5,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L012','2026-11-21 20:01:48'),(21,NULL,21,2,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW25EHJ5S5P9912EA1CYW','2026-11-21 20:06:48'),(22,NULL,22,15,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L013','2026-11-21 21:01:48'),(23,NULL,23,5,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW25JRV50HM1G8K2XMXHG','2026-11-21 21:06:48'),(24,NULL,24,8,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L014','2026-11-21 22:01:48'),(25,NULL,25,25,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L015','2026-11-21 23:01:48'),(26,NULL,26,10,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW25QD4EK5DDQFR6YDK0B','2026-11-21 23:06:48'),(27,NULL,27,28,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L016','2026-11-22 00:01:48'),(28,NULL,28,12,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW25T57V7Z6PGR6HNM3DK','2026-11-22 00:06:48'),(29,NULL,29,18,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L017','2026-11-22 01:01:48'),(30,NULL,30,12,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L018','2026-11-22 02:01:48'),(31,NULL,31,3,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW2615YN7922CGGCA3F5F','2026-11-22 02:06:48'),(32,NULL,32,5,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L019','2026-11-22 03:01:48'),(33,NULL,33,10,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L020','2026-11-22 04:01:48'),(34,NULL,34,24,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L021','2026-11-22 05:01:48'),(35,NULL,35,8,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW267QHEEMM1DPG0C1W40','2026-11-22 05:06:48'),(36,NULL,36,22,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L022','2026-11-22 06:01:48'),(37,NULL,37,26,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L023','2026-11-22 07:01:48'),(38,NULL,38,16,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L024','2026-11-22 08:01:48'),(39,NULL,39,15,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L025','2026-11-22 09:01:48'),(40,NULL,40,25,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L026','2026-11-22 10:01:48'),(41,NULL,41,12,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW26RGQ7WWD55WTFGKX0Z','2026-11-22 10:06:48'),(42,NULL,42,8,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L027','2026-11-22 11:01:48'),(43,NULL,43,4,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW26W5YQK884VBRB5JJDP','2026-11-22 11:06:48'),(44,NULL,44,12,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L028','2026-11-22 12:01:48'),(45,NULL,45,4,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW270MMMGQHQ24E11CEXM','2026-11-22 12:06:48'),(46,NULL,46,10,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L029','2026-11-22 13:01:48'),(47,NULL,47,10,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW274ZPB4T94SBV3W4307','2026-11-22 13:06:48'),(48,NULL,48,6,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L030','2026-11-22 14:01:48'),(49,NULL,49,2,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW2774VCHSMKVP26KN5Z4','2026-11-22 14:06:48'),(50,NULL,50,5,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L031','2026-11-22 15:01:48'),(51,NULL,51,10,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L032','2026-11-22 16:01:48'),(52,NULL,52,8,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L033','2026-11-22 17:01:48'),(53,NULL,53,16,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L034','2026-11-22 18:01:48'),(54,NULL,54,4,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW27J0Y5AX56YRCHBMV75','2026-11-22 18:06:48'),(55,NULL,55,14,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L035','2026-11-22 19:01:48'),(56,NULL,56,12,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L036','2026-11-22 20:01:48'),(57,NULL,57,4,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW27RJDWWJRBSY9V7VE7W','2026-11-22 20:06:48'),(58,NULL,58,20,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L037','2026-11-22 21:01:48'),(59,NULL,59,6,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW27VG3TQAA05PAH932CT','2026-11-22 21:06:48'),(60,NULL,60,14,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L038','2026-11-22 22:01:48'),(61,NULL,61,4,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW27Y3ERT8M0V7R6AQN45','2026-11-22 22:06:48'),(62,NULL,62,6,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L039','2026-11-22 23:01:48'),(63,NULL,63,16,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L040','2026-11-23 00:01:48'),(64,NULL,64,4,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L041','2026-11-23 01:01:48'),(65,NULL,65,2,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW2871T8WZN7Y9MD21QCJ','2026-11-23 01:06:48'),(66,NULL,66,10,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L042','2026-11-23 02:01:48'),(67,NULL,67,4,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW28AMDH8Z3V3P0QAHD6B','2026-11-23 02:06:48'),(68,NULL,68,8,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L043','2026-11-23 03:01:48'),(69,NULL,69,2,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW28EJBYAYD72RK7M7W3H','2026-11-23 03:06:48'),(70,NULL,70,5,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L044','2026-11-23 04:01:48'),(71,NULL,71,12,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L045','2026-11-23 05:01:48'),(72,NULL,72,8,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW28M50GPGBW660J30B7H','2026-11-23 05:06:48'),(73,NULL,73,14,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L046','2026-11-23 06:01:48'),(74,NULL,74,12,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW28SFV198WJBEKHGZAG0','2026-11-23 06:06:48'),(75,NULL,75,10,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L047','2026-11-23 07:01:48'),(76,NULL,76,6,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW28WJPFBE6FJSX9RY6Y6','2026-11-23 07:06:48'),(77,NULL,77,12,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L048','2026-11-23 08:01:48'),(78,NULL,78,4,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW290EQ25TWE0JK4FCA0N','2026-11-23 08:06:48'),(79,NULL,79,6,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L049','2026-11-23 09:01:48'),(80,NULL,80,2,'receipt',NULL,NULL,NULL,NULL,NULL,2,'stock-op-01M92XW2940M0V41ACDTG18DWS','2026-11-23 09:06:48'),(81,NULL,81,14,'opening',NULL,NULL,NULL,NULL,NULL,2,'opening-TB-L050','2026-11-23 10:01:48'),(82,25,NULL,2,'handover',1,NULL,NULL,NULL,NULL,4,'handover-1','2026-12-12 18:11:24'),(83,NULL,25,1,'return',NULL,1,NULL,NULL,NULL,4,'return-1-good','2026-12-12 22:05:34'),(84,NULL,84,1,'return',NULL,1,1,NULL,NULL,4,'return-1-damaged','2026-12-12 22:05:34'),(85,46,NULL,1,'handover',2,NULL,NULL,NULL,NULL,4,'handover-2','2026-12-12 22:05:47'),(86,84,85,1,'maintenance',NULL,1,1,1,NULL,4,'maintenance-start-1','2026-12-12 23:07:53'),(87,85,25,1,'maintenance',NULL,1,1,1,NULL,4,'maintenance-accept-1-repaired','2026-12-12 23:08:08'),(88,27,NULL,2,'handover',3,NULL,NULL,NULL,NULL,4,'handover-3','2026-12-13 11:59:48'),(89,NULL,46,1,'return',NULL,2,NULL,NULL,NULL,6,'return-2-good','2026-12-13 12:01:54'),(90,72,NULL,8,'handover',4,NULL,NULL,NULL,NULL,8,'handover-4','2026-12-13 15:32:47'),(91,75,NULL,3,'handover',5,NULL,NULL,NULL,NULL,8,'handover-5','2026-12-13 15:32:47'),(92,NULL,72,7,'return',NULL,3,NULL,NULL,NULL,8,'return-3-good','2026-12-13 15:33:27'),(93,NULL,86,1,'return',NULL,3,2,NULL,NULL,8,'return-3-damaged','2026-12-13 15:33:27'),(94,NULL,75,3,'return',NULL,4,NULL,NULL,NULL,8,'return-4-good','2026-12-13 15:33:27'),(95,86,87,1,'maintenance',NULL,3,2,2,NULL,8,'maintenance-start-2','2026-12-13 15:33:58'),(96,87,72,1,'maintenance',NULL,3,2,2,NULL,8,'maintenance-accept-2-repaired','2026-12-13 15:34:07'),(97,65,NULL,2,'handover',6,NULL,NULL,NULL,NULL,8,'handover-6','2026-12-14 10:41:02'),(98,NULL,65,1,'return',NULL,5,NULL,NULL,NULL,8,'return-5-good','2026-12-14 10:41:28'),(99,NULL,88,1,'return',NULL,5,3,NULL,NULL,8,'return-5-damaged','2026-12-14 10:41:28'),(100,88,89,1,'maintenance',NULL,5,3,3,NULL,8,'maintenance-start-3','2026-12-14 10:41:56'),(101,89,65,1,'maintenance',NULL,5,3,3,NULL,8,'maintenance-accept-3-repaired','2026-12-14 10:42:04'),(102,64,NULL,1,'handover',7,NULL,NULL,NULL,NULL,8,'handover-7','2026-12-14 16:54:20'),(103,NULL,64,1,'return',NULL,6,NULL,NULL,NULL,8,'return-6-good','2026-12-14 16:55:22'),(104,64,NULL,1,'handover',8,NULL,NULL,NULL,NULL,8,'handover-8','2026-12-14 18:55:20'),(105,NULL,64,1,'return',NULL,7,NULL,NULL,NULL,8,'return-7-good','2026-12-14 18:55:38');
/*!40000 ALTER TABLE `stock_movements` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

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
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,1,'sample_opening','Nhập tồn minh họa','!',0,NULL,0),(2,1,'khang','Khang','$2y$12$iZpgxVhPdgW3bPVVFAJ3p.IVESOEKit4ezSIaty2CX3JZAtXJXjB2',1,NULL,0),(3,2,'sv00000002.thu','Sinh viên thử DHSV00000002','$2y$12$SvyAGCvv1W8CIHaW3bun2uCRJmuZ9wIUo.PLQhfaV5GyLo2NU8fVe',1,'dhsv00000002@gmail.com',0),(4,1,'tranminhduc','Trần Minh Đức','$2y$12$g0f.bpwdkxPZ.ij9wS2.LeCEfva9FlOGlai0JNjIC/bSm5p0OXJru',1,NULL,0),(5,2,'nguyenhoangnam','Nguyễn Hoàng Nam','$2y$12$eqeNoJqkD6p.n8VaeJPT8esVg07RS4kuc1AIBlVDWgqeGyLezUkW6',1,'accbancsgolegit@gmail.com',0),(6,1,'lethihongnhung','Lê Thị Hồng Nhung','$2y$12$tAntP1XYGY.QTFdqS2ALqeTUOVAB0hUvx.NAVTtdzq4EFPTxWtu.K',1,NULL,0),(7,2,'phamquocbao','Phạm Quốc Bảo','$2y$12$TAeB6AEqyJ4.6BBA0GXT5uVBxN2Og4RxL.ppe48mnZjjdmzqYFQn6',1,'dhsv00000003@gmail.com',0),(8,1,'vothanhhai','Võ Thanh Hải','$2y$12$ocSxt1q4YwnmA3dgUyG8aOiplL6Crfxq1.05c.Hy5kc3BBHe6Mtt6',1,NULL,0),(9,2,'dangthutrang','Đặng Thu Trang','$2y$12$yzIHwpSVM6wsdOpCMKdXfeZ8JWLDBKKmwC15VFDXG2QEgl9Rdhrl2',1,'dhsv00000004@gmail.com',0),(10,2,'ngovanthinh','Ngô Văn Thịnh','$2y$12$IHOu6CaSWDeaIqGnm4PEQe/CWe/SIr1K55qY.lqmXjyCQSEbP8F3m',1,'dhgv0000002@gmail.com',0),(11,2,'huynhgiahuy','Huỳnh Gia Huy','$2y$12$A8AsEZlQ9NXth9IOqxawHe6n23BRkXXXsQCYcr1349EzQ/MwaFlCa',1,'dhsv00000005@gmail.com',0);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-28 13:42:36
