<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit();
}
require_once 'db.php';

// 1. Get user details from verified table
$user_id = $_SESSION['user_id'];
$user_batch = '';
$user_year = '';

$batch_stmt = $conn->prepare("SELECT batch, year FROM ExamPortal_engine_user WHERE id = ?");
$batch_stmt->bind_param("i", $user_id);
$batch_stmt->execute();
$batch_result = $batch_stmt->get_result();
if ($row = $batch_result->fetch_assoc()) {
    $user_batch = $row['batch'];
    $user_year = $row['year'];
}
$batch_stmt->close();

// 2. Fetch completed schedule slots for this student
$completed_schedule_slots = [];
$c_stmt = $conn->prepare("SELECT schedule_id FROM ExamPortal_exam_results WHERE user_id = ? AND schedule_id IS NOT NULL");
$c_stmt->bind_param("i", $user_id);
$c_stmt->execute();
$c_res = $c_stmt->get_result();
while ($row = $c_res->fetch_assoc()) {
    $slotId = intval($row['schedule_id'] ?? 0);
    if ($slotId > 0) {
        $completed_schedule_slots[] = $slotId;
    }
}
$c_stmt->close();

// 3. Fetch ONLY exams for this batch/year that haven't EXPIRED yet
$current_time = date('Y-m-d H:i:s');
$exams_sql = "SELECT e.*, s.id AS schedule_id, s.start_time, s.end_time, qc.question_count
              FROM ExamPortal_exams e
              INNER JOIN ExamPortal_exam_schedules s ON e.id = s.exam_id
              INNER JOIN (
                  SELECT exam_id, COUNT(*) AS question_count
                  FROM ExamPortal_exam_questions
                  GROUP BY exam_id
              ) qc ON qc.exam_id = e.id
              WHERE e.is_active = 1 
              AND s.batch_name = ? 
              AND s.grad_year = ?
              AND s.end_time >= ? 
              ORDER BY s.start_time ASC";

$exams_stmt = $conn->prepare($exams_sql);
$exams_stmt->bind_param("sss", $user_batch, $user_year, $current_time);
$exams_stmt->execute();
$exams_result = $exams_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Exams - ENGINE</title>
    <link rel="stylesheet" href="styles/style.css">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <style>
        :root { --primary: #2563eb; --warning: #f59e0b; --text: #1e293b; }
        body { background: #f8fafc; font-family: 'Inter', sans-serif; color: var(--text); }
        .container { max-width: 900px; margin: 40px auto; padding: 0 20px; }
        .exam-item { 
            background: white; border: 1px solid #e2e8f0; border-radius: 12px; 
            padding: 24px; display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 16px; 
        }
        .btn { padding: 12px 24px; border-radius: 8px; font-weight: 600; text-decoration: none; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; }
        .btn-start { background: var(--primary); color: white; }
        .btn-disabled { background: #f1f5f9; color: #94a3b8; cursor: not-allowed; }
        .badge-upcoming { background: #fef3c7; color: #92400e; padding: 4px 12px; border-radius: 99px; font-size: 0.8rem; font-weight: 700; margin-left: 10px; }
        .no-exams { text-align: center; padding: 60px; background: white; border: 2px dashed #cbd5e1; border-radius: 16px; }
    </style>
</head>
<body>
    <div class="container">
        <header style="margin-bottom: 30px;">
            <a href="student_dashboard.php" style="text-decoration:none; color:#64748b;">← Back</a>
            <h1 style="margin-top:10px; font-size: 2.2rem; font-weight: 800;">Available Assessments</h1>
            <p>Batch: <strong><?php echo htmlspecialchars($user_batch); ?></strong></p>
        </header>

        <div class="exam-list">
            <?php if ($exams_result->num_rows > 0): ?>
                <?php while ($exam = $exams_result->fetch_assoc()): 
                    $is_completed = in_array(intval($exam['schedule_id'] ?? 0), $completed_schedule_slots);
                    
                    // Logic to check if the exam has actually started yet
                    $start_timestamp = strtotime($exam['start_time']);
                    $start_ts = strtotime($exam['start_time']);
                    $end_ts = strtotime($exam['end_time']);
                    $now = time();
                    $is_upcoming = ($now < $start_ts);
                    $is_live = ($now >= $start_ts && $now <= $end_ts);
                    $is_missed = ($now > $end_ts && !$is_completed);
                ?>
                <?php if ($is_missed): ?>
                    <a href="generate_pdf.php?id=<?php echo $exam['id']; ?>" class="btn btn-pdf">
                        <i class="ph-bold ph-file-pdf"></i> Download Question Paper
                    </a>
                <?php endif; ?>
            
                    <div class="exam-item">
                        <div>
                            <h3 style="margin:0; display:flex; align-items:center;">
                                <?php echo htmlspecialchars($exam['title']); ?>
                                <?php if (!$is_live && !$is_completed): ?>
                                    <span class="badge-upcoming">Upcoming</span>
                                <?php endif; ?>
                            </h3>
                            <p style="margin:5px 0 0; color:#64748b; font-size:0.9rem;">
                                <i class="ph ph-calendar"></i> Start: <?php echo date('M d, h:i A', $start_timestamp); ?> 
                                | <i class="ph ph-calendar-check"></i> End: <?php echo date('M d, h:i A', strtotime((string) $exam['end_time'])); ?>
                                | <i class="ph ph-clock"></i> <?php echo $exam['duration_minutes']; ?> Mins
                            </p>
                        </div>

                        <div>
                            <?php if ($is_completed): ?>
                                <button class="btn btn-disabled" disabled><i class="ph-bold ph-check-circle"></i> Completed</button>
                            <?php elseif (!$is_live): ?>
                                <button class="btn btn-disabled" disabled><i class="ph-bold ph-lock"></i> Locked</button>
                            <?php else: ?>
                                <a href="quiz.php?type=dynamic_<?php echo $exam['id']; ?>&sid=<?php echo intval($exam['schedule_id']); ?>" class="btn btn-start"><i class="ph-bold ph-play"></i> Start Exam</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="no-exams">
                    <i class="ph ph-calendar-x" style="font-size: 3rem; color: #cbd5e1; margin-bottom: 15px; display: block;"></i>
                    <h3>No Scheduled Exams</h3>
                    <p style="color: #64748b;">Assessments will appear here once scheduled by your instructor.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
