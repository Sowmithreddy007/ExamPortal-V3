<?php
session_start();
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    header("Location: login.php");
    exit();
}
require_once 'db.php';
require_once 'QuestionMediaHelper.php';
require_once 'csrf.php';

$exam_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$message = "";

// Handle Main Exam Update
if (isset($_POST['update_exam'])) {
    csrf_verify();
    $title = $_POST['title'];
    $duration = intval($_POST['duration']);

    $stmt = $conn->prepare("UPDATE ExamPortal_exams SET title=?, duration_minutes=? WHERE id=?");
    $stmt->bind_param("sii", $title, $duration, $exam_id);
    if ($stmt->execute()) {
        $message = "Exam details updated!";
    }
}

// Handle Question Add
if (isset($_POST['add_question'])) {
    csrf_verify();
    $text = $_POST['q_text'];
    $op_a = $_POST['op_a'];
    $op_b = $_POST['op_b'];
    $op_c = $_POST['op_c'];
    $op_d = $_POST['op_d'];
    $ans = $_POST['correct'];
    $order = intval($_POST['order']);
    $image_path = null;

    if (isset($_FILES['q_image']) && $_FILES['q_image']['error'] === UPLOAD_ERR_OK) {
        $imgDir = __DIR__ . '/uploads/question_images';
        if (!is_dir($imgDir)) {
            mkdir($imgDir, 0755, true);
        }
        $orig = basename($_FILES['q_image']['name']);
        $clean = preg_replace('/[^A-Za-z0-9._-]/', '_', $orig);
        $dest = $imgDir . '/' . time() . '_' . $clean;
        if (move_uploaded_file($_FILES['q_image']['tmp_name'], $dest)) {
            $image_path = 'uploads/question_images/' . basename($dest);
        }
    }

    $stmt = $conn->prepare("INSERT INTO ExamPortal_exam_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_answer, category, sort_order, image_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $emptyCategory = '';
    $stmt->bind_param("isssssssis", $exam_id, $text, $op_a, $op_b, $op_c, $op_d, $ans, $emptyCategory, $order, $image_path);
    $stmt->execute();
    header("Location: edit_exam.php?id=$exam_id&msg=added");
    exit();
}

// Handle Question Delete (POST only — never via GET)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_q'])) {
    csrf_verify();
    $q_id = intval($_POST['delete_q']);
    $stmt = $conn->prepare("DELETE FROM ExamPortal_exam_questions WHERE id=? AND exam_id=?");
    $stmt->bind_param("ii", $q_id, $exam_id);
    $stmt->execute();
    $stmt->close();
    header("Location: edit_exam.php?id=$exam_id&msg=deleted");
    exit();
}

// Handle Reorder/Update Question
if (isset($_POST['update_question'])) {
    csrf_verify();
    $q_id = intval($_POST['q_id']);
    $text = $_POST['q_text'];
    $op_a = $_POST['op_a'];
    $op_b = $_POST['op_b'];
    $op_c = $_POST['op_c'];
    $op_d = $_POST['op_d'];
    $ans = $_POST['correct'];
    $order = intval($_POST['order']);

    $stmt = $conn->prepare("UPDATE ExamPortal_exam_questions SET question_text=?, option_a=?, option_b=?, option_c=?, option_d=?, correct_answer=?, sort_order=? WHERE id=? AND exam_id=?");
    $stmt->bind_param("ssssssiii", $text, $op_a, $op_b, $op_c, $op_d, $ans, $order, $q_id, $exam_id);
    $stmt->execute();
    header("Location: edit_exam.php?id=$exam_id&msg=updated_q");
    exit();
}


// Fetch Exam Data (parameterized)
$stmt = $conn->prepare("SELECT * FROM ExamPortal_exams WHERE id = ?");
$stmt->bind_param("i", $exam_id);
$stmt->execute();
$exam = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$exam)
    die("Exam not found");

// Fetch Questions (parameterized)
$stmt = $conn->prepare("SELECT * FROM ExamPortal_exam_questions WHERE exam_id = ? ORDER BY sort_order ASC, id ASC");
$stmt->bind_param("i", $exam_id);
$stmt->execute();
$questions = $stmt->get_result();
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Exam - ENGINE</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <link rel="stylesheet" href="styles/style.css">
    <style>
        :root {
            --primary: #1e4e8c;
            --bg-body: #f1f5f9;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg-body);
            padding: 40px;
        }

        .container {
            max-width: 1000px;
            margin: 0 auto;
        }

        .card {
            background: white;
            padding: 30px;
            border-radius: 16px;
            margin-bottom: 30px;
            border: 1px solid #e2e8f0;
        }

        h1,
        h2 {
            color: var(--primary);
            margin-bottom: 20px;
        }

        input,
        select,
        textarea {
            padding: 10px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            width: 100%;
            margin-bottom: 10px;
        }

        .btn {
            padding: 10px 20px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
        }

        .q-item {
            background: #f8fafc;
            padding: 20px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            margin-bottom: 15px;
        }

        .row {
            display: flex;
            gap: 15px;
        }

        .col {
            flex: 1;
        }
    </style>
