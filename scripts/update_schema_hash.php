<?php
require_once __DIR__ . '/../db.php';

echo "Checking database schema...\n";

// Check if column exists
$checkSql = "SHOW COLUMNS FROM ExamPortal_exam_questions LIKE 'indexed_hash'";
$result = $conn->query($checkSql);

if ($result && $result->num_rows == 0) {
    echo "Adding 'indexed_hash' column...\n";
    $sql = "ALTER TABLE ExamPortal_exam_questions ADD COLUMN indexed_hash VARCHAR(32) DEFAULT NULL AFTER question_text";
    if ($conn->query($sql) === TRUE) {
        echo "Column 'indexed_hash' added successfully.\n";

        echo "Adding index to 'indexed_hash'...\n";
        $indexSql = "ALTER TABLE ExamPortal_exam_questions ADD INDEX idx_content_hash (indexed_hash)";
        if ($conn->query($indexSql) === TRUE) {
            echo "Index added successfully.\n";
        } else {
            echo "Error adding index: " . $conn->error . "\n";
        }
    } else {
        echo "Error adding column: " . $conn->error . "\n";
    }
} else {
    echo "Column 'indexed_hash' already exists.\n";
}

$conn->close();
?>