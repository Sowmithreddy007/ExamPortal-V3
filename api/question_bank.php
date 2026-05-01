<?php
session_start();
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['trainer', 'admin'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../csrf.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Verify CSRF for all mutating (POST) actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
}

switch ($action) {
    case 'list':
        handleList($conn);
        break;
    case 'list_ids':
        handleListIds($conn);
        break;
    case 'stats':
        handleStats($conn);
        break;
    case 'update':
        handleUpdate($conn);
        break;
    case 'add':
        handleAdd($conn);
        break;
    case 'delete':
        handleDelete($conn);
        break;
    case 'bulk_delete':
        handleBulkDelete($conn);
        break;
    case 'upload':
        handleUpload($conn);
        break;
    case 'export_gift':
        handleExportGift($conn);
        break;
    case 'export_xlsx':
        handleExportXlsx($conn);
        break;
    case 'print_view':
        handlePrintView($conn);
        break;
    case 'download_template':
        handleDownloadTemplate();
        break;
    case 'create_exam':
        handleCreateExam($conn);
        break;
    case 'generate_exam':
        handleGenerateExam($conn);
        break;
    case 'rename_category':
        handleRenameCategory($conn);
        break;
    case 'merge_category':
        handleMergeCategory($conn);
        break;
    case 'copy_to_bank':
        handleCopyToBank($conn);
        break;
    default:
        jsonResponse(['success' => false, 'error' => 'Invalid action']);
}

// --- Helpers ---

function jsonResponse($data) {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit();
}

function buildFilterWhere($conn) {
    $where = [];
    $params = [];
    $types = '';

    $category = $_GET['category'] ?? '';
    $difficulty = $_GET['difficulty'] ?? '';
    $exam_id = $_GET['exam_id'] ?? '';
    $search = $_GET['search'] ?? '';

    if ($category !== '') {
        $where[] = 'q.category = ?';
        $params[] = $category;
        $types .= 's';
    }
    if ($difficulty !== '') {
        $where[] = 'q.difficulty_level = ?';
        $params[] = $difficulty;
        $types .= 's';
    }
    if ($exam_id === '0') {
        $where[] = 'q.exam_id IS NULL';
    } elseif ($exam_id !== '') {
        $where[] = 'q.exam_id = ?';
        $params[] = intval($exam_id);
        $types .= 'i';
    }
    if ($search !== '') {
        $where[] = 'q.question_text LIKE ?';
        $params[] = '%' . $search . '%';
        $types .= 's';
    }

    $sql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';
    return [$sql, $types, $params];
}

// --- Handlers ---

