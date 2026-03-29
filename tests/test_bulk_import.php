<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../controllers/ExamStudioController.php';

$controller = new ExamStudioController($conn);

echo "1. Creating Test CSV...\n";
$csvFile = __DIR__ . '/test_bulk_import.csv';
$handle = fopen($csvFile, 'w');

// Header
fputcsv($handle, ['Question Text', 'A', 'B', 'C', 'D', 'Answer', 'Category']);

// 1. Add some Unique Questions (20)
for ($i = 1; $i <= 20; $i++) {
    fputcsv($handle, ["Unique Q $i " . uniqid(), 'Op1', 'Op2', 'Op3', 'Op4', 'a', 'Test']);
}

// 2. Add Internal Duplicates (duplicates within file)
$duplicateQ = "This is a duplicate question internal";
fputcsv($handle, [$duplicateQ, 'A', 'B', 'C', 'D', 'a', 'Test']);
fputcsv($handle, [$duplicateQ, 'A', 'B', 'C', 'D', 'a', 'Test']); // Should be skipped

// 3. Add External Duplicate (exists in DB)
// First ensure it exists
$dbDupQ = "Database Duplicate Question 123";
$tempExamId = $controller->createExam("Temp Setup", 10, 1);
$controller->addQuestion($tempExamId, $dbDupQ, 'A', 'B', 'C', 'D', 'a', 'Test');

fputcsv($handle, [$dbDupQ, 'A', 'B', 'C', 'D', 'a', 'Test']); // Should be skipped

fclose($handle);

echo "2. Importing File...\n";
$examId = $controller->createExam("Bulk Import Test Exam", 20, 1);
$startMem = memory_get_usage();
$startTime = microtime(true);

$stats = $controller->importQuestionsFromFile($examId, $csvFile);

$endMem = memory_get_usage();
$endTime = microtime(true);

echo "--- Import Results ---\n";
echo "Total Rows Processed: " . $stats['total'] . "\n";
echo "Added: " . $stats['added'] . " (Expected: 21)\n";
echo "Duplicates Found: " . $stats['duplicates'] . " (Expected: 2)\n";
echo "Memory Used: " . round(($endMem - $startMem) / 1024, 2) . " KB\n";
echo "Time Taken: " . round($endTime - $startTime, 4) . " s\n";

if ($stats['added'] == 21 && $stats['duplicates'] == 2) {
    echo "PASS: Bulk Import Logic Verified.\n";
} else {
    echo "FAIL: Unexpected counts.\n";
}

// Cleanup
$controller->deleteExam($examId);
$controller->deleteExam($tempExamId);
unlink($csvFile);
?>