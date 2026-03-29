<?php
session_start();
require_once 'db.php';
require_once 'RankingService.php';

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    header("Location: login.php");
    exit();
}

$rankingService = new RankingService();
$examTitleMap = [];
$examTitleRes = $conn->query("SELECT id, title FROM ExamPortal_exams");
if ($examTitleRes) {
    while ($examRow = $examTitleRes->fetch_assoc()) {
        $examTitleMap[(string) $examRow['id']] = $examRow['title'];
    }
}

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

// Scan for available leaderboards
$files = glob(__DIR__ . '/storage/rankings/leaderboard_*.json');
$available_options = [];
foreach ($files as $f) {
    if (preg_match('/leaderboard_(\d+)_([A-Z0-9]+)_(\d+)\.json/', basename($f), $matches)) {
        $eid = $matches[1];
        $b = $matches[2];
        $y = $matches[3];
        $key = "$eid|$b|$y";
        $title = $examTitleMap[(string) $eid] ?? ("Exam " . $eid);
        $label = $title . " - Batch $b ($y)";
        $available_options[$key] = $label;
    }
}

$selected_key = isset($_GET['key']) ? $_GET['key'] : '';
if (empty($selected_key) && !empty($available_options)) {
    krsort($available_options);
    $selected_key = array_key_first($available_options);
}

if (!empty($selected_key)) {
    list($redis_exam_id, $batch, $year) = explode('|', $selected_key);
}

if (!isset($redis_exam_id)) {
    $redis_exam_id = 0;
    $batch = 'A';
    $year = date('Y');
}

$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$leaderboard = $rankingService->getLeaderboard($redis_exam_id, $batch, $year, $page, 50);

// Category-wise sections for the selected cohort (batch/year)
$categorySections = [];
$seenCategoryKeys = [];
$cohortSql = "SELECT r.exam_id, r.category, r.exam_name, e.title AS dynamic_exam_title, r.exam_date
              FROM ExamPortal_exam_results r
              JOIN ExamPortal_engine_user u ON r.user_id = u.id
              LEFT JOIN ExamPortal_exams e ON r.exam_id = e.id
              WHERE u.batch = ? AND u.year = ?
              ORDER BY r.exam_date DESC
              LIMIT 500";
$cohortStmt = $conn->prepare($cohortSql);
if ($cohortStmt) {
    $cohortStmt->bind_param("si", $batch, $year);
    $cohortStmt->execute();
    $cohortRows = $cohortStmt->get_result();

    while ($row = $cohortRows->fetch_assoc()) {
        $meta = normalizeCategoryMeta($row['category'] ?? '');
        if (isset($seenCategoryKeys[$meta['key']])) {
            continue;
        }

        $examId = intval($row['exam_id'] ?? 0);
        if ($examId <= 0) {
            continue;
        }

        $topRows = $rankingService->getTopN($examId, $batch, $year, 5);
        if (empty($topRows)) {
            continue;
        }

        $examTitle = trim((string) ($row['dynamic_exam_title'] ?? ''));
        if ($examTitle === '') {
            $examTitle = trim((string) ($row['exam_name'] ?? ('Exam ' . $examId)));
        }

        $categorySections[] = [
            'category_label' => $meta['label'],
            'exam_id' => $examId,
            'exam_title' => $examTitle,
            'key' => $examId . '|' . $batch . '|' . $year,
            'rows' => $topRows
        ];

        $seenCategoryKeys[$meta['key']] = true;
        if (count($categorySections) >= 8) {
            break;
        }
    }
    $cohortStmt->close();
}