function handleList($conn) {
    $page = max(1, intval($_GET['page'] ?? 1));
    $perPage = 25;
    $offset = ($page - 1) * $perPage;

    [$filterWhere, $types, $params] = buildFilterWhere($conn);

    // Count
    $countSql = "SELECT COUNT(*) as total FROM ExamPortal_exam_questions q $filterWhere";
    if ($types !== '') {
        $stmt = $conn->prepare($countSql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $total = $stmt->get_result()->fetch_assoc()['total'];
        $stmt->close();
    } else {
        $total = $conn->query($countSql)->fetch_assoc()['total'];
    }

    // Data
    $dataSql = "SELECT q.*, e.title as exam_title 
                FROM ExamPortal_exam_questions q 
                LEFT JOIN ExamPortal_exams e ON q.exam_id = e.id 
                $filterWhere 
                ORDER BY q.id DESC 
                LIMIT ? OFFSET ?";
    $dataTypes = $types . 'ii';
    $dataParams = array_merge($params, [$perPage, $offset]);

    $stmt = $conn->prepare($dataSql);
    $stmt->bind_param($dataTypes, ...$dataParams);
    $stmt->execute();
    $result = $stmt->get_result();

    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();

    jsonResponse([
        'success' => true,
        'data' => $rows,
        'total' => intval($total),
        'page' => $page,
        'pages' => max(1, ceil($total / $perPage))
    ]);
}

function handleListIds($conn) {
    [$filterWhere, $types, $params] = buildFilterWhere($conn);
    $sql = "SELECT q.id FROM ExamPortal_exam_questions q $filterWhere ORDER BY q.id";

    if ($types !== '') {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($sql);
    }

    $ids = [];
    while ($row = $result->fetch_assoc()) { $ids[] = intval($row['id']); }
    jsonResponse(['success' => true, 'ids' => $ids]);
}

function handleStats($conn) {
    $total = $conn->query("SELECT COUNT(*) as c FROM ExamPortal_exam_questions")->fetch_assoc()['c'];
    $unattached = $conn->query("SELECT COUNT(*) as c FROM ExamPortal_exam_questions WHERE exam_id IS NULL")->fetch_assoc()['c'];

    $byCategory = [];
    $catResult = $conn->query("SELECT IFNULL(category, 'Uncategorized') as cat, COUNT(*) as c FROM ExamPortal_exam_questions GROUP BY category ORDER BY c DESC");
    while ($r = $catResult->fetch_assoc()) {
        $byCategory[$r['cat']] = intval($r['c']);
    }

    $byDifficulty = [];
    $diffResult = $conn->query("SELECT IFNULL(difficulty_level, 'Medium') as diff, COUNT(*) as c FROM ExamPortal_exam_questions GROUP BY difficulty_level ORDER BY c DESC");
    while ($r = $diffResult->fetch_assoc()) {
        $byDifficulty[$r['diff']] = intval($r['c']);
    }

    $categories = [];
    $catList = $conn->query("SELECT DISTINCT category FROM ExamPortal_exam_questions WHERE category IS NOT NULL AND category != '' ORDER BY category");
    while ($r = $catList->fetch_assoc()) {
        $categories[] = $r['category'];
    }

    $exams = [];
    $examList = $conn->query("SELECT id, title FROM ExamPortal_exams ORDER BY title");
    while ($r = $examList->fetch_assoc()) {
        $exams[] = $r;
    }

    // Category × Difficulty matrix for Smart Generator
    $catDiffMatrix = [];
    $matrixResult = $conn->query("SELECT IFNULL(category,'Uncategorized') as cat, IFNULL(difficulty_level,'Medium') as diff, COUNT(*) as c FROM ExamPortal_exam_questions GROUP BY category, difficulty_level");
    while ($r = $matrixResult->fetch_assoc()) {
        $catDiffMatrix[] = ['category' => $r['cat'], 'difficulty' => $r['diff'], 'count' => intval($r['c'])];
    }

    jsonResponse([
        'success' => true,
        'total' => intval($total),
        'unattached' => intval($unattached),
        'byCategory' => $byCategory,
        'byDifficulty' => $byDifficulty,
        'categories' => $categories,
        'exams' => $exams,
        'catDiffMatrix' => $catDiffMatrix
    ]);
}

function handleUpdate($conn) {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) jsonResponse(['success' => false, 'error' => 'Invalid ID']);

    $stmt = $conn->prepare("UPDATE ExamPortal_exam_questions SET question_text=?, option_a=?, option_b=?, option_c=?, option_d=?, correct_answer=?, category=?, difficulty_level=? WHERE id=?");
    $qt = $_POST['question_text'] ?? '';
    $oa = $_POST['option_a'] ?? '';
    $ob = $_POST['option_b'] ?? '';
    $oc = $_POST['option_c'] ?? '';
    $od = $_POST['option_d'] ?? '';
    $ca = $_POST['correct_answer'] ?? 'a';
    $cat = $_POST['category'] ?? '';
    $diff = $_POST['difficulty_level'] ?? 'Medium';
    $stmt->bind_param('ssssssssi', $qt, $oa, $ob, $oc, $od, $ca, $cat, $diff, $id);
    $stmt->execute();
    $stmt->close();

    jsonResponse(['success' => true]);
}

function handleAdd($conn) {
    $stmt = $conn->prepare("INSERT INTO ExamPortal_exam_questions (question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, exam_id) VALUES (?,?,?,?,?,?,?,?,NULL)");
    $qt = $_POST['question_text'] ?? '';
    $oa = $_POST['option_a'] ?? '';
    $ob = $_POST['option_b'] ?? '';
    $oc = $_POST['option_c'] ?? '';
    $od = $_POST['option_d'] ?? '';
    $ca = $_POST['correct_answer'] ?? 'a';
    $cat = $_POST['category'] ?? '';
    $diff = $_POST['difficulty_level'] ?? 'Medium';
    $stmt->bind_param('ssssssss', $qt, $oa, $ob, $oc, $od, $ca, $cat, $diff);
    $stmt->execute();
    $newId = $conn->insert_id;
    $stmt->close();

    jsonResponse(['success' => true, 'id' => $newId]);
}

