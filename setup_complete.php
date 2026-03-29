<?php
require_once 'db.php';

echo "Running schema alignment for current Exam Portal build...\n\n";

function ensureColumn($conn, $table, $column, $ddl)
{
    $check = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    if ($check && $check->num_rows === 0) {
        if ($conn->query("ALTER TABLE `{$table}` ADD COLUMN {$ddl}")) {
            echo "✓ Added column {$table}.{$column}\n";
        } else {
            echo "⚠ Could not add column {$table}.{$column}: {$conn->error}\n";
        }
    }
}

// Core tables
$conn->query("CREATE TABLE IF NOT EXISTS `ExamPortal_exams` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `access_code` varchar(50) DEFAULT NULL,
  `duration_minutes` int(11) DEFAULT 20,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

$conn->query("CREATE TABLE IF NOT EXISTS `ExamPortal_exam_questions` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

$conn->query("CREATE TABLE IF NOT EXISTS `ExamPortal_exam_schedules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `exam_id` int(11) NOT NULL,
  `batch_name` varchar(50) NOT NULL,
  `grad_year` int(11) NOT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `exam_id` (`exam_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

$conn->query("CREATE TABLE IF NOT EXISTS `ExamPortal_exam_results` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `exam_id` int(11) DEFAULT 0,
  `exam_name` varchar(100) NOT NULL,
  `category` varchar(50) DEFAULT NULL,
  `score` int(11) NOT NULL,
  `total_questions` int(11) NOT NULL,
  `time_taken` int(11) DEFAULT 0,
  `exam_date` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  KEY `exam_id` (`exam_id`),
  KEY `category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

// Backward-compat columns for older installs
ensureColumn($conn, 'ExamPortal_engine_user', 'batch', "`batch` varchar(10) DEFAULT 'A'");
ensureColumn($conn, 'ExamPortal_engine_user', 'year', "`year` int(4) DEFAULT 2025");

ensureColumn($conn, 'ExamPortal_exam_questions', 'image_path', "`image_path` varchar(255) DEFAULT NULL");
ensureColumn($conn, 'ExamPortal_exam_questions', 'indexed_hash', "`indexed_hash` varchar(40) DEFAULT NULL");
ensureColumn($conn, 'ExamPortal_exam_questions', 'exam_id', "`exam_id` int(11) DEFAULT NULL");
ensureColumn($conn, 'ExamPortal_exam_questions', 'sort_order', "`sort_order` int(11) DEFAULT 0");

ensureColumn($conn, 'ExamPortal_exam_results', 'exam_id', "`exam_id` int(11) DEFAULT 0");
ensureColumn($conn, 'ExamPortal_exam_results', 'exam_name', "`exam_name` varchar(100) NOT NULL DEFAULT 'Exam'");
ensureColumn($conn, 'ExamPortal_exam_results', 'category', "`category` varchar(50) DEFAULT NULL");
ensureColumn($conn, 'ExamPortal_exam_results', 'total_questions', "`total_questions` int(11) NOT NULL DEFAULT 0");
ensureColumn($conn, 'ExamPortal_exam_results', 'time_taken', "`time_taken` int(11) DEFAULT 0");

// Normalize legacy results that had exam_id = 0 but valid category.
$conn->query("UPDATE `ExamPortal_exam_results`
              SET exam_id = CRC32(category)
              WHERE exam_id = 0 AND category IS NOT NULL AND category <> ''");

// Backfill category for dynamic exam rows created before category persistence.
$conn->query("UPDATE `ExamPortal_exam_results` r
              INNER JOIN `ExamPortal_exams` e ON r.exam_id = e.id
              SET r.category = CONCAT('dynamic_', r.exam_id)
              WHERE r.category IS NULL OR r.category = ''");

// Deduplicate per user+exam for single-attempt enforcement.
$conn->query("DELETE r1 FROM `ExamPortal_exam_results` r1
              INNER JOIN `ExamPortal_exam_results` r2
              ON r1.user_id = r2.user_id
              AND r1.exam_id = r2.exam_id
              AND r1.id < r2.id");

// Add single-attempt unique key if not present.
$idxRes = $conn->query("SHOW INDEX FROM `ExamPortal_exam_results` WHERE Key_name = 'uniq_user_exam'");
if ($idxRes && $idxRes->num_rows === 0) {
    if ($conn->query("ALTER TABLE `ExamPortal_exam_results` ADD UNIQUE KEY `uniq_user_exam` (`user_id`, `exam_id`)")) {
        echo "✓ Added unique key uniq_user_exam on ExamPortal_exam_results\n";
    } else {
        echo "⚠ Could not add unique key uniq_user_exam: {$conn->error}\n";
    }
}

// Add category index if not present.
$idxCategoryRes = $conn->query("SHOW INDEX FROM `ExamPortal_exam_results` WHERE Key_name = 'category'");
if ($idxCategoryRes && $idxCategoryRes->num_rows === 0) {
    if ($conn->query("ALTER TABLE `ExamPortal_exam_results` ADD KEY `category` (`category`)")) {
        echo "✓ Added index category on ExamPortal_exam_results\n";
    } else {
        echo "⚠ Could not add index category: {$conn->error}\n";
    }
}

echo "\n✓ Schema alignment completed.\n";
$conn->close();
?>
