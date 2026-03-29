<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../controllers/ExamStudioController.php';

$controller = new ExamStudioController($conn);

echo "1. Testing Exact Match...\n";
// Insert a dummy question first to ensure we have a match
$testQ = "What is the capital of TestLand?";
$controller->createExam("Test Exam", 10, 1);
$exams = $controller->getAllExams();
$examId = 0;
while ($row = $exams->fetch_assoc()) {
    if ($row['title'] == 'Test Exam') {
        $examId = $row['id'];
        break;
    }
}
$controller->addQuestion($examId, $testQ, 'A', 'B', 'C', 'D', 'a', 'General');

// Check exact
$result = $controller->checkDuplicate($testQ);
if ($result['is_duplicate'] && $result['type'] == 'exact') {
    echo "PASS: Exact match detected.\n";
} else {
    echo "FAIL: Exact match NOT detected.\n";
    print_r($result);
}

echo "\n2. Testing Fuzzy Match...\n";
$fuzzyQ = "What is the capital of Test Land?"; // Slight variation
$result = $controller->checkDuplicate($fuzzyQ);
if ($result['is_duplicate'] && $result['type'] == 'fuzzy') {
    echo "PASS: Fuzzy match detected (Similarity: " . $result['similarity'] . "%).\n";
} else {
    echo "FAIL: Fuzzy match NOT detected.\n";
    print_r($result);
}

echo "\n3. Testing No Match...\n";
$uniqueQ = "Something completely different 12345";
$result = $controller->checkDuplicate($uniqueQ);
if (!$result['is_duplicate']) {
    echo "PASS: No match correctly identified.\n";
} else {
    echo "FAIL: False positive detected.\n";
    print_r($result);
}

// Cleanup
$controller->deleteExam($examId);
echo "\nTest Complete.\n";
?>