<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'user') {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$result_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if (!$result_id) {
    header("Location: results_history.php");
    exit();
}

// Fetch the specific result
$sql = "SELECT r.*, e.title as exam_title 
        FROM ExamPortal_exam_results r
        LEFT JOIN ExamPortal_exams e ON r.exam_id = e.id
        WHERE r.id = ? AND r.user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $result_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();
$data = $res->fetch_assoc();
$stmt->close();

if (!$data) {
    die("Result not found or unauthorized access.");
}

$responses = json_decode($data['responses_json'] ?? '{}', true);
$time_analysis = json_decode($data['time_analysis_json'] ?? '{}', true);

// Fetch questions for this exam to show text and correct answers
$questions = [];
$q_stmt = $conn->prepare("SELECT id, question_text, correct_answer FROM ExamPortal_exam_questions WHERE exam_id = ? ORDER BY id ASC");
$q_stmt->bind_param("i", $data['exam_id']);
$q_stmt->execute();
$q_res = $q_stmt->get_result();
while ($q_row = $q_res->fetch_assoc()) {
    $questions[] = $q_row;
}
$q_stmt->close();

// Statistics
$total_time_tracked = array_sum($time_analysis) / 1000; // in seconds
$avg_time_per_q = count($questions) > 0 ? $total_time_tracked / count($questions) : 0;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Performance Breakdown - <?php echo htmlspecialchars($data['exam_title']); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .time-danger { border-left: 4px solid #ef4444; background: #fff5f5; }
        .time-safe { border-left: 4px solid #10b981; background: #f0fdf4; }
    </style>
</head>
<body class="bg-gray-50 text-gray-900">
    <div class="p-8 max-w-5xl mx-auto">
        <header class="mb-8">
            <a href="results_history.php" class="text-blue-600 font-semibold flex items-center gap-1 mb-2 hover:underline">
                <i class="ph ph-arrow-left"></i> Back to History
            </a>
            <h1 class="text-3xl font-bold"><?php echo htmlspecialchars($data['exam_title']); ?> Breakdown</h1>
            <p class="text-gray-500">Analyze your pacing and accuracy per question.</p>
        </header>

        <div class="grid grid-cols-3 gap-6 mb-8">
            <div class="bg-white p-6 rounded-2xl shadow-sm border">
                <div class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1">Total Score</div>
                <div class="text-3xl font-bold"><?php echo $data['score']; ?> / <?php echo $data['total_questions']; ?></div>
                <div class="text-sm font-medium text-green-600 mt-1"><?php echo round(($data['score']/$data['total_questions'])*100); ?>% Accuracy</div>
            </div>
            <div class="bg-white p-6 rounded-2xl shadow-sm border">
                <div class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1">Avg. Time / Question</div>
                <div class="text-3xl font-bold"><?php echo round($avg_time_per_q, 1); ?>s</div>
                <div class="text-sm font-medium text-gray-500 mt-1">Recommended: 30-45s</div>
            </div>
            <div class="bg-white p-6 rounded-2xl shadow-sm border">
                <div class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-1">Time Efficiency</div>
                <div class="text-3xl font-bold">Good</div>
                <div class="text-sm font-medium text-blue-600 mt-1">Balanced Pacing</div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-2xl shadow-sm border mb-8">
            <h3 class="text-lg font-bold mb-6 flex items-center gap-2">
                <i class="ph-bold ph-chart-bar text-blue-600"></i> Time Distribution (Seconds)
            </h3>
            <div style="height: 300px;">
                <canvas id="timeChart"></canvas>
            </div>
        </div>

        <h3 class="text-xl font-bold mb-4">Question Analysis</h3>
        <div class="space-y-4">
            <?php foreach ($questions as $index => $q): 
                $q_id = $q['id'];
                $user_ans = $responses[$q_id] ?? 'Skipped';
                $is_correct = strtolower(trim($user_ans)) === strtolower(trim($q['correct_answer']));
                $time_spent = ($time_analysis[$q_id] ?? 0) / 1000;
                $is_time_sink = $time_spent > ($avg_time_per_q * 1.5);
            ?>
                <div class="bg-white p-5 rounded-xl border flex gap-6 items-start <?php echo $is_time_sink ? 'time-danger' : 'time-safe'; ?>">
                    <div class="flex-shrink-0 w-10 h-10 rounded-full flex items-center justify-center font-bold <?php echo $is_correct ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'; ?>">
                        #<?php echo $index + 1; ?>
                    </div>
                    <div class="flex-1">
                        <div class="text-sm font-medium text-gray-800 line-clamp-2 mb-2"><?php echo htmlspecialchars($q['question_text']); ?></div>
                        <div class="flex gap-4 text-xs font-bold uppercase tracking-tight">
                            <span class="<?php echo $is_correct ? 'text-green-600' : 'text-red-600'; ?>">
                                Status: <?php echo $is_correct ? 'Correct' : 'Incorrect (Picked '.strtoupper($user_ans).')'; ?>
                            </span>
                            <span class="text-gray-400">Time Spent: <span class="<?php echo $is_time_sink ? 'text-red-600 bg-red-50 px-1' : ''; ?>"><?php echo round($time_spent, 1); ?>s</span></span>
                        </div>
                    </div>
                    <?php if ($is_time_sink): ?>
                        <div class="flex-shrink-0 text-red-500 text-xs font-bold flex items-center gap-1 bg-red-50 px-3 py-1 rounded-full">
                           <i class="ph-fill ph-warning"></i> Time Sink
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <script>
        const ctx = document.getElementById('timeChart').getContext('2d');
        const labels = <?php echo json_encode(array_map(function($i) { return "Q".($i+1); }, array_keys($questions))); ?>;
        const timeData = <?php echo json_encode(array_map(function($q) use ($time_analysis) { return round(($time_analysis[$q['id']] ?? 0) / 1000, 1); }, $questions)); ?>;
        
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Seconds Spent',
                    data: timeData,
                    backgroundColor: timeData.map(v => v > <?php echo $avg_time_per_q * 1.5; ?> ? '#ef4444' : '#3b82f6'),
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: 'Seconds' } }
                },
                plugins: {
                    legend: { display: false }
                }
            }
        });
    </script>
</body>
</html>
