<?php
session_start();
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['user', 'trainer', 'admin'])) {
    header("Location: login.php");
    exit();
}
require_once 'db.php';
require_once 'RankingService.php';

// If role is trainer/admin and user_id is in GET, use it. Otherwise use session.
if (in_array($_SESSION['role'], ['trainer', 'admin']) && isset($_GET['user_id'])) {
    $user_id = intval($_GET['user_id']);
} else {
    $user_id = $_SESSION['user_id'] ?? 0;
}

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
        'id' => $result['id'],
        'exam_title' => $displayExamTitle,
        'rank_text' => $rankText,
        'exam_date' => $result['exam_date'] ?? null,
        'time_taken' => intval($result['time_taken'] ?? 0),
        'percentage' => $percentage,
        'integrity_report' => $result['integrity_report'] ?? null,
        'trainer_feedback' => $result['trainer_feedback'] ?? null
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

        .integrity-audit {
            background: #fff5f5;
            border: 1px dashed #feb2b2;
            border-radius: var(--radius-m);
            margin-top: 15px;
            overflow: hidden;
        }

        .integrity-header {
            background: #fed7d7;
            padding: 8px 15px;
            font-size: 0.8rem;
            font-weight: 700;
            color: #9b2c2c;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .integrity-log {
            padding: 10px 15px;
            font-size: 0.75rem;
            color: #742a2a;
            max-height: 150px;
            overflow-y: auto;
        }

        .log-item {
            display: flex;
            justify-content: space-between;
            padding: 4px 0;
            border-bottom: 1px solid rgba(155, 44, 44, 0.1);
        }

        .log-item:last-child {
            border-bottom: none;
        }

        .mentor-note {
            background: #f0f7ff;
            border: 1px solid #bfdbfe;
            border-radius: var(--radius-m);
            padding: 12px 15px;
            margin-top: 15px;
            font-size: 0.85rem;
            color: #1e40af;
            display: flex;
            gap: 10px;
            position: relative;
        }

        .mentor-note::before {
            content: '“';
            font-family: serif;
            font-size: 2rem;
            line-height: 1;
            opacity: 0.2;
            position: absolute;
            left: 8px;
            top: 5px;
        }
    </style>
</head>

<body>
    <?php include 'nav.php'; ?>

    <div class="container">
        <a href="<?php echo (in_array($_SESSION['role'], ['admin', 'trainer'])) ? 'student_list.php' : 'student_dashboard.php'; ?>" class="back-link">← Back</a>
        
        <?php 
        $title = "Performance History";
        if (in_array($_SESSION['role'], ['trainer', 'admin'])) {
            $u_stmt = $conn->prepare("SELECT username FROM ExamPortal_engine_user WHERE id = ?");
            $u_stmt->bind_param("i", $user_id);
            $u_stmt->execute();
            $u_name = $u_stmt->get_result()->fetch_row()[0] ?? 'Student';
            $u_stmt->close();
            $title = "Performance: " . htmlspecialchars($u_name);
        }
        ?>
        <h1 class="page-title"><?php echo $title; ?></h1>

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
                                    <div class="exam-title"><?php echo htmlspecialchars($item['exam_title']); ?></div>
                                    <div class="category-meta">
                                        <span><i class="ph ph-calendar"></i> <?php echo date('d M, Y', strtotime($item['exam_date'])); ?></span>
                                        <span><i class="ph ph-clock"></i> <?php echo floor($item['time_taken'] / 60) . "m " . ($item['time_taken'] % 60) . "s"; ?></span>
                                        <a href="performance_breakdown.php?id=<?php echo $item['id']; ?>" class="text-blue-600 font-semibold hover:underline"><i class="ph ph-chart-pie"></i> Time Analysis</a>
                                    </div>
                                </div>
                                <div class="score-pill">
                                    <i class="ph-bold ph-trophy"></i> <?php echo number_format($item['percentage'], 0) . "%"; ?>
                                </div>
                                
                                <?php if (!empty($item['integrity_report']) && in_array($_SESSION['role'], ['admin', 'trainer'])): 
                                    $logs = json_decode($item['integrity_report'], true);
                                    if (!empty($logs)): ?>
                                    <div style="width: 100%; flex-basis: 100%;">
                                        <div class="integrity-audit">
                                            <div class="integrity-header">
                                                <i class="ph-bold ph-shield-warning"></i> Security Integrity Audit (<?php echo count($logs); ?> Alerts)
                                            </div>
                                            <div class="integrity-log">
                                                <?php foreach ($logs as $log): ?>
                                                    <div class="log-item">
                                                        <span><i class="ph ph-warning-circle"></i> <?php echo htmlspecialchars($log['event'] ?? 'Security Alert'); ?></span>
                                                        <span style="font-family: monospace; opacity: 0.7;"><?php echo htmlspecialchars($log['time'] ?? '--:--'); ?></span>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <?php if (!empty($item['trainer_feedback'])): ?>
                                    <div style="width: 100%; flex-basis: 100%;">
                                        <div class="mentor-note">
                                            <div style="margin-left: 15px; flex: 1;">
                                                <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                                                    <strong style="color: #1e3a8a;">Mentor's Perspective:</strong>
                                                    <?php if (in_array($_SESSION['role'], ['admin', 'trainer'])): ?>
                                                        <button onclick="addFeedback(<?php echo $item['id']; ?>, '<?php echo addslashes($item['trainer_feedback']); ?>')" class="text-[10px] font-bold text-blue-600 hover:underline flex items-center gap-1">
                                                            <i class="ph ph-pencil-simple"></i> Edit
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                                <p style="margin-top: 4px; font-style: italic;"><?php echo htmlspecialchars($item['trainer_feedback']); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                <?php elseif (in_array($_SESSION['role'], ['admin', 'trainer'])): ?>
                                    <div style="width: 100%; flex-basis: 100%; margin-top: 10px;">
                                        <button onclick="addFeedback(<?php echo $item['id']; ?>)" class="text-xs font-bold text-blue-600 bg-blue-50 px-3 py-1.5 rounded-full hover:bg-blue-100 transition flex items-center gap-1">
                                            <i class="ph ph-chat-centered-text"></i> Leave Feedback
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="ph-duotone ph-clipboard-text"></i>
                    <h3>No exam history yet</h3>
                    <p>Start practicing to see your growth and detailed performance analytics here.</p>
                    <a href="take_exam.php" class="btn btn-primary" style="margin-top: 20px;">Take Your First Exam</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        async function addFeedback(resultId, existingFeedback = '') {
            const feedback = prompt("Enter your constructive feedback for the student:", existingFeedback);
            if (feedback === null) return;

            try {
                const res = await fetch('api/save_feedback.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ result_id: resultId, feedback: feedback })
                });
                const data = await res.json();
                if (data.success) {
                    location.reload();
                } else {
                    alert("Error: " + data.error);
                }
            } catch (e) {
                alert("Failed to save feedback.");
            }
        }
    </script>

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
