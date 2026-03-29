<?php
session_start();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'trainer') {
    header("Location: login.php");
    exit();
}
require_once 'db.php';

// CSV template download endpoint
if (isset($_GET['download_template'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="exam_upload_template.csv"');
    echo "s.no,Question Text,Image File,Option A,Option B,Option C,Option D,Correct Option,Difficulty Level\n";
    echo "1,What is 2+2?,,3,4,5,6,b,Easy\n";
    echo "2,Identify the icon?,star.png,Star,Heart,Circle,Square,a,Medium\n";
    exit;
}

// Ensure question image column exists
$colCheck = $conn->query("SHOW COLUMNS FROM ExamPortal_exam_questions LIKE 'image_path'");
if ($colCheck && $colCheck->num_rows == 0) {
    $conn->query("ALTER TABLE ExamPortal_exam_questions ADD COLUMN image_path VARCHAR(255) DEFAULT NULL");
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

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $title = $_POST['title'] ?? '';
    $duration = intval($_POST['duration'] ?? 20);
    $category_tag = $_POST['category_tag'] ?? 'General';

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
        $handle = fopen($file, "r");

        if ($handle) {
            // Create Exam Entry
            $stmt = $conn->prepare("INSERT INTO ExamPortal_exams (title, duration_minutes, created_by) VALUES (?, ?, ?)");
            $trainer_id = $_SESSION['user_id'] ?? 1; // Fallback to 1 if not set
            $stmt->bind_param("sii", $title, $duration, $trainer_id);

            if ($stmt->execute()) {
                $exam_id = $conn->insert_id;
                $stmt->close();

                // Parse CSV
                // Format: s.no, Question Text, Image File, Option A, Option B, Option C, Option D, Correct Option, Difficulty Level
                $row_count = 0;
                $success_count = 0;

                $sql_q = "INSERT INTO ExamPortal_exam_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_answer, category, image_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt_q = $conn->prepare($sql_q);

                while (($data = fgetcsv($handle, 1000, ",", "\"", "\\")) !== FALSE) {
                    $row_count++;

                    // Skip empty rows
                    if (empty(array_filter($data)))
                        continue;

                    // Remove BOM from first column for first row
                    if ($row_count === 1) {
                        $data[0] = preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $data[0]);
                    }

                    // Check for header row
                    if ($row_count === 1 && stripos(trim($data[1] ?? ''), 'Question Text') !== false) {
                        continue;
                    }

                    if (count($data) < 8)
                        continue;

                    $q_text = trim($data[1] ?? '');
                    $imgSpec = normalizeImageSpec($data[2] ?? '');
                    $opt_a = trim($data[3] ?? '');
                    $opt_b = trim($data[4] ?? '');
                    $opt_c = trim($data[5] ?? '');
                    $opt_d = trim($data[6] ?? '');
                    $ans = strtolower(trim($data[7] ?? ''));
                    $cat = isset($data[8]) && $data[8] !== '' ? trim($data[8]) : $category_tag;
                    $image_path = null;

                    if (!empty($imgSpec)) {
                        if (preg_match('/^https?:\/\//i', $imgSpec)) {
                            $image_path = downloadRemoteImageFromUrl($imgSpec, $uploadDir);
                            if ($image_path === null) {
                                // Keep direct URL if downloadable storage fails but URL is still valid.
                                $image_path = $imgSpec;
                            }
                        } elseif (isset($uploadedImages[$imgSpec])) {
                            $image_path = $uploadedImages[$imgSpec];
                        } elseif (file_exists($uploadDir . '/' . $imgSpec)) {
                            $image_path = 'uploads/question_images/' . basename($imgSpec);
                        }
                    }

                    if (!in_array($ans, ['a', 'b', 'c', 'd']))
                        continue;

                    $stmt_q->bind_param("issssssss", $exam_id, $q_text, $opt_a, $opt_b, $opt_c, $opt_d, $ans, $cat, $image_path);
                    if ($stmt_q->execute()) {
                        $success_count++;
                    }
                }

                fclose($handle);
                $stmt_q->close();

                $message = "Exam '$title' created successfully with $success_count questions!";
                $messageType = "success";
            } else {
                $message = "Error creating exam: " . $conn->error;
                $messageType = "error";
            }
        } else {
            $message = "Could not open file.";
            $messageType = "error";
        }
    } else {
        $message = "Please upload a valid CSV file.";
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
            <p>Upload a CSV file to bulk import questions.</p>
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
                    <a href="sample_question_upload.csv" class="btn" style="background:#10B981; margin:0;" download>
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
                    <label>Default Category (Tag)</label>
                    <input type="text" name="category_tag" class="form-control" placeholder="e.g. Technical">
                </div>

                <div class="form-group">
                    <label>Upload CSV File</label>
                    <input type="file" name="csv_file" class="form-control" accept=".csv" required
                        style="padding: 10px;">
                    <small style="color: #64748b; margin-top: 5px; display: block;">Only .csv files allowed.</small>
                </div>

                <div class="form-group">
                    <label>Upload Optional Question Images</label>
                    <input type="file" name="image_files[]" class="form-control" accept="image/*" multiple
                        style="padding: 10px;">
                    <small style="color: #64748b; margin-top: 5px; display: block;">If you have images for questions, upload all here and refer to filenames in CSV.</small>
                </div>

                <button type="submit" class="btn">Create Exam & Import Questions</button>
            </form>

            <div class="csv-guide">
                <strong>📝 CSV Format Guide:</strong><br>
                Your CSV file should have the following columns in order (no header required, or use 'Question Text' as
                first header):<br><br>
                <code>s.no, Question Text, Image File, Option A, Option B, Option C, Option D, Correct Option, Difficulty Level</code>
                <br><br>
                <em>Sample row without image:</em><br>
                <code>1, What is 2+2?, , 3, 4, 5, 6, b, Easy</code><br>
                <em>Sample row with image:</em><br>
                <code>2, Identify the object in the picture?, car-01.png, Car, Bike, Boat, Plane, a, Medium</code><br>
                <br>
                <em>Or, use an image URL in the 3rd column to auto-download:</em><br>
                <code>3, What is this landmark?, https://example.com/eiffel.jpg, Eiffel Tower, Statue of Liberty, Big Ben, Colosseum, a, Hard</code>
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
