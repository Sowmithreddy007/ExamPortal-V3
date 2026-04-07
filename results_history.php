<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit();
}
require_once 'db.php';
require_once 'RankingService.php';
$user_id = $_SESSION['user_id'] ?? 0;
$rankingService = new RankingService();

$batch = 'A';
$year = date('Y');
$u_stmt = $conn->prepare("SELECT batch, year FROM ExamPortal_engine_user WHERE id = ? LIMIT 1");
if ($u_stmt) {
    $u_stmt->bind_param("i", $user_id);
    $u_stmt->execute();
    $u_res = $u_stmt->get_result();
    if ($u_row = $u_res->fetch_assoc()) {
        $batch = $u_row['batch'] ?? 'A';
        $year = intval($u_row['year'] ?? date('Y'));
    }
    $u_stmt->close();
}

$results_sql = "SELECT r.*, e.title AS dynamic_exam_title
                FROM ExamPortal_exam_results r
                LEFT JOIN ExamPortal_exams e ON r.exam_id = e.id
                WHERE r.user_id = ?
                ORDER BY r.exam_date DESC";
$results_stmt = $conn->prepare($results_sql);
$results_stmt->bind_param("i", $user_id);
$results_stmt->execute();
$results_query = $results_stmt->get_result();

function normalizeCategoryLabel($rawCategory)
{
    $category = trim((string) $rawCategory);
    if ($category === '') {
        return ['key' => 'general', 'label' => 'General'];
    }

    if (strpos($category, 'dynamic_') === 0) {
        return ['key' => 'scheduled_exams', 'label' => 'Scheduled Exams'];
    }

    $readable = ucwords(str_replace(['_', '-'], ' ', strtolower($category)));
    return ['key' => strtolower($category), 'label' => $readable];
}

