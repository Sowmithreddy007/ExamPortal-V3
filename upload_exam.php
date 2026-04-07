<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'trainer') {
    header("Location: login.php");
    exit();
}
require_once 'db.php';

// CSV template download endpoint
if (isset($_GET['download_template'])) {
    header('Content-Type: text/plain; charset=UTF-8');
    header('Content-Disposition: attachment; filename="exam_upload_template.gift"');
    echo "// GIFT template with optional Google Drive image links\n";
    echo "// Image syntax: [[image:https://drive.google.com/...]]\n\n";
    echo "::Q1:: What is 2+2? {~3 =4 ~5 ~6} #difficulty: Easy\n\n";
    echo "::Q2:: Identify the icon? [[image:https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUvWxYz/view?usp=sharing]] {=Star ~Heart ~Circle ~Square} #difficulty: Medium\n";
    exit;
}

// Ensure question image column exists
$colCheck = $conn->query("SHOW COLUMNS FROM ExamPortal_exam_questions LIKE 'image_path'");
if ($colCheck && $colCheck->num_rows == 0) {
    $conn->query("ALTER TABLE ExamPortal_exam_questions ADD COLUMN image_path VARCHAR(255) DEFAULT NULL");
}
$difficultyColCheck = $conn->query("SHOW COLUMNS FROM ExamPortal_exam_questions LIKE 'difficulty_level'");
if ($difficultyColCheck && $difficultyColCheck->num_rows == 0) {
    $conn->query("ALTER TABLE ExamPortal_exam_questions ADD COLUMN difficulty_level VARCHAR(20) DEFAULT 'Medium'");
}

$message = "";
$messageType = "";

function normalizeImageSpec($imageSpec)
{
    $imageSpec = html_entity_decode(trim((string) $imageSpec), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim($imageSpec, " \t\n\r\0\x0B\"'");
}

function downloadRemoteImageFromUrl($imgSpec, $uploadDir)
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 15,
            'follow_location' => 1,
            'max_redirects' => 5,
            'header' => "User-Agent: Mozilla/5.0\r\nAccept: image/*,*/*;q=0.8\r\n"
        ],
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false
        ]
    ]);

    $imgContents = @file_get_contents($imgSpec, false, $context);
    $responseHeaders = $http_response_header ?? [];

    if ($imgContents === false || $imgContents === '') {
        return null;
    }

    $contentType = '';
    foreach ($responseHeaders as $headerLine) {
        if (stripos($headerLine, 'Content-Type:') === 0) {
            $contentType = trim(substr($headerLine, strlen('Content-Type:')));
            break;
        }
    }

    $imageMeta = @getimagesizefromstring($imgContents);
    $isImageFromHeader = stripos($contentType, 'image/') === 0;
    $isImageFromBody = $imageMeta !== false;

    if (!$isImageFromHeader && !$isImageFromBody) {
        return null;
    }

    $ext = 'jpg';
    if ($isImageFromBody && isset($imageMeta[2])) {
        $derivedExt = image_type_to_extension($imageMeta[2], false);
        if (!empty($derivedExt)) {
            $ext = $derivedExt;
        }
    } elseif (preg_match('/^image\/([a-z0-9.+-]+)/i', $contentType, $matches)) {
        $mimeExt = strtolower($matches[1]);
        if ($mimeExt === 'jpeg') {
            $mimeExt = 'jpg';
        } elseif ($mimeExt === 'svg+xml') {
            $mimeExt = 'svg';
        }
        $ext = preg_replace('/[^a-z0-9]/', '', $mimeExt) ?: 'jpg';
    }

    $imageFilename = 'remote_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
    $dest = $uploadDir . '/' . $imageFilename;
    if (file_put_contents($dest, $imgContents) === false) {
        return null;
    }

    return 'uploads/question_images/' . $imageFilename;
}

