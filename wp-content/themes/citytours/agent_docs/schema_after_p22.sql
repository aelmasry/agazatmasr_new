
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
DROP TABLE IF EXISTS `wp_ct_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_ct_order` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `first_name` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `last_name` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `phone` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `country` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `address1` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `address2` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `city` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `state` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `zip` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `special_requirements` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci,
  `total_price` decimal(16,2) DEFAULT '0.00',
  `total_adults` int DEFAULT '0',
  `total_kids` int DEFAULT '0',
  `date_from` date DEFAULT NULL,
  `date_to` date DEFAULT NULL,
  `post_id` bigint DEFAULT NULL,
  `booking_no` bigint DEFAULT NULL,
  `pin_code` int DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT 'new',
  `deposit_paid` tinyint(1) DEFAULT '0',
  `deposit_price` decimal(16,2) DEFAULT '0.00',
  `currency_code` varchar(8) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `exchange_rate` decimal(16,8) DEFAULT NULL,
  `other` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci,
  `created` datetime DEFAULT NULL,
  `mail_sent` tinyint(1) DEFAULT '0',
  `updated` datetime DEFAULT NULL,
  `post_type` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `payment_method` varchar(50) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `location` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `location_desc` mediumtext COLLATE utf8mb4_unicode_520_ci,
  `paid` tinyint(1) NOT NULL DEFAULT '0',
  `operator_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `booking_lookup` (`booking_no`,`pin_code`),
  KEY `status_created` (`status`,`created`),
  KEY `post_id` (`post_id`),
  KEY `post_type` (`post_type`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_ct_hotel_bookings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_ct_hotel_bookings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `hotel_id` bigint unsigned DEFAULT NULL,
  `room_type_id` bigint unsigned DEFAULT NULL,
  `rooms` tinyint unsigned DEFAULT '0',
  `adults` tinyint unsigned DEFAULT '0',
  `kids` tinyint unsigned DEFAULT '0',
  `room_price` decimal(16,2) DEFAULT '0.00',
  `tax` decimal(16,2) DEFAULT '0.00',
  `total_price` decimal(16,2) DEFAULT '0.00',
  `order_id` bigint DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_ct_tour_bookings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_ct_tour_bookings` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tour_id` bigint unsigned DEFAULT NULL,
  `st_id` tinyint(1) DEFAULT '0',
  `tour_date` date DEFAULT NULL,
  `adults` tinyint unsigned DEFAULT '0',
  `kids` tinyint unsigned DEFAULT '0',
  `total_price` decimal(16,2) DEFAULT '0.00',
  `order_id` bigint unsigned DEFAULT NULL,
  `details` mediumtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_ct_add_service_bookings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_ct_add_service_bookings` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `order_id` bigint DEFAULT NULL,
  `add_service_id` bigint DEFAULT NULL,
  `qty` bigint DEFAULT '0',
  `total_price` decimal(16,2) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `order_id` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_ct_hotel_vacancies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_ct_hotel_vacancies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `date_from` date DEFAULT NULL,
  `date_to` date DEFAULT '9999-12-31',
  `hotel_id` bigint unsigned DEFAULT NULL,
  `room_type_id` bigint unsigned DEFAULT NULL,
  `rooms` tinyint unsigned DEFAULT NULL,
  `price_per_room` decimal(16,2) DEFAULT '0.00',
  `price_per_person` decimal(16,2) DEFAULT '0.00',
  `price_per_child` mediumtext COLLATE utf8mb4_unicode_520_ci,
  `other` mediumtext COLLATE utf8mb4_unicode_520_ci,
  `price_per_child2` mediumtext COLLATE utf8mb4_unicode_520_ci,
  `active` tinyint(1) NOT NULL DEFAULT '1',
  `promotion` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_ct_tour_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_ct_tour_schedules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `tour_id` bigint NOT NULL,
  `ts_id` bigint DEFAULT NULL,
  `from` date DEFAULT NULL,
  `to` date DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_ct_tour_schedule_meta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_ct_tour_schedule_meta` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `schedule_id` bigint DEFAULT NULL,
  `day` tinyint(1) DEFAULT NULL,
  `is_closed` tinyint(1) DEFAULT NULL,
  `open_time` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `close_time` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_ct_add_services`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_ct_add_services` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `price` bigint DEFAULT NULL,
  `per_person` tinyint(1) DEFAULT '0',
  `inc_child` tinyint(1) DEFAULT '0',
  `icon_class` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `post_id` bigint DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_ct_reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_ct_reviews` (
  `id` int NOT NULL AUTO_INCREMENT,
  `date` datetime NOT NULL,
  `reviewer_name` varchar(150) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `reviewer_email` varchar(150) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `reviewer_ip` varchar(45) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `review_text` mediumtext COLLATE utf8mb4_unicode_520_ci,
  `review_rating` decimal(2,1) DEFAULT '0.0',
  `review_rating_detail` varchar(150) COLLATE utf8mb4_unicode_520_ci DEFAULT '0',
  `post_id` int NOT NULL DEFAULT '0',
  `status` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT '0',
  `other` mediumtext COLLATE utf8mb4_unicode_520_ci,
  `booking_no` int DEFAULT NULL,
  `pin_code` int DEFAULT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `post_status` (`post_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_ct_currencies`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_ct_currencies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `currency_code` varchar(10) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `currency_label` varchar(255) COLLATE utf8mb4_unicode_520_ci NOT NULL,
  `currency_symbol` varchar(10) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `exchange_rate` decimal(16,8) DEFAULT '1.00000000',
  `other` mediumtext COLLATE utf8mb4_unicode_520_ci,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `wp_airports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `wp_airports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `airport` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `city` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `country` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `code` varchar(20) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  `normalise` varchar(255) COLLATE utf8mb4_unicode_520_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `code` (`code`),
  KEY `city` (`city`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