function getScheduledExamEndTime($conn, $examId, $batch, $year, $scheduleId = 0)
{
    if ($scheduleId > 0) {
        $stmt = $conn->prepare("SELECT end_time
                                FROM ExamPortal_exam_schedules
                                WHERE id = ? AND exam_id = ? AND batch_name = ? AND grad_year = ? AND is_active = 1
                                LIMIT 1");
    } else {
        $stmt = $conn->prepare("SELECT end_time
                                FROM ExamPortal_exam_schedules
                                WHERE exam_id = ? AND batch_name = ? AND grad_year = ? AND is_active = 1
                                ORDER BY end_time DESC
                                LIMIT 1");
    }
    if (!$stmt) {
        return null;
    }

    if ($scheduleId > 0) {
        $stmt->bind_param("iisi", $scheduleId, $examId, $batch, $year);
    } else {
        $stmt->bind_param("isi", $examId, $batch, $year);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row['end_time'] ?? null;
}

$groupedResults = [];
$groupOrder = [];
$rankingVisibilityByExam = [];

while ($result = $results_query->fetch_assoc()) {
    $displayExamTitle = trim((string) ($result['dynamic_exam_title'] ?? ''));
    if ($displayExamTitle === '') {
        $displayExamTitle = trim((string) ($result['exam_name'] ?? ''));
    }
    if ($displayExamTitle === '') {
        $displayExamTitle = 'Exam #' . intval($result['exam_id'] ?? 0);
    }

    $resultExamId = intval($result['exam_id'] ?? 0);
    $resultScheduleId = intval($result['schedule_id'] ?? 0);
    $resultCategory = (string) ($result['category'] ?? '');
    $rankingVisible = true;
    if (strpos($resultCategory, 'dynamic_') === 0 && $resultExamId > 0) {
        $visibilityKey = $resultExamId . '_' . $resultScheduleId;
        if (!array_key_exists($visibilityKey, $rankingVisibilityByExam)) {
            $endTime = getScheduledExamEndTime($conn, $resultExamId, $batch, intval($year), $resultScheduleId);
            $rankingVisibilityByExam[$visibilityKey] = empty($endTime) || strtotime((string) $endTime) <= time();
        }
        $rankingVisible = $rankingVisibilityByExam[$visibilityKey];
    }

    if ($rankingVisible) {
        $rankStats = $rankingService->getStudentStats($resultExamId, $user_id, $batch, $year, $resultScheduleId);
        $rankLabel = $rankStats['rank'] ?? 'Pending';
        $rankText = is_numeric($rankLabel) ? ('#' . intval($rankLabel)) : (string) $rankLabel;
    } else {
        $rankText = 'Available after exam end time';
    }

    $score = intval($result['score'] ?? 0);
    $total = intval($result['total_questions'] ?? 0);
    $percentage = ($total > 0) ? ($score / $total) * 100 : 0;

    $categoryMeta = normalizeCategoryLabel($result['category'] ?? '');
    $groupKey = $categoryMeta['key'];

    if (!isset($groupedResults[$groupKey])) {
        $groupedResults[$groupKey] = [
            'label' => $categoryMeta['label'],
            'attempts' => 0,
            'sum_percentage' => 0,
            'best_percentage' => 0,
            'items' => []
        ];
        $groupOrder[] = $groupKey;
    }

    $groupedResults[$groupKey]['attempts']++;
    $groupedResults[$groupKey]['sum_percentage'] += $percentage;
    if ($percentage > $groupedResults[$groupKey]['best_percentage']) {
        $groupedResults[$groupKey]['best_percentage'] = $percentage;
    }

    $groupedResults[$groupKey]['items'][] = [
        'exam_title' => $displayExamTitle,
        'rank_text' => $rankText,
        'exam_date' => $result['exam_date'] ?? null,
        'time_taken' => intval($result['time_taken'] ?? 0),
        'percentage' => $percentage
    ];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>History - ENGINE</title>
    <link rel="stylesheet" href="styles/style.css">
    <style>
        .history-list {
            margin-top: 20px;
        }

        .history-item {
            background: var(--bg-card);
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 20px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: background 0.2s;
        }

        .history-item:first-child {
            border-top-left-radius: var(--radius-l);
            border-top-right-radius: var(--radius-l);
        }

        .history-item:last-child {
            border-bottom-left-radius: var(--radius-l);
            border-bottom-right-radius: var(--radius-l);
            border-bottom: none;
        }

        .history-item:hover {
            background: #FAFAFC;
        }

        .score-pill {
            background: var(--bg-body);
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--text-primary);
        }

        .date {
            font-size: 0.85rem;
            color: var(--text-secondary);
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: var(--text-secondary);
        }

        .back-link:hover {
            color: var(--accent);
        }

        .category-block {
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        .category-block:last-child {
            border-bottom: none;
        }

        .category-header {
            padding: 18px 25px;
            background: #f8fafc;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .category-title {
            margin: 0;
            font-size: 1.05rem;
            color: var(--text-primary);
        }

        .category-meta {
            font-size: 0.85rem;
            color: var(--text-secondary);
            display: flex;
            gap: 14px;
        }
    </style>
</head>

<body>
    <?php include 'nav.php'; ?>

    <div class="container">
        <a href="student_dashboard.php" class="back-link">← Back</a>
        <h1 class="page-title">Performance History</h1>

        <div class="card" style="padding: 0; overflow: hidden; border: none; box-shadow: var(--shadow-md);">
            <?php if (!empty($groupOrder)): ?>
                <?php foreach ($groupOrder as $groupKey): ?>
                    <?php
                    $group = $groupedResults[$groupKey];
                    $attempts = max(1, intval($group['attempts']));
                    $avgScore = $group['sum_percentage'] / $attempts;
                    ?>
                    <div class="category-block">
                        <div class="category-header">
                            <h2 class="category-title"><?php echo htmlspecialchars($group['label']); ?></h2>
                            <div class="category-meta">
                                <span><strong><?php echo intval($group['attempts']); ?></strong> attempts</span>
                                <span><strong><?php echo number_format($avgScore, 1); ?>%</strong> avg</span>
                                <span><strong><?php echo number_format($group['best_percentage'], 1); ?>%</strong> best</span>
                            </div>
                        </div>

                        <?php foreach ($group['items'] as $item): ?>
                            <div class="history-item">
                                <div>
                                    <h3 style="font-size: 1.1rem; margin-bottom: 4px; display:flex; align-items:center;">
                                        <i class="ph-fill ph-check-circle" style="color:var(--success); margin-right:8px;"></i>
                                        <?php echo htmlspecialchars($item['exam_title']); ?>
                                        <span style="margin-left:10px; font-size:0.82rem; color:#4f46e5; font-weight:700;">Rank:
                                            <?php echo htmlspecialchars($item['rank_text']); ?></span>
                                    </h3>
                                    <span class="date"><i class="ph ph-calendar-blank"></i>
                                        <?php echo date('M d, Y', strtotime((string) $item['exam_date'])); ?></span>
                                    <?php if (!empty($item['time_taken'])): ?>
                                        <span class="date" style="margin-left: 10px;">
                                            <i class="ph ph-timer"></i>
                                            <?php echo floor($item['time_taken'] / 60) . 'm ' . ($item['time_taken'] % 60) . 's'; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="score-pill">
                                    <i class="ph-bold ph-trophy"></i> <?php echo number_format($item['percentage'], 0) . "%"; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="padding: 40px; text-align: center; color: var(--text-secondary);">
                    No exam history found.
                </div>
            <?php endif; ?>
        </div>
    </div>

    

<style>
/* Safe Sticky Footer Alignment */
html {
    position: relative;
    min-height: 100%;
}
body {
    /* Create space at the bottom of the page for the footer */
    margin-bottom: 100px !important; 
}
</style>
<div style="position: absolute; bottom: 0; left: 0; width: 100%; height: 80px; text-align: center; padding: 25px 0; color: #4b5563; font-family: system-ui, -apple-system, sans-serif; font-size: 0.95rem; border-top: 1px solid rgba(0,0,0,0.05); background: transparent; box-sizing: border-box;">
    Roots at <strong style="color: #002147;">SPEC</strong>, Wings via <strong style="color: #002147;">SPECANCIENS</strong> with ❤️
</div>
</body>

</html>
