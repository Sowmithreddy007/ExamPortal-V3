<?php
session_start();
require_once '../db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$exam_id = isset($_GET['exam_id']) ? intval($_GET['exam_id']) : 0;
$batch = isset($_GET['batch']) ? $_GET['batch'] : '';
$year = isset($_GET['year']) ? intval($_GET['year']) : 0;
$schedule_id = isset($_GET['schedule_id']) ? intval($_GET['schedule_id']) : 0;

if (!$exam_id || !$batch || !$year) {
    echo json_encode(['error' => 'Missing parameters']);
    exit();
}

// 1. Fetch Question Keys & Text
$questions = [];
$q_stmt = $conn->prepare("SELECT id, question_text, correct_answer FROM ExamPortal_exam_questions WHERE exam_id = ? ORDER BY id ASC");
$q_stmt->bind_param("i", $exam_id);
$q_stmt->execute();
$q_res = $q_stmt->get_result();
while ($q_row = $q_res->fetch_assoc()) {
    $questions[$q_row['id']] = [
        'text' => $q_row['question_text'],
        'correct' => $q_row['correct_answer'],
        'correct_count' => 0,
        'incorrect_count' => 0,
        'skip_count' => 0,
        'distractor_stats' => ['a' => 0, 'b' => 0, 'c' => 0, 'd' => 0]
    ];
}
$q_stmt->close();

// 2. Fetch Results for this cohort
$results_sql = "SELECT r.responses_json 
                FROM ExamPortal_exam_results r
                JOIN ExamPortal_engine_user u ON r.user_id = u.id
                WHERE r.exam_id = ? AND u.batch = ? AND u.year = ? 
                AND (? = 0 OR r.schedule_id = ?)";
$r_stmt = $conn->prepare($results_sql);
$r_stmt->bind_param("isiii", $exam_id, $batch, $year, $schedule_id, $schedule_id);
$r_stmt->execute();
$r_res = $r_stmt->get_result();

$total_submissions = 0;
while ($row = $r_res->fetch_assoc()) {
    $total_submissions++;
    $responses = json_decode($row['responses_json'] ?? '[]', true);
    
    foreach ($questions as $id => &$meta) {
        if (isset($responses[$id])) {
            $ans = strtolower(trim($responses[$id]));
            $correctAns = strtolower(trim($meta['correct']));
            
            if ($ans === $correctAns) {
                $meta['correct_count']++;
            } else {
                $meta['incorrect_count']++;
                if (isset($meta['distractor_stats'][$ans])) {
                    $meta['distractor_stats'][$ans]++;
                }
            }
        } else {
            $meta['skip_count']++;
        }
    }
}
$r_stmt->close();

echo json_encode([
    'exam_id' => $exam_id,
    'total_submissions' => $total_submissions,
    'heatmap' => $questions
]);
