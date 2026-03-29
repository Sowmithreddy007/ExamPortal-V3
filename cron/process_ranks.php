// cron/process_ranks.php
// Run this every 2 minutes via cPanel Cron or Web Cron
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../RankingService.php';

echo "Running Cron...\n";
$rankingService = new RankingService();
$result = $rankingService->processBuffer();
echo $result . "\n";
?>