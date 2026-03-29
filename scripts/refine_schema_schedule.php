<?php
require_once __DIR__ . '/../db.php';

echo "Refining ExamPortal_exam_schedules schema...\n";

// 1. Rename columns if they exist as old names
$checkStart = $conn->query("SHOW COLUMNS FROM ExamPortal_exam_schedules LIKE 'start_at'");
if ($checkStart && $checkStart->num_rows > 0) {
    echo "Renaming start_at to start_time...\n";
    $conn->query("ALTER TABLE ExamPortal_exam_schedules CHANGE start_at start_time DATETIME");
}

$checkEnd = $conn->query("SHOW COLUMNS FROM ExamPortal_exam_schedules LIKE 'end_at'");
if ($checkEnd && $checkEnd->num_rows > 0) {
    echo "Renaming end_at to end_time...\n";
    $conn->query("ALTER TABLE ExamPortal_exam_schedules CHANGE end_at end_time DATETIME");
}

$checkBatch = $conn->query("SHOW COLUMNS FROM ExamPortal_exam_schedules LIKE 'batch'");
if ($checkBatch && $checkBatch->num_rows > 0) {
    echo "Renaming batch to batch_name...\n";
    $conn->query("ALTER TABLE ExamPortal_exam_schedules CHANGE batch batch_name VARCHAR(50)"); // Widening for safety
}

$checkYear = $conn->query("SHOW COLUMNS FROM ExamPortal_exam_schedules LIKE 'year'");
if ($checkYear && $checkYear->num_rows > 0) {
    echo "Renaming year to grad_year...\n";
    $conn->query("ALTER TABLE ExamPortal_exam_schedules CHANGE year grad_year INT");
}

// 2. Add is_active if not exists
$checkActive = $conn->query("SHOW COLUMNS FROM ExamPortal_exam_schedules LIKE 'is_active'");
if ($checkActive && $checkActive->num_rows == 0) {
    echo "Adding is_active column...\n";
    $conn->query("ALTER TABLE ExamPortal_exam_schedules ADD COLUMN is_active TINYINT(1) DEFAULT 1");
}

// 3. Verify ExamPortal_engine_user columns (ensure they exist and are correct)
// We already added 'batch' and 'year' in the previous step.
// The user request mentions 'batch_name' and 'grad_year' for the schedule table, 
// but implied matching against user.batch and user.year.
// I will check if I need to rename user columns too, but standard practice is usually shorter names for user attributes.
// The request said: "schedule.batch_name == user.batch AND schedule.grad_year == user.year"
// So user table columns can stay 'batch' and 'year'.

echo "Schema refinement complete.\n";
?>