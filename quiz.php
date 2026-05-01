<?php
session_start();
require_once 'db.php';
require_once 'QuestionMediaHelper.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit();
}

$exam_type = isset($_GET['type']) ? $_GET['type'] : 'aptitude';
if (isset($_GET['id']) && ctype_digit((string) $_GET['id'])) {
    $exam_type = 'dynamic_' . intval($_GET['id']);
}
$schedule_id = (isset($_GET['sid']) && ctype_digit((string) $_GET['sid'])) ? intval($_GET['sid']) : 0;

$u_id = intval($_SESSION['user_id']);

if (strpos($exam_type, 'dynamic_') === 0) {
    // It's a dynamic exam from database
    $exam_id = intval(substr($exam_type, 8)); // Remove 'dynamic_' prefix
    if ($schedule_id <= 0) {
        header("Location: student_dashboard.php?error=exam_locked");
        exit();
    }

    // Fetch User Batch (Quick fetch for security)
    $u_batch = 'A';
    $u_year = date('Y');
    $u_stmt = $conn->prepare("SELECT batch, year FROM ExamPortal_engine_user WHERE id = ?");
    if ($u_stmt) {
        $u_stmt->bind_param("i", $u_id);
        $u_stmt->execute();
        $u_res = $u_stmt->get_result();
        if ($u_row = $u_res->fetch_assoc()) {
            $u_batch = $u_row['batch'] ?? 'A';
            $u_year = $u_row['year'] ?? date('Y');
        }
        $u_stmt->close();
    }

    $now = date('Y-m-d H:i:s');
    $slot_stmt = $conn->prepare("SELECT id FROM ExamPortal_exam_schedules
                                 WHERE id = ? AND exam_id = ? AND batch_name = ? AND grad_year = ?
                                 AND start_time <= ? AND end_time >= ? AND is_active = 1
                                 LIMIT 1");
    $slot_active = false;
    if ($slot_stmt) {
        $slot_stmt->bind_param("iisiss", $schedule_id, $exam_id, $u_batch, $u_year, $now, $now);
        $slot_stmt->execute();
        $slot_active = $slot_stmt->get_result()->num_rows > 0;
        $slot_stmt->close();
    }
    if (!$slot_active) {
        header("Location: student_dashboard.php?error=exam_locked");
        exit();
    }

    // --- SINGLE ATTEMPT CHECK ---
    // 1. Check Database
    $attempt_stmt = $conn->prepare("SELECT id FROM ExamPortal_exam_results WHERE user_id = ? AND exam_id = ? AND schedule_id = ? LIMIT 1");
    $attempt_stmt->bind_param("iii", $u_id, $exam_id, $schedule_id);
    $attempt_stmt->execute();
    if ($attempt_stmt->get_result()->num_rows > 0) {
        header("Location: student_dashboard.php?error=already_attempted");
        exit();
    }
    $attempt_stmt->close();

    // 2. Check Submission Buffer (Pending Processing)
    // Buffer filename format: {timestamp}_{user_id}_{exam_id}_{schedule_id}.json
    $buffer_pattern = __DIR__ . "/storage/exam_buffer/*_{$u_id}_{$exam_id}_{$schedule_id}.json";
    $pending_files = glob($buffer_pattern);
    if (!empty($pending_files)) {
        header("Location: student_dashboard.php?error=processing_results");
        exit();
    }
    // ---------------------------


    // Fetch Exam Details (Duration, Title)
    $exam_stmt = $conn->prepare("SELECT title, duration_minutes FROM ExamPortal_exams WHERE id = ?");
    $exam_stmt->bind_param("i", $exam_id);
    $exam_stmt->execute();
    $exam_meta = $exam_stmt->get_result()->fetch_assoc();
    $exam_stmt->close();

    $exam_title = $exam_meta ? $exam_meta['title'] : 'Exam';
    $exam_duration = $exam_meta ? $exam_meta['duration_minutes'] : 20;

    // Respect sort_order
    $sql = "SELECT id, question_text, option_a, option_b, option_c, option_d, image_path, category, difficulty_level FROM ExamPortal_exam_questions WHERE exam_id = ? ORDER BY sort_order ASC, id ASC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $exam_id);
} else {
    // It's a legacy static category
    $exam_id = crc32($exam_type);

    // --- SINGLE ATTEMPT CHECK (Static Exams) ---
    $attempt_stmt = $conn->prepare("SELECT id FROM ExamPortal_exam_results WHERE user_id = ? AND (exam_id = ? OR (exam_id = 0 AND category = ?)) LIMIT 1");
    $attempt_stmt->bind_param("iis", $u_id, $exam_id, $exam_type);
    $attempt_stmt->execute();
    if ($attempt_stmt->get_result()->num_rows > 0) {
        header("Location: student_dashboard.php?error=already_attempted");
        exit();
    }
    $attempt_stmt->close();

    $buffer_pattern = __DIR__ . "/storage/exam_buffer/*_{$u_id}_{$exam_id}.json";
    $pending_files = glob($buffer_pattern);
    if (!empty($pending_files)) {
        header("Location: student_dashboard.php?error=processing_results");
        exit();
    }
    // -------------------------------------------

    $exam_title = ucfirst($exam_type);
    $exam_duration = 20; // Default for static
    $sql = "SELECT id, question_text, option_a, option_b, option_c, option_d, image_path, category, difficulty_level FROM ExamPortal_exam_questions WHERE category = ? ORDER BY RAND() LIMIT 10";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $exam_type);
}

