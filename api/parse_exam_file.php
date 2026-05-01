<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized access']);
    exit();
}

require_once '../db.php';
require_once '../controllers/ExamStudioController.php';

$controller = new ExamStudioController($conn);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Invalid request method']);
    exit();
}

$defaultCategory = $_POST['default_category'] ?? 'General';
$filePath = null;
$fileOriginalName = null;

if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
    $filePath = $_FILES['csv_file']['tmp_name'];
    $fileOriginalName = $_FILES['csv_file']['name'];
}

if (!$filePath) {
    echo json_encode(['success' => false, 'error' => 'No file uploaded or file upload error.']);
    exit();
}

try {
    // uploadedImages array handles mapping if there are standalone images alongside the form
    // but the `extractAndProcessZip` inside `readQuestionsFromFile` handles the zip contents deeply anyway.
    $uploadedImages = []; 

    $parsedQuestions = $controller->readQuestionsFromFile($filePath, $defaultCategory, $uploadedImages, $fileOriginalName);

    if (empty($parsedQuestions)) {
        echo json_encode(['success' => false, 'error' => 'No valid questions found in the file. Ensure you are using the correct GIFT format.']);
        exit();
    }

    echo json_encode([
        'success' => true, 
        'questions' => $parsedQuestions,
        'message' => 'File parsed successfully. Proceed to Paper Generator.'
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => 'Error parsing file: ' . $e->getMessage()]);
}
