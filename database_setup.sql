-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Apr 07, 2026 at 07:04 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

Create database engine_db;
USE engine_db;
--

-- --------------------------------------------------------

--
-- Table structure for table `ExamPortal_engine_user`
--

CREATE TABLE `ExamPortal_engine_user` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` varchar(50) DEFAULT 'user',
  `batch` varchar(10) DEFAULT 'A',
  `year` int(4) DEFAULT 2025
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ExamPortal_engine_user`
--

INSERT INTO `ExamPortal_engine_user` (`id`, `username`, `email`, `password`, `role`, `batch`, `year`) VALUES
(1, 'admin', NULL, 'admin123', 'admin', 'A', 2025),
(2, 'trainer', NULL, 'trainer123', 'trainer', 'A', 2025),
(3, 'user', 'user@sa.com', 'user123', 'user', 'A', 2029);

-- --------------------------------------------------------

--
-- Table structure for table `ExamPortal_exams`
--

CREATE TABLE `ExamPortal_exams` (
  `id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `access_code` varchar(50) DEFAULT NULL,
  `duration_minutes` int(11) DEFAULT 20,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ExamPortal_exams`
--

INSERT INTO `ExamPortal_exams` (`id`, `title`, `access_code`, `duration_minutes`, `created_by`, `created_at`, `is_active`) VALUES
(9, 'Mirror Images', NULL, 20, 2, '2026-04-07 22:23:55', 1);

-- --------------------------------------------------------

--
-- Table structure for table `ExamPortal_exam_questions`
--

CREATE TABLE `ExamPortal_exam_questions` (
  `id` int(11) NOT NULL,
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
  `difficulty_level` varchar(20) DEFAULT 'Medium'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ExamPortal_exam_questions`
--

INSERT INTO `ExamPortal_exam_questions` (`id`, `question_text`, `option_a`, `option_b`, `option_c`, `option_d`, `correct_answer`, `category`, `indexed_hash`, `image_path`, `exam_id`, `sort_order`, `difficulty_level`) VALUES
(1, 'A sum of money at simple interest amounts to Rs. 815 in 3 years and to Rs. 854 in 4 years. The sum is:', '650', '690', '698', '700', 'c', 'aptitude', '56070627ff57f89d73571628d00b9e3b60d94358', NULL, NULL, 0, 'Medium'),
(2, 'If 20% of a = b, then b% of 20 is the same as:', '4% of a', '5% of a', '20% of a', 'None of these', 'a', 'aptitude', '65ab88844936b55e181dadaef0634ca2539345af', NULL, NULL, 0, 'Medium'),
(3, 'A train running at the speed of 60 km/hr crosses a pole in 9 seconds. What is the length of the train?', '120 metres', '180 metres', '324 metres', '150 metres', 'd', 'aptitude', 'cbad9526293d14abae9eac22240d1bc68919ca4f', NULL, NULL, 0, 'Medium'),
(4, 'Which data structure uses the LIFO (Last In First Out) principle?', 'Queue', 'Stack', 'Linked List', 'Array', 'b', 'technical', '715df3f84ec544e020094eaa847def8099b8172c', NULL, NULL, 0, 'Medium'),
(5, 'What does HTML stand for?', 'Hyper Text Markup Language', 'High Tech Markup Language', 'Hyper Tabular Main Language', 'None of these', 'a', 'technical', '03ffe2ec32fee606aacca3e74bd7f1a5afea1465', NULL, NULL, 0, 'Medium'),
(6, 'In C++, which of the following is used for input?', 'printf', 'scanf', 'cout', 'cin', 'b', 'technical', 'ae5f7facac9ca83550f034831711081ca8e7fd2f', NULL, NULL, 0, 'Medium'),
(7, 'Choose the word which is most nearly the SAME in meaning as the word: ABANDON', 'Keep', 'Forsake', 'Support', 'Adopt', 'b', 'verbal', 'dac447a6d2bfb45d7f7966865a7463b73d231be0', NULL, NULL, 0, 'Medium'),
(8, 'Fill in the blank: He is blind ____ his own faults.', 'with', 'to', 'of', 'for', 'b', 'verbal', '25ebdd56f6e767c61756b01aa9f560abb2cf3793', NULL, NULL, 0, 'Medium'),
(9, 'Find the correctly spelt word:', 'Efficient', 'Efficent', 'Effecient', 'Efficant', 'a', 'verbal', 'd8d7444b39c071650747ebc01665846df22c8be8', NULL, NULL, 0, 'Medium'),
(10, 'I prefer working in a team rather than working alone.', 'Strongly Disagree', 'Disagree', 'Agree', 'Strongly Agree', 'd', 'psychometric', '3d9cb1d8aa1cc62c3da4f7440398cab3c9fe8a7c', NULL, NULL, 0, 'Medium'),
(11, 'How do you handle high-pressure deadlines?', 'I panic and lose focus', 'I work slower to avoid errors', 'I prioritize and stay calm', 'I ask others to do my work', 'c', 'psychometric', '4d5370386ee01e1ee621e3aaf457614ddd90ac70', NULL, NULL, 0, 'Medium'),
(12, 'I find it easy to start conversations with new people.', 'Never', 'Rarely', 'Sometimes', 'Often', 'd', 'psychometric', '420014ee6a5a50b4b5e7e5b0b49742ced5349207', NULL, NULL, 0, 'Medium'),
(13, 'When solving a problem, do you rely more on logic or intuition?', 'Completely Logic', 'Mostly Logic', 'Mostly Intuition', 'Completely Intuition', 'a', 'psychometric', 'd94b99fc7b30ed65fa9e01f6011f1fa7455fea3b', NULL, NULL, 0, 'Medium'),
(14, 'I tend to plan my day in detail rather than being spontaneous.', 'Strongly Disagree', 'Disagree', 'Agree', 'Strongly Agree', 'd', 'psychometric', 'ffefef943517544552f4a7d655511db4b29b9c45', NULL, NULL, 0, 'Medium'),
(40, '[html]Solve this<br><img src=\"https://drive.google.com/file/d/1jZBRuE-fKVmnbTyP-46QytG9vJsTkNCq/view?usp=drive_link\">', '1', '2', '3', '4', 'a', 'Aptitude', 'c4a6292e381578022b466ac1f0b0a1e16766cfde', NULL, 9, 0, 'Medium'),
(41, '[html]Solve this<br><img src=\"https://drive.google.com/file/d/13DOFbabaVozU4zIjUViGwgkvFvEWa80B/view?usp=drive_link\">', '1', '2', '3', '4', 'b', 'Aptitude', '61702d2b7a96af97909b99f77f2a7accc9deb5c7', NULL, 9, 0, 'Medium'),
(42, '[html]Solve this<br><img src=\"https://drive.google.com/file/d/1rZvBXV-_Kew2uk6ILNwRu9Uhq6FCJD2G/view?usp=drive_link\">', '1', 'https://drive.google.com/file/d/13DOFbabaVozU4zIjUViGwgkvFvEWa80B/view?usp=drive_link', '3', '4', 'c', 'Aptitude', '8907a3a8059bf7b92937191f258f35cd6fee63ed', NULL, 9, 0, 'Medium'),
(43, '[html]Solve this<br><img src=\"https://drive.google.com/file/d/1laka3JRhhESPA83SoQax1apex_BjA20I/view?usp=drive_link\">', '1', '2', '3', '4', 'd', 'Aptitude', 'f9a5a7781211a83220d84e264c2f88955c136e50', NULL, 9, 0, 'Medium'),
(44, '[html]Solve this<br><img src=\"https://drive.google.com/file/d/1KuTgeJsQlmP9STyyUGijy082rj-jtbed/view?usp=drive_link\">', '1', '2', '3', '4', 'c', 'Aptitude', 'b77bdef376bccbbee320c8f3264b8f2c75dd382c', NULL, 9, 0, 'Medium');

-- --------------------------------------------------------

--
-- Table structure for table `ExamPortal_exam_results`
--

CREATE TABLE `ExamPortal_exam_results` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `exam_id` int(11) DEFAULT 0,
  `schedule_id` int(11) DEFAULT NULL,
  `exam_name` varchar(100) NOT NULL,
  `category` varchar(50) DEFAULT NULL,
  `score` int(11) NOT NULL,
  `total_questions` int(11) NOT NULL,
  `time_taken` int(11) DEFAULT 0,
  `exam_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `integrity_report` longtext DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ExamPortal_exam_results`
--

INSERT INTO `ExamPortal_exam_results` (`id`, `user_id`, `exam_id`, `schedule_id`, `exam_name`, `category`, `score`, `total_questions`, `time_taken`, `exam_date`) VALUES
(1, 3, 5, 2, 'Mirror Images', 'dynamic_5', 5, 5, 19, '2026-04-07 21:31:46');

-- --------------------------------------------------------

--
-- Table structure for table `ExamPortal_exam_schedules`
--

CREATE TABLE `ExamPortal_exam_schedules` (
  `id` int(11) NOT NULL,
  `exam_id` int(11) NOT NULL,
  `batch_name` varchar(50) NOT NULL,
  `grad_year` int(11) NOT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ExamPortal_exam_schedules`
--

INSERT INTO `ExamPortal_exam_schedules` (`id`, `exam_id`, `batch_name`, `grad_year`, `start_time`, `end_time`, `is_active`) VALUES
(6, 9, 'A', 2029, '2026-04-07 22:25:00', '2026-04-07 22:30:00', 1);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `ExamPortal_engine_user`
--
ALTER TABLE `ExamPortal_engine_user`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `ExamPortal_exams`
--
ALTER TABLE `ExamPortal_exams`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `ExamPortal_exam_questions`
--
ALTER TABLE `ExamPortal_exam_questions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `category` (`category`),
  ADD KEY `exam_id` (`exam_id`),
  ADD KEY `indexed_hash` (`indexed_hash`);

--
-- Indexes for table `ExamPortal_exam_results`
--
ALTER TABLE `ExamPortal_exam_results`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_user_exam_schedule` (`user_id`,`exam_id`,`schedule_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `exam_id` (`exam_id`),
  ADD KEY `schedule_id` (`schedule_id`),
  ADD KEY `category` (`category`);

--
-- Indexes for table `ExamPortal_exam_schedules`
--
ALTER TABLE `ExamPortal_exam_schedules`
  ADD PRIMARY KEY (`id`),
  ADD KEY `exam_id` (`exam_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `ExamPortal_engine_user`
--
ALTER TABLE `ExamPortal_engine_user`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=47;

--
-- AUTO_INCREMENT for table `ExamPortal_exams`
--
ALTER TABLE `ExamPortal_exams`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `ExamPortal_exam_questions`
--
ALTER TABLE `ExamPortal_exam_questions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=45;

--
-- AUTO_INCREMENT for table `ExamPortal_exam_results`
--
ALTER TABLE `ExamPortal_exam_results`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `ExamPortal_exam_schedules`
--
ALTER TABLE `ExamPortal_exam_schedules`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