if (!$stmt) {
    die("Query preparation failed: " . $conn->error);
}

$stmt->execute();
$result = $stmt->get_result();

$all_ids = [];
while ($row_check = $result->fetch_assoc()) {
    $all_ids[] = $row_check['id'];
}
// Reset result pointer to beginning
$result->data_seek(0);

$_SESSION['exam_question_ids'] = $all_ids;
if (strpos($exam_type, 'dynamic_') === 0) {
    $_SESSION['current_schedule_id'] = $schedule_id;
} else {
    unset($_SESSION['current_schedule_id']);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars(ucfirst($exam_type)); ?> Quiz - ENGINE</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <link rel="stylesheet" href="styles/style.css">
    <style>
        /* Quiz Specific Overrides */
        body {
            padding-top: 80px;
        }

        /* Space for timer bar */

        .timer-bar {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            text-align: center;
            padding: 15px 0;
            font-weight: 700;
            font-size: 1.1rem;
            z-index: 1000;
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: var(--shadow-sm);
        }

        .timer-bar span {
            color: var(--danger);
            font-variant-numeric: tabular-nums;
            margin-left: 8px;
            font-weight: 800;
        }

        .quiz-container {
            max-width: 800px;
            margin: 0 auto;
            padding: 40px 20px;
        }

        .question-card {
            background: var(--bg-card);
            padding: 30px;
            border-radius: var(--radius-l);
            margin-bottom: 25px;
            border: 1px solid rgba(0, 0, 0, 0.02);
            box-shadow: var(--shadow-md);
        }

        .question-text {
            font-size: 1.1rem;
            font-weight: 600;
            margin-bottom: 20px;
            color: var(--text-primary);
        }

        .option-label {
            display: flex;
            align-items: flex-start;
            padding: 15px 20px;
            margin: 10px 0;
            border-radius: var(--radius-m);
            cursor: pointer;
            transition: all 0.2s ease;
            border: 2px solid transparent;
            background: #F5F5F7;
        }

        .option-label:hover {
            background: #E8E8ED;
        }

        .option-label input[type="radio"] {
            margin-right: 15px;
            margin-top: 6px;
            accent-color: var(--accent);
            transform: scale(1.2);
        }

        .option-content {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .option-image {
            max-width: 220px;
            max-height: 180px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: white;
            object-fit: contain;
        }

        .option-label:has(input:checked) {
            border-color: var(--accent);
            background: rgba(0, 113, 227, 0.05);
        }

        .submit-btn {
            background: var(--accent);
            color: white;
            border: none;
            padding: 16px 40px;
            border-radius: 99px;
            font-weight: 600;
            cursor: pointer;
            display: block;
            margin: 40px auto;
            font-size: 1.1rem;
            box-shadow: 0 4px 12px rgba(0, 113, 227, 0.3);
            transition: all 0.2s;
        }

        .submit-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0, 113, 227, 0.4);
        }

        /* Overlay Styles */
        #fullscreen-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: var(--bg-body);
            z-index: 9999;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 20px;
        }

        #warning-toast {
            position: fixed;
            top: 80px;
            left: 50%;
            transform: translateX(-50%);
            background: var(--danger);
            color: white;
            padding: 12px 24px;
            border-radius: 99px;
            z-index: 10001;
            display: none;
            box-shadow: 0 8px 16px rgba(225, 29, 72, 0.3);
            font-weight: 500;
            font-size: 0.9rem;
            align-items: center;
            gap: 8px;
        }
    </style>