// Export Logic
if (isset($_GET['export'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="leaderboard.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Rank', 'User ID', 'Username', 'Score', 'Composite Score']);
    $full_board = $rankingService->getLeaderboard($redis_exam_id, $batch, $year, 1, 1000);
    foreach ($full_board as $row) {
        fputcsv($out, [$row['rank'], $row['user_id'], $row['username'], $row['score_actual'], $row['score_composite']]);
    }
    fclose($out);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Live Ranking - ENGINE Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .animate-pulse-subtle { animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite; }
        @keyframes pulse { 0%, 100% { opacity: 1; } 50% { opacity: .7; } }
    </style>
</head>
<body class="bg-gray-50 text-gray-900">

    <div class="min-h-screen flex">
        <div class="w-20 bg-white border-r border-gray-200 flex flex-col items-center py-8 hidden md:flex">
            <a href="trainer_dashboard.php" class="mb-8 p-3 bg-gray-100 rounded-xl text-gray-600 hover:bg-blue-50 hover:text-blue-600 transition">
                <i class="ph-bold ph-arrow-left text-xl"></i>
            </a>
            <div class="p-3 bg-blue-600 rounded-xl text-white shadow-lg shadow-blue-200">
                <i class="ph-duotone ph-trophy text-2xl"></i>
            </div>
        </div>

        <div class="flex-1 p-8">
            <header class="flex justify-between items-center mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-gray-900">Exam Leaderboard</h1>
                    <div class="flex items-center gap-2 mt-1">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-green-500"></span>
                        </span>
                        <p class="text-gray-500 text-sm">Live updates active: Auto-refreshing on every submission</p>
                    </div>
                </div>
                <div class="flex gap-3">
                    <button onclick="triggerManualUpdate()" id="refreshBtn" class="flex items-center gap-2 bg-indigo-600 text-white px-5 py-2.5 rounded-lg font-semibold hover:bg-indigo-700 transition shadow-lg shadow-indigo-200">
                        <i class="ph-bold ph-arrows-clockwise"></i> Refresh Now
                    </button>
                    <a href="?export=true&key=<?php echo $selected_key; ?>" class="flex items-center gap-2 bg-green-600 text-white px-5 py-2.5 rounded-lg font-semibold hover:bg-green-700 transition shadow-lg shadow-green-200">
                        <i class="ph-bold ph-download-simple"></i> Export CSV
                    </a>
                </div>
            </header>

            <div class="bg-white border border-gray-200 rounded-2xl shadow-sm overflow-hidden">
                <div class="p-4 border-b border-gray-100 flex flex-wrap gap-4 items-center bg-gray-50/50">
                    <form id="filterForm" class="flex gap-3 items-center" method="GET">
                        <select name="key" onchange="this.form.submit()" class="px-3 py-2 border border-blue-500 bg-blue-50 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 text-sm font-semibold text-blue-900">
                            <?php foreach ($available_options as $k => $v): ?>
                                <option value="<?php echo $k; ?>" <?php echo $selected_key == $k ? 'selected' : ''; ?>><?php echo $v; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>

                    <div class="relative flex-1 max-w-sm">
                        <i class="ph-bold ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                        <input type="text" id="studentSearch" onkeyup="filterTable()" placeholder="Search Student ID or Name..." class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 transition">
                    </div>

                    <div class="ml-auto text-sm text-gray-500 font-medium" id="lastUpdatedContainer">
                        <i class="ph ph-clock mr-1"></i> Last Sync: <span id="lastUpdatedTime"><?php echo date('H:i:s'); ?></span>
                    </div>
                </div>

                <div class="overflow-x-auto" id="leaderboardContainer">
                    <table class="w-full text-left" id="rankingTable">
                        <thead>
                            <tr class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wider font-semibold">
                                <th class="px-6 py-4">Rank</th>
                                <th class="px-6 py-4">Student</th>
                                <th class="px-6 py-4 text-right">Raw Score</th>
                                <th class="px-6 py-4 text-right">Composite (Redis)</th>
                                <th class="px-6 py-4 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100" id="leaderboardBody">
                            <?php if (!empty($leaderboard)): ?>
                                <?php foreach ($leaderboard as $row): ?>
                                    <tr class="hover:bg-gray-50/80 transition-colors">
                                        <td class="px-6 py-4">
                                            <div class="flex items-center justify-center w-8 h-8 rounded-full 
                                                <?php
                                                if ($row['rank'] == 1) echo 'bg-yellow-100 text-yellow-700 font-bold';
                                                elseif ($row['rank'] == 2) echo 'bg-gray-100 text-gray-700 font-bold';
                                                elseif ($row['rank'] == 3) echo 'bg-orange-100 text-orange-800 font-bold';
                                                else echo 'text-gray-500 font-medium';
                                                ?>">
                                                <?php echo $row['rank']; ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="font-semibold text-gray-900"><?php echo htmlspecialchars($row['username']); ?></div>
                                            <div class="text-xs text-gray-500">ID: #<?php echo $row['user_id']; ?></div>
                                        </td>
                                        <td class="px-6 py-4 text-right font-medium text-gray-700"><?php echo $row['score_actual']; ?></td>
                                        <td class="px-6 py-4 text-right font-mono text-blue-600 font-semibold"><?php echo $row['score_composite']; ?></td>
                                        <td class="px-6 py-4 text-right">
                                            <span class="px-2 py-1 rounded-full bg-green-100 text-green-700 text-xs font-bold">Processed</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="5" class="px-6 py-8 text-center text-gray-500">No ranking data available yet.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-8">
                <h2 class="text-xl font-bold text-gray-900 mb-4">Category-wise Leaderboards (Batch <?php echo htmlspecialchars($batch); ?>, <?php echo intval($year); ?>)</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    <?php if (!empty($categorySections)): ?>
                        <?php foreach ($categorySections as $section): ?>
                            <div class="bg-white border border-gray-200 rounded-2xl shadow-sm overflow-hidden">
                                <div class="px-4 py-3 border-b border-gray-100 bg-gray-50">
                                    <div class="font-semibold text-gray-900"><?php echo htmlspecialchars($section['category_label']); ?></div>
                                    <div class="text-xs text-gray-500 mt-0.5"><?php echo htmlspecialchars($section['exam_title']); ?></div>
                                    <a class="inline-flex items-center gap-1 text-xs text-indigo-600 font-semibold mt-2 hover:text-indigo-700"
                                       href="?key=<?php echo urlencode($section['key']); ?>">
                                        View Full
                                        <i class="ph-bold ph-arrow-right"></i>
                                    </a>
                                </div>
                                <div class="divide-y divide-gray-100">
                                    <?php foreach ($section['rows'] as $row): ?>
                                        <div class="px-4 py-3 flex items-center justify-between">
                                            <div class="flex items-center gap-3">
                                                <span class="text-sm font-bold text-indigo-600 w-6">#<?php echo intval($row['rank']); ?></span>
                                                <div>
                                                    <div class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($row['username']); ?></div>
                                                    <div class="text-xs text-gray-500">ID: #<?php echo intval($row['user_id']); ?></div>
                                                </div>
                                            </div>
                                            <div class="text-sm font-mono text-gray-700"><?php echo htmlspecialchars((string) $row['score_actual']); ?> pts</div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="col-span-full bg-white border border-gray-200 rounded-2xl p-6 text-gray-500 text-center">
                            No category-wise ranking data available for this batch/year yet.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Configuration
        const EXAM_KEY = "<?php echo $selected_key; ?>";
        const REFRESH_INTERVAL = 10000; // 10 seconds (Balance between "Instant" and server load)

        // Trigger the ranking logic on the server and reload table data
        async function triggerManualUpdate() {
            const btn = document.getElementById('refreshBtn');
            btn.disabled = true;
            btn.innerHTML = '<i class="ph-bold ph-spinner animate-spin"></i> Syncing...';
            
            await fetchRankings();
            
            btn.disabled = false;
            btn.innerHTML = '<i class="ph-bold ph-arrows-clockwise"></i> Refresh Now';
        }

        async function fetchRankings() {
            try {
                // 1. Tell server to process new submissions into JSON
                const triggerRes = await fetch('api/trigger_rank_update.php');
                const triggerData = await triggerRes.json();

                if (triggerData.status === 'success') {
                    // 2. Fetch the updated UI fragment
                    // Note: You can create a small helper 'api/get_leaderboard_html.php' 
                    // or just reload the current page's table container
                    const res = await fetch(window.location.href);
                    const html = await res.text();
                    
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(html, 'text/html');
                    const newBody = doc.getElementById('leaderboardBody').innerHTML;
                    
                    document.getElementById('leaderboardBody').innerHTML = newBody;
                    document.getElementById('lastUpdatedTime').innerText = new Date().toLocaleTimeString();
                }
            } catch (e) {
                console.error('Background sync failed', e);
            }
        }

        // Search/Filter logic locally
        function filterTable() {
            const input = document.getElementById("studentSearch").value.toUpperCase();
            const rows = document.getElementById("leaderboardBody").getElementsByTagName("tr");
            for (let i = 0; i < rows.length; i++) {
                const text = rows[i].innerText.toUpperCase();
                rows[i].style.display = text.includes(input) ? "" : "none";
            }
        }

        // AUTO-POLLING: This satisfies "Automatically refresh after every submission" 
        // by checking for new data constantly
        setInterval(fetchRankings, REFRESH_INTERVAL);

    </script>
</body>
</html>
