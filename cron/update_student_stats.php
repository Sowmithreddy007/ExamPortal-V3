<?php
/**
 * Cron Job: Cache Student Statistics
 * Run this every 10 minutes to prevent heavy COUNT lookups on the dashboard.
 */
require_once __DIR__ . '/../db.php';

$statsFile = __DIR__ . '/../storage/student_stats.json';

// Ensure dir exists
if (!is_dir(dirname($statsFile))) {
    mkdir(dirname($statsFile), 0755, true);
}

// 1. Total Students
$res1 = $conn->query("SELECT COUNT(id) as total FROM ExamPortal_engine_user WHERE role = 'user'");
$totalStudents = $res1->fetch_assoc()['total'];

// 2. Unassigned Students
$res2 = $conn->query("SELECT COUNT(id) as unassigned FROM ExamPortal_engine_user WHERE role = 'user' AND (batch IS NULL OR batch = '')");
$unassignedStudents = $res2->fetch_assoc()['unassigned'];

// 3. Active in Exams
// Estimate based on active exam schedules for today
$now = time();
// For simplicity, we flag exams that are active now
// In the current window
// And sum the users in those batches
$sqlExams = "SELECT batch_name, grad_year FROM ExamPortal_exam_schedules WHERE start_time <= NOW() AND end_time >= NOW() AND is_active = 1";
$res3 = $conn->query($sqlExams);

$activeBatches = [];
while ($row = $res3->fetch_assoc()) {
    $batch = $row['batch_name'];
    $year = $row['grad_year'];
    $activeBatches[] = " (batch = '$batch' AND year = $year) ";
}

$activeStudents = 0;
if (count($activeBatches) > 0) {
    $batchCondition = implode(" OR ", $activeBatches);
    $resActive = $conn->query("SELECT COUNT(id) as active_count FROM ExamPortal_engine_user WHERE role = 'user' AND ($batchCondition)");
    if ($resActive) {
        $activeStudents = $resActive->fetch_assoc()['active_count'];
    }
}

$stats = [
    'total_students' => (int) $totalStudents,
    'unassigned_students' => (int) $unassignedStudents,
    'active_in_exam' => (int) $activeStudents,
    'last_updated' => date('Y-m-d H:i:s')
];

file_put_contents($statsFile, json_encode($stats, JSON_PRETTY_PRINT));

echo "Student stats cached successfully at " . date('H:i:s') . "\n";
?>