</head>

<body>

    <div id="fullscreen-overlay">
        <i class="ph-duotone ph-shield-check" style="font-size: 4rem; color: var(--accent); margin-bottom: 20px;"></i>
        <h1 class="page-title">Secure Exam Mode</h1>
        <p class="page-subtitle" style="margin-bottom: 30px;">Fullscreen is required to ensure academic integrity.</p>
        <button onclick="enterFullScreen()" class="submit-btn">Enter Fullscreen & Begin</button>
    </div>

    <div id="warning-toast">
        <i class="ph-bold ph-warning"></i> <span id="warning-msg">Security Alert</span>
    </div>

    <div class="timer-bar">
        <i class="ph-bold ph-timer" style="margin-right: 8px; color: var(--text-primary);"></i> Time Remaining: <span
            id="timer">20:00</span>
    </div>

    <div class="quiz-container fade-in">
        <h1 class="page-title" style="text-align:center; margin-bottom:40px;">
            <?php echo htmlspecialchars(ucfirst($exam_type)); ?> Assessment
        </h1>

        <form id="examForm" action="submit_results.php" method="POST">
            <input type="hidden" name="category" value="<?php echo htmlspecialchars($exam_type); ?>">
            <?php if (strpos($exam_type, 'dynamic_') === 0): ?>
                <input type="hidden" name="schedule_id" value="<?php echo intval($schedule_id); ?>">
            <?php endif; ?>

            <?php if ($result->num_rows > 0):
                $q_num = 1; ?>
                <?php while ($row = $result->fetch_assoc()):
                    $all_ids[] = $row['id'];
                    $questionContent = QuestionMediaHelper::parseQuestionContent(
                        $row['question_text'] ?? '',
                        $row['image_path'] ?? ''
                    );
                    ?>
                    <div class="question-card" data-q-id="<?php echo $row['id']; ?>">
                        <div class="question-text">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                                <div>
                                    <span style="color: var(--accent); margin-right: 8px;">Q<?php echo $q_num++; ?>.</span>
                                    <?php if ($questionContent['text'] !== ''): ?>
                                        <?php echo nl2br(htmlspecialchars($questionContent['text'])); ?>
                                    <?php endif; ?>
                                </div>
                                <div style="display:flex; gap: 8px;">
                                    <span style="font-size: 0.70rem; font-weight: 600; color: #475569; background: #e2e8f0; padding: 4px 10px; border-radius: 99px; text-transform: uppercase;">
                                        <?php echo htmlspecialchars($row['category'] ?? 'General'); ?>
                                    </span>
                                    <span style="font-size: 0.70rem; font-weight: 600; color: #64748b; background: #f1f5f9; padding: 4px 10px; border-radius: 99px; border: 1px solid #e2e8f0;">
                                        <?php echo htmlspecialchars($row['difficulty_level'] ?? 'Medium'); ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($questionContent['image'])): ?>
                            <div style="margin: 14px 0; text-align:center;">
                                <img src="<?php echo htmlspecialchars($questionContent['image']); ?>" alt="Question Image" loading="lazy" onerror="this.style.display='none';" style="max-width:100%; max-height:280px; border:1px solid #cbd5e1; border-radius:8px;" />
                            </div>
                        <?php endif; ?>

                        <?php
                        $optionMap = [
                            'a' => $row['option_a'],
                            'b' => $row['option_b'],
                            'c' => $row['option_c'],
                            'd' => $row['option_d']
                        ];
                        foreach ($optionMap as $optionKey => $optionValue):
                            $optionContent = QuestionMediaHelper::parseOptionContent($optionValue);
                            ?>
                            <label class="option-label"><input type="radio" name="q<?php echo $row['id']; ?>" value="<?php echo $optionKey; ?>">
                                <span class="option-content">
                                    <?php if ($optionContent['text'] !== ''): ?>
                                        <span><?php echo nl2br(htmlspecialchars($optionContent['text'])); ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($optionContent['image'])): ?>
                                        <img src="<?php echo htmlspecialchars($optionContent['image']); ?>" alt="Option <?php echo strtoupper($optionKey); ?>" class="option-image" loading="lazy" onerror="this.style.display='none';">
                                    <?php endif; ?>
                                </span></label>
                        <?php endforeach; ?>
                    </div>
                <?php endwhile; ?>

                <input type="hidden" name="all_question_ids" value="<?php echo implode(',', $all_ids); ?>">
                <button type="submit" class="submit-btn">Submit Assessment <i class="ph-bold ph-paper-plane-right"
                        style="margin-left: 8px;"></i></button>
            <?php else: ?>
                <div class="section-header"
                    style="justify-content:center; flex-direction:column; padding: 40px; text-align:center;">
                    <i class="ph-duotone ph-warning-circle"
                        style="font-size: 3rem; color: var(--text-secondary); margin-bottom: 20px;"></i>
                    <p style="color: var(--text-secondary);">No questions found for this exam.</p>
                    <a href="student_dashboard.php" class="btn" style="margin-top: 20px;">Back to Dashboard</a>
                </div>
            <?php endif; ?>
            <input type="hidden" name="time_taken" id="time_taken" value="">
        </form>
    </div>

    <script>
        // ... [Preserving Security Logic] ...

        let timeInSeconds = <?php echo $exam_duration; ?> * 60; // Initial total time
        const totalExamSeconds = <?php echo $exam_duration; ?> * 60; // Constant for calculation
        let warnings = 0;
        const maxWarnings = 3;
        const form = document.getElementById('examForm');
        let isSubmitting = false;
        let integrityLogs = []; // Initialize proctoring logs
        let questionTimes = {}; // question_id -> ms
        let userResponses = {}; // question_id -> option
        let activeQuestionId = null;
        let lastTimeSlice = Date.now();

        // 1. Accumulate time spent on the active question
        function tallyTime() {
            if (activeQuestionId) {
                const now = Date.now();
                const delta = now - lastTimeSlice;
                questionTimes[activeQuestionId] = (questionTimes[activeQuestionId] || 0) + delta;
                lastTimeSlice = now;
            }
        }

        // 2. Track which question is currently in view
        const observer = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting && entry.intersectionRatio > 0.5) {
                    tallyTime();
                    // Each question-card needs a data-q-id attribute (we'll add that next)
                    activeQuestionId = entry.target.getAttribute('data-q-id');
                }
            });
        }, { threshold: [0.5] });

        document.querySelectorAll('.question-card').forEach(card => observer.observe(card));

        // 3. Capture responses as they happen
        document.addEventListener('change', (e) => {
            if (e.target.name && e.target.name.startsWith('q')) {
                const qId = e.target.name.substring(1);
                userResponses[qId] = e.target.value;
            }
        });

        function logIntegrityEvent(reason) {
            const now = new Date();
            const timestamp = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            integrityLogs.push({
                event: reason,
                time: timestamp,
                remaining_time: document.querySelector('#timer').textContent
            });
            console.log("Integrity Logged:", reason);
        }

        function updateTimeAndSubmit() {
            if (isSubmitting) return;
            isSubmitting = true;

            // Calculate time taken: Total - Current Remaining
            // timeInSeconds is currently "remaining"
            let taken = totalExamSeconds - timeInSeconds;
            // Guard against negative or weird values
            if (taken < 0) taken = 0;
            if (taken > totalExamSeconds) taken = totalExamSeconds;

            document.getElementById('time_taken').value = taken;

            // Final Tally for Analytics
            tallyTime();

            // Inject proctoring logs
            const integrityInput = document.createElement('input');
            integrityInput.type = 'hidden';
            integrityInput.name = 'integrity_report';
            integrityInput.value = JSON.stringify(integrityLogs);
            form.appendChild(integrityInput);

            // Inject Analytics: Responses
            const responsesInput = document.createElement('input');
            responsesInput.type = 'hidden';
            responsesInput.name = 'responses_json';
            responsesInput.value = JSON.stringify(userResponses);
            form.appendChild(responsesInput);

            // Inject Analytics: Time Spent
            const timeAnalysisInput = document.createElement('input');
            timeAnalysisInput.type = 'hidden';
            timeAnalysisInput.name = 'time_analysis_json';
            timeAnalysisInput.value = JSON.stringify(questionTimes);
            form.appendChild(timeAnalysisInput);

            form.submit();
        }

        function enterFullScreen() {
            // ... (keep existing)
            let elem = document.documentElement;
            if (elem.requestFullscreen) {
                elem.requestFullscreen().then(() => {
                    document.getElementById('fullscreen-overlay').style.display = 'none';
                }).catch(err => {
                    document.getElementById('fullscreen-overlay').style.display = 'none';
                });
            } else {
                document.getElementById('fullscreen-overlay').style.display = 'none';
            }
        }

        // ... (keep existing fullscreen change)
        document.addEventListener('fullscreenchange', () => {
            if (!document.fullscreenElement && !isSubmitting) {
                triggerWarning("You exited Fullscreen Mode!");
                document.getElementById('fullscreen-overlay').style.display = 'flex';
            }
        });

        function triggerWarning(reason) {
            if (isSubmitting) return;
            warnings++;
            
            // Log the event
            logIntegrityEvent(reason);

            const toast = document.getElementById('warning-toast');
            if (warnings >= maxWarnings) {
                alert("Security Violation: Exam auto-submitting.");
                updateTimeAndSubmit();
            } else {
                document.getElementById('warning-msg').innerText = reason + " (" + (maxWarnings - warnings) + " attempts left)";
                toast.style.display = 'flex';
                setTimeout(() => { toast.style.display = 'none'; }, 3000);
            }
        }

        form.addEventListener('submit', (e) => {
            e.preventDefault(); // Stop default to ensure we set time
            updateTimeAndSubmit();
        });

        const countdown = setInterval(() => {
            let mins = Math.floor(timeInSeconds / 60);
            let secs = timeInSeconds % 60;
            document.querySelector('#timer').textContent = `${mins}:${secs < 10 ? '0' + secs : secs}`;
            if (timeInSeconds <= 0) {
                clearInterval(countdown);
                updateTimeAndSubmit();
            }
            timeInSeconds--;
        }, 1000);

        // ... [Timer Logic Preserved] ...
        
        // --- ADVANCED SECURITY ---

        // 1. Block Context Menu & Selection
        document.addEventListener('contextmenu', e => e.preventDefault());
        document.addEventListener('selectstart', e => e.preventDefault());
        document.addEventListener('dragstart', e => e.preventDefault());

        // 2. Block Keyboard Shortcuts (Copy/Paste, Print, Inspect)
        document.addEventListener('keydown', (e) => {
            // Block F12, Ctrl+Shift+I, Ctrl+Shift+J, Ctrl+U (Inspect)
            if (e.key === 'F12' || 
                (e.ctrlKey && e.shiftKey && (e.key === 'I' || e.key === 'J')) || 
                (e.ctrlKey && e.key === 'U')) {
                e.preventDefault();
                triggerWarning("Developer Tools disabled!");
            }
            
            // Block Ctrl+C, Ctrl+V, Ctrl+P, Ctrl+S
            if ((e.ctrlKey || e.metaKey) && ['c', 'v', 'p', 's'].includes(e.key.toLowerCase())) {
                e.preventDefault();
                triggerWarning("Clipboard/Print shortcuts disabled!");
            }

            // Block Alt+Tab attempt (heuristic - Alt key check)
            if (e.altKey && e.key === 'Tab') {
                e.preventDefault(); // Browser usually blocks this override, but good to try
                triggerWarning("Alt+Tab disabled!");
            }
        });

        // 3. Screen Mirroring / Extended Display Detection
        // This fails-safe: if API not supported, we can't reliably detect.
        // We use window.screen.isExtended if available (Chrome/Edge).
        async function checkMultiScreen() {
            if ('isExtended' in window.screen) {
                if (window.screen.isExtended) {
                    alert("Security Violation: Multiple Monitors Detected.\nPlease disconnect external displays to continue.");
                    document.getElementById('fullscreen-overlay').style.display = 'flex';
                    document.getElementById('fullscreen-overlay').innerHTML = '<h1>Multiple Monitors Detected</h1><p>Please disconnect external displays and refresh.</p>';
                }
            }
        }
        
        // Check periodically
        setInterval(checkMultiScreen, 5000);

        // 4. Window Focus / Blur Detection (Tab Switching)
        window.addEventListener('blur', () => {
            if (!isSubmitting) triggerWarning("Exam window lost focus!");
        });

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden' && !isSubmitting) {
                triggerWarning("Tab switched!");
            }
        });

         // ... [End Security] ...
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
