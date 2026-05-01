<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - ENGINE</title>
    <link rel="stylesheet" href="styles/style.css">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .grid-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 40px;
        }

        .action-card {
            background: var(--bg-card);
            border-radius: var(--radius-l);
            padding: 40px;
            border: 1px solid rgba(0, 0, 0, 0.02);
            box-shadow: var(--shadow-md);
            transition: all 0.3s ease;
            text-align: center;
            cursor: pointer;
            text-decoration: none;
            color: var(--text-primary);
            display: block;
        }

        .action-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .action-card h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
        }

        .action-card p {
            color: var(--text-secondary);
        }

        .summary-card {
            border-left: 4px solid var(--accent);
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        
        .stat-value {
            font-size: 1.8rem;
            font-weight: 800;
            color: var(--text-primary);
            line-height: 1.2;
        }

        .stat-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .stat-meta {
            font-size: 0.75rem;
            margin-top: 4px;
        }
    </style>
</head>

<body>
    <?php include 'nav.php'; ?>
    <?php
    require_once 'RankingService.php';
    require_once 'db.php';

    function normalizeCategoryMeta($rawCategory)
    {
        $category = trim((string) $rawCategory);
        if ($category === '') {
            return ['key' => 'general', 'label' => 'General'];
        }
        if (strpos($category, 'dynamic_') === 0) {
            return ['key' => 'scheduled_exams', 'label' => 'Scheduled Exams'];
        }
        return [
            'key' => strtolower($category),
            'label' => ucwords(str_replace(['_', '-'], ' ', strtolower($category)))
        ];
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

    // Fetch User Batch/Year
    $u_id = $_SESSION['user_id'];
    $batch = 'A';
    $year = date('Y');

    $u_stmt = $conn->prepare("SELECT batch, year FROM ExamPortal_engine_user WHERE id = ?");
    if ($u_stmt) {
        $u_stmt->bind_param("i", $u_id);
        $u_stmt->execute();
        $u_res = $u_stmt->get_result();
        if ($u_row = $u_res->fetch_assoc()) {
            $batch = $u_row['batch'] ?? 'A';
            $year = $u_row['year'] ?? date('Y');
        }
        $u_stmt->close();
    }

    // Fetch User Stats (Badges)
    $badges = [];
    $stats_stmt = $conn->prepare("SELECT badges_json FROM ExamPortal_user_stats WHERE user_id = ?");
    if ($stats_stmt) {
        $stats_stmt->bind_param("i", $u_id);
        $stats_stmt->execute();
        $stats_res = $stats_stmt->get_result();
        if ($stats_row = $stats_res->fetch_assoc()) {
            $badges = json_decode($stats_row['badges_json'] ?? '[]', true);
        }
        $stats_stmt->close();
    }

    $rankingService = new RankingService();

    // Build category-wise leaderboard sections using the most recent exam per category.
    $categoryLeaderboards = [];
    $seenCategoryKeys = [];
    $hasPendingRankingWindows = false;
    $rankingVisibilityByExam = [];

    $recentSql = "SELECT r.exam_id, r.schedule_id, r.category, r.exam_name, e.title AS dynamic_exam_title, r.exam_date
                  FROM ExamPortal_exam_results r
                  JOIN ExamPortal_engine_user u ON r.user_id = u.id
                  LEFT JOIN ExamPortal_exams e ON r.exam_id = e.id
                  WHERE u.batch = ? AND u.year = ?
                  ORDER BY r.exam_date DESC
                  LIMIT 250";

    $recentStmt = $conn->prepare($recentSql);
    if ($recentStmt) {
        $recentStmt->bind_param("si", $batch, $year);
        $recentStmt->execute();
        $recentRows = $recentStmt->get_result();

        while ($row = $recentRows->fetch_assoc()) {
            $categoryMeta = normalizeCategoryMeta($row['category'] ?? '');
            if (isset($seenCategoryKeys[$categoryMeta['key']])) {
                continue;
            }

            $examId = intval($row['exam_id'] ?? 0);
            $scheduleId = intval($row['schedule_id'] ?? 0);
            if ($examId <= 0) {
                continue;
            }

            if (strpos((string) ($row['category'] ?? ''), 'dynamic_') === 0) {
                $visibilityKey = $examId . '_' . $scheduleId;
                if (!array_key_exists($visibilityKey, $rankingVisibilityByExam)) {
                    $endTime = getScheduledExamEndTime($conn, $examId, $batch, intval($year), $scheduleId);
                    $rankingVisibilityByExam[$visibilityKey] = empty($endTime) || strtotime((string) $endTime) <= time();
                }
                if (!$rankingVisibilityByExam[$visibilityKey]) {
                    $hasPendingRankingWindows = true;
                    continue;
                }
            }

            $top = $rankingService->getTopN($examId, $batch, $year, 3, $scheduleId);
            if (empty($top)) {
                continue;
            }

            $examTitle = trim((string) ($row['dynamic_exam_title'] ?? ''));
            if ($examTitle === '') {
                $examTitle = trim((string) ($row['exam_name'] ?? 'Exam #' . $examId));
            }

            $categoryLeaderboards[] = [
                'category_label' => $categoryMeta['label'],
                'exam_title' => $examTitle,
                'leaderboard' => $top
            ];
            $seenCategoryKeys[$categoryMeta['key']] = true;

            if (count($categoryLeaderboards) >= 4) {
                break;
            }
        }
        $recentStmt->close();
    }
    ?>

    <div class="container">
        <div class="hero fade-in">
            <h1 class="page-title">Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>! <span
                    style="display:inline-block; animation: wave 2s infinite; transform-origin: 70% 70%;">👋</span></h1>
            <p class="page-subtitle">Ready to achieve something great today?</p>
        </div>

        <?php if (isset($_GET['error']) && $_GET['error'] == 'exam_locked'): ?>
            <div
                style="background:#fef2f2; color:#991b1b; padding:15px; border-radius:8px; margin: 20px 0; border:1px solid #fecaca;">
                <strong>⚠️ Access Denied!</strong>
                <span> This exam is not currently scheduled for your batch. Please check the schedule.</span>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['error']) && $_GET['error'] == 'already_attempted'): ?>
            <div
                style="background:#ecfdf5; color:#065f46; padding:15px; border-radius:8px; margin: 20px 0; border:1px solid #a7f3d0;">
                <strong>Attempt Limit Reached.</strong>
                <span> You can take each scheduled exam slot only once.</span>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['error']) && $_GET['error'] == 'processing_results'): ?>
            <div
                style="background:#fffbeb; color:#92400e; padding:15px; border-radius:8px; margin: 20px 0; border:1px solid #fde68a;">
                <strong>Please wait.</strong>
                <span> Your previous submission is being processed.</span>
            </div>
        <?php endif; ?>

        <div class="summary-grid fade-in" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-top: 30px;">
            <div class="card summary-card">
                <span class="stat-label">Global Rank</span>
                <span id="stat-rank" class="stat-value">--</span>
                <span id="stat-percentile" class="stat-meta" style="color: var(--success);">Top --%</span>
            </div>
            <div class="card summary-card" style="border-left-color: var(--success);">
                <span class="stat-label">Average Score</span>
                <span id="stat-avg" class="stat-value">--</span>
                <span id="stat-exams" class="stat-meta" style="color: var(--text-secondary);">From -- exams</span>
            </div>
            <div class="card summary-card" style="border-left-color: #f59e0b;">
                <span class="stat-label">Overall Accuracy</span>
                <span id="stat-accuracy" class="stat-value">--</span>
                <span class="stat-meta" style="color: var(--text-secondary);">Correct/Total Ratio</span>
            </div>
            <div class="card summary-card" style="border-left-color: #8b5cf6;">
                <span class="stat-label">Commitment</span>
                <span id="stat-time" class="stat-value">--</span>
                <span class="stat-meta" style="color: var(--text-secondary);">Total time spent</span>
            </div>
        </div>

        <div class="fade-in" style="margin-top: 25px;">
            <div class="card" style="padding: 20px; display: flex; align-items: center; justify-content: space-between; background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%); border: 1px solid rgba(0,0,0,0.05); box-shadow: var(--shadow-sm);">
                <div style="display: flex; align-items: center; gap: 20px;">
                    <div style="width: 60px; height: 60px; background: #f0f7ff; border-radius: 15px; display: flex; align-items: center; justify-content: center; font-size: 2rem;">
                        <i class="ph-bold ph-medal" style="color: #3b82f6; filter: drop-shadow(0 0 8px rgba(59, 130, 246, 0.3));"></i>
                    </div>
                    <div>
                        <h4 style="color: var(--text-primary); margin: 0; font-size: 1.1rem;">Your Achievements</h4>
                        <div style="display: flex; gap: 8px; margin-top: 8px;">
                            <?php if (empty($badges)): ?>
                                <p style="color: var(--text-secondary); margin: 0; font-size: 0.85rem;">Take more exams to unlock exclusive badges!</p>
                            <?php else: ?>
                                <?php foreach ($badges as $badge_key): ?>
                                    <?php 
                                        $badge_meta = [
                                            'consistent_learner' => ['icon' => 'ph-fill ph-calendar-check', 'color' => '#3b82f6', 'label' => 'Consistent Learner', 'desc' => 'Daily Activity'],
                                            'high_flyer' => ['icon' => 'ph-fill ph-rocket-launch', 'color' => '#8b5cf6', 'label' => 'High Flyer', 'desc' => '5 Exams > 90%']
                                        ];
                                        $m = $badge_meta[$badge_key] ?? ['icon' => 'ph-bold ph-seal-check', 'color' => '#94a3b8', 'label' => 'Achievement', 'desc' => 'Unlocked'];
                                    ?>
                                    <div title="<?php echo $m['label']; ?>: <?php echo $m['desc']; ?>" style="display: flex; align-items: center; gap: 6px; background: white; padding: 4px 10px; border-radius: 20px; border: 1px solid rgba(0,0,0,0.05); box-shadow: 0 2px 4px rgba(0,0,0,0.02);">
                                        <i class="<?php echo $m['icon']; ?>" style="color: <?php echo $m['color']; ?>; font-size: 1rem;"></i>
                                        <span style="font-size: 0.75rem; font-weight: 700; color: var(--text-primary);"><?php echo $m['label']; ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div id="insights-panel" class="card fade-in" style="margin-top: 20px; padding: 20px; display: none; border: 1px solid rgba(37, 99, 235, 0.1);">
            <h4 style="color: var(--text-primary); margin-bottom: 10px; display: flex; align-items: center; gap: 8px;">
                <i class="ph-duotone ph-sparkle" style="color: var(--accent); font-size: 1.4rem;"></i>
                Personalized Learning Insights
            </h4>
            <div id="insights-text" style="font-size: 0.95rem; line-height: 1.6; color: var(--text-secondary);"></div>
        </div>

        <div style="margin-top: 40px;" class="fade-in">
            <h3 style="margin-bottom: 20px; color: var(--text-primary);">📈 Performance Analytics</h3>
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 20px;">
                <div class="card" style="padding: 20px; box-shadow: var(--shadow-md); display:flex; flex-direction:column; align-items:center;">
                    <h4 style="margin-bottom: 5px; color: var(--text-secondary); align-self: flex-start;">Subject Mastery</h4>
                    <p style="font-size:0.75rem; color:var(--text-secondary); margin-bottom:15px; align-self: flex-start;">Compare your performance against batch average</p>
                    <div style="position: relative; height:300px; width:100%;"><canvas id="subjectChart"></canvas></div>
                </div>
                <div class="card" style="padding: 20px; box-shadow: var(--shadow-md); display:flex; flex-direction:column; align-items:center;">
                    <h4 style="margin-bottom: 5px; color: var(--text-secondary); align-self: flex-start;">Recent Performance</h4>
                    <p style="font-size:0.75rem; color:var(--text-secondary); margin-bottom:15px; align-self: flex-start;">Trends from your last 10 exam attempts</p>
                    <div style="position: relative; height:300px; width:100%;"><canvas id="monthlyChart"></canvas></div>
                </div>
            </div>
        </div>

        <div style="margin-top: 40px;" class="fade-in">
            <h3 style="margin-bottom: 20px; color: var(--text-primary);">🏆 Top Performers By Category</h3>
            <?php if ($hasPendingRankingWindows): ?>
                <div
                    style="background:#fffbeb; color:#92400e; padding:12px 14px; border-radius:8px; margin-bottom:12px; border:1px solid #fde68a;">
                    <strong>Ranking Notice:</strong>
                    <span> Rankings for active scheduled exams are shown only after the exam end time.</span>
                </div>
            <?php endif; ?>
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px;">
                <?php if (!empty($categoryLeaderboards)): ?>
                    <?php foreach ($categoryLeaderboards as $section): ?>
                        <div class="card" style="padding: 0; overflow: hidden;">
                            <div style="padding: 14px 18px; border-bottom: 1px solid rgba(0,0,0,0.05); background:#f8fafc;">
                                <div style="font-weight: 700; color: var(--text-primary);">
                                    <?php echo htmlspecialchars($section['category_label']); ?>
                                </div>
                                <div style="font-size: 0.82rem; color: var(--text-secondary); margin-top: 2px;">
                                    <?php echo htmlspecialchars($section['exam_title']); ?>
                                </div>
                            </div>
                            <?php foreach ($section['leaderboard'] as $entry): ?>
                                <div
                                    style="display:flex; justify-content:space-between; padding: 12px 18px; border-bottom: 1px solid rgba(0,0,0,0.05);">
                                    <div style="display:flex; align-items:center; gap:10px;">
                                        <span
                                            style="font-weight:800; color:var(--accent); width:20px;">#<?php echo $entry['rank']; ?></span>
                                        <span style="font-weight:600;"><?php echo htmlspecialchars($entry['username']); ?></span>
                                    </div>
                                    <div style="font-family:monospace; color:var(--text-secondary);">
                                        <?php echo $entry['score_actual']; ?> pts
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="card" style="padding:20px; color:var(--text-secondary);">No category-wise rankings available yet.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid-actions fade-in" style="animation-delay: 0.2s;">
            <a href="take_exam.php" class="action-card">
                <i class="ph-duotone ph-pencil-circle"
                    style="font-size: 3rem; color: var(--accent); margin-bottom: 15px;"></i>
                <h3>Take an Exam</h3>
                <p>Start a new assessment</p>
            </a>

            <a href="results_history.php" class="action-card">
                <i class="ph-duotone ph-chart-line-up"
                    style="font-size: 3rem; color: var(--success); margin-bottom: 15px;"></i>
                <h3>History</h3>
                <p>View your past performance</p>
            </a>
        </div>
    </div>
    <!-- Exam Notification Popup -->
    <div id="exam-popup" class="exam-popup">
        <div class="popup-content">
            <div class="popup-icon">
                <i class="ph-duotone ph-alarm"></i>
            </div>
            <div class="popup-text">
                <h3 id="popup-title">Upcoming Exam</h3>
                <p id="popup-msg">Your exam starts in 10 minutes.</p>
            </div>
            <a id="popup-btn" href="#" class="popup-btn">Join Now</a>
            <button onclick="closePopup()" class="popup-close"><i class="ph-bold ph-x"></i></button>
        </div>
    </div>

    <style>
        .exam-popup {
            position: fixed;
            bottom: 30px;
            right: 30px;
            z-index: 1000;
            display: none;
            animation: slideUp 0.5s cubic-bezier(0.16, 1, 0.3, 1);
        }

        @keyframes slideUp {
            from {
                transform: translateY(100px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .popup-content {
            background: white;
            padding: 20px;
            border-radius: 16px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1), 0 0 0 1px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            gap: 15px;
            max-width: 400px;
            border-left: 5px solid var(--accent);
        }

        .popup-icon {
            font-size: 2rem;
            color: var(--accent);
        }

        .popup-text h3 {
            font-size: 1rem;
            margin-bottom: 4px;
            color: var(--text-primary);
        }

        .popup-text p {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin: 0;
        }

        .popup-btn {
            background: var(--accent);
            color: white;
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9rem;
            white-space: nowrap;
            transition: 0.2s;
        }

        .popup-btn:hover {
            transform: scale(1.05);
        }

        .popup-close {
            background: transparent;
            border: none;
            color: var(--text-secondary);
            cursor: pointer;
            padding: 5px;
            margin-left: 5px;
        }
    </style>

    <script>
        function closePopup() {
            document.getElementById('exam-popup').style.display = 'none';
        }

        async function checkActiveExams() {
            try {
                // Use new endpoint that checks 60 min window & is_active
                const response = await fetch('api/get_upcoming_exams.php');
                if (!response.ok) return;

                const exams = await response.json();
                if (exams.length > 0) {
                    const exam = exams[0]; // Get the first (soonest/active)
                    const popup = document.getElementById('exam-popup');
                    const title = document.getElementById('popup-title');
                    const msg = document.getElementById('popup-msg');
                    const btn = document.getElementById('popup-btn');

                    popup.style.display = 'block';

                    // Check if active based on start_time and end_time
                    const now = new Date();
                    const startTime = new Date(exam.start_time);
                    const endTime = new Date(exam.end_time);

                    if (now >= startTime && now <= endTime) {
                        title.innerText = "🔴 Live: " + exam.title;
                        msg.innerText = "The exam window is open! You can start now.";
                        btn.innerText = "Start Exam";
                        btn.href = "take_exam.php?highlight=" + exam.id;
                    } else {
                        title.innerText = "📅 Upcoming: " + exam.title;
                        // Calculate minutes until start
                        const diffMins = Math.ceil((startTime - now) / 60000);
                        msg.innerText = "Starts in " + diffMins + " minutes.";
                        btn.innerText = "View Details";
                        btn.href = "take_exam.php";
                    }
                } else {
                    document.getElementById('exam-popup').style.display = 'none';
                }
            } catch (e) {
                console.error("Failed to fetch exams", e);
            }
        }

        // Check on load
        checkActiveExams();
        // Check every minute
        setInterval(checkActiveExams, 60000);

        // Chart Render Logic
        async function loadAnalytics() {
            try {
                const response = await fetch('api/get_analytics.php');
                if (!response.ok) return;
                const data = await response.json();
                
                const accentColor = '#2563eb';
                const accentLight = 'rgba(37, 99, 235, 0.2)';
                const successColor = '#10b981';
                const successLight = 'rgba(16, 185, 129, 0.1)';
                const batchColor = 'rgba(148, 163, 184, 0.5)';
                
                // Update Summary Cards
                if(data.summary) {
                    document.getElementById('stat-rank').innerText = `#${data.summary.globalRank || '--'}`;
                    document.getElementById('stat-percentile').innerText = `Top ${data.summary.percentile || 0}%`;
                    document.getElementById('stat-avg').innerText = `${data.summary.avgScore || 0}%`;
                    document.getElementById('stat-exams').innerText = `From ${data.summary.examsTaken || 0} exams`;
                    document.getElementById('stat-accuracy').innerText = `${data.summary.accuracy || 0}%`;
                    
                    // Format time
                    const totalSec = data.summary.totalTime || 0;
                    const hours = Math.floor(totalSec / 3600);
                    const mins = Math.floor((totalSec % 3600) / 60);
                    document.getElementById('stat-time').innerText = hours > 0 ? `${hours}h ${mins}m` : `${mins}m`;
                }

                const subjContainer = document.getElementById('subjectChart');
                if(subjContainer && data.subjectGrowth && data.subjectGrowth.labels.length > 0) {
                    new Chart(subjContainer, {
                        type: 'radar',
                        data: {
                            labels: data.subjectGrowth.labels,
                            datasets: [
                                {
                                    label: 'Your Average',
                                    data: data.subjectGrowth.scores,
                                    backgroundColor: accentLight,
                                    borderColor: accentColor,
                                    pointBackgroundColor: accentColor,
                                    pointBorderColor: '#fff',
                                    fill: true,
                                },
                                {
                                    label: 'Batch Average',
                                    data: data.subjectGrowth.batchAvg,
                                    backgroundColor: 'rgba(148, 163, 184, 0.1)',
                                    borderColor: '#94a3b8',
                                    borderDash: [5, 5],
                                    pointBackgroundColor: '#94a3b8',
                                    fill: true,
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: { r: { min: 0, max: 100 } },
                            plugins: { legend: { position: 'bottom' } }
                        }
                    });
                } else if(subjContainer) {
                    subjContainer.parentElement.innerHTML = '<div style="padding:40px; color:#94a3b8; text-align:center;">Take some exams to see your subject mastery.</div>';
                }

                const monContainer = document.getElementById('monthlyChart');
                // Use recentTrend if available, fallback to monthlyGrowth
                const trendData = (data.recentTrend && data.recentTrend.labels.length > 0) ? data.recentTrend : data.monthlyGrowth;
                
                if(monContainer && trendData.labels.length > 0) {
                    new Chart(monContainer, {
                        type: 'line',
                        data: {
                            labels: trendData.labels,
                            datasets: [{
                                label: 'Score %',
                                data: trendData.scores,
                                borderColor: successColor,
                                backgroundColor: successLight,
                                borderWidth: 3,
                                fill: true,
                                tension: 0.4,
                                pointRadius: 4,
                                pointBackgroundColor: successColor
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            scales: { 
                                y: { min: 0, max: 100 },
                                x: { ticks: { maxRotation: 45, minRotation: 45 } }
                            },
                            plugins: { legend: { display: false } }
                        }
                    });
                } else if(monContainer) {
                    monContainer.parentElement.innerHTML = '<div style="padding:40px; color:#94a3b8; text-align:center;">Take some exams to see your performance trend.</div>';
                }

                // Generate Insights
                if (data.subjectGrowth && data.subjectGrowth.labels.length > 0) {
                    const sorted = data.subjectGrowth.labels.map((label, i) => ({
                        label,
                        score: data.subjectGrowth.scores[i],
                        batchScore: data.subjectGrowth.batchAvg[i]
                    })).sort((a, b) => b.score - a.score);

                    const strongest = sorted[0];
                    const focus = sorted[sorted.length - 1];
                    const insightsPanel = document.getElementById('insights-panel');
                    const insightsText = document.getElementById('insights-text');
                    
                    insightsPanel.style.display = 'block';
                    let html = `Great progress! You are leading in <strong>${strongest.label}</strong> with <strong>${strongest.score}%</strong>. `;
                    
                    if (focus.score < focus.batchScore) {
                        html += `You are currently behind the batch average in <strong>${focus.label}</strong>. Dedicating more time here could boost your rank. `;
                    } else if (focus.score < 70) {
                        html += `Consider revising <strong>${focus.label}</strong> to sharpen your accuracy. `;
                    }

                    if (data.summary.accuracy > 85) {
                        html += `<br><span style="color:var(--success); font-weight:600;">✨ Efficiency Tip:</span> Your accuracy is excellent! Try attempting more questions to increase your total score.`;
                    }
                    
                    insightsText.innerHTML = html;
                }
            } catch (error) {
                console.error("Error loading analytics:", error);
            }
        }
        // Auto-run
        loadAnalytics();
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