function handleDelete($conn) {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) jsonResponse(['success' => false, 'error' => 'Invalid ID']);
    $conn->query("DELETE FROM ExamPortal_exam_questions WHERE id = $id");
    jsonResponse(['success' => true]);
}

function handleBulkDelete($conn) {
    $ids = json_decode($_POST['ids'] ?? '[]', true);
    if (!is_array($ids) || count($ids) === 0) {
        jsonResponse(['success' => false, 'error' => 'No IDs provided']);
    }
    $ids = array_map('intval', $ids);
    $ids = array_filter($ids, fn($id) => $id > 0);
    if (count($ids) === 0) jsonResponse(['success' => false, 'error' => 'Invalid IDs']);

    $placeholders = implode(',', $ids);
    $conn->query("DELETE FROM ExamPortal_exam_questions WHERE id IN ($placeholders)");
    jsonResponse(['success' => true, 'deleted' => count($ids)]);
}

function handleUpload($conn) {
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        jsonResponse(['success' => false, 'error' => 'No file uploaded or upload error']);
    }

    $file = $_FILES['file'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $defaultCategory = $_POST['default_category'] ?? 'General';
    $defaultDifficulty = $_POST['default_difficulty'] ?? 'Medium';
    $tmpPath = $file['tmp_name'];

    $questions = [];

    if ($ext === 'csv') {
        $questions = parseCsvUpload($tmpPath, $defaultCategory, $defaultDifficulty);
    } elseif ($ext === 'gift' || $ext === 'txt' || $ext === 'quiz') {
        require_once __DIR__ . '/../upload_exam.php';
        // We can't directly require upload_exam.php as it has side effects.
        // Instead, we inline the GIFT parsing logic.
        $questions = parseGiftForBank($tmpPath, $defaultCategory, $defaultDifficulty);
    } elseif ($ext === 'zip') {
        $questions = parseZipForBank($tmpPath, $defaultCategory, $defaultDifficulty);
    } else {
        jsonResponse(['success' => false, 'error' => 'Unsupported file type. Use .csv, .gift, .txt, or .zip']);
    }

    if (empty($questions)) {
        jsonResponse(['success' => false, 'error' => 'No valid questions found in the file']);
    }

    // Deduplicate: check existing question texts
    $dupCheck = $conn->prepare("SELECT COUNT(*) as c FROM ExamPortal_exam_questions WHERE question_text = ?");
    $skipped = 0;
    $unique = [];
    foreach ($questions as $q) {
        $dupCheck->bind_param('s', $q['question']);
        $dupCheck->execute();
        $exists = $dupCheck->get_result()->fetch_assoc()['c'];
        if ($exists > 0) { $skipped++; continue; }
        $unique[] = $q;
    }
    $dupCheck->close();

    if (empty($unique)) {
        jsonResponse(['success' => true, 'inserted' => 0, 'skipped' => $skipped, 'message' => "All $skipped questions already exist in the bank"]);
    }

    // Batch insert (50 per transaction)
    $inserted = 0;
    $batchSize = 50;
    $chunks = array_chunk($unique, $batchSize);

    foreach ($chunks as $chunk) {
        $conn->begin_transaction();
        $stmt = $conn->prepare("INSERT INTO ExamPortal_exam_questions (question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, exam_id) VALUES (?,?,?,?,?,?,?,?,NULL)");
        foreach ($chunk as $q) {
            $stmt->bind_param('ssssssss', $q['question'], $q['options'][0], $q['options'][1], $q['options'][2], $q['options'][3], $q['answer'], $q['category'], $q['difficulty']);
            $stmt->execute();
            $inserted++;
        }
        $stmt->close();
        $conn->commit();
    }

    jsonResponse(['success' => true, 'inserted' => $inserted, 'skipped' => $skipped]);
}