</head>

<body>
    <div class="container">
        <div class="container">
            <a href="exam_studio.php" class="back-link"><i class="ph-bold ph-arrow-left"></i> Back to Exams</a>
            <h1>Edit Exam:
                <?php echo htmlspecialchars($exam['title']); ?>
            </h1>

            <?php if ($message)
                echo "<p style='color:green'>$message</p>"; ?>

            <!-- Exam Details Form -->
            <div class="card">
                <h2>Exam Settings</h2>
                <form method="POST">
                    <?php csrf_field(); ?>
                    <label>Title</label>
                    <input type="text" name="title" value="<?php echo htmlspecialchars($exam['title']); ?>" required>

                    <div class="row">
                        <div class="col">
                            <label>Duration (min)</label>
                            <input type="number" name="duration" value="<?php echo $exam['duration_minutes']; ?>"
                                required>
                        </div>
                    </div>

                    <button type="submit" name="update_exam" class="btn">Save Changes</button>
                    <button type="button" class="btn" style="background:#10b981;color:white;margin-left:8px;" onclick="copyToBank()">
                        <i class="ph-bold ph-database"></i> Copy Questions to Bank
                    </button>
                </form>
            </div>

            <!-- Add Question Form -->
            <div class="card">
                <h2>Add New Question</h2>
                <form method="POST" enctype="multipart/form-data">
                    <?php csrf_field(); ?>
                    <label>Question Text</label>
                    <input type="text" name="q_text" required placeholder="Enter question...">
                    <p style="margin:-4px 0 12px; color:#64748b; font-size:0.85rem;">For image options, paste the Google Drive link directly, or use <code>Option text [[image:https://drive.google.com/...]]</code>.</p>

                    <div class="row">
                        <div class="col"><input type="text" name="op_a" placeholder="Option A text or Google Drive image link" required></div>
                        <div class="col"><input type="text" name="op_b" placeholder="Option B text or Google Drive image link" required></div>
                    </div>
                    <div class="row">
                        <div class="col"><input type="text" name="op_c" placeholder="Option C text or Google Drive image link" required></div>
                        <div class="col"><input type="text" name="op_d" placeholder="Option D text or Google Drive image link" required></div>
                    </div>

                    <div class="form-group">
                        <label>Optional Question Image</label>
                        <input type="file" name="q_image" accept="image/*">
                    </div>

                    <div class="row">
                        <div class="col">
                            <label>Correct Answer</label>
                            <select name="correct">
                                <option value="a">Option A</option>
                                <option value="b">Option B</option>
                                <option value="c">Option C</option>
                                <option value="d">Option D</option>
                            </select>
                        </div>
                        <div class="col">
                            <label>Sort Order</label>
                            <input type="number" name="order" value="0">
                        </div>
                    </div>
                    <button type="submit" name="add_question" class="btn">Add Question</button>
                </form>
            </div>

            <!-- Question List (Editable) -->
            <div class="card">
                <h2>Questions (
                    <?php echo $questions->num_rows; ?>)
                </h2>
                <?php while ($q = $questions->fetch_assoc()): ?>
                    <div class="q-item">
                        <form method="POST">
                            <?php csrf_field(); ?>
                            <input type="hidden" name="q_id" value="<?php echo $q['id']; ?>">
                            <div class="row" style="align-items: center;">
                                <div class="col" style="flex: 0 0 60px;">
                                    <label style="font-size:0.8rem">Order</label>
                                    <input type="number" name="order" value="<?php echo $q['sort_order']; ?>">
                                </div>
                                <div class="col" style="flex: 3;">
                                    <label style="font-size:0.8rem">Question</label>
                                    <input type="text" name="q_text"
                                        value="<?php echo htmlspecialchars($q['question_text']); ?>">
                                    <?php if (!empty($q['image_path'])):
                                        $rawImagePath = trim((string) $q['image_path']);
                                        $imageSrc = $rawImagePath;
                                        if (!preg_match('/^https?:\/\//i', $rawImagePath) && strpos($rawImagePath, '/') !== 0) {
                                            $imageSrc = '/' . $rawImagePath;
                                        }
                                        ?>
                                        <div style="margin-top: 8px;">
                                            <img src="<?php echo htmlspecialchars($imageSrc); ?>" alt="Related image" loading="lazy" onerror="this.style.display='none';" style="max-width: 160px; max-height: 120px; border:1px solid #e2e8f0; border-radius:6px;" />
                                        </div>
                                    <?php endif; ?>

                                    <div class="row">
                                        <div class="col">
                                            <label style="font-size:0.8rem">Option A</label>
                                            <input type="text" name="op_a" value="<?php echo htmlspecialchars($q['option_a']); ?>">
                                            <?php $optionAContent = QuestionMediaHelper::parseOptionContent($q['option_a']); ?>
                                            <?php if (!empty($optionAContent['image'])): ?>
                                                <img src="<?php echo htmlspecialchars($optionAContent['image']); ?>" alt="Option A preview" loading="lazy" onerror="this.style.display='none';" style="max-width: 120px; max-height: 90px; border:1px solid #e2e8f0; border-radius:6px;" />
                                            <?php endif; ?>
                                        </div>
                                        <div class="col">
                                            <label style="font-size:0.8rem">Option B</label>
                                            <input type="text" name="op_b" value="<?php echo htmlspecialchars($q['option_b']); ?>">
                                            <?php $optionBContent = QuestionMediaHelper::parseOptionContent($q['option_b']); ?>
                                            <?php if (!empty($optionBContent['image'])): ?>
                                                <img src="<?php echo htmlspecialchars($optionBContent['image']); ?>" alt="Option B preview" loading="lazy" onerror="this.style.display='none';" style="max-width: 120px; max-height: 90px; border:1px solid #e2e8f0; border-radius:6px;" />
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col">
                                            <label style="font-size:0.8rem">Option C</label>
                                            <input type="text" name="op_c" value="<?php echo htmlspecialchars($q['option_c']); ?>">
                                            <?php $optionCContent = QuestionMediaHelper::parseOptionContent($q['option_c']); ?>
                                            <?php if (!empty($optionCContent['image'])): ?>
                                                <img src="<?php echo htmlspecialchars($optionCContent['image']); ?>" alt="Option C preview" loading="lazy" onerror="this.style.display='none';" style="max-width: 120px; max-height: 90px; border:1px solid #e2e8f0; border-radius:6px;" />
                                            <?php endif; ?>
                                        </div>
                                        <div class="col">
                                            <label style="font-size:0.8rem">Option D</label>
                                            <input type="text" name="op_d" value="<?php echo htmlspecialchars($q['option_d']); ?>">
                                            <?php $optionDContent = QuestionMediaHelper::parseOptionContent($q['option_d']); ?>
                                            <?php if (!empty($optionDContent['image'])): ?>
                                                <img src="<?php echo htmlspecialchars($optionDContent['image']); ?>" alt="Option D preview" loading="lazy" onerror="this.style.display='none';" style="max-width: 120px; max-height: 90px; border:1px solid #e2e8f0; border-radius:6px;" />
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col" style="flex: 1;">
                                    <label style="font-size:0.8rem">Correct</label>
                                    <select name="correct">
                                        <option value="a" <?php if ($q['correct_answer'] == 'a')
                                            echo 'selected'; ?>>A</option>
                                        <option value="b" <?php if ($q['correct_answer'] == 'b')
                                            echo 'selected'; ?>>B</option>
                                        <option value="c" <?php if ($q['correct_answer'] == 'c')
                                            echo 'selected'; ?>>C</option>
                                        <option value="d" <?php if ($q['correct_answer'] == 'd')
                                            echo 'selected'; ?>>D</option>
                                    </select>
                                </div>
                                <div class="col" style="flex: 0 0 150px; text-align: right;">
                                    <button type="submit" name="update_question" class="btn"
                                        style="padding: 8px;">Update</button>
                                    </div>
                                </div>
                            </form>
                            <form method="POST" style="display:inline; margin-left:10px;"
                                onsubmit="return confirm('Delete this question?');">
                                <?php csrf_field(); ?>
                                <input type="hidden" name="delete_q" value="<?php echo $q['id']; ?>">
                                <button type="submit" style="color:red; background:none; border:none; cursor:pointer; font-weight:600;">Delete</button>
                            </form>
                                </div>
                            </div>
                        </form>
                    </div>
                <?php endwhile; ?>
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
<script>
async function copyToBank() {
    if (!confirm('Copy all questions from this exam to the Question Bank? (Duplicates will be skipped)')) return;
    const fd = new FormData();
    fd.append('action', 'copy_to_bank');
    fd.append('csrf_token', '<?php echo htmlspecialchars(csrf_token()); ?>');
    fd.append('exam_id', '<?php echo $exam_id; ?>');
    try {
        const r = await fetch('api/question_bank.php', {method:'POST', body:fd});
        const data = await r.json();
        alert(data.success ? '✅ ' + data.message : '❌ ' + (data.error || 'Failed'));
    } catch(e) { alert('Error: ' + e.message); }
}
</script>
</body>

</html>
