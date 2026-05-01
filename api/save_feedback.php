<?php
session_start();
require_once '../db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);
$result_id = isset($data['result_id']) ? intval($data['result_id']) : 0;
$feedback = isset($data['feedback']) ? trim($data['feedback']) : '';

if (!$result_id) {
    echo json_encode(['success' => false, 'error' => 'Missing Result ID']);
    exit();
}

$stmt = $conn->prepare("UPDATE ExamPortal_exam_results SET trainer_feedback = ? WHERE id = ?");
$stmt->bind_param("si", $feedback, $result_id);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => $conn->error]);
}
$stmt->close();
