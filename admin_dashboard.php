<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
require_once 'db.php';

// Stats queries preserved
$users_sql = "SELECT COUNT(*) as count FROM ExamPortal_engine_user";
$users_result = $conn->query($users_sql);
$users_count = $users_result->fetch_assoc()['count'] ?? 0;

$questions_sql = "SELECT COUNT(*) as count FROM ExamPortal_exam_questions";
$questions_result = $conn->query($questions_sql);
$questions_count = $questions_result->fetch_assoc()['count'] ?? 0;

$results_sql = "SELECT COUNT(*) as count FROM ExamPortal_exam_results";
$results_result = $conn->query($results_sql);
$results_count = $results_result->fetch_assoc()['count'] ?? 0;

$all_users_sql = "SELECT id, username, role FROM ExamPortal_engine_user ORDER BY id DESC LIMIT 5";
$all_users = $conn->query($all_users_sql);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - ENGINE</title>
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

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .user-list {
            background: var(--bg-card);
            border-radius: var(--radius-l);
            box-shadow: var(--shadow-md);
            overflow: hidden;
        }

        .user-item {
            padding: 15px 25px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .user-item:last-child {
            border-bottom: none;
        }

        .role-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
        }

        .role-admin {
            background: #ffe4e6;
            color: #e11d48;
        }

        .role-trainer {
            background: #dbeafe;
            color: #1e40af;
        }

        .role-user {
            background: #d1fae5;
            color: #065f46;
        }
    </style>
</head>

<body>
    <?php include 'nav.php'; ?>
    <?php
    require_once 'RankingService.php';
    $rankingService = new RankingService();
    $redis_exam_id = crc32('aptitude');
    // Admin sees default batch A for now
    $leaderboard = $rankingService->getTopN($redis_exam_id, 'A', date('Y'), 5);
    ?>

    <div class="container">
        <div class="hero fade-in">
            <h1 class="page-title">Admin Dashboard <span
                    style="display:inline-block; animation: wave 2s infinite; transform-origin: 70% 70%;">👋</span></h1>
            <p class="page-subtitle">Overview of system performance and users</p>
        </div>

        <div class="grid-stats fade-in" style="animation-delay: 0.1s;">
            <div class="stat-card">
                <i class="ph-duotone ph-users" style="font-size: 2rem; color: var(--accent); margin-bottom: 10px;"></i>
                <div class="stat-number"><?php echo $users_count; ?></div>
                <div class="stat-label">Total Users</div>
            </div>
            <div class="stat-card">
                <i class="ph-duotone ph-question"
                    style="font-size: 2rem; color: var(--warning); margin-bottom: 10px;"></i>
                <div class="stat-number"><?php echo $questions_count; ?></div>
                <div class="stat-label">Questions</div>
            </div>
            <div class="stat-card">
                <i class="ph-duotone ph-chart-bar"
                    style="font-size: 2rem; color: var(--success); margin-bottom: 10px;"></i>
                <div class="stat-number"><?php echo $results_count; ?></div>
                <div class="stat-label">Results</div>
            </div>
        </div>

        <div class="fade-in" style="animation-delay: 0.2s;">
            <div class="section-header">
                <h3>Recent Users</h3>
                <!-- Could add a 'View All' link later -->
            </div>
            <div class="user-list">
                <?php if ($all_users->num_rows > 0): ?>
                    <?php while ($user = $all_users->fetch_assoc()): ?>
                        <div class="user-item">
                            <div style="display:flex; align-items:center; gap:10px;">
                                <div
                                    style="width:32px; height:32px; background:#f1f5f9; border-radius:50%; display:flex; align-items:center; justify-content:center;">
                                    <i class="ph-bold ph-user" style="color:var(--text-secondary);"></i>
                                </div>
                                <div>
                                    <div style="font-weight: 600;"><?php echo htmlspecialchars($user['username']); ?></div>
                                    <div style="font-size: 0.8rem; color: var(--text-secondary);">ID:
                                        #<?php echo $user['id']; ?></div>
                                </div>
                            </div>
                            <span class="role-badge role-<?php echo strtolower($user['role']); ?>">
                                <?php echo ucfirst($user['role']); ?>
                            </span>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div style="padding:20px; text-align:center; color:var(--text-secondary);">No users found.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="fade-in" style="margin-top: 40px;">
            <div class="section-header">
                <h3>🏆 Live Leaderboard</h3>
                <a href="admin_leaderboard.php"
                    style="color: var(--accent); text-decoration: none; font-weight: 600;">View Full Leaderboard →</a>
            </div>
            <div class="user-list">
                <?php if (!empty($leaderboard)): ?>
                    <?php foreach ($leaderboard as $entry): ?>
                        <div class="user-item">
                            <div style="display:flex; align-items:center; gap:15px;">
                                <div style="font-weight:800; color:var(--accent); width:30px; text-align:center;">
                                    #<?php echo $entry['rank']; ?>
                                </div>
                                <div>
                                    <div style="font-weight: 600; color: var(--text-primary);">
                                        <?php echo htmlspecialchars($entry['username']); ?>
                                    </div>
                                    <div style="font-size: 0.8rem; color: var(--text-secondary);">Score:
                                        <?php echo $entry['score_actual']; ?>
                                    </div>
                                </div>
                            </div>
                            <div style="font-family:monospace; color:var(--accent); font-weight:600;">
                                <?php echo $entry['score_composite']; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="padding:20px; text-align:center; color:var(--text-secondary);">No active rankings.</div>
                <?php endif; ?>
            </div>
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