function parseCsvUpload($path, $defaultCat, $defaultDiff) {
    $questions = [];
    $handle = fopen($path, 'r');
    if (!$handle) return [];

    // Skip header row
    $header = fgetcsv($handle);
    if (!$header) { fclose($handle); return []; }

    while (($row = fgetcsv($handle)) !== false) {
        if (count($row) < 6) continue;
        $qText = trim($row[0] ?? '');
        if ($qText === '') continue;

        $optA = trim($row[1] ?? '');
        $optB = trim($row[2] ?? '');
        $optC = trim($row[3] ?? '');
        $optD = trim($row[4] ?? '');
        $answer = strtolower(trim($row[5] ?? 'a'));
        if (!in_array($answer, ['a','b','c','d'])) $answer = 'a';

        $cat = trim($row[6] ?? '') ?: $defaultCat;
        $diff = trim($row[7] ?? '') ?: $defaultDiff;
        $diffLower = strtolower($diff);
        if (!in_array($diffLower, ['easy','medium','hard'])) $diff = $defaultDiff;
        else $diff = ucfirst($diffLower);

        $questions[] = [
            'question' => $qText,
            'options' => [$optA, $optB, $optC, $optD],
            'answer' => $answer,
            'category' => $cat,
            'difficulty' => $diff
        ];
    }
    fclose($handle);
    return $questions;
}

function parseGiftForBank($path, $defaultCat, $defaultDiff) {
    $content = @file_get_contents($path);
    if (!is_string($content) || trim($content) === '') return [];

    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
    $content = str_replace(["\r\n", "\r"], "\n", $content);
    $blocks = preg_split("/\n\s*\n/", $content);
    $questions = [];

    foreach ($blocks as $block) {
        $block = trim($block);
        if ($block === '' || strpos($block, '//') === 0 || stripos($block, '$CATEGORY:') === 0) continue;

        if (preg_match('/^::[^:]+::\s*(.*)$/s', $block, $mTitle)) {
            $block = trim($mTitle[1]);
        }

        if (!preg_match('/^(.*)\{(.*)\}(.*)$/s', $block, $m)) continue;

        $qText = trim($m[1]);
        $choiceSpec = trim($m[2]);
        $tail = trim($m[3]);

        // Parse difficulty
        $difficulty = $defaultDiff;
        if (preg_match('/#\s*difficulty\s*:\s*([^\n#]+)/i', $tail, $dMatch)) {
            $d = strtolower(trim($dMatch[1]));
            if (in_array($d, ['easy','medium','hard'])) $difficulty = ucfirst($d);
        }

        // Parse category
        $category = $defaultCat;
        if (preg_match('/#\s*category\s*:\s*([^\n#]+)/i', $tail, $cMatch)) {
            $category = trim($cMatch[1]);
        }

        // Remove image tags from question text
        $qText = trim(preg_replace('/\[\[\s*image\s*:\s*[^\]]+\s*\]\]/i', '', $qText));
        if ($qText === '') continue;

        // Parse choices
        $choices = parseGiftChoicesBank($choiceSpec);
        if (count($choices) < 2) continue;

        $options = [];
        $correctIdx = null;
        foreach ($choices as $ch) {
            if (count($options) >= 4) break;
            $options[] = trim(str_replace(['\\~','\\=','\\{','\\}','\\#','\\:'], ['~','=','{','}','#',':'], $ch['text']));
            if ($ch['is_correct']) $correctIdx = count($options) - 1;
        }
        if ($correctIdx === null) continue;
        while (count($options) < 4) $options[] = '';

        $answers = ['a','b','c','d'];
        $questions[] = [
            'question' => $qText,
            'options' => $options,
            'answer' => $answers[$correctIdx] ?? 'a',
            'category' => $category,
            'difficulty' => $difficulty
        ];
    }
    return $questions;
}

