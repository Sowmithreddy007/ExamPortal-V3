<?php
session_start();
require_once 'db.php';
require_once 'RankingService.php';

// 1. Security Check
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit();
}

$score = 0;
$total = 0;
$category = isset($_POST['category']) ? $_POST['category'] : 'General';
$user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
$time_taken = isset($_POST['time_taken']) ? intval($_POST['time_taken']) : 0;
$total_exam_time = 20 * 60; // Default 20 mins, ideally rank service handles dynamic from DB
$current_exam_id = 0;
$schedule_id = 0;
$exam_title = ucfirst($category) . " Exam";
$batch = 'A';
$year = date('Y');
$batchResolved = false;
$myStats = ['rank' => 'Pending', 'percentile' => 'Pending', 'total' => 0];
$leaderboard = [];
$rankingVisible = true;
$rankingUnlockAt = null;
$rankingMessage = '';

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

// 2. Process Results
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $question_ids = isset($_SESSION['exam_question_ids']) ? $_SESSION['exam_question_ids'] : [];

    if (empty($question_ids)) {
        header("Location: student_dashboard.php");
        exit();
    }

    $total = count($question_ids);

    foreach ($question_ids as $id) {
        $id = intval($id);
        $user_answer = isset($_POST['q' . $id]) ? $_POST['q' . $id] : null;

        $sql = "SELECT correct_answer FROM ExamPortal_exam_questions WHERE id = ?";
        $stmt = $conn->prepare($sql);

        if ($stmt) {
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($row = $result->fetch_assoc()) {
                if ($user_answer !== null && $row['correct_answer'] === $user_answer) {
                    $score++;
                }
            }
            $stmt->close();
        }
    }

    // 3. Save to Buffer (File-Based for Scalability)
    if ($user_id && $total > 0) {
        // Determine Exam ID
        // If it's a dynamic exam (e.g., dynamic_123), extract the ID.
        // If it's static (aptitude), use a fixed hash or mapped ID.
        if (strpos($category, 'dynamic_') === 0) {
            $current_exam_id = intval(substr($category, 8));
            $schedule_id = isset($_POST['schedule_id']) ? intval($_POST['schedule_id']) : intval($_SESSION['current_schedule_id'] ?? 0);
            $exam_stmt = $conn->prepare("SELECT title, duration_minutes FROM ExamPortal_exams WHERE id = ? LIMIT 1");
            if ($exam_stmt) {
                $exam_stmt->bind_param("i", $current_exam_id);
                $exam_stmt->execute();
                $exam_res = $exam_stmt->get_result();
                if ($exam_row = $exam_res->fetch_assoc()) {
                    $exam_title = $exam_row['title'] ?? $exam_title;
                    $durationMinutes = intval($exam_row['duration_minutes'] ?? 20);
                    if ($durationMinutes > 0) {
                        $total_exam_time = $durationMinutes * 60;
                    }
                }
                $exam_stmt->close();
            }

            if ($schedule_id <= 0) {
                header("Location: student_dashboard.php?error=exam_locked");
                exit();
            }

            // Validate that submitted slot belongs to this exam and student batch/year.
            // We fetch batch/year early here because slot validation depends on it.
            $batch = 'A';
            $year = date('Y');
            $user_sql = "SELECT batch, year FROM ExamPortal_engine_user WHERE id = ?";
            $u_stmt = $conn->prepare($user_sql);
            if ($u_stmt) {
                $u_stmt->bind_param("i", $user_id);
                $u_stmt->execute();
                $u_res = $u_stmt->get_result();
                if ($u_row = $u_res->fetch_assoc()) {
                    $batch = $u_row['batch'] ?? 'A';
                    $year = $u_row['year'] ?? date('Y');
                }
                $u_stmt->close();
                $batchResolved = true;
            }

            $slot_stmt = $conn->prepare("SELECT id FROM ExamPortal_exam_schedules
                                         WHERE id = ? AND exam_id = ? AND batch_name = ? AND grad_year = ? AND is_active = 1
                                         LIMIT 1");
            $slot_ok = false;
            if ($slot_stmt) {
                $slot_stmt->bind_param("iisi", $schedule_id, $current_exam_id, $batch, $year);
                $slot_stmt->execute();
                $slot_ok = $slot_stmt->get_result()->num_rows > 0;
                $slot_stmt->close();
            }
            if (!$slot_ok) {
                header("Location: student_dashboard.php?error=exam_locked");
                exit();
            }
        } else {
            // Static/Legacy fallback
            $current_exam_id = crc32($category);
            $exam_title = ucfirst($category) . " Exam";
        }

        // Guard: One attempt only, even if user resubmits manually/back button.
        if (strpos($category, 'dynamic_') === 0) {
            $existingAttempt = $conn->prepare("SELECT id FROM ExamPortal_exam_results WHERE user_id = ? AND exam_id = ? AND schedule_id = ? LIMIT 1");
        } else {
            $existingAttempt = $conn->prepare("SELECT id FROM ExamPortal_exam_results WHERE user_id = ? AND exam_id = ? AND (schedule_id IS NULL OR schedule_id = 0) LIMIT 1");
        }
        if ($existingAttempt) {
            if (strpos($category, 'dynamic_') === 0) {
                $existingAttempt->bind_param("iii", $user_id, $current_exam_id, $schedule_id);
            } else {
                $existingAttempt->bind_param("ii", $user_id, $current_exam_id);
            }
            $existingAttempt->execute();
            if ($existingAttempt->get_result()->num_rows > 0) {
                $existingAttempt->close();
                header("Location: student_dashboard.php?error=already_attempted");
                exit();
            }
            $existingAttempt->close();
        }

        // Guard: pending buffered submission for same exam.
        if (strpos($category, 'dynamic_') === 0) {
            $buffer_pattern = __DIR__ . "/storage/exam_buffer/*_{$user_id}_{$current_exam_id}_{$schedule_id}.json";
        } else {
            $buffer_pattern = __DIR__ . "/storage/exam_buffer/*_{$user_id}_{$current_exam_id}.json";
        }
        $pending_files = glob($buffer_pattern);
        if (!empty($pending_files)) {
            header("Location: student_dashboard.php?error=processing_results");
            exit();
        }

        // Fetch User Batch and Year
        if (!$batchResolved) {
            $batch = 'A'; // Default
            $year = date('Y'); // Default
            $user_sql = "SELECT batch, year FROM ExamPortal_engine_user WHERE id = ?";
            $u_stmt = $conn->prepare($user_sql);
            if ($u_stmt) {
                $u_stmt->bind_param("i", $user_id);
                $u_stmt->execute();
                $u_res = $u_stmt->get_result();
                if ($u_row = $u_res->fetch_assoc()) {
                    $batch = $u_row['batch'] ?? 'A';
                    $year = $u_row['year'] ?? date('Y');
                }
                $u_stmt->close();
                $batchResolved = true;
            }
        }

        $submission_data = [
            'user_id' => $user_id,
            'exam_id' => $current_exam_id,
            'schedule_id' => $schedule_id > 0 ? $schedule_id : null,
            'exam_title' => $exam_title,
            'category' => $category,
            'score' => $score,
            'total_questions' => $total,
            'time_taken' => $time_taken,
            'batch' => $batch,
            'year' => $year,
            'integrity_report' => isset($_POST['integrity_report']) ? $_POST['integrity_report'] : null,
            'responses_json' => isset($_POST['responses_json']) ? $_POST['responses_json'] : null,
            'time_analysis_json' => isset($_POST['time_analysis_json']) ? $_POST['time_analysis_json'] : null,
            'timestamp' => time()
        ];

        // Write to buffer file for Cron to process
        // Format dynamic: {timestamp}_{user_id}_{exam_id}_{schedule_id}.json
        // Format static : {timestamp}_{user_id}_{exam_id}.json
        if (strpos($category, 'dynamic_') === 0) {
            $filename = time() . "_{$user_id}_{$current_exam_id}_{$schedule_id}.json";
        } else {
            $filename = time() . "_{$user_id}_{$current_exam_id}.json";
        }
        $filepath = __DIR__ . "/storage/exam_buffer/" . $filename;

        // Ensure directory exists
        if (!is_dir(__DIR__ . "/storage/exam_buffer/")) {
            mkdir(__DIR__ . "/storage/exam_buffer/", 0755, true);
        }

        $writeOk = file_put_contents($filepath, json_encode($submission_data));

        $rankingService = new RankingService();
        if ($writeOk !== false) {
            // Process immediately so student can see latest result without waiting for cron.
            $rankingService->processBuffer();
        } else {
            // Fallback: write directly to results table if buffer write fails.
            $directInsert = $conn->prepare("INSERT INTO ExamPortal_exam_results (user_id, exam_id, schedule_id, exam_name, category, score, total_questions, time_taken, integrity_report, responses_json, time_analysis_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if ($directInsert) {
                $integrity_report = isset($_POST['integrity_report']) ? $_POST['integrity_report'] : null;
                $responses_json = isset($_POST['responses_json']) ? $_POST['responses_json'] : null;
                $time_analysis_json = isset($_POST['time_analysis_json']) ? $_POST['time_analysis_json'] : null;
                $directInsert->bind_param("iiissiiisss", $user_id, $current_exam_id, $schedule_id, $exam_title, $category, $score, $total, $time_taken, $integrity_report, $responses_json, $time_analysis_json);
                $directInsert->execute();
                $directInsert->close();
            }
        }

        // Ranking visibility rule: publish only after scheduled exam end time.
        if (strpos($category, 'dynamic_') === 0) {
            $rankingUnlockAt = getScheduledExamEndTime($conn, $current_exam_id, $batch, intval($year), $schedule_id);
            if (!empty($rankingUnlockAt) && strtotime((string) $rankingUnlockAt) > time()) {
                $rankingVisible = false;
                $rankingMessage = 'Please come and check your exam ranking after the exam end time.';
            }
        }

        // Fetch ranking only when it is allowed to be visible.
        if ($rankingVisible) {
            $myStats = $rankingService->getStudentStats($current_exam_id, $user_id, $batch, $year, $schedule_id);
            $leaderboard = $rankingService->getTopN($current_exam_id, $batch, $year, 5, $schedule_id);
        } else {
            $myStats = ['rank' => 'Locked', 'percentile' => '--', 'total' => 0];
            $leaderboard = [];
        }
    }
} else {
    header("Location: student_dashboard.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Results - ENGINE</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>

    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f3f4f6;
        }

        .glass-panel {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
    </style>
</head>

<body class="flex items-center justify-center min-h-screen p-4">

    <div class="w-full max-w-4xl grid grid-cols-1 md:grid-cols-2 gap-8">

        <!-- Score Card -->
        <div
            class="bg-white rounded-3xl shadow-xl p-8 text-center flex flex-col justify-center relative overflow-hidden">
            <div class="absolute top-0 left-0 w-full h-2 bg-gradient-to-r from-blue-500 to-indigo-600"></div>

            <h2 class="text-2xl font-bold text-gray-800 mb-2"><?php echo htmlspecialchars($exam_title); ?> Result
            </h2>
            <?php $displayRank = $myStats['rank'] ?? 'Pending'; ?>
            <p class="text-sm text-gray-500 mb-2">Rank: <span
                    class="font-semibold text-indigo-700"><?php echo is_numeric($displayRank) ? '#' . intval($displayRank) : htmlspecialchars((string) $displayRank); ?></span>
            </p>
            <?php if (!$rankingVisible): ?>
                <div class="bg-amber-50 text-amber-800 border border-amber-200 rounded-xl p-3 mb-4 text-sm font-semibold">
                    <?php echo htmlspecialchars($rankingMessage); ?>
                    <?php if (!empty($rankingUnlockAt)): ?>
                        <div class="font-normal mt-1">Ranking publish time:
                            <?php echo htmlspecialchars(date('M d, Y h:i A', strtotime((string) $rankingUnlockAt))); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <p class="text-sm text-gray-500 mb-6">Completed in <?php echo floor($time_taken / 60); ?>m
                <?php echo $time_taken % 60; ?>s
            </p>

            <div class="text-7xl font-extrabold text-indigo-600 mb-2 tracking-tighter">
                <?php echo $score; ?><span class="text-3xl text-gray-400 font-medium">/<?php echo $total; ?></span>
            </div>

            <div
                class="inline-flex items-center justify-center gap-2 bg-indigo-50 text-indigo-700 px-4 py-2 rounded-full font-bold mx-auto mb-6">
                <?php echo ($total > 0) ? round(($score / $total) * 100, 1) : 0; ?>% Accuracy
            </div>

            <?php
            $passing_mark = $total / 2;
            if ($total > 0 && $score >= $passing_mark):
                ?>
                <div
                    class="bg-green-100 text-green-700 p-4 rounded-xl font-semibold mb-6 flex items-center justify-center gap-2">
                    <i class="ph-fill ph-check-circle text-xl"></i> Passed Successfully
                </div>
            <?php else: ?>
                <div
                    class="bg-red-100 text-red-700 p-4 rounded-xl font-semibold mb-6 flex items-center justify-center gap-2">
                    <i class="ph-fill ph-x-circle text-xl"></i> Needs Improvement
                </div>
            <?php endif; ?>

            <div class="flex gap-4 justify-center">
                <a href="student_dashboard.php"
                    class="px-6 py-3 bg-gray-100 text-gray-700 rounded-xl font-semibold hover:bg-gray-200 transition">Dashboard</a>
            </div>
        </div>

        <!-- Ranking & Performance Card -->
        <div
            class="bg-gradient-to-br from-slate-800 to-slate-900 rounded-3xl shadow-xl p-8 text-white relative flex flex-col">
            <div class="flex items-center justify-between mb-8">
                <div>
                    <h3 class="text-xl font-bold"><?php echo $rankingVisible ? 'Live Ranking' : 'Ranking Status'; ?></h3>
                    <p class="text-slate-400 text-sm"><?php echo $rankingVisible ? 'Real-time leaderboard' : 'Visible only after exam end time'; ?></p>
                </div>
                <div class="bg-slate-700/50 p-2 rounded-lg">
                    <i class="ph-duotone ph-trophy text-2xl text-yellow-500"></i>
                </div>
            </div>

            <?php if ($rankingVisible): ?>
                <div class="grid grid-cols-2 gap-4 mb-8">
                    <div class="bg-slate-700/30 p-4 rounded-2xl border border-slate-600/50">
                        <div class="text-slate-400 text-xs uppercase tracking-wider font-semibold mb-1">Your Rank</div>
                        <div class="text-3xl font-bold text-white">
                            <?php echo is_numeric($displayRank) ? '#' . intval($displayRank) : htmlspecialchars((string) $displayRank); ?>
                        </div>
                    </div>
                    <div class="bg-slate-700/30 p-4 rounded-2xl border border-slate-600/50">
                        <div class="text-slate-400 text-xs uppercase tracking-wider font-semibold mb-1">Percentile</div>
                        <div class="text-3xl font-bold text-emerald-400"><?php echo $myStats['percentile']; ?>%</div>
                    </div>
                </div>
            <?php else: ?>
                <div class="bg-slate-800/50 border border-slate-700/60 rounded-2xl p-4 mb-8 text-slate-200">
                    <?php echo htmlspecialchars($rankingMessage); ?>
                    <?php if (!empty($rankingUnlockAt)): ?>
                        <div class="text-slate-400 text-sm mt-2">Ranking publish time:
                            <?php echo htmlspecialchars(date('M d, Y h:i A', strtotime((string) $rankingUnlockAt))); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="flex-1">
                <h4 class="text-sm font-semibold text-slate-400 uppercase tracking-wider mb-4">Top Performers</h4>
                <div class="space-y-3">
                    <?php if ($rankingVisible && !empty($leaderboard)): ?>
                        <?php foreach ($leaderboard as $entry): ?>
                            <div
                                class="flex items-center justify-between bg-slate-800/50 p-3 rounded-xl border border-slate-700/50 <?php echo ($entry['user_id'] == $user_id) ? 'ring-2 ring-indigo-500 bg-indigo-900/20' : ''; ?>">
                                <div class="flex items-center gap-3">
                                    <div
                                        class="w-8 h-8 rounded-full bg-slate-700 flex items-center justify-center font-bold text-sm">
                                        <?php if ($entry['rank'] == 1)
                                            echo '🥇';
                                        elseif ($entry['rank'] == 2)
                                            echo '🥈';
                                        elseif ($entry['rank'] == 3)
                                            echo '🥉';
                                        else
                                            echo $entry['rank']; ?>
                                    </div>
                                    <span class="font-medium text-sm text-slate-200">
                                        <?php echo ($entry['user_id'] == $user_id) ? 'You' : 'Student #' . $entry['user_id']; ?>
                                    </span>
                                </div>
                                <div class="font-mono text-sm font-bold text-indigo-400"><?php echo $entry['score_actual']; ?>
                                    pts</div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-slate-500 text-center py-4">
                            <?php echo $rankingVisible ? 'No rankings yet' : 'Ranking will be published after exam end time'; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <p class="text-xs text-slate-500 text-center mt-6 flex items-center justify-center gap-1">
                <i class="ph-bold ph-lightning"></i> Powered by File Engine
            </p>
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
