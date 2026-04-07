<?php
// Database configuration
$servername = "localhost";
$db_username = "root";
$db_password = "";
$dbname = "engine_db";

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
}

ensureResultsScheduleSchema($conn);
?>
