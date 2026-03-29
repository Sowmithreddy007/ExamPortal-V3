<?php
// api/poll_leaderboard.php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../RankingService.php';

header('Content-Type: application/json');

// Only Admin or Trainer can trigger
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// 1. Validate Input
$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;
$batch = isset($_GET['batch']) ? preg_replace('/[^A-Z0-9]/', '', $_GET['batch']) : 'A';
$year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$per_page = 50;

if ($exam_id === 0) {
    echo json_encode(['status' => 'error', 'error' => 'Invalid parameters']);
    exit();
}

$rankingService = new RankingService();

// 2. Process buffer to ensure data is fresh
// We silence the message because this is just a background poll.
$rankingService->processBuffer();

// 3. Fetch latest leaderboard
$leaderboard = $rankingService->getLeaderboard($exam_id, $batch, $year, $page, $per_page);

echo json_encode([
    'status' => 'success',
    'leaderboard' => $leaderboard,
    'page' => $page,
    'timestamp' => date('H:i:s')
]);
?>