function parseGiftChoicesBank($spec) {
    $spec = trim($spec);
    $len = strlen($spec);
    $choices = [];
    $marker = null;
    $buf = '';
    $escaped = false;

    for ($i = 0; $i < $len; $i++) {
        $ch = $spec[$i];
        if ($escaped) { $buf .= $ch; $escaped = false; continue; }
        if ($ch === '\\') { $escaped = true; $buf .= $ch; continue; }

        $prev = $i > 0 ? $spec[$i-1] : '';
        $isMarker = ($ch === '=' || $ch === '~') && ($i === 0 || preg_match('/\s/', $prev));

        if ($isMarker) {
            if ($marker !== null) {
                $text = trim(preg_replace('/#.*$/s', '', trim($buf)));
                if ($text !== '') $choices[] = ['text' => $text, 'is_correct' => ($marker === '=')];
            }
            $marker = $ch;
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }
    if ($marker !== null) {
        $text = trim(preg_replace('/#.*$/s', '', trim($buf)));
        if ($text !== '') $choices[] = ['text' => $text, 'is_correct' => ($marker === '=')];
    }
    return $choices;
}

function parseZipForBank($zipPath, $defaultCat, $defaultDiff) {
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) return [];

    $tmpDir = sys_get_temp_dir() . '/qbank_' . time();
    mkdir($tmpDir, 0755, true);
    $zip->extractTo($tmpDir);
    $zip->close();

    $giftFile = null;
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmpDir));
    foreach ($files as $f) {
        if ($f->isFile() && in_array(strtolower($f->getExtension()), ['gift', 'txt', 'quiz'])) {
            $giftFile = $f->getPathname();
            break;
        }
    }

    $questions = [];
    if ($giftFile) {
        $questions = parseGiftForBank($giftFile, $defaultCat, $defaultDiff);
    }

    // Cleanup temp
    array_map('unlink', glob("$tmpDir/*"));
    @rmdir($tmpDir);

    return $questions;
}

function handleExportGift($conn) {
    [$filterWhere, $types, $params] = buildFilterWhere($conn);
    $sql = "SELECT q.* FROM ExamPortal_exam_questions q $filterWhere ORDER BY q.id";

    if ($types !== '') {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($sql);
    }

    header('Content-Type: text/plain; charset=UTF-8');
    header('Content-Disposition: attachment; filename="question_bank_export.gift"');

    $idx = 0;
    while ($q = $result->fetch_assoc()) {
        $idx++;
        $answers = ['a' => '=', 'b' => '=', 'c' => '=', 'd' => '='];
        $correct = strtolower($q['correct_answer'] ?? 'a');

        $optA = ($correct === 'a' ? '=' : '~') . ($q['option_a'] ?? '');
        $optB = ($correct === 'b' ? '=' : '~') . ($q['option_b'] ?? '');
        $optC = ($correct === 'c' ? '=' : '~') . ($q['option_c'] ?? '');
        $optD = ($correct === 'd' ? '=' : '~') . ($q['option_d'] ?? '');

        $cat = $q['category'] ?? '';
        $diff = $q['difficulty_level'] ?? 'Medium';

        echo "::Q{$idx}:: " . ($q['question_text'] ?? '') . " {{$optA} {$optB} {$optC} {$optD}}";
        if ($diff) echo " #difficulty: $diff";
        if ($cat) echo " #category: $cat";
        echo "\n\n";
    }
    exit();
}

