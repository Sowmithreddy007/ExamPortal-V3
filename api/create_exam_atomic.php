<?php
// api/create_exam_atomic.php

header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../controllers/ExamStudioController.php';

session_start();

// Security Check
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method Not Allowed']);
    exit();
}

$controller = new ExamStudioController($conn);

// 1. Parse Input
$title = $_POST['title'] ?? '';
$duration = intval($_POST['duration'] ?? 20);
$defaultCategory = $_POST['default_category'] ?? 'Technical';
$trainerId = $_SESSION['user_id'] ?? 1;
$allowDuplicates = isset($_POST['allow_duplicates']) && $_POST['allow_duplicates'] === '1';

$questions = [];
if (!empty($_POST['questions_data'])) {
    $questions = json_decode($_POST['questions_data'], true);
}

$filePath = null;
$fileOriginalName = null;
if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
    $filePath = $_FILES['csv_file']['tmp_name'];
    $fileOriginalName = $_FILES['csv_file']['name'] ?? null;
}
$imageFiles = $_FILES['image_files'] ?? null;

// 2. Validate Basic Inputs
if (empty($title)) {
    http_response_code(400);
    echo json_encode(['error' => 'Exam title is required']);
    exit();
}

// 3. Process Atomic Creation
try {
    $result = $controller->createExamAtomic(
        $title,
        $duration,
        $trainerId,
        $questions,
        $filePath,
        $fileOriginalName,
        $defaultCategory,
        $imageFiles,
        $allowDuplicates
    );

    if ($result['success']) {
        echo json_encode([
            'success' => true,
            'message' => "Exam created successfully with {$result['count']} questions.",
            'exam_id' => $result['id']
        ]);
    } else {
        // Handle Conflicts or Errors
        if (isset($result['duplicates'])) {
            http_response_code(409); // Conflict
            echo json_encode([
                'success' => false,
                'error' => 'Strict Duplicate Policy: Creation Blocked.',
                'duplicates' => $result['duplicates'],
                'parsed_questions' => $result['parsed_questions'] ?? []
            ]);
        } else {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error' => $result['error']
            ]);
        }
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server Error: ' . $e->getMessage()]);
}
?>
