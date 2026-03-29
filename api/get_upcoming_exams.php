<?php
session_start();
require_once '../db.php';
require_once '../ScheduleService.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$batch = 'A';
$year = date('Y');

// Fetch User Details
$stmt = $conn->prepare("SELECT batch, year FROM ExamPortal_engine_user WHERE id = ?");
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
// getAvailableExams uses 60 min lookahead and checks is_active
$exams = $scheduleService->getAvailableExams($batch, $year);

echo json_encode($exams);
?>