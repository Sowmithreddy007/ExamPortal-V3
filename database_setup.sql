-- Full Database Setup Script for Exam Portal
-- Merged from engine_db.sql, update_schema.sql, and full_database_setup.sql

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+05:30";

-- 1. Create Database
CREATE DATABASE IF NOT EXISTS `engine_db`;
USE `engine_db`;

-- 2. Drop Tables if they exist
DROP TABLE IF EXISTS `ExamPortal_exam_results`;
DROP TABLE IF EXISTS `ExamPortal_exam_schedules`;
DROP TABLE IF EXISTS `ExamPortal_exam_questions`;
DROP TABLE IF EXISTS `ExamPortal_exams`;
DROP TABLE IF EXISTS `ExamPortal_engine_user`;

-- 3. Create Users Table
CREATE TABLE `ExamPortal_engine_user` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(50) DEFAULT 'user',
  `batch` varchar(10) DEFAULT 'A',
  `year` int(4) DEFAULT 2025,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `ExamPortal_engine_user` (`id`, `username`, `password`, `role`, `batch`, `year`) VALUES
(1, 'admin', 'admin123', 'admin', 'A', 2025),
(2, 'trainer', 'trainer123', 'trainer', 'A', 2025),
(3, 'user', 'user123', 'user', 'A', 2025);

-- 4. Create Exams Table
CREATE TABLE `ExamPortal_exams` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `access_code` varchar(50) DEFAULT NULL,
  `duration_minutes` int(11) DEFAULT 20,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `ExamPortal_exams` (`title`, `duration_minutes`, `is_active`) VALUES 
('Aptitude Exam', 20, 1),
('Technical Exam', 30, 1),
('Verbal Exam', 15, 1);

-- 5. Create Questions Table
CREATE TABLE `ExamPortal_exam_questions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `question_text` text DEFAULT NULL,
  `option_a` varchar(255) DEFAULT NULL,
  `option_b` varchar(255) DEFAULT NULL,
  `option_c` varchar(255) DEFAULT NULL,
  `option_d` varchar(255) DEFAULT NULL,
  `correct_answer` varchar(1) DEFAULT NULL,
  `category` varchar(100) DEFAULT NULL,
  `indexed_hash` varchar(40) DEFAULT NULL,
  `image_path` varchar(255) DEFAULT NULL,
  `exam_id` int(11) DEFAULT NULL,
  `sort_order` int(11) DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `category` (`category`),
  KEY `exam_id` (`exam_id`),
  KEY `indexed_hash` (`indexed_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `ExamPortal_exam_questions` (`id`, `question_text`, `option_a`, `option_b`, `option_c`, `option_d`, `correct_answer`, `category`) VALUES
(1, 'A sum of money at simple interest amounts to Rs. 815 in 3 years and to Rs. 854 in 4 years. The sum is:', '650', '690', '698', '700', 'c', 'aptitude'),
(2, 'If 20% of a = b, then b% of 20 is the same as:', '4% of a', '5% of a', '20% of a', 'None of these', 'a', 'aptitude'),
(3, 'A train running at the speed of 60 km/hr crosses a pole in 9 seconds. What is the length of the train?', '120 metres', '180 metres', '324 metres', '150 metres', 'd', 'aptitude'),
(4, 'Which data structure uses the LIFO (Last In First Out) principle?', 'Queue', 'Stack', 'Linked List', 'Array', 'b', 'technical'),
(5, 'What does HTML stand for?', 'Hyper Text Markup Language', 'High Tech Markup Language', 'Hyper Tabular Main Language', 'None of these', 'a', 'technical'),
(6, 'In C++, which of the following is used for input?', 'printf', 'scanf', 'cout', 'cin', 'b', 'technical'),
(7, 'Choose the word which is most nearly the SAME in meaning as the word: ABANDON', 'Keep', 'Forsake', 'Support', 'Adopt', 'b', 'verbal'),
(8, 'Fill in the blank: He is blind ____ his own faults.', 'with', 'to', 'of', 'for', 'b', 'verbal'),
(9, 'Find the correctly spelt word:', 'Efficient', 'Efficent', 'Effecient', 'Efficant', 'a', 'verbal'),
(10, 'I prefer working in a team rather than working alone.', 'Strongly Disagree', 'Disagree', 'Agree', 'Strongly Agree', 'd', 'psychometric'),
(11, 'How do you handle high-pressure deadlines?', 'I panic and lose focus', 'I work slower to avoid errors', 'I prioritize and stay calm', 'I ask others to do my work', 'c', 'psychometric'),
(12, 'I find it easy to start conversations with new people.', 'Never', 'Rarely', 'Sometimes', 'Often', 'd', 'psychometric'),
(13, 'When solving a problem, do you rely more on logic or intuition?', 'Completely Logic', 'Mostly Logic', 'Mostly Intuition', 'Completely Intuition', 'a', 'psychometric'),
(14, 'I tend to plan my day in detail rather than being spontaneous.', 'Strongly Disagree', 'Disagree', 'Agree', 'Strongly Agree', 'd', 'psychometric');

-- 6. Create Schedules Table
CREATE TABLE `ExamPortal_exam_schedules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `exam_id` int(11) NOT NULL,
  `batch_name` varchar(50) NOT NULL,
  `grad_year` int(11) NOT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `exam_id` (`exam_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 7. Create Results Table
CREATE TABLE `ExamPortal_exam_results` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `exam_id` int(11) DEFAULT 0,
  `schedule_id` int(11) DEFAULT NULL,
  `exam_name` varchar(100) NOT NULL,
  `category` varchar(50) DEFAULT NULL,
  `score` int(11) NOT NULL,
  `total_questions` int(11) NOT NULL,
  `time_taken` int(11) DEFAULT 0,
  `exam_date` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_user_exam_schedule` (`user_id`, `exam_id`, `schedule_id`),
  KEY `user_id` (`user_id`),
  KEY `exam_id` (`exam_id`),
  KEY `schedule_id` (`schedule_id`),
  KEY `category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Result rows are intentionally not seeded so one-attempt rules remain clean for fresh installs.

COMMIT;
