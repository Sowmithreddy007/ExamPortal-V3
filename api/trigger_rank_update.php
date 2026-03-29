<?php
// api/trigger_rank_update.php
session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../RankingService.php';

// Only Admin or Trainer can trigger
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$rankingService = new RankingService();
$msg = $rankingService->processBuffer();

echo json_encode(['status' => 'success', 'message' => $msg]);
?>