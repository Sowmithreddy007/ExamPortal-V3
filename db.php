<?php
// Database configuration — uses environment variables when available.
// Set these in your GoDaddy cPanel → PHP Settings, or in a .env file.
// Fallbacks are for local development only.
$servername = getenv('DB_HOST') ?: "localhost";
$db_username = getenv('DB_USER') ?: "root";
$db_password = getenv('DB_PASS') ?: "Sowmith@DB07";
$dbname = getenv('DB_NAME') ?: "engine_db";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($servername, $db_username, $db_password, $dbname);
} catch (mysqli_sql_exception $e) {
    $requestUri = $_SERVER['REQUEST_URI'] ?? '';
    $isApiRequest = strpos($requestUri, '/api/') !== false;

    if ($isApiRequest) {
        if (!headers_sent()) {
            http_response_code(503);
            header('Content-Type: application/json');
        }
        echo json_encode([
            'success' => false,
            'error' => 'Database is temporarily unavailable. Please restart MySQL/XAMPP and try again.'
        ]);
        exit();
    }

    die("Database connection failed. Please restart MySQL/XAMPP and try again.");
}

// Set Timezone to IST (Asia/Kolkata) to match DB
date_default_timezone_set('Asia/Kolkata');

// Set charset to UTF-8
$conn->set_charset("utf8mb4");

// Results schema migration for schedule-wise attempts.
// Allows the same exam to be attempted across different schedule slots.
function ensureResultsScheduleSchema($conn)
{
    $columnCheck = $conn->query("SHOW COLUMNS FROM ExamPortal_exam_results LIKE 'schedule_id'");
    if ($columnCheck && $columnCheck->num_rows === 0) {
        $conn->query("ALTER TABLE ExamPortal_exam_results ADD COLUMN schedule_id INT NULL AFTER exam_id");
        $conn->query("ALTER TABLE ExamPortal_exam_results ADD KEY idx_schedule_id (schedule_id)");
    }

    $uniqueIndexes = [];
    $indexResult = $conn->query("SHOW INDEX FROM ExamPortal_exam_results WHERE Non_unique = 0");
    if ($indexResult) {
        while ($idx = $indexResult->fetch_assoc()) {
            $keyName = (string) ($idx['Key_name'] ?? '');
            $seq = intval($idx['Seq_in_index'] ?? 0);
            $col = strtolower((string) ($idx['Column_name'] ?? ''));
            if ($keyName === '' || $seq <= 0 || $col === '') {
                continue;
            }
            if (!isset($uniqueIndexes[$keyName])) {
                $uniqueIndexes[$keyName] = [];
            }
            $uniqueIndexes[$keyName][$seq] = $col;
        }
    }

    $hasScheduleUnique = false;
    foreach ($uniqueIndexes as $keyName => $colsBySeq) {
        ksort($colsBySeq);
        $cols = array_values($colsBySeq);

        if ($cols === ['user_id', 'exam_id']) {
            $conn->query("ALTER TABLE ExamPortal_exam_results DROP INDEX `$keyName`");
            continue;
        }

        if ($cols === ['user_id', 'exam_id', 'schedule_id']) {
            $hasScheduleUnique = true;
        }
    }

    if (!$hasScheduleUnique) {
        $conn->query("ALTER TABLE ExamPortal_exam_results ADD UNIQUE KEY uniq_user_exam_schedule (user_id, exam_id, schedule_id)");
    }

    // Integrity Proctoring Schema
    $integrityCheck = $conn->query("SHOW COLUMNS FROM ExamPortal_exam_results LIKE 'integrity_report'");
    if ($integrityCheck && $integrityCheck->num_rows === 0) {
        $conn->query("ALTER TABLE ExamPortal_exam_results ADD COLUMN integrity_report LONGTEXT NULL AFTER exam_date");
    }

    // Advanced Backend Analytics Schema
    $colsToAdd = [
        'responses_json' => 'LONGTEXT NULL',
        'time_analysis_json' => 'LONGTEXT NULL',
        'trainer_feedback' => 'TEXT NULL'
    ];
    foreach ($colsToAdd as $col => $def) {
        $check = $conn->query("SHOW COLUMNS FROM ExamPortal_exam_results LIKE '$col'");
        if ($check && $check->num_rows === 0) {
            $conn->query("ALTER TABLE ExamPortal_exam_results ADD COLUMN $col $def");
        }
    }

    // User Stats & Gamification Table
    $conn->query("CREATE TABLE IF NOT EXISTS ExamPortal_user_stats (
        user_id INT PRIMARY KEY,
        current_streak INT DEFAULT 0,
        longest_streak INT DEFAULT 0,
        last_exam_date DATE DEFAULT NULL,
        badges_json TEXT DEFAULT NULL
    )");
}

ensureResultsScheduleSchema($conn);

// Question Bank: FULLTEXT index for fast search on 2000+ questions
$ftCheck = $conn->query("SHOW INDEX FROM ExamPortal_exam_questions WHERE Index_type = 'FULLTEXT'");
if ($ftCheck && $ftCheck->num_rows === 0) {
    $conn->query("ALTER TABLE ExamPortal_exam_questions ADD FULLTEXT INDEX ft_question_text (question_text)");
}
?>