function handleExportXlsx($conn) {
    require_once __DIR__ . '/../vendor/autoload.php';

    [$filterWhere, $types, $params] = buildFilterWhere($conn);
    $sql = "SELECT q.*, e.title as exam_title FROM ExamPortal_exam_questions q LEFT JOIN ExamPortal_exams e ON q.exam_id = e.id $filterWhere ORDER BY q.id";

    if ($types !== '') {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($sql);
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Question Bank');

    $headers = ['ID', 'Question', 'Option A', 'Option B', 'Option C', 'Option D', 'Answer', 'Category', 'Difficulty', 'Exam'];
    foreach ($headers as $col => $h) {
        $sheet->setCellValue([$col + 1, 1], $h);
    }
    // Bold header
    $sheet->getStyle('A1:J1')->getFont()->setBold(true);

    $row = 2;
    while ($q = $result->fetch_assoc()) {
        $sheet->setCellValue([1, $row], $q['id']);
        $sheet->setCellValue([2, $row], $q['question_text'] ?? '');
        $sheet->setCellValue([3, $row], $q['option_a'] ?? '');
        $sheet->setCellValue([4, $row], $q['option_b'] ?? '');
        $sheet->setCellValue([5, $row], $q['option_c'] ?? '');
        $sheet->setCellValue([6, $row], $q['option_d'] ?? '');
        $sheet->setCellValue([7, $row], strtoupper($q['correct_answer'] ?? 'A'));
        $sheet->setCellValue([8, $row], $q['category'] ?? '');
        $sheet->setCellValue([9, $row], $q['difficulty_level'] ?? 'Medium');
        $sheet->setCellValue([10, $row], $q['exam_title'] ?? '—');
        $row++;
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="question_bank_export.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    $spreadsheet->disconnectWorksheets();
    unset($spreadsheet);
    exit();
}

function handlePrintView($conn) {
    [$filterWhere, $types, $params] = buildFilterWhere($conn);
    $sql = "SELECT q.*, e.title as exam_title FROM ExamPortal_exam_questions q LEFT JOIN ExamPortal_exams e ON q.exam_id = e.id $filterWhere ORDER BY q.category, q.id";

    if ($types !== '') {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($sql);
    }

    $questions = [];
    while ($r = $result->fetch_assoc()) $questions[] = $r;
    $total = count($questions);

    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Question Bank — Print View</title>';
    echo '<style>
        body { font-family: -apple-system, sans-serif; padding: 30px; color: #1D1D1F; font-size: 11pt; }
        h1 { font-size: 18pt; margin-bottom: 5px; }
        .meta { color: #666; font-size: 9pt; margin-bottom: 20px; }
        .q { page-break-inside: avoid; margin-bottom: 18px; padding: 10px 0; border-bottom: 1px solid #eee; }
        .q-num { font-weight: 700; color: #1e4e8c; }
        .q-text { margin: 4px 0 6px; }
        .opts { display: grid; grid-template-columns: 1fr 1fr; gap: 3px 20px; font-size: 10pt; }
        .correct { font-weight: 700; color: #10b981; }
        .tags { font-size: 8pt; color: #888; margin-top: 4px; }
        @media print { body { padding: 10px; } .no-print { display: none; } }
    </style></head><body>';
    echo '<div class="no-print" style="margin-bottom:20px;"><button onclick="window.print()" style="padding:10px 20px;background:#1e4e8c;color:#fff;border:none;border-radius:8px;cursor:pointer;font-size:14px;">🖨️ Print / Save as PDF</button> <button onclick="window.close()" style="padding:10px 20px;background:#e2e8f0;border:none;border-radius:8px;cursor:pointer;font-size:14px;">Close</button></div>';
    echo "<h1>Question Bank</h1><div class='meta'>$total questions • Exported " . date('M d, Y h:i A') . "</div>";

    $idx = 0;
    $answerMap = ['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D'];
    foreach ($questions as $q) {
        $idx++;
        $correct = strtolower($q['correct_answer'] ?? 'a');
        echo "<div class='q'>";
        echo "<span class='q-num'>Q{$idx}.</span> <span class='q-text'>" . htmlspecialchars($q['question_text'] ?? '') . "</span>";
        echo "<div class='opts'>";
        foreach (['a' => 'option_a', 'b' => 'option_b', 'c' => 'option_c', 'd' => 'option_d'] as $key => $col) {
            $cls = $key === $correct ? 'correct' : '';
            $label = strtoupper($key);
            echo "<div class='$cls'>$label) " . htmlspecialchars($q[$col] ?? '') . "</div>";
        }
        echo "</div>";
        echo "<div class='tags'>" . htmlspecialchars($q['category'] ?? '') . " • " . htmlspecialchars($q['difficulty_level'] ?? 'Medium') . "</div>";
        echo "</div>";
    }
    echo '</body></html>';
    exit();
}

function handleDownloadTemplate() {
    $format = $_GET['format'] ?? 'gift';

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="question_bank_template.csv"');
        echo "Question,Option A,Option B,Option C,Option D,Answer,Category,Difficulty\n";
        echo "\"What is 2+2?\",\"3\",\"4\",\"5\",\"6\",\"b\",\"Aptitude\",\"Easy\"\n";
        echo "\"Who invented the telephone?\",\"Edison\",\"Bell\",\"Tesla\",\"Newton\",\"b\",\"General Knowledge\",\"Medium\"\n";
    } else {
        header('Content-Type: text/plain; charset=UTF-8');
        header('Content-Disposition: attachment; filename="question_bank_template.gift"');
        echo "// Question Bank GIFT Template\n";
        echo "// Each block = one question. Separate blocks with a blank line.\n\n";
        echo "::Q1:: What is 2+2? {~3 =4 ~5 ~6} #difficulty: Easy #category: Aptitude\n\n";
        echo "::Q2:: Who invented the telephone? {~Edison =Bell ~Tesla ~Newton} #difficulty: Medium #category: General Knowledge\n";
    }
    exit();
}

function handleCreateExam($conn) {
    $title = trim($_POST['title'] ?? '');
    $duration = intval($_POST['duration'] ?? 20);
    $ids = json_decode($_POST['ids'] ?? '[]', true);

    if ($title === '') jsonResponse(['success' => false, 'error' => 'Exam title is required']);
    if (!is_array($ids) || count($ids) === 0) jsonResponse(['success' => false, 'error' => 'No questions selected']);

    $ids = array_map('intval', $ids);
    $ids = array_filter($ids, fn($id) => $id > 0);
    if (count($ids) === 0) jsonResponse(['success' => false, 'error' => 'Invalid question IDs']);

    // Create the exam
    $stmt = $conn->prepare("INSERT INTO ExamPortal_exams (title, duration_minutes, is_active) VALUES (?, ?, 0)");
    $stmt->bind_param("si", $title, $duration);
    $stmt->execute();
    $examId = $conn->insert_id;
    $stmt->close();

    // Copy questions from bank into the new exam
    $placeholders = implode(',', $ids);
    $sourceRows = $conn->query("SELECT question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, image_path FROM ExamPortal_exam_questions WHERE id IN ($placeholders)");

    $insertStmt = $conn->prepare("INSERT INTO ExamPortal_exam_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, image_path, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?)");

    $copied = 0;
    $order = 1;
    $conn->begin_transaction();
    while ($row = $sourceRows->fetch_assoc()) {
        $img = $row['image_path'];
        $insertStmt->bind_param("isssssssssi", $examId, $row['question_text'], $row['option_a'], $row['option_b'], $row['option_c'], $row['option_d'], $row['correct_answer'], $row['category'], $row['difficulty_level'], $img, $order);
        $insertStmt->execute();
        $copied++;
        $order++;
    }
    $insertStmt->close();
    $conn->commit();

    jsonResponse([
        'success' => true,
        'exam_id' => $examId,
        'copied' => $copied,
        'message' => "Exam '$title' created with $copied questions"
    ]);
}

function handleGenerateExam($conn) {
    $title = trim($_POST['title'] ?? '');
    $duration = intval($_POST['duration'] ?? 20);
    $rules = json_decode($_POST['rules'] ?? '[]', true);

    if ($title === '') jsonResponse(['success' => false, 'error' => 'Exam title is required']);
    if (!is_array($rules) || count($rules) === 0) jsonResponse(['success' => false, 'error' => 'No rules defined']);

    // Collect question IDs per rule
    $allIds = [];
    $ruleResults = [];
    foreach ($rules as $rule) {
        $cat = $rule['category'] ?? '';
        $diff = $rule['difficulty'] ?? '';
        $count = intval($rule['count'] ?? 0);
        if ($count <= 0) continue;

        $where = [];
        $params = [];
        $types = '';
        if ($cat !== '') { $where[] = 'category = ?'; $params[] = $cat; $types .= 's'; }
        if ($diff !== '') { $where[] = 'difficulty_level = ?'; $params[] = $diff; $types .= 's'; }

        $whereSql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';
        $sql = "SELECT id FROM ExamPortal_exam_questions $whereSql ORDER BY RAND() LIMIT ?";
        $types .= 'i';
        $params[] = $count;

        $stmt = $conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $ids = [];
        while ($r = $result->fetch_assoc()) $ids[] = $r['id'];
        $stmt->close();

        $ruleResults[] = ['category' => $cat ?: 'Any', 'difficulty' => $diff ?: 'Any', 'requested' => $count, 'found' => count($ids)];
        $allIds = array_merge($allIds, $ids);
    }

    $allIds = array_unique($allIds);
    if (count($allIds) === 0) jsonResponse(['success' => false, 'error' => 'No questions match the rules. Check your categories and difficulty levels.']);

    // Create exam
    $stmt = $conn->prepare("INSERT INTO ExamPortal_exams (title, duration_minutes, is_active) VALUES (?, ?, 0)");
    $stmt->bind_param("si", $title, $duration);
    $stmt->execute();
    $examId = $conn->insert_id;
    $stmt->close();

    // Copy questions
    $placeholders = implode(',', $allIds);
    $source = $conn->query("SELECT question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, image_path FROM ExamPortal_exam_questions WHERE id IN ($placeholders) ORDER BY RAND()");

    $ins = $conn->prepare("INSERT INTO ExamPortal_exam_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, image_path, sort_order) VALUES (?,?,?,?,?,?,?,?,?,?,?)");

    $copied = 0;
    $order = 1;
    $conn->begin_transaction();
    while ($row = $source->fetch_assoc()) {
        $img = $row['image_path'];
        $ins->bind_param("isssssssssi", $examId, $row['question_text'], $row['option_a'], $row['option_b'], $row['option_c'], $row['option_d'], $row['correct_answer'], $row['category'], $row['difficulty_level'], $img, $order);
        $ins->execute();
        $copied++;
        $order++;
    }
    $ins->close();
    $conn->commit();

    jsonResponse([
        'success' => true,
        'exam_id' => $examId,
        'copied' => $copied,
        'rules' => $ruleResults,
        'message' => "Exam '$title' created with $copied questions"
    ]);
}

function handleRenameCategory($conn) {
    $old = trim($_POST['old_name'] ?? '');
    $new = trim($_POST['new_name'] ?? '');
    if ($old === '' || $new === '') jsonResponse(['success' => false, 'error' => 'Both old and new names required']);

    $stmt = $conn->prepare("UPDATE ExamPortal_exam_questions SET category = ? WHERE category = ?");
    $stmt->bind_param("ss", $new, $old);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    jsonResponse(['success' => true, 'updated' => $affected, 'message' => "Renamed '$old' to '$new' ($affected questions)"]);
}

function handleMergeCategory($conn) {
    $sources = json_decode($_POST['sources'] ?? '[]', true);
    $target = trim($_POST['target'] ?? '');
    if (!is_array($sources) || count($sources) === 0 || $target === '') jsonResponse(['success' => false, 'error' => 'Sources and target required']);

    $total = 0;
    $stmt = $conn->prepare("UPDATE ExamPortal_exam_questions SET category = ? WHERE category = ?");
    foreach ($sources as $src) {
        $src = trim($src);
        if ($src === $target) continue;
        $stmt->bind_param("ss", $target, $src);
        $stmt->execute();
        $total += $stmt->affected_rows;
    }
    $stmt->close();

    jsonResponse(['success' => true, 'updated' => $total, 'message' => "Merged into '$target' ($total questions moved)"]);
}

function handleCopyToBank($conn) {
    $examId = intval($_POST['exam_id'] ?? 0);
    if ($examId <= 0) jsonResponse(['success' => false, 'error' => 'Invalid exam ID']);

    // Get exam questions that don't already exist in the bank
    $result = $conn->query("SELECT question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, image_path FROM ExamPortal_exam_questions WHERE exam_id = $examId");

    $dupCheck = $conn->prepare("SELECT COUNT(*) as c FROM ExamPortal_exam_questions WHERE question_text = ? AND exam_id IS NULL");
    $ins = $conn->prepare("INSERT INTO ExamPortal_exam_questions (question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, image_path, exam_id) VALUES (?,?,?,?,?,?,?,?,?,NULL)");

    $copied = 0;
    $skipped = 0;
    while ($row = $result->fetch_assoc()) {
        $dupCheck->bind_param('s', $row['question_text']);
        $dupCheck->execute();
        if ($dupCheck->get_result()->fetch_assoc()['c'] > 0) { $skipped++; continue; }

        $img = $row['image_path'];
        $ins->bind_param("sssssssss", $row['question_text'], $row['option_a'], $row['option_b'], $row['option_c'], $row['option_d'], $row['correct_answer'], $row['category'], $row['difficulty_level'], $img);
        $ins->execute();
        $copied++;
    }
    $dupCheck->close();
    $ins->close();

    jsonResponse(['success' => true, 'copied' => $copied, 'skipped' => $skipped, 'message' => "Copied $copied questions to bank" . ($skipped > 0 ? " ($skipped duplicates skipped)" : "")]);
}
