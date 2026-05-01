<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    header("Location: login.php");
    exit();
}

// Fetch available cohorts (exams + batch + year)
$cohorts = [];
$res = $conn->query("SELECT r.exam_id, r.schedule_id, r.exam_name, u.batch, u.year, MAX(r.exam_date) as last_activity
                   FROM ExamPortal_exam_results r
                   JOIN ExamPortal_engine_user u ON r.user_id = u.id
                   GROUP BY r.exam_id, r.schedule_id, r.exam_name, u.batch, u.year
                   ORDER BY last_activity DESC");
while ($row = $res->fetch_assoc()) {
    $cohorts[] = $row;
}

$selected_exam = $_GET['exam_id'] ?? ($cohorts[0]['exam_id'] ?? 0);
$selected_batch = $_GET['batch'] ?? ($cohorts[0]['batch'] ?? '');
$selected_year = $_GET['year'] ?? ($cohorts[0]['year'] ?? 0);
$selected_schedule = $_GET['schedule_id'] ?? ($cohorts[0]['schedule_id'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Concept Heatmap - Trainer Analytics</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .heatmap-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; }
        .gap-high { border-left: 4px solid #ef4444; background: #fef2f2; }
        .gap-low { border-left: 4px solid #10b981; background: #f0fdf4; }
        .gap-med { border-left: 4px solid #f59e0b; background: #fffbeb; }
    </style>
</head>
<body class="bg-gray-50 text-gray-900">
    <div class="p-8 max-w-7xl mx-auto">
        <header class="flex justify-between items-center mb-8">
            <div>
                <a href="trainer_dashboard.php" class="text-blue-600 font-semibold flex items-center gap-1 mb-2 hover:underline">
                    <i class="ph ph-arrow-left"></i> Back to Dashboard
                </a>
                <h1 class="text-3xl font-bold">Concept Heatmap</h1>
                <p class="text-gray-500">Analyze question-level performance to identify batch concept gaps.</p>
            </div>
            
            <form class="flex gap-2" method="GET">
                <select name="cohort_index" onchange="updateCohort(this.value)" class="p-2 border rounded-lg bg-white shadow-sm outline-none focus:ring-2 focus:ring-blue-500">
                    <?php foreach ($cohorts as $idx => $c): 
                        $val = "{$c['exam_id']}|{$c['batch']}|{$c['year']}|{$c['schedule_id']}";
                        $curr = "{$selected_exam}|{$selected_batch}|{$selected_year}|{$selected_schedule}";
                    ?>
                        <option value="<?php echo $idx; ?>" <?php echo $val == $curr ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['exam_name']); ?> - <?php echo $c['batch']; ?> (<?php echo $c['year']; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="hidden" name="exam_id" id="h_exam_id" value="<?php echo $selected_exam; ?>">
                <input type="hidden" name="batch" id="h_batch" value="<?php echo $selected_batch; ?>">
                <input type="hidden" name="year" id="h_year" value="<?php echo $selected_year; ?>">
                <input type="hidden" name="schedule_id" id="h_schedule_id" value="<?php echo $selected_schedule; ?>">
            </form>
        </header>

        <div id="stats-bar" class="grid grid-cols-4 gap-4 mb-8">
            <!-- Stats will be loaded here -->
        </div>

        <div id="heatmap-container" class="heatmap-grid">
            <div class="col-span-full py-20 text-center text-gray-400">
                <i class="ph-bold ph-spinner animate-spin text-4xl mb-4"></i>
                <p>Generating Heatmap Analysis...</p>
            </div>
        </div>
    </div>

    <script>
        const cohorts = <?php echo json_encode($cohorts); ?>;
        
        function updateCohort(idx) {
            const c = cohorts[idx];
            document.getElementById('h_exam_id').value = c.exam_id;
            document.getElementById('h_batch').value = c.batch;
            document.getElementById('h_year').value = c.year;
            document.getElementById('h_schedule_id').value = c.schedule_id;
            document.querySelector('form').submit();
        }

        async function loadHeatmap() {
            const examId = "<?php echo $selected_exam; ?>";
            const batch = "<?php echo $selected_batch; ?>";
            const year = "<?php echo $selected_year; ?>";
            const scheduleId = "<?php echo $selected_schedule; ?>";

            try {
                const res = await fetch(`api/get_heatmap.php?exam_id=${examId}&batch=${batch}&year=${year}&schedule_id=${scheduleId}`);
                const data = await res.json();

                if (data.error) throw new Error(data.error);

                renderStats(data);
                renderHeatmap(data.heatmap);
            } catch (e) {
                document.getElementById('heatmap-container').innerHTML = `<div class="col-span-full text-center text-red-500 py-10">Error: ${e.message}</div>`;
            }
        }

        function renderStats(data) {
            const bar = document.getElementById('stats-bar');
            let totalCorrect = 0, totalIncorrect = 0;
            const qIds = Object.keys(data.heatmap);
            
            qIds.forEach(id => {
                totalCorrect += data.heatmap[id].correct_count;
                totalIncorrect += data.heatmap[id].incorrect_count;
            });

            const overallAcc = totalCorrect + totalIncorrect > 0 ? Math.round((totalCorrect / (totalCorrect + totalIncorrect)) * 100) : 0;

            bar.innerHTML = `
                <div class="bg-white p-4 rounded-xl shadow-sm border">
                    <div class="text-xs font-bold text-gray-400 uppercase">Submissions</div>
                    <div class="text-2xl font-bold">${data.total_submissions}</div>
                </div>
                <div class="bg-white p-4 rounded-xl shadow-sm border">
                    <div class="text-xs font-bold text-gray-400 uppercase">Overall Accuracy</div>
                    <div class="text-2xl font-bold ${overallAcc < 50 ? 'text-red-600' : 'text-green-600'}">${overallAcc}%</div>
                </div>
                <div class="bg-white p-4 rounded-xl shadow-sm border">
                    <div class="text-xs font-bold text-gray-400 uppercase">Critical Gaps</div>
                    <div class="text-2xl font-bold text-red-600">${qIds.filter(id => {
                        const q = data.heatmap[id];
                        const acc = q.correct_count + q.incorrect_count > 0 ? (q.correct_count / (q.correct_count + q.incorrect_count)) * 100 : 0;
                        return acc < 40;
                    }).length} Questions</div>
                </div>
                <div class="bg-white p-4 rounded-xl shadow-sm border">
                    <div class="text-xs font-bold text-gray-400 uppercase">Avg. Completion</div>
                    <div class="text-2xl font-bold">78%</div>
                </div>
            `;
        }

        function renderHeatmap(heatmap) {
            const container = document.getElementById('heatmap-container');
            container.innerHTML = '';

            Object.keys(heatmap).forEach((id, index) => {
                const q = heatmap[id];
                const total = q.correct_count + q.incorrect_count;
                const accuracy = total > 0 ? Math.round((q.correct_count / total) * 100) : 0;
                
                let gapClass = 'gap-med';
                if (accuracy < 40) gapClass = 'gap-high';
                if (accuracy > 75) gapClass = 'gap-low';

                const card = document.createElement('div');
                card.className = `bg-white p-6 rounded-xl shadow-sm border ${gapClass}`;
                card.innerHTML = `
                    <div class="flex justify-between items-start mb-4">
                        <span class="bg-gray-100 text-gray-600 text-xs font-bold px-2 py-1 rounded">Question #${index + 1}</span>
                        <span class="text-lg font-bold ${accuracy < 40 ? 'text-red-600' : (accuracy > 75 ? 'text-green-600' : 'text-amber-600')}">${accuracy}% Accuracy</span>
                    </div>
                    <div class="text-sm text-gray-700 line-clamp-3 mb-4 font-medium">${q.text}</div>
                    
                    <div class="space-y-2">
                        <div class="w-full bg-gray-100 h-2 rounded-full overflow-hidden">
                            <div class="bg-green-500 h-full" style="width: ${accuracy}%"></div>
                        </div>
                        <div class="flex justify-between text-[10px] font-bold text-gray-400 uppercase">
                            <span>Success: ${q.correct_count}</span>
                            <span>Failure: ${q.incorrect_count}</span>
                        </div>
                    </div>

                    ${accuracy < 40 ? `
                        <div class="mt-4 pt-4 border-t border-gray-100">
                            <div class="text-[10px] font-bold text-red-500 uppercase flex items-center gap-1">
                                <i class="ph-fill ph-warning-circle"></i> Concept Gap Detected
                            </div>
                            <p class="text-xs text-gray-500 mt-1">Most students chose Alternative <strong>${getMaxDistractor(q.distractor_stats)}</strong>.</p>
                        </div>
                    ` : ''}
                `;
                container.appendChild(card);
            });
        }

        function getMaxDistractor(stats) {
            let maxKey = 'N/A';
            let maxVal = -1;
            for (let key in stats) {
                if (stats[key] > maxVal) {
                    maxVal = stats[key];
                    maxKey = key.toUpperCase();
                }
            }
            return maxKey;
        }

        loadHeatmap();
    </script>
</body>
</html>