function extractGoogleDriveFileId($url)
{
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }

    if (preg_match('~/(?:file/d|thumbnail)\s*/\s*([a-zA-Z0-9_-]{10,})~x', $url, $matches)) {
        return $matches[1];
    }

    $parts = parse_url($url);
    if (!is_array($parts)) {
        return null;
    }

    $query = [];
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $query);
    }

    if (!empty($query['id']) && preg_match('/^[a-zA-Z0-9_-]{10,}$/', $query['id'])) {
        return $query['id'];
    }

    return null;
}

function convertGoogleDriveToDirectImageUrl($url)
{
    $url = trim((string) $url);
    if ($url === '' || !preg_match('/drive\.google\.com|docs\.google\.com/i', $url)) {
        return null;
    }

    $fileId = extractGoogleDriveFileId($url);
    if ($fileId === null) {
        return null;
    }

    return 'https://drive.google.com/uc?export=view&id=' . rawurlencode($fileId);
}

function parseGiftChoices($choiceSpec)
{
    $choiceSpec = trim((string) $choiceSpec);
    $len = strlen($choiceSpec);
    $choices = [];
    $currentMarker = null;
    $buffer = '';
    $escaped = false;
    $inHtmlTag = false;
    $htmlQuote = null;

    for ($i = 0; $i < $len; $i++) {
        $ch = $choiceSpec[$i];

        if ($escaped) {
            $buffer .= $ch;
            $escaped = false;
            continue;
        }

        if ($ch === '\\') {
            $escaped = true;
            $buffer .= $ch;
            continue;
        }

        if ($inHtmlTag) {
            if (($ch === '"' || $ch === "'")) {
                if ($htmlQuote === $ch) {
                    $htmlQuote = null;
                } elseif ($htmlQuote === null) {
                    $htmlQuote = $ch;
                }
            } elseif ($ch === '>' && $htmlQuote === null) {
                $inHtmlTag = false;
            }
        } elseif ($ch === '<') {
            $inHtmlTag = true;
        }

        $prevChar = $i > 0 ? $choiceSpec[$i - 1] : '';
        $isChoiceMarker = ($ch === '=' || $ch === '~')
            && !$inHtmlTag
            && ($i === 0 || preg_match('/\s/', $prevChar));

        if ($isChoiceMarker) {
            if ($currentMarker !== null) {
                $text = trim($buffer);
                if ($text !== '') {
                    $text = preg_replace('/#.*$/s', '', $text);
                    $choices[] = [
                        'text' => trim($text),
                        'is_correct' => ($currentMarker === '=')
                    ];
                }
            }
            $currentMarker = $ch;
            $buffer = '';
            continue;
        }

        $buffer .= $ch;
    }

    if ($currentMarker !== null) {
        $text = trim($buffer);
        if ($text !== '') {
            $text = preg_replace('/#.*$/s', '', $text);
            $choices[] = [
                'text' => trim($text),
                'is_correct' => ($currentMarker === '=')
            ];
        }
    }

    return $choices;
}

