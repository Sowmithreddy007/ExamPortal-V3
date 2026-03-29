<?php
// scripts/reset_leaderboard.php
require_once __DIR__ . '/../db.php';

echo "🗑️  Clearing Leaderboard Data...\n";

// 1. Truncate Database Table
$conn->query("TRUNCATE TABLE ExamPortal_exam_results");
echo "✅ Database table 'ExamPortal_exam_results' emptied.\n";

// 2. Clear Buffer Files
$buffer_dir = __DIR__ . '/../storage/exam_buffer/';
$files = glob($buffer_dir . '*.json');
foreach ($files as $file) {
    if (is_file($file))
        unlink($file);
}
echo "✅ buffer files deleted.\n";

// 3. Clear Ranking Files
$rankings_dir = __DIR__ . '/../storage/rankings/';
$files = glob($rankings_dir . '*.json');
foreach ($files as $file) {
    if (is_file($file))
        unlink($file);
}
echo "✅ ranking files deleted.\n";

echo "\n✨ System is clean. You can now take exams manually.\n";
?>