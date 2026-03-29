<?php
require_once __DIR__ . '/../db.php';

// Add email column if not exists
$check = $conn->query("SHOW COLUMNS FROM ExamPortal_engine_user LIKE 'email'");
if ($check->num_rows == 0) {
    // Add email column, make it unique
    $sql = "ALTER TABLE ExamPortal_engine_user ADD COLUMN email VARCHAR(255) UNIQUE AFTER username";
    if ($conn->query($sql)) {
        echo "✅ Added 'email' column to ExamPortal_engine_user table.\n";
    } else {
        echo "❌ Failed to add 'email' column: " . $conn->error . "\n";
    }
} else {
    echo "ℹ️ Column 'email' already exists.\n";
}
?>