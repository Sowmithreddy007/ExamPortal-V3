<?php
session_start();
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) { header("Location: login.php"); exit(); }
require_once 'db.php';
require_once 'csrf.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Question Bank - ENGINE</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <link rel="stylesheet" href="styles/style.css">
    <style>
        :root { --primary:#1e4e8c; --primary-light:#eff6ff; --success:#10b981; --danger:#e11d48; --warning:#f59e0b; --text-main:#0f172a; --bg-body:#f1f5f9; }
        body { font-family:'Inter',sans-serif; background:var(--bg-body); color:var(--text-main); display:flex; min-height:100vh; margin:0; }
        .sidebar { width:260px; background:#fff; padding:30px 20px; border-right:1px solid #e2e8f0; flex-shrink:0; }
        .sidebar ul { list-style:none; padding:0; }
        .sidebar li a { display:block; padding:12px; color:#64748b; text-decoration:none; font-weight:600; border-radius:8px; margin-bottom:5px; }
        .sidebar li a:hover { background:var(--primary-light); color:var(--primary); }
        .main { flex:1; padding:40px; overflow-y:auto; }
        .header { display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; flex-wrap:wrap; gap:12px; }
        .header h1 { color:var(--primary); font-size:2rem; font-weight:800; display:flex; align-items:center; gap:10px; margin:0; }

        /* Stats */
        .stats-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:16px; margin-bottom:24px; }
        .stat-card { background:#fff; border-radius:16px; padding:20px; border:1px solid #e2e8f0; }
        .stat-card .label { font-size:.8rem; color:#64748b; font-weight:600; text-transform:uppercase; letter-spacing:.5px; }
        .stat-card .value { font-size:1.8rem; font-weight:800; color:var(--primary); margin-top:4px; }
        .stat-card .sub { font-size:.85rem; color:#94a3b8; margin-top:2px; }

        /* Upload */
        .upload-section { background:#fff; border-radius:16px; padding:24px; border:1px solid #e2e8f0; margin-bottom:24px; }
        .upload-section h3 { margin:0 0 16px; font-size:1.1rem; }
        .upload-row { display:flex; gap:16px; align-items:flex-end; flex-wrap:wrap; }
        .dropzone { flex:1; min-width:200px; border:2px dashed #cbd5e1; border-radius:12px; padding:30px; text-align:center; cursor:pointer; transition:.2s; color:#64748b; }
        .dropzone:hover,.dropzone.drag-over { border-color:var(--primary); background:var(--primary-light); color:var(--primary); }
        .dropzone i { font-size:2rem; display:block; margin-bottom:8px; }
        .upload-opts { display:flex; flex-direction:column; gap:8px; }
        .upload-opts select,.upload-opts input { padding:8px 12px; border:1px solid #e2e8f0; border-radius:8px; font-size:.85rem; }
        .upload-actions { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
        .progress-bar { display:none; height:4px; background:#e2e8f0; border-radius:4px; overflow:hidden; margin-top:12px; }
        .progress-bar::after { content:''; display:block; height:100%; width:30%; background:var(--primary); border-radius:4px; animation:progress 1.5s infinite ease-in-out; }
        @keyframes progress { 0%{transform:translateX(-100%)} 100%{transform:translateX(400%)} }
        .template-links { margin-top:12px; font-size:.85rem; }
        .template-links a { color:var(--primary); text-decoration:none; margin-right:16px; font-weight:600; }

        /* Filters */
        .filter-bar { background:#fff; border-radius:16px; padding:16px 20px; border:1px solid #e2e8f0; margin-bottom:16px; display:flex; gap:12px; align-items:center; flex-wrap:wrap; }
        .filter-bar select,.filter-bar input { padding:8px 12px; border:1px solid #e2e8f0; border-radius:8px; font-size:.85rem; }
        .filter-bar input[type=text] { flex:1; min-width:180px; }
        .export-group { margin-left:auto; display:flex; gap:8px; }

        /* Bulk bar */
        .bulk-bar { display:none; background:#fef3c7; border:1px solid #f59e0b; border-radius:12px; padding:12px 20px; margin-bottom:12px; align-items:center; gap:12px; }
        .bulk-bar span { font-weight:700; color:#92400e; }

        /* Table */
        .table-wrap { background:#fff; border-radius:16px; border:1px solid #e2e8f0; overflow:hidden; }
        table { width:100%; border-collapse:collapse; }
        th,td { padding:12px 16px; text-align:left; border-bottom:1px solid #f1f5f9; font-size:.875rem; }
        th { background:#f8fafc; font-weight:700; color:#475569; font-size:.78rem; text-transform:uppercase; letter-spacing:.3px; }
        tr:hover { background:#f8fafc; }
        .num { width:40px; color:#94a3b8; }
        .q-text { max-width:300px; }
        .exam-col { max-width:120px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .answer-col { width:50px; font-weight:700; color:var(--primary); }
        .actions-col { width:80px; white-space:nowrap; }

        .badge { padding:3px 10px; border-radius:50px; font-size:.72rem; font-weight:700; }
        .badge-easy { background:#d1fae5; color:#065f46; }
        .badge-medium { background:#fef3c7; color:#92400e; }
        .badge-hard { background:#fce7f3; color:#9d174d; }

        .btn { padding:8px 16px; border-radius:8px; font-weight:600; font-size:.85rem; border:none; cursor:pointer; transition:.2s; display:inline-flex; align-items:center; gap:5px; text-decoration:none; }
        .btn-primary { background:var(--primary); color:#fff; }
        .btn-secondary { background:#fff; border:1px solid #cbd5e1; color:#475569; }
        .btn-danger { background:var(--danger); color:#fff; }
        .btn-success { background:var(--success); color:#fff; }
        .btn-sm { padding:6px 12px; font-size:.8rem; }
        .btn:hover { opacity:.9; transform:translateY(-1px); }
        .btn-icon { background:none; border:none; cursor:pointer; padding:6px; border-radius:6px; color:#64748b; font-size:1.1rem; transition:.2s; }
        .btn-icon:hover { background:var(--primary-light); color:var(--primary); }
        .btn-icon-danger:hover { background:#fce7f3; color:var(--danger); }

        /* Pagination */
        #pagination { display:flex; justify-content:space-between; align-items:center; padding:16px 20px; flex-wrap:wrap; gap:8px; }
        .pg-info { font-size:.85rem; color:#64748b; }
        .pg-btns { display:flex; gap:4px; }
        .pg-btns button { padding:6px 12px; border:1px solid #e2e8f0; background:#fff; border-radius:6px; cursor:pointer; font-size:.85rem; font-weight:600; }
        .pg-btns button:hover { background:var(--primary-light); }
        .pg-btns button.active { background:var(--primary); color:#fff; border-color:var(--primary); }
        .pg-btns button:disabled { opacity:.4; cursor:default; }
        .pg-dots { padding:6px 4px; color:#94a3b8; }

        /* Modals */
        .modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.5); z-index:1000; align-items:center; justify-content:center; }
        .modal-overlay.show { display:flex; }
        .modal { background:#fff; border-radius:20px; padding:32px; width:90%; max-width:600px; max-height:90vh; overflow-y:auto; box-shadow:0 25px 50px rgba(0,0,0,.15); }
        .modal h2 { margin:0 0 20px; color:var(--primary); }
        .modal label { font-size:.85rem; font-weight:600; color:#475569; display:block; margin:12px 0 4px; }
        .modal input,.modal select,.modal textarea { width:100%; padding:10px 12px; border:1px solid #e2e8f0; border-radius:8px; font-size:.9rem; box-sizing:border-box; }
        .modal textarea { resize:vertical; min-height:80px; }
        .modal-actions { display:flex; gap:10px; justify-content:flex-end; margin-top:20px; }
        .opt-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }

        /* Toast Notifications */
        #toast-container { position:fixed; top:20px; right:20px; z-index:9999; display:flex; flex-direction:column; gap:8px; }
        .toast { padding:14px 20px; border-radius:12px; font-size:.9rem; font-weight:600; display:flex; align-items:center; gap:10px; box-shadow:0 8px 24px rgba(0,0,0,.12); transform:translateX(120%); transition:transform .3s ease; min-width:280px; }
        .toast.show { transform:translateX(0); }
        .toast-success { background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0; }
        .toast-error { background:#fef2f2; color:#991b1b; border:1px solid #fecaca; }
        .toast-warning { background:#fffbeb; color:#92400e; border:1px solid #fde68a; }
        .toast-info { background:#eff6ff; color:#1e40af; border:1px solid #bfdbfe; }
        .toast i { font-size:1.2rem; }

        /* Select All Banner */
        .select-all-banner { display:none; background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:10px 16px; text-align:center; font-size:.85rem; color:#1e40af; }
        .select-all-banner a { color:var(--primary); font-weight:700; cursor:pointer; }

        /* Quick Preview Tooltip */
        .q-text { position:relative; cursor:pointer; }
        .q-text:hover::after { content:attr(data-preview); position:absolute; left:0; top:100%; z-index:100; background:#1e293b; color:#fff; padding:14px 18px; border-radius:12px; font-size:.82rem; line-height:1.5; max-width:400px; width:max-content; white-space:pre-wrap; box-shadow:0 8px 24px rgba(0,0,0,.2); pointer-events:none; }

        @media(max-width:768px) {
            .sidebar { display:none; }
            .main { padding:20px; }
            .stats-grid { grid-template-columns:1fr 1fr; }
            .upload-row { flex-direction:column; }
            .filter-bar { flex-direction:column; }
            .export-group { margin-left:0; }
        }
    </style>
</head>
<body>
    <input type="hidden" id="csrf_token" value="<?php echo htmlspecialchars(csrf_token()); ?>">

    <div class="sidebar">
        <h3 style="color:var(--text-main);margin-bottom:20px;"><?php echo strtoupper($_SESSION['role']); ?></h3>
        <ul>
            <li><a href="<?php echo $_SESSION['role']=='admin'?'admin_dashboard.php':'trainer_dashboard.php'; ?>"><i class="ph-bold ph-arrow-left"></i> Dashboard</a></li>
            <li><a href="exam_studio.php"><i class="ph-bold ph-exam"></i> Exam Studio</a></li>
            <li><a href="question_bank.php" style="background:var(--primary-light);color:var(--primary);"><i class="ph-bold ph-database"></i> Q-Bank</a></li>
        </ul>
    </div>

    <div class="main">
        <div class="header">
            <h1><i class="ph-duotone ph-database"></i> Question Bank</h1>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <button class="btn btn-success" onclick="openGeneratorModal()"><i class="ph-bold ph-magic-wand"></i> Smart Generator</button>
                <button class="btn btn-secondary" onclick="openCategoryModal()"><i class="ph-bold ph-tag"></i> Categories</button>
                <button class="btn btn-primary" onclick="openAddModal()"><i class="ph-bold ph-plus"></i> Add Question</button>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card"><div class="label">Total Questions</div><div class="value" id="stat-total">—</div></div>
            <div class="stat-card"><div class="label">Top Category</div><div class="value" id="stat-top-cat" style="font-size:1.1rem;">—</div></div>
            <div class="stat-card"><div class="label">By Difficulty</div><div class="value" id="stat-difficulty" style="font-size:1.1rem;">—</div></div>
            <div class="stat-card"><div class="label">Unattached</div><div class="value" id="stat-unattached">—</div><div class="sub">Not linked to any exam</div></div>
        </div>

        <!-- Upload -->
        <div class="upload-section">
            <h3><i class="ph-duotone ph-upload-simple"></i> Upload Questions</h3>
            <div class="upload-row">
                <div class="dropzone" id="dropzone">
                    <input type="file" id="upload-file" accept=".csv,.gift,.txt,.zip" hidden>
                    <i class="ph-duotone ph-cloud-arrow-up"></i>
                    <span id="drop-label">Drop .csv, .gift, or .zip here — or click to browse</span>
                </div>
                <div class="upload-opts">
                    <select id="upload-category">
                        <option value="General">Default Category</option>
                        <option value="Technical">Technical</option>
                        <option value="Aptitude">Aptitude</option>
                        <option value="Verbal">Verbal</option>
                        <option value="Logical Reasoning">Logical Reasoning</option>
                        <option value="General Knowledge">General Knowledge</option>
                    </select>
                    <select id="upload-difficulty">
                        <option value="Medium">Default Difficulty</option>
                        <option value="Easy">Easy</option>
                        <option value="Medium">Medium</option>
                        <option value="Hard">Hard</option>
                    </select>
                    <button class="btn btn-success btn-sm" id="upload-btn" onclick="uploadFile()">Upload to Bank</button>
                </div>
            </div>
            <div class="progress-bar" id="upload-progress"></div>
            <div class="template-links">
                <a href="api/question_bank.php?action=download_template&format=csv">📥 CSV Template</a>
                <a href="api/question_bank.php?action=download_template&format=gift">📥 GIFT Template</a>
            </div>
        </div>

        <!-- Filters -->
        <div class="filter-bar">
            <select id="filter-category"><option value="">All Categories</option></select>
            <select id="filter-difficulty">
                <option value="">All Difficulties</option>
                <option value="Easy">Easy</option>
                <option value="Medium">Medium</option>
                <option value="Hard">Hard</option>
            </select>
            <select id="filter-exam"><option value="">All Exams</option><option value="0">Unattached</option></select>
            <input type="text" id="filter-search" placeholder="🔍 Search questions...">
            <div class="export-group">
                <button class="btn btn-secondary btn-sm" onclick="exportAs('gift')">📥 GIFT</button>
                <button class="btn btn-secondary btn-sm" onclick="exportAs('xlsx')">📥 XLSX</button>
                <button class="btn btn-secondary btn-sm" onclick="exportAs('print')">🖨️ Print</button>
            </div>
        </div>

        <!-- Bulk bar -->
        <div class="bulk-bar" id="bulk-bar">
            <span><span id="bulk-count">0</span> selected</span>
            <button class="btn btn-primary btn-sm" onclick="openCreateExamModal()"><i class="ph-bold ph-exam"></i> Create Exam</button>
            <button class="btn btn-danger btn-sm" onclick="bulkDelete()"><i class="ph-bold ph-trash"></i> Delete Selected</button>
        </div>

        <!-- Table -->
        <div class="table-wrap">
            <div class="select-all-banner" id="select-all-banner">
                All 25 questions on this page are selected. <a onclick="selectAllMatchingQuestions()">Select all <strong id="select-all-total">0</strong> matching questions</a>
            </div>
            <table>
                <thead>
                    <tr>
                        <th style="width:30px"><input type="checkbox" onchange="toggleSelectAll(this.checked)"></th>
                        <th>#</th><th>Question</th><th>Category</th><th>Difficulty</th><th>Exam</th><th>Ans</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody id="table-body">
                    <tr><td colspan="8" style="text-align:center;padding:60px;color:#94a3b8;">Loading...</td></tr>
                </tbody>
            </table>
            <div id="pagination"></div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal-overlay" id="edit-modal">
        <div class="modal">
            <h2>✏️ Edit Question</h2>
            <input type="hidden" id="edit-id">
            <label>Question Text</label>
            <textarea id="edit-question"></textarea>
            <div class="opt-grid">
                <div><label>Option A</label><input id="edit-opt-a"></div>
                <div><label>Option B</label><input id="edit-opt-b"></div>
                <div><label>Option C</label><input id="edit-opt-c"></div>
                <div><label>Option D</label><input id="edit-opt-d"></div>
            </div>
            <div class="opt-grid">
                <div><label>Correct Answer</label><select id="edit-answer"><option value="a">A</option><option value="b">B</option><option value="c">C</option><option value="d">D</option></select></div>
                <div><label>Difficulty</label><select id="edit-difficulty"><option>Easy</option><option>Medium</option><option>Hard</option></select></div>
            </div>
            <label>Category</label><input id="edit-category">
            <div class="modal-actions">
                <button class="btn btn-secondary" onclick="closeModal('edit-modal')">Cancel</button>
                <button class="btn btn-primary" onclick="saveEdit()">Save Changes</button>
            </div>
        </div>
    </div>

    <!-- Add Modal -->
    <div class="modal-overlay" id="add-modal">
        <div class="modal">
            <h2>➕ Add Question</h2>
            <label>Question Text</label>
            <textarea id="add-question"></textarea>
            <div class="opt-grid">
                <div><label>Option A</label><input id="add-opt-a"></div>
                <div><label>Option B</label><input id="add-opt-b"></div>
                <div><label>Option C</label><input id="add-opt-c"></div>
                <div><label>Option D</label><input id="add-opt-d"></div>
            </div>
            <div class="opt-grid">
                <div><label>Correct Answer</label><select id="add-answer"><option value="a">A</option><option value="b">B</option><option value="c">C</option><option value="d">D</option></select></div>
                <div><label>Difficulty</label><select id="add-difficulty"><option>Easy</option><option>Medium</option><option>Hard</option></select></div>
            </div>
            <label>Category</label><input id="add-category">
            <div class="modal-actions">
                <button class="btn btn-secondary" onclick="closeModal('add-modal')">Cancel</button>
                <button class="btn btn-success" onclick="saveAdd()">Add Question</button>
            </div>
        </div>
    </div>

    <!-- Create Exam Modal -->
    <div class="modal-overlay" id="exam-modal">
        <div class="modal">
            <h2><i class="ph-duotone ph-exam" style="color:var(--primary)"></i> Create Exam from Selected</h2>
            <p style="color:#64748b;margin:-10px 0 20px;font-size:.9rem;">Selected questions will be <strong>copied</strong> into the new exam. Your bank stays intact.</p>
            <label>Exam Title *</label>
            <input id="exam-title" placeholder="e.g. Midterm Technical Assessment">
            <label>Duration (minutes)</label>
            <input type="number" id="exam-duration" value="20" min="5" max="180">
            <div id="exam-q-count" style="margin-top:12px;padding:12px;background:#eff6ff;border-radius:8px;font-size:.9rem;color:var(--primary);font-weight:600;"></div>
            <div class="modal-actions">
                <button class="btn btn-secondary" onclick="closeModal('exam-modal')">Cancel</button>
                <button class="btn btn-primary" onclick="createExamFromBank()"><i class="ph-bold ph-rocket-launch"></i> Create Exam</button>
            </div>
        </div>
    </div>

    <!-- Smart Generator Modal -->
    <div class="modal-overlay" id="gen-modal">
        <div class="modal" style="max-width:700px;">
            <h2><i class="ph-duotone ph-magic-wand" style="color:var(--success)"></i> Smart Exam Generator</h2>
            <p style="color:#64748b;margin:-10px 0 16px;font-size:.9rem;">Define rules to auto-pick random questions from the bank.</p>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px;">
                <div><label>Exam Title *</label><input id="gen-title" placeholder="e.g. Weekly Technical Quiz"></div>
                <div><label>Duration (min)</label><input type="number" id="gen-duration" value="20" min="5" max="180"></div>
            </div>
            <div style="font-weight:700;font-size:.85rem;color:#475569;margin-bottom:8px;">RULES <button class="btn btn-sm btn-secondary" onclick="addGenRule()" style="margin-left:8px;"><i class="ph-bold ph-plus"></i> Add Rule</button></div>
            <div id="gen-rules" style="display:flex;flex-direction:column;gap:8px;margin-bottom:16px;"></div>
            <div id="gen-summary" style="padding:12px;background:#ecfdf5;border-radius:8px;font-size:.9rem;color:#065f46;font-weight:600;display:none;"></div>
            <div class="modal-actions">
                <button class="btn btn-secondary" onclick="closeModal('gen-modal')">Cancel</button>
                <button class="btn btn-success" onclick="generateExam()"><i class="ph-bold ph-rocket-launch"></i> Generate Exam</button>
            </div>
        </div>
    </div>

    <!-- Category Manager Modal -->
    <div class="modal-overlay" id="cat-modal">
        <div class="modal">
            <h2><i class="ph-duotone ph-tag" style="color:var(--primary)"></i> Category Manager</h2>
            <div id="cat-list" style="margin-bottom:20px;"></div>
            <hr style="border:none;border-top:1px solid #e2e8f0;margin:16px 0;">
            <div style="font-weight:700;font-size:.85rem;color:#475569;margin-bottom:8px;">RENAME CATEGORY</div>
            <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:8px;align-items:end;">
                <div><label>From</label><select id="cat-rename-from"></select></div>
                <div><label>To</label><input id="cat-rename-to" placeholder="New name"></div>
                <button class="btn btn-primary btn-sm" onclick="renameCategory()">Rename</button>
            </div>
            <div class="modal-actions" style="margin-top:20px;">
                <button class="btn btn-secondary" onclick="closeModal('cat-modal')">Close</button>
            </div>
        </div>
    </div>

    <script src="scripts/question_bank.js"></script>
</body>
</html>
