-- Core tables
CREATE TABLE `user` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `user_type` enum('student','counsellor','admin') NOT NULL,
  PRIMARY KEY (`user_id`)
);

CREATE TABLE `department` (
  `dept_id` int(11) NOT NULL AUTO_INCREMENT,
  `dept_name` varchar(100) NOT NULL,
  PRIMARY KEY (`dept_id`)
);

CREATE TABLE `subject` (
  `subj_id` int(11) NOT NULL AUTO_INCREMENT,
  `subj_name` varchar(100) NOT NULL,
  `dept_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`subj_id`),
  FOREIGN KEY (`dept_id`) REFERENCES `department`(`dept_id`)
);

CREATE TABLE `activity_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `log_date` date NOT NULL,
  `log_type` enum('study','wellness') NOT NULL,
  PRIMARY KEY (`log_id`),
  FOREIGN KEY (`user_id`) REFERENCES `user`(`user_id`)
);

CREATE TABLE `study_session` (
  `log_id` int(11) NOT NULL,
  `subj_id` int(11) NOT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `focus_rating` int(11) NOT NULL,
  PRIMARY KEY (`log_id`),
  FOREIGN KEY (`log_id`) REFERENCES `activity_log`(`log_id`),
  FOREIGN KEY (`subj_id`) REFERENCES `subject`(`subj_id`)
);

CREATE TABLE `wellness_log` (
  `log_id` int(11) NOT NULL,
  `sleep_hours` decimal(4,1) DEFAULT NULL,
  `stress_level` int(11) DEFAULT NULL,
  `mood_score` int(11) DEFAULT NULL,
  PRIMARY KEY (`log_id`),
  FOREIGN KEY (`log_id`) REFERENCES `activity_log`(`log_id`)
);

CREATE TABLE `study_group` (
  `grp_id` int(11) NOT NULL AUTO_INCREMENT,
  `group_name` varchar(100) NOT NULL,
  PRIMARY KEY (`grp_id`)
);

CREATE TABLE `group_member` (
  `user_id` int(11) NOT NULL,
  `grp_id` int(11) NOT NULL,
  `joined_date` date DEFAULT NULL,
  FOREIGN KEY (`user_id`) REFERENCES `user`(`user_id`),
  FOREIGN KEY (`grp_id`) REFERENCES `study_group`(`grp_id`)
);

-- UPDATED Feature 1: Tutor Requests
CREATE TABLE `tutor_request` (
  `request_id` int(11) NOT NULL AUTO_INCREMENT,
  `requester_id` int(11) NOT NULL,   -- student who needs help
  `tutor_id` int(11) NOT NULL,       -- student who will tutor
  `subj_id` int(11) NOT NULL,
  `status` enum('Pending','Accepted','Rejected') DEFAULT 'Pending',
  `requested_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`request_id`),
  FOREIGN KEY (`requester_id`) REFERENCES `user`(`user_id`),
  FOREIGN KEY (`tutor_id`) REFERENCES `user`(`user_id`),
  FOREIGN KEY (`subj_id`) REFERENCES `subject`(`subj_id`)
);

-- UPDATED Feature 3: Burnout alert + Case Management
CREATE TABLE `burnout_alert` (
  `alert_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `risk_level` int(11) DEFAULT NULL,
  `alert_date` date DEFAULT NULL,
  `priority` enum('Low','Medium','High') DEFAULT 'Medium',
  `case_status` enum('Pending','In Progress','Resolved') DEFAULT 'Pending',
  `notes` text DEFAULT NULL,
  PRIMARY KEY (`alert_id`),
  FOREIGN KEY (`user_id`) REFERENCES `user`(`user_id`)
);

CREATE TABLE `intervention` (
  `intervention_id` int(11) NOT NULL AUTO_INCREMENT,
  `alert_id` int(11) NOT NULL,
  `meeting_date` date DEFAULT NULL,
  `resolution_status` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`intervention_id`),
  FOREIGN KEY (`alert_id`) REFERENCES `burnout_alert`(`alert_id`)
);

-- UPDATED Feature 5: Leaderboard Challenges
CREATE TABLE `challenge` (
  `challenge_id` int(11) NOT NULL AUTO_INCREMENT,
  `challenger_id` int(11) NOT NULL,
  `challenged_id` int(11) NOT NULL,
  `status` enum('Pending','Accepted','Completed') DEFAULT 'Pending',
  `winner_id` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`challenge_id`),
  FOREIGN KEY (`challenger_id`) REFERENCES `user`(`user_id`),
  FOREIGN KEY (`challenged_id`) REFERENCES `user`(`user_id`)
);

-- UPDATED Feature 6: Achievement system (database-driven)
CREATE TABLE `achievement` (
  `achv_id` int(11) NOT NULL AUTO_INCREMENT,
  `achv_name` varchar(100) NOT NULL,
  `achv_icon` varchar(10) NOT NULL,
  `required_hours` decimal(5,1) NOT NULL,
  PRIMARY KEY (`achv_id`)
);

CREATE TABLE `user_achievement` (
  `user_id` int(11) NOT NULL,
  `achv_id` int(11) NOT NULL,
  `earned_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `achv_id`),
  FOREIGN KEY (`user_id`) REFERENCES `user`(`user_id`),
  FOREIGN KEY (`achv_id`) REFERENCES `achievement`(`achv_id`)
);