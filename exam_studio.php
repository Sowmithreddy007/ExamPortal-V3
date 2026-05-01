<?php
session_start();
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    header("Location: login.php");
    exit();
}
require_once 'db.php';
require_once 'controllers/ExamStudioController.php';

$controller = new ExamStudioController($conn);
$message = "";
$messageType = "";

if (isset($_GET['download_question_template'])) {
    header('Content-Type: text/plain; charset=UTF-8');
    header('Content-Disposition: attachment; filename="question_upload_template.gift"');
    echo "// GIFT template - Upload this file alone, or inside a .zip with your images!\n";
    echo "// \n";
    echo "// Option A: Simple Text Questions\n";
    echo "::Q1:: What is 2+2? {~3 =4 ~5 ~6} #difficulty: Easy\n\n";
    echo "// Option B: Multiple Topics and Sub-Topics (For Paper Generator)\n";
    echo "// Use the #category tag to dynamically group questions in the Paper Generator.\n";
    echo "::Q2:: Who was the first President? {~Lincoln =Washington ~Adams ~Jefferson} #difficulty: Medium #category: History - American\n\n";
    echo "// Option C: Local ZIP Images\n";
    echo "// Put this .gift file and your 'diagram.png' in a folder and ZIP them together.\n";
    echo "::Q3:: Identify the object in this picture? [[image:diagram.png]] {=Tree ~Bike ~Boat ~Plane} #difficulty: Medium\n\n";
    echo "// Option D: Google Drive Links\n";
    echo "::Q4:: Identify the object? [[image:https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUvWxYz/view?usp=sharing]] {=Car ~Bike ~Boat ~Plane} #difficulty: Hard\n";
    exit();
}

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            /* 
            Legacy 'create_exam' case removed. 
            Exam creation is now handled asynchronously via api/create_exam_atomic.php 
            to ensure strict atomic validation.
            */

            case 'delete':
                $controller->deleteExam($_POST['id']);
                $message = "Exam deleted.";
                $messageType = "success";
                break;

            case 'toggle':
                $controller->toggleExamStatus($_POST['id'], $_POST['status']);
                $message = "Exam status updated.";
                $messageType = "success";
                break;

            case 'clone':
                $srcId = intval($_POST['id']);
                $srcExam = $conn->query("SELECT title, duration_minutes FROM ExamPortal_exams WHERE id = $srcId")->fetch_assoc();
                if ($srcExam) {
                    $cloneTitle = 'Copy of ' . $srcExam['title'];
                    $dur = $srcExam['duration_minutes'];
                    $stmt = $conn->prepare("INSERT INTO ExamPortal_exams (title, duration_minutes, is_active) VALUES (?, ?, 0)");
                    $stmt->bind_param("si", $cloneTitle, $dur);
                    $stmt->execute();
                    $newId = $conn->insert_id;
                    $stmt->close();
                    $conn->query("INSERT INTO ExamPortal_exam_questions (exam_id, question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, image_path, sort_order) SELECT $newId, question_text, option_a, option_b, option_c, option_d, correct_answer, category, difficulty_level, image_path, sort_order FROM ExamPortal_exam_questions WHERE exam_id = $srcId");
                    $message = "Exam cloned as '$cloneTitle'";
                    $messageType = "success";
                }
                break;
        }
    }
}

