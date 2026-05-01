<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'trainer') {
    header("Location: login.php");
    exit();
}
require_once 'db.php';

// Fetch statistics
$questions_sql = "SELECT COUNT(*) as count FROM ExamPortal_exam_questions";
$questions_result = $conn->query($questions_sql);
$questions_count = $questions_result->fetch_assoc()['count'] ?? 0;

$users_sql = "SELECT COUNT(*) as count FROM ExamPortal_engine_user WHERE role = 'user'";
$users_result = $conn->query($users_sql);
$users_count = $users_result->fetch_assoc()['count'] ?? 0;

$results_sql = "SELECT COUNT(*) as count FROM ExamPortal_exam_results";
$results_result = $conn->query($results_sql);
$results_count = $results_result->fetch_assoc()['count'] ?? 0;
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trainer Dashboard - ENGINE</title>
    <link rel="stylesheet" href="styles/style.css">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .grid-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: var(--bg-card);
            border-radius: var(--radius-l);
            padding: 25px;
            box-shadow: var(--shadow-md);
            text-align: center;
            transition: transform 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
        }

        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--accent);
            margin-bottom: 5px;
        }

        .stat-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 500;
        }

        .grid-menu {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
        }

        .menu-card {
            background: var(--bg-card);
            border-radius: var(--radius-l);
            padding: 30px;
            box-shadow: var(--shadow-md);
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            color: var(--text-primary);
            transition: all 0.3s ease;
        }

        .menu-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
            color: var(--accent);
        }

        .menu-card i {
            font-size: 2.5rem;
            margin-bottom: 15px;
            color: var(--accent);
        }

        .menu-card h3 {
            font-size: 1.1rem;
            margin-bottom: 8px;
        }

        .menu-card p {
            font-size: 0.85rem;
            color: var(--text-secondary);
        }
    </style>
</head>