function parseGiftQuestions($filePath, $defaultCategory, $uploadedImages, $uploadDir)
{
    $content = @file_get_contents($filePath);
    if (!is_string($content) || trim($content) === '') {
        return [];
    }

    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
    $content = str_replace(["\r\n", "\r"], "\n", $content);
    $blocks = preg_split("/\n\s*\n/", $content);
    $questions = [];

    foreach ($blocks as $block) {
        $block = trim((string) $block);
        if ($block === '' || strpos($block, '//') === 0 || stripos($block, '$CATEGORY:') === 0) {
            continue;
        }

        if (preg_match('/^::[^:]+::\s*(.*)$/s', $block, $mTitle)) {
            $block = trim($mTitle[1]);
        }

        if (!preg_match('/^(.*)\{(.*)\}(.*)$/s', $block, $m)) {
            continue;
        }

        $questionText = trim($m[1]);
        $choiceSpec = trim($m[2]);
        $tailSpec = trim($m[3]);
        $category = $defaultCategory;
        $difficulty = 'Medium';
        if (preg_match('/#\s*difficulty\s*:\s*([^\n#]+)/i', $tailSpec, $diffMatch)) {
            $diff = strtolower(trim($diffMatch[1]));
            $difficulty = ($diff === 'easy' || $diff === 'medium' || $diff === 'hard') ? ucfirst($diff) : 'Medium';
        } elseif (preg_match('/#\s*category\s*:\s*([^\n#]+)/i', $tailSpec, $catMatch)) {
            // Backward compatibility for old files that still use #category.
            $cat = strtolower(trim($catMatch[1]));
            $difficulty = ($cat === 'easy' || $cat === 'medium' || $cat === 'hard') ? ucfirst($cat) : 'Medium';
        }

        $imgSpec = '';
        if (preg_match('/\[\[\s*image\s*:\s*(https?:\/\/[^\]\s]+)[^\]]*\]\]/i', $questionText, $imgMatch)) {
            $imgSpec = trim($imgMatch[1]);
        }

        $questionText = trim(preg_replace('/\[\[\s*image\s*:\s*[^\]]+\s*\]\]/i', '', $questionText));
        if ($questionText === '') {
            continue;
        }

        $choices = parseGiftChoices($choiceSpec);
        if (count($choices) < 2) {
            continue;
        }

        $options = [];
        $correctIndex = null;
        foreach ($choices as $choice) {
            if (count($options) >= 4) {
                break;
            }
            $options[] = trim(str_replace(['\\~', '\\=', '\\{', '\\}', '\\#', '\\:'], ['~', '=', '{', '}', '#', ':'], $choice['text']));
            if ($choice['is_correct']) {
                $correctIndex = count($options) - 1;
            }
        }

        if ($correctIndex === null) {
            continue;
        }

        while (count($options) < 4) {
            $options[] = '';
        }

        $imagePath = null;
        $imgSpec = normalizeImageSpec($imgSpec);
        if ($imgSpec !== '') {
            $directDriveUrl = convertGoogleDriveToDirectImageUrl($imgSpec);
            if ($directDriveUrl !== null) {
                $imgSpec = $directDriveUrl;
            }

            if (preg_match('/^https?:\/\//i', $imgSpec)) {
                $imagePath = downloadRemoteImageFromUrl($imgSpec, $uploadDir);
                if ($imagePath === null) {
                    $imagePath = $imgSpec;
                }
            } elseif (isset($uploadedImages[$imgSpec])) {
                $imagePath = $uploadedImages[$imgSpec];
            }
        }

        $answers = ['a', 'b', 'c', 'd'];
        $questions[] = [
            'question' => $questionText,
            'options' => $options,
            'answer' => $answers[$correctIndex] ?? 'a',
            'category' => $category,
            'difficulty' => $difficulty,
            'image_path' => $imagePath
        ];
    }

    return $questions;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $title = $_POST['title'] ?? '';
    $duration = intval($_POST['duration'] ?? 20);
    $category_tag = $_POST['category_tag'] ?? 'Technical';

    if (empty($title)) {
        $message = "Exam title is required.";
        $messageType = "error";
    } elseif (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == 0) {
        // Prepare image uploads map
        $uploadedImages = [];
        $uploadDir = __DIR__ . '/uploads/question_images';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        if (isset($_FILES['image_files']) && is_array($_FILES['image_files']['tmp_name'])) {
            foreach ($_FILES['image_files']['tmp_name'] as $index => $tmpName) {
                if ($_FILES['image_files']['error'][$index] !== UPLOAD_ERR_OK || empty($tmpName)) {
                    continue;
                }

                $origName = basename($_FILES['image_files']['name'][$index]);
                $cleanName = preg_replace('/[^A-Za-z0-9._-]/', '_', $origName);
                $targetName = time() . '_' . $index . '_' . $cleanName;
                $targetPath = $uploadDir . '/' . $targetName;

                if (move_uploaded_file($tmpName, $targetPath)) {
                    $uploadedImages[$origName] = 'uploads/question_images/' . $targetName;
                    $uploadedImages[$cleanName] = 'uploads/question_images/' . $targetName;
                }
            }
        }

        $file = $_FILES['csv_file']['tmp_name'];
        $giftQuestions = parseGiftQuestions($file, $category_tag, $uploadedImages, $uploadDir);

        if (!empty($giftQuestions)) {
            // Create Exam Entry
            $stmt = $conn->prepare("INSERT INTO ExamPortal_exams (title, duration_minutes, created_by) VALUES (?, ?, ?)");
            $trainer_id = $_SESSION['user_id'] ?? 1; // Fallback to 1 if not set
            $stmt->bind_param("sii", $title, $duration, $trainer_id);

            if ($stmt->execute()) {
                $exam_id = $conn->insert_id;
                $stmt->close();

                $success_count = 0;
                $sql_q = "INSERT INTO ExamPortal_exam_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, image_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt_q = $conn->prepare($sql_q);

                foreach ($giftQuestions as $q) {
                    $q_text = $q['question'];
                    $opt_a = $q['options'][0] ?? '';
                    $opt_b = $q['options'][1] ?? '';
                    $opt_c = $q['options'][2] ?? '';
                    $opt_d = $q['options'][3] ?? '';
                    $ans = strtolower($q['answer'] ?? 'a');
                    $cat = $q['category'] ?? $category_tag;
                    $difficulty = $q['difficulty'] ?? 'Medium';
                    $image_path = $q['image_path'] ?? null;

                    if (!in_array($ans, ['a', 'b', 'c', 'd'], true)) {
                        continue;
                    }

                    $stmt_q->bind_param("isssssssss", $exam_id, $q_text, $opt_a, $opt_b, $opt_c, $opt_d, $ans, $cat, $difficulty, $image_path);
                    if ($stmt_q->execute()) {
                        $success_count++;
                    }
                }

                $stmt_q->close();
                $message = "Exam '$title' created successfully with $success_count questions!";
                $messageType = "success";
            } else {
                $message = "Error creating exam: " . $conn->error;
                $messageType = "error";
            }
        } else {
            $message = "Could not parse any valid GIFT questions from the uploaded file.";
            $messageType = "error";
        }
    } else {
        $message = "Please upload a valid GIFT file.";
        $messageType = "error";
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Exam - ENGINE</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <link rel="stylesheet" href="styles/style.css">
    <style>
        :root {
            --primary: #1e4e8c;
            --primary-light: #eff6ff;
            --success: #10b981;
            --danger: #e11d48;
            --text-main: #0f172a;
            --bg-body: #f1f5f9;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg-body);
            color: var(--text-main);
            display: flex;
            min-height: 100vh;
        }

        .sidebar {
            width: 260px;
            background: white;
            padding: 30px 20px;
            border-right: 1px solid #e2e8f0;
        }

        .sidebar ul {
            list-style: none;
            padding: 0;
        }

        .sidebar li a {
            display: block;
            padding: 12px;
            color: #64748b;
            text-decoration: none;
            font-weight: 600;
            border-radius: 8px;
            margin-bottom: 5px;
        }

        .sidebar li a:hover {
            background: var(--primary-light);
            color: var(--primary);
        }

        .main {
            flex: 1;
            padding: 40px;
        }

        .header {
            margin-bottom: 30px;
        }

        .header h1 {
            color: var(--primary);
            font-size: 2rem;
            font-weight: 800;
        }

        .card {
            background: white;
            padding: 40px;
            border-radius: 20px;
            border: 1px solid #e2e8f0;
            max-width: 800px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .form-control {
            width: 100%;
            padding: 12px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 1rem;
        }

        .form-control:focus {
            border-color: var(--primary);
            outline: none;
        }

        .btn {
            background: var(--primary);
            color: white;
            border: none;
            padding: 14px 28px;
            border-radius: 50px;
            font-weight: 700;
            cursor: pointer;
            font-size: 1rem;
            transition: 0.3s;
        }

        .btn:hover {
            background: #163a69;
            transform: translateY(-2px);
        }

        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 500;
        }

        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .csv-guide {
            background: var(--primary-light);
            padding: 20px;
            border-radius: 12px;
            margin-top: 30px;
            font-size: 0.9rem;
        }

        .csv-guide code {
            background: rgba(255, 255, 255, 0.7);
            padding: 2px 6px;
            border-radius: 4px;
            font-family: monospace;
        }
    </style>
</head>

<body>
    <div class="sidebar">
        <h3 style="color:var(--text-main); margin-bottom:20px;">TRAINER</h3>
        <ul>
            <ul>
                <li><a href="trainer_dashboard.php"><i class="ph-bold ph-arrow-left"></i> Back to Dashboard</a></li>
            </ul>
        </ul>
    </div>

    <div class="main">
        <div class="header">
            <h1>Create New Exam 📤</h1>
            <p>Upload a GIFT file to bulk import questions.</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $messageType; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <div style="margin-bottom:16px; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
                <h2 style="margin:0;">Create Exam</h2>
                <div style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="sample_question_upload.gift" class="btn" style="background:#10B981; margin:0;" download>
                        <i class="ph-bold ph-download-simple"></i> Download Static Template
                    </a>
                    <a href="upload_exam.php?download_template=1" class="btn" style="background:#0486d5; margin:0;" download>
                        <i class="ph-bold ph-cloud-arrow-down"></i> Download Generated Template
                    </a>
                </div>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label>Exam Title</label>
                    <input type="text" name="title" class="form-control" required
                        placeholder="e.g. Advanced Java Certification">
                </div>

                <div class="form-group">
                    <label>Duration (Minutes)</label>
                    <input type="number" name="duration" class="form-control" value="20" min="5" max="180">
                </div>

                <div class="form-group">
                    <label>Default Category</label>
                    <select name="category_tag" class="form-control" required>
                        <option value="Technical">Technical</option>
                        <option value="Aptitude">Aptitude</option>
                        <option value="Verbal">Verbal</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Upload GIFT File</label>
                    <input type="file" name="csv_file" class="form-control" accept=".gift,.txt,.quiz" required
                        style="padding: 10px;">
                    <small style="color: #64748b; margin-top: 5px; display: block;">Allowed: .gift, .txt, .quiz</small>
                </div>

                <div class="form-group">
                    <label>Upload Optional Question Images</label>
                    <input type="file" name="image_files[]" class="form-control" accept="image/*" multiple
                        style="padding: 10px;">
                    <small style="color: #64748b; margin-top: 5px; display: block;">Optional local images are still supported, but preferred image links in GIFT are Google Drive links.</small>
                </div>

                <button type="submit" class="btn">Create Exam & Import Questions</button>
            </form>

            <div class="csv-guide">
                <strong>📝 GIFT Format Guide:</strong><br>
                Use GIFT blocks with one correct option prefixed by <code>=</code> and wrong options prefixed by <code>~</code>.<br><br>
                <code>::Question Title:: Question text [[image:GOOGLE_DRIVE_LINK]] {=Correct ~Option2 ~Option3 ~Option4} #difficulty: Medium</code>
                <br><br>
                <em>Sample without image:</em><br>
                <code>::Q1:: What is 2+2? {~3 =4 ~5 ~6} #difficulty: Easy</code><br>
                <em>Sample with Google Drive image:</em><br>
                <code>::Q2:: Identify the object? [[image:https://drive.google.com/file/d/FILE_ID/view?usp=sharing]] {=Car ~Bike ~Boat ~Plane} #difficulty: Medium</code><br>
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
