<?php
session_start();
require_once '../db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

// Initialize data structure
$data = [
    'summary' => [],
    'subjectGrowth' => ['labels' => [], 'scores' => [], 'batchAvg' => []],
    'recentTrend' => ['labels' => [], 'scores' => []],
    'monthlyGrowth' => ['labels' => [], 'scores' => []],
    'trainer' => [
        'batchComparison' => ['labels' => [], 'scores' => []],
        'dailyActivity' => ['labels' => [], 'scores' => []],
        'strugglingStudents' => [],
        'topicAlerts' => []
    ]
];

// --- ROLE: USER (STUDENT) ---
if ($role === 'user') {
    // 0. Fetch User Context (Batch/Year)
    $u_batch = 'A'; $u_year = date('Y');
    $u_stmt = $conn->prepare("SELECT batch, year FROM ExamPortal_engine_user WHERE id = ?");
    $u_stmt->bind_param("i", $user_id);
    $u_stmt->execute();
    if ($u_row = $u_stmt->get_result()->fetch_assoc()) {
        $u_batch = $u_row['batch'] ?? 'A';
        $u_year = $u_row['year'] ?? date('Y');
    }
    $u_stmt->close();

    // 1. Summary Stats
    $stmt = $conn->prepare("SELECT COUNT(*) as total_exams, SUM(time_taken) as total_time, AVG((score / NULLIF(total_questions, 0)) * 100) as avg_score, (SUM(score) / NULLIF(SUM(total_questions), 0)) * 100 as accuracy FROM ExamPortal_exam_results WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $data['summary'] = [
        'examsTaken' => (int)$res['total_exams'],
        'totalTime' => (int)$res['total_time'],
        'avgScore' => round(floatval($res['avg_score'] ?? 0), 1),
        'accuracy' => round(floatval($res['accuracy'] ?? 0), 1)
    ];
    $stmt->close();

    // 2. Global Rank (Truly Global across all students)
    $stmt = $conn->prepare("SELECT user_id, AVG((score / NULLIF(total_questions, 0)) * 100) as user_avg FROM ExamPortal_exam_results r JOIN ExamPortal_engine_user u ON r.user_id = u.id WHERE u.role = 'user' GROUP BY user_id ORDER BY user_avg DESC");
    $stmt->execute();
    $res = $stmt->get_result();
    $rank = 1; $total_students = $res->num_rows;
    while ($row = $res->fetch_assoc()) {
        if ($row['user_id'] == $user_id) {
            $data['summary']['globalRank'] = $rank;
            $data['summary']['percentile'] = ($total_students > 1) ? round((($total_students - $rank) / ($total_students - 1)) * 100, 1) : 100;
            break;
        }
        $rank++;
    }
    $stmt->close();

    // 3. Recent Trend (Last 10)
    $stmt = $conn->prepare("SELECT exam_name, (score / NULLIF(total_questions, 0)) * 100 as pct FROM ExamPortal_exam_results WHERE user_id = ? ORDER BY exam_date DESC LIMIT 10");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $tl = []; $ts = [];
    while ($row = $res->fetch_assoc()) {
        $name = $row['exam_name']; if(strlen($name) > 15) $name = substr($name, 0, 12) . '...';
        $tl[] = $name; $ts[] = round(floatval($row['pct']), 1);
    }
    $data['recentTrend']['labels'] = array_reverse($tl);
    $data['recentTrend']['scores'] = array_reverse($ts);
    $stmt->close();

    // 4. Subject Stats with Batch Average
    // User Stats: Normalized by Category
    $stmt = $conn->prepare("SELECT CASE WHEN category LIKE 'dynamic_%' THEN 'curated' ELSE LOWER(category) END as normalized_cat, AVG((score / NULLIF(total_questions, 0)) * 100) as avg_score FROM ExamPortal_exam_results WHERE user_id = ? GROUP BY normalized_cat");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $user_res = $stmt->get_result();
    $user_subjects = [];
    while ($row = $user_res->fetch_assoc()) {
        $cat = trim((string)$row['normalized_cat']);
        $label = ($cat === 'curated') ? 'Curated' : ucwords(str_replace(['_', '-'], ' ', $cat));
        $user_subjects[$label] = round(floatval($row['avg_score']), 1);
    }
    $stmt->close();

    // Batch Stats: Average of Averages (Per Student Performance)
    // Includes the current user in the 'Class Average'
    $batch_sql = "SELECT normalized_cat, AVG(user_avg) as batch_avg FROM (
                    SELECT r.user_id, CASE WHEN r.category LIKE 'dynamic_%' THEN 'curated' ELSE LOWER(r.category) END as normalized_cat, AVG((r.score / NULLIF(r.total_questions, 0)) * 100) as user_avg
                    FROM ExamPortal_exam_results r JOIN ExamPortal_engine_user u ON r.user_id = u.id
                    WHERE u.batch = ? AND u.year = ?
                    GROUP BY r.user_id, normalized_cat
                  ) t GROUP BY normalized_cat";
    $stmt = $conn->prepare($batch_sql);
    $stmt->bind_param("si", $u_batch, $u_year);
    $stmt->execute();
    $batch_res = $stmt->get_result();
    $batch_data = [];
    while ($row = $batch_res->fetch_assoc()) {
        $cat = trim((string)$row['normalized_cat']);
        $label = ($cat === 'curated') ? 'Curated' : ucwords(str_replace(['_', '-'], ' ', $cat));
        $batch_data[$label] = round(floatval($row['batch_avg']), 1);
    }
    $stmt->close();

    // Merge labels from both to ensure chart scales correctly
    $all_labels = array_unique(array_merge(array_keys($user_subjects), array_keys($batch_data)));
    foreach ($all_labels as $label) {
        $data['subjectGrowth']['labels'][] = $label;
        $data['subjectGrowth']['scores'][] = $user_subjects[$label] ?? 0;
        $data['subjectGrowth']['batchAvg'][] = $batch_data[$label] ?? 0;
    }
}

