<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../controllers/ExamStudioController.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['question_text'])) {
    echo json_encode(['error' => 'Missing question_text']);
    exit;
}

$questionText = $input['question_text'];
$category = $input['category'] ?? null;

$controller = new ExamStudioController($conn);
$result = $controller->checkDuplicate($questionText, $category);

echo json_encode($result);
?>