<body>
    <?php
    require_once 'RankingService.php';
    $rankingService = new RankingService();
    $redis_exam_id = crc32('aptitude');
    // For Trainer Dashboard, we might want to see a specific batch or global
    // For now, defaulting to 'A' and current year
    $batch = 'A';
    $year = date('Y');
    $leaderboard = $rankingService->getTopN($redis_exam_id, $batch, $year, 5);
    ?>

    <div class="container">
        <div class="hero fade-in">
            <h1 class="page-title">Trainer Dashboard <span
                    style="display:inline-block; animation: wave 2s infinite; transform-origin: 70% 70%;">👋</span></h1>
            <p class="page-subtitle">Manage exams, questions, and students</p>
        </div>

        <div class="grid-stats fade-in" style="animation-delay: 0.1s;">
            <div class="stat-card">
                <i class="ph-duotone ph-browser" style="font-size: 2rem; color: var(--accent); margin-bottom: 10px;"></i>
                <div id="stat-active" class="stat-number">--</div>
                <div class="stat-label">Active Now</div>
            </div>
            <div class="stat-card">
                <i class="ph-duotone ph-clock-counter-clockwise" style="font-size: 2rem; color: var(--warning); margin-bottom: 10px;"></i>
                <div id="stat-today" class="stat-number">--</div>
                <div class="stat-label">Submissions (24h)</div>
            </div>
            <div class="stat-card">
                <i class="ph-duotone ph-student" style="font-size: 2rem; color: var(--success); margin-bottom: 10px;"></i>
                <div id="stat-students" class="stat-number"><?php echo $users_count; ?></div>
                <div class="stat-label">Total Students</div>
            </div>
            <div class="stat-card">
                <i class="ph-duotone ph-question" style="font-size: 2rem; color: #8b5cf6; margin-bottom: 10px;"></i>
                <div class="stat-number"><?php echo $questions_count; ?></div>
                <div class="stat-label">Question Bank</div>
            </div>
        </div>

        <!-- Performance Analytics Section -->
        <div style="margin-top: 40px; margin-bottom: 40px;" class="fade-in">
            <h3 style="margin-bottom: 20px; color: var(--text-primary);">📊 Batch Analytics & Activity</h3>
            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 20px;">
                <div class="card" style="padding: 20px; box-shadow: var(--shadow-md);">
                    <h4 style="margin-bottom: 15px; color: var(--text-secondary);">Activity Timeline (14 Days)</h4>
                    <div style="position: relative; height:300px; width:100%;"><canvas id="activityChart"></canvas></div>
                </div>
                <div class="card" style="padding: 20px; box-shadow: var(--shadow-md);">
                    <h4 style="margin-bottom: 15px; color: var(--text-secondary);">Batch Performance Comparison</h4>
                    <div style="position: relative; height:300px; width:100%;"><canvas id="batchComparisonChart"></canvas></div>
                </div>
            </div>

            <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(350px, 1fr)); gap: 20px; margin-top: 25px;">
                <div class="card" style="padding: 20px; border-left: 4px solid #2563eb;">
                    <h4 style="margin-bottom: 15px; color: #1e3a8a; display:flex; align-items:center; gap:8px;">
                        <i class="ph-duotone ph-book-open"></i> Category Proficiency Alert
                    </h4>
                    <div id="topic-alerts" style="font-size:0.9rem; color:var(--text-secondary);">
                        <div style="padding:10px; color:#94a3b8; text-align:center;">Calculating batch benchmarks...</div>
                    </div>
                </div>
                <div class="card" style="padding: 20px; border-left: 4px solid #f59e0b;">
                    <h4 style="margin-bottom: 15px; color: #92400e; display:flex; align-items:center; gap:8px;">
                        <i class="ph-duotone ph-user-focus"></i> Action Required: Priority Support
                    </h4>
                    <div id="student-struggles" style="font-size:0.9rem; color:var(--text-secondary);">
                        <div style="padding:10px; color:#94a3b8; text-align:center;">Analyzing student trends...</div>
                    </div>
                </div>
            </div>

            <!-- Dashboard Logic Note -->
            <div style="margin-top: 20px; padding: 15px; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0; display: flex; gap: 12px; align-items: flex-start;">
                <i class="ph-duotone ph-info" style="color: #64748b; font-size: 1.2rem; margin-top: 2px;"></i>
                <div style="font-size: 0.85rem; color: #475569; line-height: 1.5;">
                    <strong style="color: #1e293b;">How this works:</strong> 
                    Priority Support lists students whose overall average is <strong>below 60%</strong>. 
                    Category alerts flag any subject where the batch average is <strong>below 70%</strong>. 
                    Calculations are based on the lifetime average of all submitted exam results.
                </div>
            </div>
        </div>

        <div class="fade-in" style="margin-bottom: 40px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 20px;">
                <h3>🏆 Live Leaderboard</h3>
                <a href="admin_leaderboard.php"
                    style="color: var(--accent); text-decoration: none; font-weight: 600;">View Full →</a>
            </div>
            <div class="panel"
                style="padding: 0; overflow: hidden; border: none; box-shadow: var(--shadow-md); background: var(--bg-card); border-radius: var(--radius-l);">
                <?php if (!empty($leaderboard)): ?>
                    <?php foreach ($leaderboard as $entry): ?>
                        <div
                            style="padding: 15px 25px; border-bottom: 1px solid rgba(0,0,0,0.05); display: flex; justify-content: space-between; align-items: center;">
                            <div style="display:flex; align-items:center; gap:15px;">
                                <div style="font-weight:800; color:var(--accent); width:30px; font-size: 1.1rem;">
                                    #<?php echo $entry['rank']; ?>
                                </div>
                                <span
                                    style="font-weight: 600; color: var(--text-primary);"><?php echo htmlspecialchars($entry['username']); ?></span>
                            </div>
                            <span style="font-weight: 600; color: var(--text-secondary);"><?php echo $entry['score_actual']; ?>
                                pts</span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="padding:20px; text-align:center; color:var(--text-secondary);">No rankings yet.</div>
                <?php endif; ?>
            </div>
        </div>

        <h3 style="margin-bottom: 20px; margin-top: 40px;">Quick Actions</h3>
        <div class="grid-menu fade-in" style="animation-delay: 0.2s;">
            <a href="exam_studio.php" class="menu-card">
                <i class="ph-duotone ph-pencil-simple"></i>
                <h3>Exam Studio</h3>
                <p>Manage and upload exams</p>
            </a>
            <a href="question_bank.php" class="menu-card">
                <i class="ph-duotone ph-database"></i>
                <h3>Question Bank</h3>
                <p>Browse, upload & manage all questions</p>
            </a>
            <a href="admin_leaderboard.php" class="menu-card">
                <i class="ph-duotone ph-trophy"></i>
                <h3>View Results</h3>
                <p>Leaderboards & Performance</p>
            </a>
            <a href="manage_schedules.php" class="menu-card">
                <i class="ph-duotone ph-calendar-check"></i>
                <h3>Manage Schedules</h3>
                <p>Set exam times & batches</p>
            </a>
            <a href="student_list.php" class="menu-card">
                <i class="ph-duotone ph-users-three"></i>
                <h3>Student List</h3>
                <p>Manage registered students</p>
            </a>
            <a href="logout.php" class="menu-card">
                <i class="ph-duotone ph-sign-out"></i>
                <h3>Logout</h3>
                <p>Sign out of your account</p>
            </a>
        </div>
    </div>

    <script>
        // Chart Render Logic for Trainer
        async function loadAnalytics() {
            try {
                const response = await fetch('api/get_analytics.php');
                if (!response.ok) return;
                const data = await response.json();
                
                const accentColor = '#2563eb';
                const accentLight = 'rgba(37, 99, 235, 0.2)';
                const successColor = '#10b981';
                const successLight = 'rgba(16, 185, 129, 0.2)';
                
                // Update Summary Stats
                if(data.summary) {
                    document.getElementById('stat-active').innerText = data.summary.activeNow || '0';
                    document.getElementById('stat-today').innerText = data.summary.todaySubmissions || '0';
                    document.getElementById('stat-students').innerText = data.summary.totalStudents || '0';
                }

                // 1. Activity Timeline (Line)
                const actCtx = document.getElementById('activityChart');
                if(actCtx && data.trainer.dailyActivity.labels.length > 0) {
                    new Chart(actCtx, {
                        type: 'line',
                        data: {
                            labels: data.trainer.dailyActivity.labels,
                            datasets: [{
                                label: 'Submissions',
                                data: data.trainer.dailyActivity.scores,
                                borderColor: accentColor,
                                backgroundColor: accentLight,
                                fill: true,
                                tension: 0.4
                            }]
                        },
                        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display:false } } }
                    });
                }

                // 2. Batch Comparison (Bar)
                const batchCtx = document.getElementById('batchComparisonChart');
                if(batchCtx && data.trainer.batchComparison.labels.length > 0) {
                    new Chart(batchCtx, {
                        type: 'bar',
                        data: {
                            labels: data.trainer.batchComparison.labels,
                            datasets: [{
                                label: 'Avg score %',
                                data: data.trainer.batchComparison.scores,
                                backgroundColor: '#8b5cf6',
                                borderRadius: 8
                            }]
                        },
                        options: { responsive: true, maintainAspectRatio: false, scales: { y: { min: 0, max: 100 } } }
                    });
                }

                // 3. Struggle Alerts (Grouped by Batch with Reveal Toggle)
                const strugglesContainer = document.getElementById('student-struggles');
                const batchGroups = Object.keys(data.trainer.strugglingStudents || {});
                
                if(batchGroups.length > 0) {
                    let html = '';
                    batchGroups.forEach(batch => {
                        const students = data.trainer.strugglingStudents[batch];
                        const batchId = batch.replace(/\s+/g, '-').toLowerCase();
                        html += `
                            <div style="margin-bottom:10px; border:1px solid rgba(0,0,0,0.05); border-radius:10px; overflow:hidden;">
                                <div onclick="this.nextElementSibling.style.display = this.nextElementSibling.style.display === 'none' ? 'block' : 'none';" 
                                     style="background: #fff8f1; padding: 12px 15px; cursor: pointer; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid rgba(0,0,0,0.02);">
                                    <span style="font-weight: 700; color: #9a3412; font-size: 0.85rem;">
                                        <i class="ph-bold ph-users-four" style="margin-right:8px;"></i>${batch}
                                    </span>
                                    <span style="font-size: 0.75rem; background: #ffedd5; color: #9a3412; padding: 2px 8px; border-radius: 6px; font-weight: 800;">
                                        ${students.length} AT RISK
                                    </span>
                                </div>
                                <div style="display:none; padding: 10px 15px; background: white;">
                                    <ul style="list-style:none; padding:0; margin:0;">
                        `;
                        students.forEach(s => {
                            html += `
                                <li style="display:flex; justify-content:space-between; padding:8px 0; border-bottom:1px solid #f8fafc; font-size:0.85rem;">
                                    <span style="color:var(--text-primary); font-weight:500;">${s.name}</span>
                                    <span style="font-weight:800; color:#ef4444;">${s.avg}%</span>
                                </li>
                            `;
                        });
                        html += `
                                    </ul>
                                </div>
                            </div>
                        `;
                    });
                    strugglesContainer.innerHTML = html;
                } else {
                    strugglesContainer.innerHTML = '<div style="padding:10px; background:#f0fdf4; color:#166534; border-radius:8px; font-size:0.85rem;">✅ All students are performing above the alert threshold.</div>';
                }

                // 4. Topic Alerts (Category Proficiency Analyzer)
                const topicsContainer = document.getElementById('topic-alerts');
                if(data.trainer && data.trainer.topicAlerts && data.trainer.topicAlerts.length > 0) {
                    const lowTopics = data.trainer.topicAlerts.filter(t => t.avg < 70);
                    const highTopics = data.trainer.topicAlerts.filter(t => t.avg >= 70);
                    
                    let html = '';
                    if(lowTopics.length > 0) {
                        html += '<div style="margin-bottom:8px; font-weight:700; color:#ef4444; font-size:0.75rem; text-transform:uppercase; letter-spacing:0.05em;">Needs Attention</div>';
                        lowTopics.slice(0, 3).forEach(t => {
                            html += `<div style="display:flex; justify-content:space-between; padding:8px 12px; background:#fef2f2; border-radius:6px; margin-bottom:5px; border:1px solid #fee2e2;">
                                <span style="color:#991b1b;">${t.label}</span>
                                <span style="font-weight:700; color:#ef4444;">${t.avg}%</span>
                            </div>`;
                        });
                    }
                    
                    if(highTopics.length > 0) {
                        html += `<div style="margin-top:15px; margin-bottom:8px; font-weight:700; color:#166534; font-size:0.75rem; text-transform:uppercase; letter-spacing:0.05em;">Performing Well</div>`;
                        highTopics.slice(0, 2).forEach(t => {
                            html += `<div style="display:flex; justify-content:space-between; padding:8px 12px; background:#f0fdf4; border-radius:6px; margin-bottom:5px; border:1px solid #dcfce7;">
                                <span style="color:#166534;">${t.label}</span>
                                <span style="font-weight:700; color:#10b981;">${t.avg}%</span>
                            </div>`;
                        });
                    }
                    topicsContainer.innerHTML = html;
                } else {
                    topicsContainer.innerHTML = '<div style="padding:20px; color:#94a3b8; text-align:center;"><i class="ph-duotone ph-info" style="font-size:2rem; display:block; margin-bottom:10px;"></i>No performance data found. Categories will appear here once exams are completed.</div>';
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