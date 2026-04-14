-- ============================================================
--  SPRINT TASK TRACKER — MySQL Database
--  Run this in your GoDaddy phpMyAdmin or MySQL terminal
--  Create your database first, then run this script
-- ============================================================

-- USERS TABLE
CREATE TABLE IF NOT EXISTS `users` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `name`       VARCHAR(100)  NOT NULL,
  `email`      VARCHAR(150)  NOT NULL UNIQUE,
  `password`   VARCHAR(255)  NOT NULL,
  `role`       ENUM('admin','member') NOT NULL DEFAULT 'member',
  `owner_code` CHAR(1)       DEFAULT NULL COMMENT 'A or B — links user to task owner',
  `created_at` DATETIME      DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TASKS TABLE
CREATE TABLE IF NOT EXISTS `tasks` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `task_number` INT           NOT NULL COMMENT 'Display number e.g. 1–18',
  `owner`       CHAR(1)       NOT NULL COMMENT 'A or B',
  `name`        VARCHAR(255)  NOT NULL,
  `scope`       TEXT          NOT NULL,
  `category`    VARCHAR(100)  NOT NULL,
  `priority`    ENUM('high','med','low') NOT NULL DEFAULT 'med',
  `status`      ENUM('todo','inprog','done') NOT NULL DEFAULT 'todo',
  `due_date`    DATE          DEFAULT NULL,
  `created_at`  DATETIME      DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- SUBTASKS TABLE
CREATE TABLE IF NOT EXISTS `subtasks` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `task_id`     INT           NOT NULL,
  `label`       VARCHAR(255)  NOT NULL,
  `is_done`     TINYINT(1)    NOT NULL DEFAULT 0,
  `sort_order`  INT           NOT NULL DEFAULT 0,
  `updated_at`  DATETIME      DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`task_id`) REFERENCES `tasks`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- COMMENTS TABLE
CREATE TABLE IF NOT EXISTS `comments` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `task_id`    INT           NOT NULL,
  `user_id`    INT           NOT NULL,
  `body`       TEXT          NOT NULL,
  `created_at` DATETIME      DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`task_id`) REFERENCES `tasks`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ACTIVITY LOG TABLE
CREATE TABLE IF NOT EXISTS `activity_log` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `task_id`    INT           DEFAULT NULL,
  `user_id`    INT           DEFAULT NULL,
  `action`     VARCHAR(100)  NOT NULL COMMENT 'e.g. status_changed, comment_added',
  `detail`     TEXT          DEFAULT NULL,
  `created_at` DATETIME      DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`task_id`) REFERENCES `tasks`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
