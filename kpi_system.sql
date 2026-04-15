-- MySQL dump 10.13  Distrib 8.0.19, for Win64 (x86_64)
--
-- Host: localhost    Database: kpi_system
-- ------------------------------------------------------
-- Server version	5.5.5-10.4.32-MariaDB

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
-- Table structure for table `activity_log`
--

DROP TABLE IF EXISTS `activity_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `activity_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) DEFAULT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL COMMENT 'e.g. status_changed, comment_added',
  `detail` text DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `task_id` (`task_id`),
  CONSTRAINT `activity_log_ibfk_1` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `activity_log`
--

LOCK TABLES `activity_log` WRITE;
/*!40000 ALTER TABLE `activity_log` DISABLE KEYS */;
INSERT INTO `activity_log` VALUES (1,19,1,'task_created','Sync sj360 data to Mahsing Salesforce','2026-04-14 17:27:59');
/*!40000 ALTER TABLE `activity_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `comments`
--

DROP TABLE IF EXISTS `comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `comments` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `body` text NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `task_id` (`task_id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `comments_ibfk_1` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `comments_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `comments`
--

LOCK TABLES `comments` WRITE;
/*!40000 ALTER TABLE `comments` DISABLE KEYS */;
/*!40000 ALTER TABLE `comments` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `subtasks`
--

DROP TABLE IF EXISTS `subtasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `subtasks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) NOT NULL,
  `label` varchar(255) NOT NULL,
  `is_done` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `task_id` (`task_id`),
  CONSTRAINT `subtasks_ibfk_1` FOREIGN KEY (`task_id`) REFERENCES `tasks` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=121 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `subtasks`
--

LOCK TABLES `subtasks` WRITE;
/*!40000 ALTER TABLE `subtasks` DISABLE KEYS */;
INSERT INTO `subtasks` VALUES (1,1,'Understand SJ API: auth, endpoints, payload format',1,1,'2026-04-14 15:11:20'),(2,1,'Understand ProjectX API requirements: fields & validation',0,2,'2026-04-14 14:41:30'),(3,1,'Map fields: Name, Phone, Email, Source, Campaign',0,3,'2026-04-14 14:41:30'),(4,1,'Build middleware or script (cron / webhook based)',0,4,'2026-04-14 14:41:30'),(5,1,'Handle duplicate contacts',0,5,'2026-04-14 14:41:30'),(6,1,'Handle failed API calls with retry logic',0,6,'2026-04-14 14:41:30'),(7,1,'Add logging for debugging',0,7,'2026-04-14 14:41:30'),(8,1,'Test: new contact',0,8,'2026-04-14 14:41:30'),(9,1,'Test: missing fields',0,9,'2026-04-14 14:41:30'),(10,1,'Test: invalid phone format',0,10,'2026-04-14 14:41:30'),(11,1,'Deploy + monitor logs for first few days',0,11,'2026-04-14 14:41:30'),(12,2,'Identify chatbot lead trigger points',0,1,'2026-04-14 14:41:30'),(13,2,'Verify leads tagged as \"AI chatbot\"',0,2,'2026-04-14 14:41:30'),(14,2,'Validate correct payload sent to ProjectX',0,3,'2026-04-14 14:41:30'),(15,2,'Compare manual leads vs chatbot leads',0,4,'2026-04-14 14:41:30'),(16,2,'Fix missing fields',0,5,'2026-04-14 14:41:30'),(17,2,'Fix wrong mappings',0,6,'2026-04-14 14:41:30'),(18,2,'Create test cases: different user responses',0,7,'2026-04-14 14:41:30'),(19,2,'Create test cases: edge cases (empty answers)',0,8,'2026-04-14 14:41:30'),(20,2,'Provide confirmation logs / screenshots',0,9,'2026-04-14 14:41:30'),(21,3,'Identify data source',0,1,'2026-04-14 14:41:30'),(22,3,'Check sync frequency: real-time vs scheduled',0,2,'2026-04-14 14:41:30'),(23,3,'Validate numbers match source',0,3,'2026-04-14 14:41:30'),(24,3,'Monitor for missing data issues',0,4,'2026-04-14 14:41:30'),(25,4,'Confirm credentials: username, password, sender ID, service ID',0,1,'2026-04-14 14:41:30'),(26,4,'Build API request structure',0,2,'2026-04-14 14:41:30'),(27,4,'Define message templates',0,3,'2026-04-14 14:41:30'),(28,4,'Handle scheduling',0,4,'2026-04-14 14:41:30'),(29,4,'Handle batch sending',0,5,'2026-04-14 14:41:30'),(30,4,'Add sent / failed logging',0,6,'2026-04-14 14:41:30'),(31,4,'Test small batch first',0,7,'2026-04-14 14:41:30'),(32,4,'Ensure formatting compliance',0,8,'2026-04-14 14:41:30'),(33,4,'Ensure opt-out handling',0,9,'2026-04-14 14:41:30'),(34,5,'Prepare system architecture overview',0,1,'2026-04-14 14:41:30'),(35,5,'Prepare list of available APIs',0,2,'2026-04-14 14:41:30'),(36,5,'Clarify what MahSing needs + data flow direction',0,3,'2026-04-14 14:41:30'),(37,5,'Ask about rate limits',0,4,'2026-04-14 14:41:30'),(38,5,'Ask about authentication method',0,5,'2026-04-14 14:41:30'),(39,5,'Document requirements + action items',0,6,'2026-04-14 14:41:30'),(40,5,'Follow up with implementation plan',0,7,'2026-04-14 14:41:30'),(41,6,'Extract: sent count',0,1,'2026-04-14 14:41:30'),(42,6,'Extract: delivered count',0,2,'2026-04-14 14:41:30'),(43,6,'Extract: failed count',0,3,'2026-04-14 14:41:30'),(44,6,'Compile into Excel / sheet',0,4,'2026-04-14 14:41:30'),(45,6,'Add success rate insights',0,5,'2026-04-14 14:41:30'),(46,6,'Deliver on schedule',0,6,'2026-04-14 14:41:30'),(47,7,'Add latest campaign data',0,1,'2026-04-14 14:41:30'),(48,7,'Fix missing metrics',0,2,'2026-04-14 14:41:30'),(49,7,'Ensure dashboard reflects actual performance',0,3,'2026-04-14 14:41:30'),(50,8,'Understand required changes',0,1,'2026-04-14 14:41:30'),(51,8,'Modify data aggregation logic',0,2,'2026-04-14 14:41:30'),(52,8,'Modify API responses',0,3,'2026-04-14 14:41:30'),(53,8,'Ensure correct grouping',0,4,'2026-04-14 14:41:30'),(54,8,'Ensure accurate numbers',0,5,'2026-04-14 14:41:30'),(55,8,'Validate against raw data',0,6,'2026-04-14 14:41:30'),(56,9,'Define use case: lead qualification or FAQ answering',0,1,'2026-04-14 14:41:30'),(57,9,'Train prompts with company info',0,2,'2026-04-14 14:41:30'),(58,9,'Train prompts with project info',0,3,'2026-04-14 14:41:30'),(59,9,'Configure response tone',0,4,'2026-04-14 14:41:30'),(60,9,'Configure escalation rules (handover to human)',0,5,'2026-04-14 14:41:30'),(61,9,'Integrate with WhatsApp / chat channel',0,6,'2026-04-14 14:41:30'),(62,9,'Test: normal queries',0,7,'2026-04-14 14:41:30'),(63,9,'Test: out-of-scope questions',0,8,'2026-04-14 14:41:30'),(64,9,'Optimise: reduce hallucination',0,9,'2026-04-14 14:41:30'),(65,9,'Optimise: improve response accuracy',0,10,'2026-04-14 14:41:30'),(66,10,'Access system',0,1,'2026-04-14 14:41:30'),(67,10,'Add 100,000 credits',0,2,'2026-04-14 14:41:30'),(68,10,'Verify balance updated correctly',0,3,'2026-04-14 14:41:30'),(69,10,'Log: date + reason',0,4,'2026-04-14 14:41:30'),(70,11,'Modify tracker: add start date filter',0,1,'2026-04-14 14:41:30'),(71,11,'Modify tracker: add end date filter',0,2,'2026-04-14 14:41:30'),(72,11,'Ensure correct credit calculation per date range',0,3,'2026-04-14 14:41:30'),(73,11,'Validate historical data',0,4,'2026-04-14 14:41:30'),(74,12,'List all subaccounts',0,1,'2026-04-14 14:41:30'),(75,12,'Extract widgets used + purpose per account',0,2,'2026-04-14 14:41:30'),(76,12,'Organise by account',0,3,'2026-04-14 14:41:30'),(77,12,'Organise by widget type',0,4,'2026-04-14 14:41:30'),(78,13,'Aggregate data from main inventory sheet',0,1,'2026-04-14 14:41:30'),(79,13,'Show total widget count',0,2,'2026-04-14 14:41:30'),(80,13,'Show usage frequency per widget',0,3,'2026-04-14 14:41:30'),(81,13,'Highlight duplicates',0,4,'2026-04-14 14:41:30'),(82,13,'Highlight unused widgets',0,5,'2026-04-14 14:41:30'),(83,14,'Track WA credits per account',0,1,'2026-04-14 14:41:30'),(84,14,'Track SMS credits per account',0,2,'2026-04-14 14:41:30'),(85,14,'Build daily usage report',0,3,'2026-04-14 14:41:30'),(86,14,'Build weekly usage report',0,4,'2026-04-14 14:41:30'),(87,14,'Add low credit warning alerts',0,5,'2026-04-14 14:41:30'),(88,14,'Add high usage spike alerts',0,6,'2026-04-14 14:41:30'),(89,15,'Define KPI: leads',0,1,'2026-04-14 14:41:30'),(90,15,'Define KPI: conversions',0,2,'2026-04-14 14:41:30'),(91,15,'Build dashboard charts',0,3,'2026-04-14 14:41:30'),(92,15,'Build dashboard filters',0,4,'2026-04-14 14:41:30'),(93,15,'Ensure data accuracy',0,5,'2026-04-14 14:41:30'),(94,15,'Collect user feedback',0,6,'2026-04-14 14:41:30'),(95,15,'Refine based on feedback',0,7,'2026-04-14 14:41:30'),(96,16,'Define wa.me URL format with encoded text',0,1,'2026-04-14 14:41:30'),(97,16,'Build input field: name',0,2,'2026-04-14 14:41:30'),(98,16,'Build input field: project',0,3,'2026-04-14 14:41:30'),(99,16,'Build input field: agent',0,4,'2026-04-14 14:41:30'),(100,16,'Properly encode message text',0,5,'2026-04-14 14:41:30'),(101,16,'Add optional link shortening',0,6,'2026-04-14 14:41:30'),(102,16,'Test on mobile',0,7,'2026-04-14 14:41:30'),(103,16,'Test on desktop',0,8,'2026-04-14 14:41:30'),(104,16,'Ensure no broken encoding',0,9,'2026-04-14 14:41:30'),(105,17,'Confirm credentials with team',0,1,'2026-04-14 14:41:30'),(106,17,'Coordinate message templates',0,2,'2026-04-14 14:41:30'),(107,17,'Oversee scheduling plan',0,3,'2026-04-14 14:41:30'),(108,17,'Oversee batch plan',0,4,'2026-04-14 14:41:30'),(109,17,'Review sent logs',0,5,'2026-04-14 14:41:30'),(110,17,'Review failed logs',0,6,'2026-04-14 14:41:30'),(111,17,'Run small batch test',0,7,'2026-04-14 14:41:30'),(112,17,'Ensure compliance sign-off',0,8,'2026-04-14 14:41:30'),(113,18,'Add 2,000 WA credits',0,1,'2026-04-14 14:41:30'),(114,18,'Verify update is correct',0,2,'2026-04-14 14:41:30'),(115,18,'Log transaction details',0,3,'2026-04-14 14:41:30'),(116,19,'Identify key data fields from sj360 for Mahsing Salesforce.',0,1,'2026-04-14 17:27:59'),(117,19,'Develop/configure a data pipeline for extraction from sj360.',0,2,'2026-04-14 17:27:59'),(118,19,'Develop/configure a data pipeline for loading into Mahsing Salesforce.',0,3,'2026-04-14 17:27:59'),(119,19,'Test data transfer for accuracy and completeness.',0,4,'2026-04-14 17:27:59'),(120,19,'Schedule and monitor ongoing data synchronization.',0,5,'2026-04-14 17:27:59');
/*!40000 ALTER TABLE `subtasks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `tasks`
--

DROP TABLE IF EXISTS `tasks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `tasks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `task_number` int(11) NOT NULL COMMENT 'Display number e.g. 1–18',
  `owner` char(1) NOT NULL COMMENT 'A or B',
  `name` varchar(255) NOT NULL,
  `scope` text NOT NULL,
  `category` varchar(100) NOT NULL,
  `priority` enum('high','med','low') NOT NULL DEFAULT 'med',
  `status` enum('todo','inprog','done') NOT NULL DEFAULT 'todo',
  `due_date` date DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `tasks`
--

LOCK TABLES `tasks` WRITE;
/*!40000 ALTER TABLE `tasks` DISABLE KEYS */;
INSERT INTO `tasks` VALUES (1,1,'A','ProjectX API — Push Contacts from SalesJourney','Build integration between SalesJourney (SJ) and ProjectX so contacts are automatically pushed with field mapping, retry logic, and duplicate handling.','API / Integration','high','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(2,2,'A','AI Chatbot Test Leads for ProjectX API','Ensure chatbot-generated leads flow correctly into ProjectX with proper \"AI chatbot\" tagging and no missing fields.','AI / Chatbot','high','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(3,3,'A','Add Sync for APAC Sales Chart','Ensure chart data is consistently and accurately updated from its source.','Data / Sync','med','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(4,4,'A','Macrokiosk SMS Blast — Reminders (Technical Build)','Build the SMS reminder blasting system via Macrokiosk API with scheduling, batch send, and compliance.','API / Automation','high','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(5,5,'A','MahSing Meeting — API Integration (Technical Rep)','Represent the technical side, clarify data flow and auth, and document all requirements.','Integration / Meeting','med','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(6,6,'A','WhatsApp Blast Report — UDA South (Manual)','Extract and compile WA blast performance data into a structured report with insights.','Reporting','low','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(7,7,'A','Update UDA South SMS Blast Dashboard','Add latest campaign data and fix missing metrics so the dashboard reflects actual performance.','Dashboard','low','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(8,8,'A','APAC Sales Chart — Logic Changes (Backend)','Implement backend data aggregation changes to ensure the chart shows accurate, correctly grouped numbers.','Backend / Data','med','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(9,9,'B','Klang Group AI Agent Setup','Setup and configure an AI agent for lead qualification / FAQ, integrated with WhatsApp, with optimised prompts.','AI / Chatbot','high','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(10,10,'B','Update Radium Email Credits (+100k)','Add 100,000 email credits to the Radium account and verify the balance is correct.','Credits / Admin','low','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(11,11,'B','Add Date Range to WhatsApp Credit Tracker','Add start and end date filters to improve credit tracking visibility and accuracy.','Tracking / Dashboard','med','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(12,12,'B','Spreadsheet — All Widgets in Subaccounts (Full Inventory)','Create a complete inventory of all widgets used across every subaccount, organised by account and type.','Reporting / Ops','med','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(13,13,'B','Summarised Spreadsheet — Widgets Overview','Aggregate the full inventory into a high-level view showing totals, usage frequency, duplicates, and unused widgets.','Reporting / Ops','med','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(14,14,'B','Credit Trackers + Sales Activity Report (All Accounts)','Build centralised WA + SMS credit monitoring across all accounts with daily/weekly reports and alerts.','Tracking / Reporting','high','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(15,15,'B','Add Dashboards in Klang Group','Build KPI dashboards with leads, conversion charts, and filters; refine based on user feedback.','Dashboard','high','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(16,16,'B','WA Link Generator for Sunsuria','Build a tool that generates properly encoded WhatsApp links dynamically from agent / project inputs.','Tool / Automation','med','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(17,17,'B','Macrokiosk SMS Blast — Reminders (Ops Coordination)','Ops-side coordination and oversight of the Macrokiosk reminder blast: templates, scheduling, compliance sign-off.','Ops / Coordination','high','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(18,18,'B','Update AGB Credits (+2000 WA)','Add 2,000 WhatsApp credits to the AGB account, verify, and log the transaction.','Credits / Admin','low','todo',NULL,'2026-04-14 14:41:30','2026-04-14 14:41:30'),(19,19,'B','Sync sj360 data to Mahsing Salesforce','Transfer relevant sales data from the sj360 system to the Mahsing Salesforce instance. This includes identifying necessary data fields, establishing a reliable transfer mechanism, and ensuring data integrity.','Data Integration','high','todo','2026-04-25','2026-04-14 17:27:59','2026-04-14 17:27:59');
/*!40000 ALTER TABLE `tasks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','member') NOT NULL DEFAULT 'member',
  `owner_code` char(1) DEFAULT NULL COMMENT 'A or B — links user to task owner',
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (1,'Admin','admin','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','admin',NULL,'2026-04-14 14:41:30'),(2,'Chloe','personA@yourcompany.com','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','member','A','2026-04-14 14:41:30'),(3,'Kai Ying','personB@yourcompany.com','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi','member','B','2026-04-14 14:41:30');
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'kpi_system'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-04-15  9:22:29
