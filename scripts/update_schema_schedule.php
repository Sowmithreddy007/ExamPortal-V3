<?php
require_once __DIR__ . '/../db.php';

echo "Starting Schema Update for Scheduling & Batch Filtering...\n";

// 1. Add batch and year columns to ExamPortal_engine_user table
$check_cols = $conn->query("SHOW COLUMNS FROM ExamPortal_engine_user LIKE 'batch'");
if ($check_cols->num_rows == 0) {
    echo "Adding 'batch' and 'year' columns to ExamPortal_engine_user...\n";
    $sql = "ALTER TABLE ExamPortal_engine_user 
            ADD COLUMN batch VARCHAR(10) DEFAULT 'A' AFTER role,
            ADD COLUMN year INT DEFAULT " . date('Y') . " AFTER batch,
            ADD INDEX idx_batch_year (batch, year)";

    if ($conn->query($sql) === TRUE) {
        echo "Columns added successfully.\n";
    } else {
        echo "Error adding columns: " . $conn->error . "\n";
    }
} else {
    echo "'batch' and 'year' columns already exist.\n";
}

// 2. Create ExamPortal_exam_schedules table
echo "Creating ExamPortal_exam_schedules table...\n";
$sql = "CREATE TABLE IF NOT EXISTS ExamPortal_exam_schedules (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exam_id INT NOT NULL,
    batch VARCHAR(10) NOT NULL,
    year INT NOT NULL,
    start_at DATETIME NOT NULL,
    end_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_exam_schedule (exam_id, batch, year),
    INDEX idx_time_window (start_at, end_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql) === TRUE) {
    echo "ExamPortal_exam_schedules table created successfully.\n";
} else {
    echo "Error creating table: " . $conn->error . "\n";
}

// 3. Insert some dummy schedules for testing if empty
$check_data = $conn->query("SELECT COUNT(*) as count FROM ExamPortal_exam_schedules");
$count = $check_data->fetch_assoc()['count'];

if ($count == 0) {
    echo "Seeding sample schedule...\n";
    // Get first active exam
    $exam_res = $conn->query("SELECT id FROM ExamPortal_exams WHERE is_active=1 LIMIT 1");
    if ($exam_res->num_rows > 0) {
        $exam_id = $exam_res->fetch_assoc()['id'];
        $now = date('Y-m-d H:i:s');
        $end = date('Y-m-d H:i:s', strtotime('+2 hours'));
        $year = date('Y');

        $sql = "INSERT INTO ExamPortal_exam_schedules (exam_id, batch, year, start_at, end_at) 
                VALUES ($exam_id, 'A', $year, '$now', '$end')";

        if ($conn->query($sql) === TRUE) {
            echo "Sample schedule added for Exam #$exam_id, Batch A, Year $year.\n";
        } else {
            echo "Error seeding schedule: " . $conn->error . "\n";
        }
    } else {
        echo "No active exams found to seed schedule.\n";
    }
}

echo "Schema update completed.\n";
?>