--  SEED: Default admin user
--  Password: admin123  (CHANGE THIS after first login)
-- ============================================================
INSERT INTO `users` (`name`, `email`, `password`, `role`, `owner_code`) VALUES
('Admin',    'admin@yourcompany.com',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', NULL),
('Person A', 'personA@yourcompany.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'member', 'A'),
('Person B', 'personB@yourcompany.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'member', 'B');
-- ^ All passwords are "password" (hashed). Change immediately in phpMyAdmin.

-- ============================================================
--  SEED: All 18 tasks
-- ============================================================
INSERT INTO `tasks` (`task_number`,`owner`,`name`,`scope`,`category`,`priority`,`status`) VALUES
(1,'A','ProjectX API — Push Contacts from SalesJourney','Build integration between SalesJourney (SJ) and ProjectX so contacts are automatically pushed with field mapping, retry logic, and duplicate handling.','API / Integration','high','todo'),
(2,'A','AI Chatbot Test Leads for ProjectX API','Ensure chatbot-generated leads flow correctly into ProjectX with proper "AI chatbot" tagging and no missing fields.','AI / Chatbot','high','todo'),
(3,'A','Add Sync for APAC Sales Chart','Ensure chart data is consistently and accurately updated from its source.','Data / Sync','med','todo'),
(4,'A','Macrokiosk SMS Blast — Reminders (Technical Build)','Build the SMS reminder blasting system via Macrokiosk API with scheduling, batch send, and compliance.','API / Automation','high','todo'),
(5,'A','MahSing Meeting — API Integration (Technical Rep)','Represent the technical side, clarify data flow and auth, and document all requirements.','Integration / Meeting','med','todo'),
(6,'A','WhatsApp Blast Report — UDA South (Manual)','Extract and compile WA blast performance data into a structured report with insights.','Reporting','low','todo'),
(7,'A','Update UDA South SMS Blast Dashboard','Add latest campaign data and fix missing metrics so the dashboard reflects actual performance.','Dashboard','low','todo'),
(8,'A','APAC Sales Chart — Logic Changes (Backend)','Implement backend data aggregation changes to ensure the chart shows accurate, correctly grouped numbers.','Backend / Data','med','todo'),
(9,'B','Klang Group AI Agent Setup','Setup and configure an AI agent for lead qualification / FAQ, integrated with WhatsApp, with optimised prompts.','AI / Chatbot','high','todo'),
(10,'B','Update Radium Email Credits (+100k)','Add 100,000 email credits to the Radium account and verify the balance is correct.','Credits / Admin','low','todo'),
(11,'B','Add Date Range to WhatsApp Credit Tracker','Add start and end date filters to improve credit tracking visibility and accuracy.','Tracking / Dashboard','med','todo'),
(12,'B','Spreadsheet — All Widgets in Subaccounts (Full Inventory)','Create a complete inventory of all widgets used across every subaccount, organised by account and type.','Reporting / Ops','med','todo'),
(13,'B','Summarised Spreadsheet — Widgets Overview','Aggregate the full inventory into a high-level view showing totals, usage frequency, duplicates, and unused widgets.','Reporting / Ops','med','todo'),
(14,'B','Credit Trackers + Sales Activity Report (All Accounts)','Build centralised WA + SMS credit monitoring across all accounts with daily/weekly reports and alerts.','Tracking / Reporting','high','todo'),
(15,'B','Add Dashboards in Klang Group','Build KPI dashboards with leads, conversion charts, and filters; refine based on user feedback.','Dashboard','high','todo'),
(16,'B','WA Link Generator for Sunsuria','Build a tool that generates properly encoded WhatsApp links dynamically from agent / project inputs.','Tool / Automation','med','todo'),
(17,'B','Macrokiosk SMS Blast — Reminders (Ops Coordination)','Ops-side coordination and oversight of the Macrokiosk reminder blast: templates, scheduling, compliance sign-off.','Ops / Coordination','high','todo'),
(18,'B','Update AGB Credits (+2000 WA)','Add 2,000 WhatsApp credits to the AGB account, verify, and log the transaction.','Credits / Admin','low','todo');

-- ============================================================
--  SEED: Subtasks (all 18 tasks)
-- ============================================================
INSERT INTO `subtasks` (`task_id`,`label`,`sort_order`) VALUES
-- Task 1
(1,'Understand SJ API: auth, endpoints, payload format',1),
(1,'Understand ProjectX API requirements: fields & validation',2),
(1,'Map fields: Name, Phone, Email, Source, Campaign',3),
(1,'Build middleware or script (cron / webhook based)',4),
(1,'Handle duplicate contacts',5),
(1,'Handle failed API calls with retry logic',6),
(1,'Add logging for debugging',7),
(1,'Test: new contact',8),
(1,'Test: missing fields',9),
(1,'Test: invalid phone format',10),
(1,'Deploy + monitor logs for first few days',11),
-- Task 2
(2,'Identify chatbot lead trigger points',1),
(2,'Verify leads tagged as "AI chatbot"',2),
(2,'Validate correct payload sent to ProjectX',3),
(2,'Compare manual leads vs chatbot leads',4),
(2,'Fix missing fields',5),
(2,'Fix wrong mappings',6),
(2,'Create test cases: different user responses',7),
(2,'Create test cases: edge cases (empty answers)',8),
(2,'Provide confirmation logs / screenshots',9),
-- Task 3
(3,'Identify data source',1),
(3,'Check sync frequency: real-time vs scheduled',2),
(3,'Validate numbers match source',3),
(3,'Monitor for missing data issues',4),
-- Task 4
(4,'Confirm credentials: username, password, sender ID, service ID',1),
(4,'Build API request structure',2),
(4,'Define message templates',3),
(4,'Handle scheduling',4),
(4,'Handle batch sending',5),
(4,'Add sent / failed logging',6),
(4,'Test small batch first',7),
(4,'Ensure formatting compliance',8),
(4,'Ensure opt-out handling',9),
-- Task 5
(5,'Prepare system architecture overview',1),
(5,'Prepare list of available APIs',2),
(5,'Clarify what MahSing needs + data flow direction',3),
(5,'Ask about rate limits',4),
(5,'Ask about authentication method',5),
(5,'Document requirements + action items',6),
(5,'Follow up with implementation plan',7),
-- Task 6
(6,'Extract: sent count',1),
(6,'Extract: delivered count',2),
(6,'Extract: failed count',3),
(6,'Compile into Excel / sheet',4),
(6,'Add success rate insights',5),
(6,'Deliver on schedule',6),
-- Task 7
(7,'Add latest campaign data',1),
(7,'Fix missing metrics',2),
(7,'Ensure dashboard reflects actual performance',3),
-- Task 8
(8,'Understand required changes',1),
(8,'Modify data aggregation logic',2),
(8,'Modify API responses',3),
(8,'Ensure correct grouping',4),
(8,'Ensure accurate numbers',5),
(8,'Validate against raw data',6),
-- Task 9
(9,'Define use case: lead qualification or FAQ answering',1),
(9,'Train prompts with company info',2),
(9,'Train prompts with project info',3),
(9,'Configure response tone',4),
(9,'Configure escalation rules (handover to human)',5),
(9,'Integrate with WhatsApp / chat channel',6),
(9,'Test: normal queries',7),
(9,'Test: out-of-scope questions',8),
(9,'Optimise: reduce hallucination',9),
(9,'Optimise: improve response accuracy',10),
-- Task 10
(10,'Access system',1),
(10,'Add 100,000 credits',2),
(10,'Verify balance updated correctly',3),
(10,'Log: date + reason',4),
-- Task 11
(11,'Modify tracker: add start date filter',1),
(11,'Modify tracker: add end date filter',2),
(11,'Ensure correct credit calculation per date range',3),
(11,'Validate historical data',4),
-- Task 12
(12,'List all subaccounts',1),
(12,'Extract widgets used + purpose per account',2),
(12,'Organise by account',3),
(12,'Organise by widget type',4),
-- Task 13
(13,'Aggregate data from main inventory sheet',1),
(13,'Show total widget count',2),
(13,'Show usage frequency per widget',3),
(13,'Highlight duplicates',4),
(13,'Highlight unused widgets',5),
-- Task 14
(14,'Track WA credits per account',1),
(14,'Track SMS credits per account',2),
(14,'Build daily usage report',3),
(14,'Build weekly usage report',4),
(14,'Add low credit warning alerts',5),
(14,'Add high usage spike alerts',6),
-- Task 15
(15,'Define KPI: leads',1),
(15,'Define KPI: conversions',2),
(15,'Build dashboard charts',3),
(15,'Build dashboard filters',4),
(15,'Ensure data accuracy',5),
(15,'Collect user feedback',6),
(15,'Refine based on feedback',7),
-- Task 16
(16,'Define wa.me URL format with encoded text',1),
(16,'Build input field: name',2),
(16,'Build input field: project',3),
(16,'Build input field: agent',4),
(16,'Properly encode message text',5),
(16,'Add optional link shortening',6),
(16,'Test on mobile',7),
(16,'Test on desktop',8),
(16,'Ensure no broken encoding',9),
-- Task 17
(17,'Confirm credentials with team',1),
(17,'Coordinate message templates',2),
(17,'Oversee scheduling plan',3),
(17,'Oversee batch plan',4),
(17,'Review sent logs',5),
(17,'Review failed logs',6),
(17,'Run small batch test',7),
(17,'Ensure compliance sign-off',8),
-- Task 18
(18,'Add 2,000 WA credits',1),
(18,'Verify update is correct',2),
(18,'Log transaction details',3);
