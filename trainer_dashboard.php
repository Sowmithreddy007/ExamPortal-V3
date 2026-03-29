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
                <i class="ph-duotone ph-question"
                    style="font-size: 2rem; color: var(--accent); margin-bottom: 10px;"></i>
                <div class="stat-number"><?php echo $questions_count; ?></div>
                <div class="stat-label">Total Questions</div>
            </div>
            <div class="stat-card">
                <i class="ph-duotone ph-student"
                    style="font-size: 2rem; color: var(--warning); margin-bottom: 10px;"></i>
                <div class="stat-number"><?php echo $users_count; ?></div>
                <div class="stat-label">Students</div>
            </div>
            <div class="stat-card">
                <i class="ph-duotone ph-check-circle"
                    style="font-size: 2rem; color: var(--success); margin-bottom: 10px;"></i>
                <div class="stat-number"><?php echo $results_count; ?></div>
                <div class="stat-label">Completed Exams</div>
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