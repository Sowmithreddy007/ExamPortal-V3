<?php
// scripts/fix_db_schema.php
// Run this to fix missing tables and columns without losing data

require_once __DIR__ . '/../db.php';

function checkAndAddColumn($conn, $table, $column, $definition)
{
    $check = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
    if ($check->num_rows == 0) {
        $sql = "ALTER TABLE `$table` ADD COLUMN `$column` $definition";
        if ($conn->query($sql)) {
            echo "✅ Added column `$column` to `$table`.\n";
        } else {
            echo "❌ Failed to add `$column`: " . $conn->error . "\n";
        }
    } else {
        echo "ℹ️ Column `$column` already exists in `$table`.\n";
    }
}

function ensureUniqueIndex($conn, $table, $indexName, $indexSql)
{
    $check = $conn->query("SHOW INDEX FROM `$table` WHERE Key_name = '$indexName'");
    if ($check && $check->num_rows == 0) {
        if ($conn->query($indexSql)) {
            echo "✅ Added index `$indexName` on `$table`.\n";
        } else {
            echo "❌ Failed to add index `$indexName`: " . $conn->error . "\n";
        }
    } else {
        echo "ℹ️ Index `$indexName` already exists on `$table`.\n";
    }
}

function ensureIndex($conn, $table, $indexName, $indexSql)
{
    $check = $conn->query("SHOW INDEX FROM `$table` WHERE Key_name = '$indexName'");
    if ($check && $check->num_rows == 0) {
        if ($conn->query($indexSql)) {
            echo "✅ Added index `$indexName` on `$table`.\n";
        } else {
            echo "❌ Failed to add index `$indexName`: " . $conn->error . "\n";
        }
    } else {
        echo "ℹ️ Index `$indexName` already exists on `$table`.\n";
    }
}

echo "Starting Database Schema Fixes...\n\n";

// 1. Create ExamPortal_exams Table
$sql = "CREATE TABLE IF NOT EXISTS `ExamPortal_exams` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `access_code` varchar(50) DEFAULT NULL,
  `duration_minutes` int(11) DEFAULT 20,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

if ($conn->query($sql)) {
    echo "✅ Checked/Created `ExamPortal_exams` table.\n";
} else {
    echo "❌ Error creating `ExamPortal_exams`: " . $conn->error . "\n";
}

// 2. Create ExamPortal_exam_schedules Table
$sql = "CREATE TABLE IF NOT EXISTS `ExamPortal_exam_schedules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `exam_id` int(11) NOT NULL,
  `batch_name` varchar(50) NOT NULL,
  `grad_year` int(11) NOT NULL,
  `start_time` datetime NOT NULL,
  `end_time` datetime NOT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `exam_id` (`exam_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

if ($conn->query($sql)) {
    echo "✅ Checked/Created `ExamPortal_exam_schedules` table.\n";
} else {
    echo "❌ Error creating `ExamPortal_exam_schedules`: " . $conn->error . "\n";
}

// 3. Fix ExamPortal_exam_questions
checkAndAddColumn($conn, 'ExamPortal_exam_questions', 'exam_id', 'INT(11) DEFAULT NULL');
checkAndAddColumn($conn, 'ExamPortal_exam_questions', 'sort_order', 'INT(11) DEFAULT 0');

// 4. Fix ExamPortal_engine_user
checkAndAddColumn($conn, 'ExamPortal_engine_user', 'email', 'VARCHAR(100) DEFAULT NULL');
checkAndAddColumn($conn, 'ExamPortal_engine_user', 'batch', 'VARCHAR(10) DEFAULT \'A\'');
checkAndAddColumn($conn, 'ExamPortal_engine_user', 'year', 'INT(4) DEFAULT 2025');

// 5. Fix ExamPortal_exam_results
checkAndAddColumn($conn, 'ExamPortal_exam_results', 'exam_id', 'INT(11) DEFAULT 0');
checkAndAddColumn($conn, 'ExamPortal_exam_results', 'exam_name', 'VARCHAR(100) NOT NULL DEFAULT \'Exam\'');
checkAndAddColumn($conn, 'ExamPortal_exam_results', 'category', 'VARCHAR(50) DEFAULT NULL');
checkAndAddColumn($conn, 'ExamPortal_exam_results', 'total_questions', 'INT(11) NOT NULL DEFAULT 0');
checkAndAddColumn($conn, 'ExamPortal_exam_results', 'time_taken', 'INT(11) DEFAULT 0');
ensureUniqueIndex(
    $conn,
    'ExamPortal_exam_results',
    'uniq_user_exam',
    "ALTER TABLE `ExamPortal_exam_results` ADD UNIQUE KEY `uniq_user_exam` (`user_id`, `exam_id`)"
);
ensureIndex(
    $conn,
    'ExamPortal_exam_results',
    'category',
    "ALTER TABLE `ExamPortal_exam_results` ADD KEY `category` (`category`)"
);

// Backfill category for legacy dynamic rows where category was not stored.
$backfillSql = "UPDATE `ExamPortal_exam_results` r
                INNER JOIN `ExamPortal_exams` e ON r.exam_id = e.id
                SET r.category = CONCAT('dynamic_', r.exam_id)
                WHERE (r.category IS NULL OR r.category = '')";
if ($conn->query($backfillSql)) {
    echo "✅ Backfilled missing category values in `ExamPortal_exam_results`.\n";
} else {
    echo "❌ Failed to backfill category values: " . $conn->error . "\n";
}

echo "\n✨ Database Fixes Complete! You can now use the Import and Edit features.\n";
?>
