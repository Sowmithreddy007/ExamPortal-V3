<?php
// scripts/debug_leaderboard.php
require_once __DIR__ . '/../RankingService.php';

$svc = new RankingService();
$exam_id = 2755346274;
$batch = 'A';
$year = 2026;

echo "Debug: Checking Leaderboard for Exam: $exam_id, Batch: $batch, Year: $year\n";

$data = $svc->getLeaderboard($exam_id, $batch, $year);

if (empty($data)) {
    echo "❌ Result is EMPTY.\n";
    $file = __DIR__ . "/../storage/rankings/leaderboard_{$exam_id}_{$batch}_{$year}.json";
    echo "File path checked: $file\n";
    if (file_exists($file)) {
        echo "✅ File EXISTS.\n";
        echo "File content: " . file_get_contents($file) . "\n";
    } else {
        echo "❌ File does NOT exist.\n";
    }
} else {
    echo "✅ Success! Found " . count($data) . " entries.\n";
    print_r($data);
}
?>