<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

require_once '../db.php';
require_once '../ScheduleService.php';

$user_id = $_SESSION['user_id'];

// Fetch User Batch
$batch = 'A';
$year = date('Y');

$sql = "SELECT batch, year FROM ExamPortal_engine_user WHERE id = ?";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $batch = $row['batch'] ?? 'A';
        $year = $row['year'] ?? date('Y');
    }
    $stmt->close();
}

$scheduleService = new ScheduleService();
$exams = $scheduleService->getActiveExamsForUser($batch, $year);

// Format for frontend
$response = array_map(function ($exam) {
    return [
        'id' => $exam['exam_id'],
        'title' => $exam['title'],
        'start_at' => $exam['start_at'],
        'end_at' => $exam['end_at'],
        'now' => date('Y-m-d H:i:s'),
        'status' => (strtotime($exam['start_at']) <= time()) ? 'active' : 'upcoming'
    ];
}, $exams);

echo json_encode($response);
?>