// --- ROLE: TRAINER / ADMIN ---
if ($role === 'trainer' || $role === 'admin') {
    // 1. Summary Stats (Total Context)
    $data['summary'] = [
        'activeNow' => $conn->query("SELECT COUNT(*) FROM ExamPortal_exam_schedules WHERE NOW() BETWEEN start_time AND end_time AND is_active = 1")->fetch_row()[0],
        'todaySubmissions' => $conn->query("SELECT COUNT(*) FROM ExamPortal_exam_results WHERE exam_date >= DATE_SUB(NOW(), INTERVAL 1 DAY)")->fetch_row()[0],
        'totalStudents' => $conn->query("SELECT COUNT(*) FROM ExamPortal_engine_user WHERE role = 'user'")->fetch_row()[0]
    ];

    // 2. Batch Comparison
    $res = $conn->query("SELECT u.batch, AVG((r.score / NULLIF(r.total_questions, 0)) * 100) as avg_score FROM ExamPortal_exam_results r JOIN ExamPortal_engine_user u ON r.user_id = u.id GROUP BY u.batch");
    while ($row = $res->fetch_assoc()) {
        $data['trainer']['batchComparison']['labels'][] = "Batch " . $row['batch'];
        $data['trainer']['batchComparison']['scores'][] = round(floatval($row['avg_score']), 1);
    }

    // 3. Daily Activity (Last 14 Days)
    $res = $conn->query("SELECT DATE(exam_date) as d, COUNT(*) as count FROM ExamPortal_exam_results WHERE exam_date >= DATE_SUB(NOW(), INTERVAL 14 DAY) GROUP BY d ORDER BY d ASC");
    while ($row = $res->fetch_assoc()) {
        $data['trainer']['dailyActivity']['labels'][] = date('d M', strtotime($row['d']));
        $data['trainer']['dailyActivity']['scores'][] = (int)$row['count'];
    }

    // 4. Struggling Students (Grouped by Batch)
    $res = $conn->query("SELECT u.username, u.batch, AVG((r.score / NULLIF(r.total_questions, 0)) * 100) as avg_score FROM ExamPortal_exam_results r JOIN ExamPortal_engine_user u ON r.user_id = u.id GROUP BY r.user_id HAVING avg_score < 60 ORDER BY u.batch ASC, avg_score ASC LIMIT 50");
    $groupedStruggles = [];
    while ($row = $res->fetch_assoc()) {
        $b = "Batch " . ($row['batch'] ?? 'A');
        if (!isset($groupedStruggles[$b])) $groupedStruggles[$b] = [];
        $groupedStruggles[$b][] = [
            'name' => $row['username'],
            'avg' => round(floatval($row['avg_score']), 1)
        ];
    }
    $data['trainer']['strugglingStudents'] = $groupedStruggles;

    // 5. Topic Alerts (Bottom Categories)
    $res = $conn->query("SELECT category, AVG((score / NULLIF(total_questions, 0)) * 100) as avg_score FROM ExamPortal_exam_results GROUP BY category ORDER BY avg_score ASC");
    while ($row = $res->fetch_assoc()) {
        $cat = trim((string)$row['category']);
        $label = (strpos($cat, 'dynamic_') === 0) ? 'Curated Exams' : ucwords(str_replace(['_', '-'], ' ', strtolower($cat)));
        $data['trainer']['topicAlerts'][] = [
            'label' => $label,
            'avg' => round(floatval($row['avg_score']), 1)
        ];
    }

    // Standard subjectGrowth labels for trainer view (Global)
    $res = $conn->query("SELECT category, AVG((score / NULLIF(total_questions, 0)) * 100) as avg_score FROM ExamPortal_exam_results GROUP BY category");
    while ($row = $res->fetch_assoc()) {
        $cat = trim((string)$row['category']);
        $label = (strpos($cat, 'dynamic_') === 0) ? 'Curated' : ucwords(str_replace(['_', '-'], ' ', strtolower($cat)));
        $data['subjectGrowth']['labels'][] = $label;
        $data['subjectGrowth']['scores'][] = round(floatval($row['avg_score']), 1);
    }
}

// 6. Monthly Growth (Always provide for legacy)
$sql = ($role === 'user') ? "SELECT DATE_FORMAT(exam_date, '%b %Y') as month_label, DATE_FORMAT(exam_date, '%Y-%m') as sort_key, AVG((score / NULLIF(total_questions, 0)) * 100) as avg_score FROM ExamPortal_exam_results WHERE user_id = ? GROUP BY sort_key, month_label ORDER BY sort_key ASC LIMIT 12" : "SELECT DATE_FORMAT(exam_date, '%b %Y') as month_label, DATE_FORMAT(exam_date, '%Y-%m') as sort_key, AVG((score / NULLIF(total_questions, 0)) * 100) as avg_score FROM ExamPortal_exam_results GROUP BY sort_key, month_label ORDER BY sort_key ASC LIMIT 12";
$stmt = $conn->prepare($sql);
if ($role === 'user') $stmt->bind_param("i", $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $data['monthlyGrowth']['labels'][] = $row['month_label'];
    $data['monthlyGrowth']['scores'][] = round(floatval($row['avg_score']), 1);
}

echo json_encode($data);
?>