// Fetch Params
$view = $_GET['view'] ?? 'list'; // 'list' or 'create'
$exams = $controller->getAllExams();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Studio - ENGINE</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="styles/style.css">
    <!-- PapaParse removed from client side logic as we are doing server side now, 
         but keeping it optional if we want to preview small files? 
         Actually, let's stick to server side for robust 2000+ support. -->
    <style>
        :root {
            --primary: #1e4e8c;
            --primary-light: #eff6ff;
            --success: #10b981;
            --danger: #e11d48;
            --warning: #f59e0b;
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

        .sidebar li a:hover,
        .sidebar li a.active {
            background: var(--primary-light);
            color: var(--primary);
        }

        .main {
            flex: 1;
            padding: 40px;
            overflow-y: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .header h1 {
            color: var(--primary);
            font-size: 2rem;
            font-weight: 800;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Buttons */
        .btn {
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.9rem;
            border: none;
            cursor: pointer;
            transition: 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .btn-primary {
            background: var(--primary);
            color: white;
        }

        .btn-secondary {
            background: white;
            border: 1px solid #cbd5e1;
            color: #475569;
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        .btn-warning {
            background: var(--warning);
            color: white;
        }

        .btn:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }

        /* LIST VIEW */
        .table-container {
            background: white;
            border-radius: 20px;
            border: 1px solid #e2e8f0;
            overflow: hidden;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 15px 20px;
            text-align: left;
            border-bottom: 1px solid #f1f5f9;
        }

        th {
            background: #f8fafc;
            font-weight: 700;
            color: #475569;
            font-size: 0.85rem;
            text-transform: uppercase;
        }

        .badge {
            padding: 4px 10px;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 700;
        }

        .badge-active {
            background: #d1fae5;
            color: #065f46;
        }

        .badge-inactive {
            background: #f1f5f9;
            color: #64748b;
        }

        /* WIZARD VIEW */
        .wizard-container {
            background: white;
            border-radius: 20px;
            padding: 30px;
            max-width: 900px;
            margin: 0 auto;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }

        .stepper {
            display: flex;
            justify-content: space-between;
            margin-bottom: 40px;
            position: relative;
        }

        .stepper::before {
            content: '';
            position: absolute;
            top: 15px;
            left: 0;
            right: 0;
            height: 2px;
            background: #e2e8f0;
            z-index: 1;
        }

        .step {
            position: relative;
            z-index: 2;
            background: white;
            padding: 0 10px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 5px;
            cursor: default;
        }

        .step-circle {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #e2e8f0;
            color: #64748b;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            transition: 0.3s;
        }

        .step.active .step-circle {
            background: var(--primary);
            color: white;
        }

        .step.completed .step-circle {
            background: var(--success);
            color: white;
        }

        .step-label {
            font-size: 0.85rem;
            font-weight: 600;
            color: #64748b;
        }

        .step.active .step-label {
            color: var(--primary);
        }

        .form-group {
            margin-bottom: 20px;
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

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        /* Step 2: Question Studio */
        .studio-options {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
        }

        .studio-card {
            flex: 1;
            padding: 20px;
            border: 2px dashed #cbd5e1;
            border-radius: 12px;
            text-align: center;
            cursor: pointer;
            transition: 0.2s;
        }

        .studio-card:hover {
            border-color: var(--primary);
            background: var(--primary-light);
        }

        .studio-card.selected {
            border-color: var(--primary);
            background: var(--primary-light);
            ring: 2px solid var(--primary);
        }

        .question-list {
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            margin-top: 20px;
        }

        .q-item {
            padding: 15px;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .q-item:last-child {
            border-bottom: none;
        }

        .q-text {
            font-weight: 500;
            font-size: 0.95rem;
        }

        .q-meta {
            font-size: 0.8rem;
            color: #64748b;
            margin-top: 4px;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 100;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 16px;
            width: 500px;
            max-width: 90%;
            position: relative;
        }

        .modal-header {
            font-size: 1.25rem;
            font-weight: 700;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--warning);
        }

        .modal-body {
            margin-bottom: 20px;
            line-height: 1.5;
            color: #475569;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        .duplicate-match {
            background: #fffbeb;
            padding: 10px;
            border-radius: 8px;
            border: 1px solid #fcd34d;
            margin-top: 10px;
            font-size: 0.9rem;
        }
    </style>
</head>

<body>
    <div class="sidebar">
        <h3 style="color:var(--text-main); margin-bottom:20px;"><?php echo strtoupper($_SESSION['role']); ?></h3>
        <ul>
            <li><a href="<?php echo $_SESSION['role'] == 'admin' ? 'admin_dashboard.php' : 'trainer_dashboard.php'; ?>"><i
                        class="ph-bold ph-arrow-left"></i> Dashboard</a></li>
            <li><a href="exam_studio.php?view=list" class="<?php echo $view == 'list' ? 'active' : ''; ?>"><i
                        class="ph-bold ph-list"></i> All Exams</a></li>
            <li><a href="exam_studio.php?view=create" class="<?php echo $view == 'create' ? 'active' : ''; ?>"><i
                        class="ph-bold ph-plus-circle"></i> Create New</a></li>
        </ul>
    </div>

    <div class="main">
        <?php if ($message): ?>
            <div
                style="padding: 15px; border-radius: 8px; margin-bottom: 20px; background: <?php echo $messageType == 'success' ? '#d1fae5' : '#fee2e2'; ?>; color: <?php echo $messageType == 'success' ? '#065f46' : '#991b1b'; ?>; border: 1px solid <?php echo $messageType == 'success' ? '#a7f3d0' : '#fecaca'; ?>;">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <?php if ($view === 'list'): ?>
            <!-- LIST VIEW -->
            <div class="header">
                <h1>Exam Studio 🛠️</h1>
                <a href="exam_studio.php?view=create" class="btn btn-primary"><i class="ph-bold ph-plus"></i> Create New
                    Exam</a>
            </div>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Duration</th>
                            <th>Questions</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($exams && $exams->num_rows > 0): ?>
                            <?php $displayExamId = $exams->num_rows; ?>
                            <?php while ($row = $exams->fetch_assoc()): ?>
                                <tr>
                                    <td title="Database ID: <?php echo $row['id']; ?>">#<?php echo $displayExamId; ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($row['title']); ?></strong>
                                        <div style="font-size:0.8rem; color:#64748b;">
                                            <?php echo date('M d, Y', strtotime($row['created_at'])); ?>
                                        </div>
                                    </td>
                                    <td><?php echo $row['duration_minutes']; ?> mins</td>
                                    <td><?php echo $row['question_count']; ?></td>
                                    <td>
                                        <span class="badge <?php echo $row['is_active'] ? 'badge-active' : 'badge-inactive'; ?>">
                                            <?php echo $row['is_active'] ? 'ACTIVE' : 'HIDDEN'; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                                            <input type="hidden" name="status" value="<?php echo $row['is_active']; ?>">
                                            <button type="submit" class="btn btn-secondary" style="padding:5px 10px;"
                                                title="Toggle Status">
                                                <?php echo $row['is_active'] ? '👁️' : '🚫'; ?>
                                            </button>
                                        </form>
                                        <a href="edit_exam.php?id=<?php echo $row['id']; ?>" class="btn btn-warning"
                                            style="padding:5px 10px;" title="Edit Exam">✏️</a>
                                        <form method="POST" onsubmit="return confirm('Clone this exam with all its questions?');" style="display:inline;">
                                            <input type="hidden" name="action" value="clone">
                                            <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                                            <button type="submit" class="btn btn-secondary" style="padding:5px 10px;" title="Clone Exam">📋</button>
                                        </form>
                                        <form method="POST" onsubmit="return confirm('Delete this exam?');" style="display:inline;">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                                            <button type="submit" class="btn btn-danger" style="padding:5px 10px;">🗑️</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php $displayExamId--; ?>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align:center; padding:30px;">No exams found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        <?php else: ?>
            <!-- CREATE VIEW (WIZARD) -->
            <div class="header">
                <div>
                    <h1><a href="exam_studio.php?view=list" style="text-decoration:none; color:inherit;"><i
                                class="ph-bold ph-arrow-left"></i></a> New Exam Wizard 🧙‍♂️</h1>
                    <p style="margin:8px 0 0; color:#64748b;">Create exams with bulk-uploaded GIFT questions while preserving the same trainer flow.</p>
                </div>
            </div>

            <div class="wizard-container">
                <div class="stepper">
                    <div class="step active" id="step-marker-1">
                        <div class="step-circle">1</div>
                        <div class="step-label">Exam Details</div>
                    </div>
                    <div class="step" id="step-marker-2">
                        <div class="step-circle">2</div>
                        <div class="step-label">Add Questions</div>
                    </div>
                    <div class="step" id="step-marker-3">
                        <div class="step-circle">3</div>
                        <div class="step-label">Paper Generator</div>
                    </div>
                    <div class="step" id="step-marker-4">
                        <div class="step-circle">4</div>
                        <div class="step-label">Review & Save</div>
                    </div>
                </div>

                <form id="examForm" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="create_exam">
                    <input type="hidden" name="questions_data" id="questionsDataInput">

                    <!-- STEP 1 -->
                    <div id="step-1" class="wizard-step">
                        <div class="form-group">
                            <label>Exam Title</label>
                            <input type="text" name="title" id="examTitle" class="form-control" required
                                placeholder="e.g. Java Basics 101">
                        </div>
                        <div class="form-group">
                            <label>Duration (Minutes)</label>
                            <input type="number" name="duration" id="examDuration" class="form-control" value="20" min="5"
                                max="180">
                        </div>
                        <div class="form-group">
    <label for="defaultCategory">Default Category</label>
    <select name="default_category" id="defaultCategory" class="form-control" required>
        <option value="" disabled selected>Select Category</option>
        <option value="Technical">Technical</option>
        <option value="Aptitude">Aptitude</option>
        <option value="Verbal">Verbal</option>
    </select>
</div>
                        <div style="text-align:right;">
                            <button type="button" class="btn btn-primary" onclick="nextStep(2)">Next: Add Questions
                                &rarr;</button>
                        </div>
                    </div>

                    <!-- STEP 2 -->
                    <div id="step-2" class="wizard-step" style="display:none;">
                        <div class="studio-options">
                            <div class="studio-card" id="card-upload" onclick="selectUploadMode()">
                                <i class="ph-bold ph-upload-simple" style="font-size: 2rem; color:var(--primary);"></i>
                                <h3>Bulk Upload GIFT / ZIP</h3>
                                <p style="font-size:0.8rem; color:#64748b;">Process 2000+ questions. Upload a .gift file, or a .zip file bundling your GIFT file and images!
                                </p>
                                <div id="fileInfo" style="margin-top:10px; font-weight:bold; color:var(--success);"></div>
                                <input type="file" name="csv_file" id="csvInput" accept=".gift,.txt,.quiz,.zip" style="display:none;"
                                    onchange="handleFileSelect(this)">
                            </div>
                            <div class="studio-card" id="card-manual" onclick="showManualEntry()">
                                <i class="ph-bold ph-pencil-simple" style="font-size: 2rem; color:var(--success);"></i>
                                <h3>Manual Entry</h3>
                                <p style="font-size:0.8rem; color:#64748b;">Add questions one by one.</p>
                            </div>
                        </div>

                        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:12px; padding:18px; margin-bottom:20px;">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
                                <strong>Bulk Upload Format</strong>
                                <a href="exam_studio.php?view=create&download_question_template=1" class="btn btn-secondary" download style="padding:8px 14px;">
                                    <i class="ph-bold ph-download-simple"></i> Download Template
                                </a>
                            </div>
                            <p style="margin:0 0 12px; color:#64748b; font-size:0.9rem;">
                                Use GIFT format:
                                <code>::Question Title:: Question text [[image:my_image.png]] {=Correct ~Option2 ~Option3} #difficulty: Medium</code>.<br>
                                <strong>For images:</strong> Put your `.gift` file and image files inside one folder, compress them as a `.zip`, and upload the `.zip`! You can also still use Google Drive links <code>[[image:https://drive...]]</code> if you prefer.
                            </p>
                        </div>

                        <!-- Manual Entry Form (Hidden by default) -->
                        <div id="manualEntryForm"
                            style="display:none; background:#f8fafc; padding:20px; border-radius:12px; margin-bottom:20px;">
                            <h4>Add Single Question</h4>
                            <div class="form-group">
                                <label>Question Text</label>
                                <textarea id="newQText" class="form-control" rows="2"
                                    onblur="checkDuplicate(this.value)"></textarea>
                                <small style="color:#64748b;">For mixed media, you can keep normal question text and use Google Drive links in the image field or in options.</small>
                            </div>
                            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px;">
                                <div class="form-group"><input type="text" id="optA" class="form-control"
                                        placeholder="Option A text or Google Drive image link"></div>
                                <div class="form-group"><input type="text" id="optB" class="form-control"
                                        placeholder="Option B text or Google Drive image link"></div>
                                <div class="form-group"><input type="text" id="optC" class="form-control"
                                        placeholder="Option C text or Google Drive image link"></div>
                                <div class="form-group"><input type="text" id="optD" class="form-control"
                                        placeholder="Option D text or Google Drive image link"></div>
                            </div>
                            <p style="margin:-2px 0 12px; color:#64748b; font-size:0.85rem;">Image options support either a direct Google Drive link as the whole option, or <code>Option text [[image:https://drive.google.com/...]]</code>.</p>
                            <div class="form-group">
                                <label>Question Image Link (Optional)</label>
                                <input type="url" id="newQImage" class="form-control" placeholder="https://drive.google.com/file/d/.../view?usp=sharing">
                                <small style="color:#64748b;">Use Google Drive link for image questions.</small>
                            </div>
                            <div style="display:flex; gap:10px;">
                                <div class="form-group" style="flex:1;">
                                    <select id="correctAns" class="form-control">
                                        <option value="a">A</option>
                                        <option value="b">B</option>
                                        <option value="c">C</option>
                                        <option value="d">D</option>
                                    </select>
                                </div>
                                <button type="button" class="btn btn-success" onclick="addManualQuestion()">+ Add</button>
                            </div>
                        </div>

                        <!-- Question List -->
                        <div class="question-list" id="questionListDisplay">
                            <!-- Items injected here -->
                            <div style="text-align:center; padding:20px; color:#94a3b8;">No questions added yet.</div>
                        </div>

                        <div style="display:flex; justify-content:space-between; margin-top:20px;">
                            <button type="button" class="btn btn-secondary" onclick="prevStep(1)">&larr; Back</button>
                            <button type="button" class="btn btn-primary" onclick="parseBulkFileAndGotoStep3()">Next: Paper Generator &rarr;</button>
                        </div>
                    </div>

                    <!-- STEP 3 (Paper Generator) -->
                    <div id="step-3" class="wizard-step" style="display:none;">
                        <h3 style="margin-bottom:10px;">Pre-Final Paper Generator</h3>
                        <p style="color:#64748b; font-size:0.9rem; margin-bottom:20px;">Select the categories or specific questions you want to include in your paper. You can pick as many or as few as you like.</p>
                        
                        <div style="display:flex; gap:20px; align-items:flex-start; flex-wrap: wrap;">
                            <!-- Category Panel -->
                            <div style="flex:1; background:#f8fafc; padding:20px; border-radius:12px; border:1px solid #e2e8f0; min-width: 300px;">
                                <h4>Topics Found</h4>
                                <div id="categoriesList" style="margin-top:15px; display:flex; flex-direction:column; gap:10px;">
                                    <div style="text-align:center; color:#94a3b8; font-size: 0.85rem;">Processing uploaded questions...</div>
                                </div>
                            </div>
                            
                            <!-- Preview Panel -->
                            <div style="flex:2; min-width: 300px;">
                                <div style="display:flex; justify-content:space-between; align-items:center;">
                                    <h4>Generated Preview (<span id="previewCount">0</span> selected)</h4>
                                </div>
                                <div id="paperPreviewDisplay" style="margin-top:15px; max-height:450px; overflow-y:auto; border:1px solid #e2e8f0; border-radius:8px; padding:15px; background:#fff;">
                                    <div style="text-align:center; color:#94a3b8; padding:30px;">Select topics or questions to generate a paper preview.</div>
                                </div>
                            </div>
                        </div>

                        <div style="display:flex; justify-content:space-between; margin-top:20px;">
                            <button type="button" class="btn btn-secondary" onclick="prevStep(2)">&larr; Back</button>
                            <button type="button" class="btn btn-primary" onclick="nextStep(4)">Next: Review & Save &rarr;</button>
                        </div>
                    </div>

                    <!-- STEP 4 -->
                    <div id="step-4" class="wizard-step" style="display:none;">
                        <h3>Review Exam</h3>
                        <div style="background:#f8fafc; padding:20px; border-radius:12px; margin-bottom:20px;">
                            <p><strong>Title:</strong> <span id="reviewTitle"></span></p>
                            <p><strong>Duration:</strong> <span id="reviewDuration"></span> mins</p>
                            <p><strong>Final Questions:</strong> <span id="reviewCount">0</span></p>
                            <p><strong>Bulk File:</strong> <span id="reviewFile">None</span></p>
                            <p><strong>Image Source:</strong> <span>GIFT Google Drive links / Extracted ZIP</span></p>
                            <div style="margin-top:10px; font-size:0.85rem; color:#64748b;">
                                <i class="ph-bold ph-info"></i> Bulk files are processed on the server to handle large
                                datasets. Use GIFT syntax for options and image links.
                            </div>
                        </div>

                        <div style="display:flex; justify-content:space-between;">
                            <button type="button" class="btn btn-secondary" onclick="prevStep(3)">&larr; Back</button>
                            <button type="submit" class="btn btn-success">✅ Publish Paper</button>
                        </div>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <!-- QUESTION SELECTION MODAL -->
    <div id="categoryModal" class="modal">
        <div class="modal-content" style="width: 800px; max-width: 95%;">
            <div class="modal-header" style="color:var(--primary);">
                <i class="ph-bold ph-list-checks"></i> Select Questions: <span id="modalCategoryTitle" style="margin-left:5px;"></span>
            </div>
            <div class="modal-body" style="max-height: 400px; overflow-y: auto; padding-right:10px;">
                <div style="margin-bottom:15px; display:flex; justify-content:space-between; align-items:center; background:#f8fafc; padding:10px; border-radius:8px;">
                    <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-weight:bold; margin:0;">
                        <input type="checkbox" id="modalSelectAll" onchange="toggleCategoryAll(this.checked)"> Select All in Topic
                    </label>
                    <span style="font-size:0.85rem; color:#64748b; font-weight:bold;" id="modalSelectedCount">0 selected</span>
                </div>
                <div id="modalQuestionsList">
                </div>
            </div>
            <div class="modal-footer" style="margin-top:15px;">
                <button type="button" class="btn btn-primary" onclick="closeCategoryModal()">Done</button>
            </div>
        </div>
    </div>

    <!-- RESOLVE CONFLICTS MODAL -->
    <div id="blockingAlert" class="modal">
        <div class="modal-content" style="border: 2px solid var(--warning); width: 700px; max-width: 95%;">
            <div class="modal-header" style="color:var(--warning);">
                <i class="ph-bold ph-warning"></i> Resolve Conflicts
            </div>
            <div class="modal-body">
                <p style="font-weight:bold;">Strict Zero-Duplication Policy</p>
                <p>The system found questions that already exist or are duplicated within your request. Please review
                    and resolve the conflicts below to proceed.</p>

                <div
                    style="max-height: 350px; overflow-y: auto; background: #fffbeb; border: 1px solid #fcd34d; padding: 15px; border-radius: 8px; margin-top: 10px;">
                    <ul id="blockedList" style="list-style: none; padding: 0; font-size: 0.9rem; color: #92400e;">
                        <!-- Duplicates injected here -->
                    </ul>
                </div>
            </div>
            <div class="modal-footer" style="display:flex; justify-content:space-between; align-items:center;">
                <div style="font-size: 0.85rem; color: var(--text-secondary);"><span id="validCountDisplay">0</span>
                    valid questions ready.</div>
                <div style="display:flex; gap:10px;">
                    <button class="btn btn-secondary" onclick="closeBlockingAlert()">Cancel Import</button>
                    <button class="btn btn-warning" onclick="downloadReport()"><i class="ph-bold ph-download"></i>
                        Download Report</button>
                    <button class="btn btn-success" id="btnReSubmit" onclick="submitResolvedExam()"><i
                            class="ph-bold ph-check"></i> Submit Resolved</button>
                </div>
            </div>
        </div>
    </div>

    <!-- LOADING OVERLAY -->
    <div id="loadingOverlay" class="modal" style="background: rgba(255,255,255,0.9); z-index: 200;">
        <div style="text-align:center;">
            <div class="spinner"
                style="width: 50px; height: 50px; border: 5px solid #e2e8f0; border-top-color: var(--primary); border-radius: 50%; animation: spin 1s linear infinite; margin: 0 auto 20px;">
            </div>
            <h3 style="color:var(--primary);">Scanning for Duplicates...</h3>
            <p style="color:#64748b;">Validating question hashes against database.</p>
        </div>
    </div>

    <style>
        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }
    </style>

    <script>
        // Global State
        let allUploadedQuestions = [];
        let finalPaperQuestions = [];
        let selectedQuestionIndices = new Set();
        let currentModalCategory = "";
        let questions = []; // Raw questions before send
        let validQuestionsState = []; // Questions proven to be valid by the backend (includes internal valid + non-duplicate)
        let duplicateQuestionsState = []; // Current duplicates being reviewed
        let duplicateReport = [];

        function nextStep(step) {
            document.querySelectorAll('.wizard-step').forEach(el => el.style.display = 'none');
            document.getElementById('step-' + step).style.display = 'block';

            // Update steppers
            for (let i = 1; i <= 4; i++) {
                let el = document.getElementById('step-marker-' + i);
                if (i < step) { el.classList.remove('active'); el.classList.add('completed'); }
                else if (i === step) { el.classList.remove('completed'); el.classList.add('active'); }
                else { el.classList.remove('active'); el.classList.remove('completed'); }
            }

            if (step === 4) {
                document.getElementById('reviewTitle').innerText = document.getElementById('examTitle').value;
                document.getElementById('reviewDuration').innerText = document.getElementById('examDuration').value;
                document.getElementById('reviewCount').innerText = finalPaperQuestions.length;

                const fileInput = document.getElementById('csvInput');
                if (fileInput.files.length > 0) {
                    document.getElementById('reviewFile').innerText = fileInput.files[0].name + " (Ready for Atomic Scan)";
                    document.getElementById('reviewFile').style.color = 'var(--primary)';
                    document.getElementById('reviewFile').style.fontWeight = 'bold';
                } else {
                    document.getElementById('reviewFile').innerText = "None";
                    document.getElementById('reviewFile').style.color = '#64748b';
                }
            }
        }

        function prevStep(step) {
            nextStep(step);
        }

        function selectUploadMode() {
            document.getElementById('csvInput').click();
        }

        function showManualEntry() {
            document.getElementById('manualEntryForm').style.display = 'block';
        }

        function handleFileSelect(input) {
            if (input.files.length > 0) {
                document.getElementById('fileInfo').innerText = "Selected: " + input.files[0].name;
                document.getElementById('card-upload').classList.add('selected');
            }
        }

        function addManualQuestion() {
            const q = {
                question: document.getElementById('newQText').value,
                options: [
                    document.getElementById('optA').value,
                    document.getElementById('optB').value,
                    document.getElementById('optC').value,
                    document.getElementById('optD').value
                ],
                answer: document.getElementById('correctAns').value,
                category: document.getElementById('defaultCategory').value || 'Technical',
                image_path: document.getElementById('newQImage').value.trim()
            };

            if (!q.question) return;

            questions.push(q);
            renderQuestions();

            // Reset form
            document.getElementById('newQText').value = '';
            document.getElementById('optA').value = '';
            document.getElementById('optB').value = '';
            document.getElementById('optC').value = '';
            document.getElementById('optD').value = '';
            document.getElementById('newQImage').value = '';
            document.getElementById('manualEntryForm').style.display = 'none';
        }

        function renderQuestions() {
            const list = document.getElementById('questionListDisplay');
            if (questions.length === 0) {
                list.innerHTML = '<div style="text-align:center; padding:20px; color:#94a3b8;">No questions added yet.</div>';
                return;
            }

            let html = '';
            questions.forEach((q, idx) => {
                const optionImageCount = q.options.filter(opt => {
                    const value = String(opt || '').trim();
                    return /^https?:\/\/\S+$/i.test(value) || /\[\[\s*image\s*:\s*https?:\/\/[^\]]+\]\]/i.test(value);
                }).length;
                html += `
                    <div class="q-item">
                        <div>
                            <div class="q-text">${q.question}</div>
                            <div class="q-meta">${q.category} • Ans: ${q.answer.toUpperCase()}${q.image_path ? ' • Question Image: Yes' : ''}${optionImageCount ? ` • Option Images: ${optionImageCount}` : ''}</div>
                        </div>
                        <button type="button" class="btn btn-danger" style="padding:4px 8px; font-size:0.7rem;" onclick="removeQuestion(${idx})"> Remove</button>
                    </div>
                `;
            });
            list.innerHTML = html;
        }

        function removeQuestion(idx) {
            questions.splice(idx, 1);
            renderQuestions();
        }

        // --- PAPER GENERATOR LOGIC ---
        async function parseBulkFileAndGotoStep3() {
            const formData = new FormData(document.getElementById('examForm'));
            if (!document.getElementById('csvInput').files.length && questions.length === 0) {
                 alert("Please add manual questions or upload a file first.");
                 return;
            }
            
            if (document.getElementById('csvInput').files.length > 0) {
                document.getElementById('loadingOverlay').style.display = 'flex';
                try {
                    const response = await fetch('api/parse_exam_file.php', {
                        method: 'POST',
                        body: formData
                    });
                    const result = await response.json();
                    document.getElementById('loadingOverlay').style.display = 'none';
                    if (result.success) {
                        allUploadedQuestions = result.questions || []; 
                        if (questions.length > 0) allUploadedQuestions = allUploadedQuestions.concat(questions);
                        populateGeneratorUI();
                        nextStep(3);
                    } else {
                        alert("Error parsing file: " + result.error);
                    }
                } catch(e) {
                    document.getElementById('loadingOverlay').style.display = 'none';
                    alert("Network error.");
                }
            } else {
                allUploadedQuestions = questions || [];
                populateGeneratorUI();
                nextStep(3);
            }
        }

        function populateGeneratorUI() {
            // Group by category, keep indices
            const catMap = new Map();
            allUploadedQuestions.forEach((q, idx) => {
                let cat = q.category || 'Uncategorized';
                if (!catMap.has(cat)) catMap.set(cat, []);
                catMap.get(cat).push(idx);
            });

            const list = document.getElementById('categoriesList');
            if (catMap.size === 0) {
                list.innerHTML = '<div style="text-align:center; color:#94a3b8; font-size: 0.85rem;">No questions found.</div>';
                return;
            }

            let html = '';
            for (let [cat, indices] of catMap.entries()) {
                // Escape single quotes for html onclick
                let safeCat = cat.replace(/'/g, "\\'");
                html += `
                    <div style="display:flex; justify-content:space-between; align-items:center; background:#fff; padding:12px; border-radius:8px; border:1px solid #e2e8f0;">
                        <label style="display:flex; align-items:center; gap:10px; cursor:pointer; font-weight:600; flex:1; margin:0;">
                            <input type="checkbox" class="cat-master-check" data-cat="${Math.random().toString(36).substr(2, 9)}" onchange="toggleCategoryCheck('${safeCat}', this.checked)" id="cat_chk_${safeCat.replace(/\s+/g, '_')}"> 
                            <span>${cat} <small style="color:#64748b; font-weight:normal;">(${indices.length} questions)</small></span>
                        </label>
                        <button type="button" class="btn btn-secondary" style="padding:6px 12px; font-size:0.8rem;" onclick="openCategoryModal('${safeCat}')">
                            <i class="ph-bold ph-list-dashes"></i> View / Select
                        </button>
                    </div>
                `;
            }
            list.innerHTML = html;
            
            // Link data-cat to exact string mapping since HTML data attributes are safer than keeping string in selector
            let chkIndex = 0;
            document.querySelectorAll('.cat-master-check').forEach(chk => {
                chk.setAttribute('data-actual-cat', Array.from(catMap.keys())[chkIndex]);
                chkIndex++;
            });
            
            syncPreview();
        }

        function toggleCategoryCheck(category, isChecked) {
            allUploadedQuestions.forEach((q, idx) => {
                if ((q.category || 'Uncategorized') === category) {
                    if (isChecked) selectedQuestionIndices.add(idx);
                    else selectedQuestionIndices.delete(idx);
                }
            });
            syncPreview();
        }

        function updateCategoryCheckboxes() {
            // Uncheck or check category masters based on partial/full
            const catMap = new Map();
            allUploadedQuestions.forEach((q, idx) => {
                let cat = q.category || 'Uncategorized';
                if (!catMap.has(cat)) catMap.set(cat, []);
                catMap.get(cat).push(idx);
            });

            document.querySelectorAll('.cat-master-check').forEach(cb => {
                let cat = cb.getAttribute('data-actual-cat');
                let indices = catMap.get(cat) || [];
                let selectedCount = indices.filter(idx => selectedQuestionIndices.has(idx)).length;
                cb.checked = (selectedCount > 0 && selectedCount === indices.length);
                cb.indeterminate = (selectedCount > 0 && selectedCount < indices.length);
            });
        }

        function openCategoryModal(category) {
            currentModalCategory = category;
            document.getElementById('modalCategoryTitle').innerText = category;
            
            let html = '';
            let indices = [];
            allUploadedQuestions.forEach((q, idx) => {
                if ((q.category || 'Uncategorized') === category) {
                    indices.push({idx, q});
                }
            });

            indices.forEach(({idx, q}) => {
                let isChecked = selectedQuestionIndices.has(idx) ? 'checked' : '';
                html += `
                    <div style="padding:10px; border-bottom:1px solid #f1f5f9; display:flex; align-items:flex-start; gap:10px;">
                        <input type="checkbox" style="margin-top:4px;" id="mq_${idx}" ${isChecked} onchange="toggleQuestionCheck(${idx}, this.checked)">
                        <label for="mq_${idx}" style="cursor:pointer; flex:1; font-weight:normal; margin:0;">
                            <div style="font-weight:500; font-size: 0.95rem;">${q.question}</div>
                            ${q.image_path ? `<img src="${q.image_path}" style="max-height:80px; margin-top:5px; border-radius:4px;">` : ''}
                            <div style="font-size:0.8rem; color:#64748b; margin-top:4px;">Difficulty: <span style="font-weight:500;">${q.difficulty || 'N/A'}</span> • Ans: <span style="font-weight:500;">${String(q.answer).toUpperCase()}</span></div>
                        </label>
                    </div>
                `;
            });
            document.getElementById('modalQuestionsList').innerHTML = html;
            document.getElementById('categoryModal').style.display = 'flex';
            updateModalSelectAllStatus();
        }

        function closeCategoryModal() {
            document.getElementById('categoryModal').style.display = 'none';
        }

        function toggleQuestionCheck(idx, isChecked) {
            if (isChecked) selectedQuestionIndices.add(idx);
            else selectedQuestionIndices.delete(idx);
            
            updateModalSelectAllStatus();
            syncPreview();
        }

        function toggleCategoryAll(isChecked) {
            allUploadedQuestions.forEach((q, idx) => {
                if ((q.category || 'Uncategorized') === currentModalCategory) {
                    if (isChecked) selectedQuestionIndices.add(idx);
                    else selectedQuestionIndices.delete(idx);
                    let cb = document.getElementById('mq_' + idx);
                    if (cb) cb.checked = isChecked;
                }
            });
            updateModalSelectAllStatus();
            syncPreview();
        }

        function updateModalSelectAllStatus() {
            let total = 0;
            let selected = 0;
            allUploadedQuestions.forEach((q, idx) => {
                if ((q.category || 'Uncategorized') === currentModalCategory) {
                    total++;
                    if (selectedQuestionIndices.has(idx)) selected++;
                }
            });
            let sa = document.getElementById('modalSelectAll');
            if (sa) {
                sa.checked = (selected > 0 && selected === total);
                sa.indeterminate = (selected > 0 && selected < total);
            }
            let sc = document.getElementById('modalSelectedCount');
            if (sc) sc.innerText = `${selected} of ${total} selected`;
        }

        function syncPreview() {
            updateCategoryCheckboxes();
            
            finalPaperQuestions = Array.from(selectedQuestionIndices).sort((a,b) => a-b).map(idx => allUploadedQuestions[idx]);
            
            const countLabel = document.getElementById('previewCount');
            if(countLabel) countLabel.innerText = finalPaperQuestions.length;
            renderPaperPreview();
        }

        function renderPaperPreview() {
            const list = document.getElementById('paperPreviewDisplay');
            if (finalPaperQuestions.length === 0) {
                list.innerHTML = '<div style="text-align:center; color:#94a3b8; padding:30px;">Select topics or questions to generate a paper preview.</div>';
                return;
            }
            
            list.innerHTML = finalPaperQuestions.map((q, idx) => `
                <div style="margin-bottom:15px; padding-bottom:15px; border-bottom:1px solid #e2e8f0;">
                    <div style="font-weight:600; font-size:0.95rem;">${idx + 1}. ${q.question}</div>
                    ${q.image_path ? `<img src="${q.image_path}" style="max-height:100px; margin-top:8px; border-radius:6px;">` : ''}
                    <div style="font-size:0.8rem; color:#64748b; margin-top:5px;">${q.category || 'Uncategorized'} • ${q.difficulty || 'N/A'} • Ans: ${String(q.answer).toUpperCase()}</div>
                </div>
            `).join('');
        }

        // --- ATOMIC SUBMISSION LOGIC ---

        async function submitAtomicExam(e) {
            e.preventDefault(); // Prevent standard form submit

            // Show Loading
            document.getElementById('loadingOverlay').style.display = 'flex';

            const formData = new FormData(document.getElementById('examForm'));
            // Ensure questions data is attached
            formData.set('questions_data', JSON.stringify(finalPaperQuestions));
            // Prevent the backend from re-parsing the entire original uploaded .zip file or .gift
            formData.delete('csv_file');

            try {
                const response = await fetch('api/create_exam_atomic.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                document.getElementById('loadingOverlay').style.display = 'none';

                if (response.status === 200 && result.success) {
                    // Success
                    alert(result.message);
                    window.location.href = 'exam_studio.php?view=list';
                } else if (response.status === 409) {
                    // Conflict / Blocked
                    duplicateReport = result.duplicates;

                    // Filter logic: Separate valid parsed questions from duplicates
                    const allParsed = result.parsed_questions || [];
                    validQuestionsState = [];
                    duplicateQuestionsState = [];

                    // Match conflicts by backend key (text+image identity), fallback to text.
                    const duplicateKeySet = new Set(
                        result.duplicates.map(d => d.question_hash || d.text)
                    );

                    allParsed.forEach(q => {
                        const qKey = q.question_hash || q.question;
                        if (duplicateKeySet.has(qKey)) {
                            // Find corresponding duplicate error object to map the reason
                            const errMeta = result.duplicates.find(d =>
                                (d.question_hash && q.question_hash && d.question_hash === q.question_hash) ||
                                (!d.question_hash && d.text === q.question)
                            );
                            q.conflict_reason = errMeta.original_exam ? `Found in ${errMeta.original_exam}` : 'Internal duplicate in upload';
                            duplicateQuestionsState.push(q);
                        } else {
                            validQuestionsState.push(q);
                        }
                    });

                    showBlockingAlert();
                } else {
                    // Other Error
                    alert("Error: " + (result.error || "Unknown error occurred."));
                }
            } catch (err) {
                document.getElementById('loadingOverlay').style.display = 'none';
                alert("Network or Server Error: " + err.message);
            }
        }

        // Attach listener
        document.getElementById('examForm').addEventListener('submit', submitAtomicExam);

        function showBlockingAlert() {
            renderDuplicatesList();
            document.getElementById('validCountDisplay').innerText = validQuestionsState.length;
            document.getElementById('blockingAlert').style.display = 'flex';
            checkSubmitResolvedButton();
        }

        function renderDuplicatesList() {
            const list = document.getElementById('blockedList');
            list.innerHTML = '';

            if (duplicateQuestionsState.length === 0) {
                list.innerHTML = '<li style="color:var(--success); font-weight:bold;">All conflicts resolved! Ready to submit.</li>';
                return;
            }

            duplicateQuestionsState.forEach((q, idx) => {
                const li = document.createElement('li');
                li.style.marginBottom = '15px';
                li.style.paddingBottom = '15px';
                li.style.borderBottom = '1px dashed #fcd34d';
                li.innerHTML = `
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom: 5px;">
                        <textarea id="dup_edit_${idx}" class="form-control" style="font-size: 0.85rem; padding:8px; border-color:#fcd34d;">${q.question}</textarea>
                        <div style="display:flex; flex-direction:column; gap:5px; margin-left: 10px;">
                            <button type="button" class="btn btn-secondary" style="padding:4px 8px; font-size: 0.75rem;" onclick="removeDuplicateConflict(${idx})"><i class="ph-bold ph-trash"></i> Drop</button>
                            <button type="button" class="btn btn-primary" style="padding:4px 8px; font-size: 0.75rem;" onclick="saveDuplicateEdit(${idx})"><i class="ph-bold ph-floppy-disk"></i> Keep</button>
                        </div>
                    </div>
                    <span style="font-size:0.75em; color:#b45309;"><i class="ph-bold ph-warning"></i> ${q.conflict_reason}</span>
                `;
                list.appendChild(li);
            });
        }

        function removeDuplicateConflict(idx) {
            // Drop it completely from the upload
            duplicateQuestionsState.splice(idx, 1);
            renderDuplicatesList();
            checkSubmitResolvedButton();
        }

        function saveDuplicateEdit(idx) {
            const newText = document.getElementById(`dup_edit_${idx}`).value.trim();
            if (!newText) {
                alert("Question text cannot be empty.");
                return;
            }

            // Move from duplicates back to valid state with new text
            let editedQ = duplicateQuestionsState[idx];
            editedQ.question = newText;
            validQuestionsState.push(editedQ);

            // Remove from duplicates list
            duplicateQuestionsState.splice(idx, 1);

            document.getElementById('validCountDisplay').innerText = validQuestionsState.length;
            renderDuplicatesList();
            checkSubmitResolvedButton();
        }

        function checkSubmitResolvedButton() {
            const btn = document.getElementById('btnReSubmit');
            if (duplicateQuestionsState.length === 0 && validQuestionsState.length > 0) {
                btn.removeAttribute('disabled');
                btn.classList.remove('btn-secondary');
                btn.classList.add('btn-success');
            } else {
                btn.setAttribute('disabled', 'true');
                btn.classList.remove('btn-success');
                btn.classList.add('btn-secondary');
            }
        }

        async function submitResolvedExam() {
            if (duplicateQuestionsState.length > 0) {
                alert("Please resolve all conflicts before submitting.");
                return;
            }

            if (validQuestionsState.length === 0) {
                alert("No questions left to upload. Exam creation cancelled.");
                closeBlockingAlert();
                return;
            }

            document.getElementById('loadingOverlay').style.display = 'flex';

            const formData = new FormData(document.getElementById('examForm'));
            // Override with our clean resolved state
            formData.set('questions_data', JSON.stringify(validQuestionsState));
            // User explicitly resolved the conflicts in the modal.
            formData.set('allow_duplicates', '1');
            // Remove file from FormData so backend reads JSON only instead of re-reading file
            formData.delete('csv_file');

            try {
                const response = await fetch('api/create_exam_atomic.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();
                document.getElementById('loadingOverlay').style.display = 'none';

                if (response.status === 200 && result.success) {
                    alert(result.message);
                    window.location.href = 'exam_studio.php?view=list';
                } else if (response.status === 409) {
                    // Turns out someone uploaded a duplicate while we were editing! Oh well, loop it back.
                    duplicateReport = result.duplicates;

                    const allParsed = result.parsed_questions || [];
                    validQuestionsState = [];
                    duplicateQuestionsState = [];
                    const duplicateKeySet = new Set(
                        result.duplicates.map(d => d.question_hash || d.text)
                    );

                    allParsed.forEach(q => {
                        const qKey = q.question_hash || q.question;
                        if (duplicateKeySet.has(qKey)) {
                            const errMeta = result.duplicates.find(d =>
                                (d.question_hash && q.question_hash && d.question_hash === q.question_hash) ||
                                (!d.question_hash && d.text === q.question)
                            );
                            q.conflict_reason = errMeta.original_exam ? `Found in ${errMeta.original_exam}` : 'Internal duplicate';
                            duplicateQuestionsState.push(q);
                        } else {
                            validQuestionsState.push(q);
                        }
                    });
                    showBlockingAlert();
                } else {
                    alert("Error: " + (result.error || "Unknown error occurred."));
                }
            } catch (err) {
                document.getElementById('loadingOverlay').style.display = 'none';
                alert("Network or Server Error: " + err.message);
            }
        }

        function closeBlockingAlert() {
            document.getElementById('blockingAlert').style.display = 'none';
        }

        function downloadReport() {
            const headers = "Conflict Question,Found In,Date\n";
            const rows = duplicateReport.map(d => `"${d.text.replace(/"/g, '""')}","${d.original_exam || 'Internal'}","${d.original_date || 'N/A'}"`).join("\n");
            const csvContent = "data:text/csv;charset=utf-8," + headers + rows;
            const encodedUri = encodeURI(csvContent);

            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", "duplicate_report.csv");
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
    </script>

    <style>
        .main {
            position: relative;
            padding-bottom: 100px;
            /* Space for the absolute footer */
        }
    </style>
    
    </div> <!-- Close .main -->
</body>

</html>
