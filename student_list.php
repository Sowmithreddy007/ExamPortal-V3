<?php
session_start();
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    header("Location: login.php");
    exit();
}
require_once 'db.php';
require_once 'YearHelper.php';

// Prepare stats display
$statsFile = __DIR__ . '/storage/student_stats.json';
$stats = [
    'total_students' => 0,
    'unassigned_students' => 0,
    'active_in_exam' => 0,
    'last_updated' => 'Never'
];

if (file_exists($statsFile)) {
    $fileData = json_decode(file_get_contents($statsFile), true);
    if ($fileData) {
        $stats = $fileData;
    }
} else {
    // If cron hasn't run yet, let's just do a basic fallback count for total
    $res = $conn->query("SELECT COUNT(id) as total FROM ExamPortal_engine_user WHERE role='user'");
    if ($res) {
        $stats['total_students'] = $res->fetch_assoc()['total'];
        $stats['last_updated'] = 'Live fallback (Cron not run)';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Management - ENGINE</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- Load Tailwind and Phosphor -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <link rel="stylesheet" href="styles/style.css">
    <style>
        body {
            background-color: #f8fafc;
            margin: 0;
            padding: 0;
        }

        .sticky-toolbar {
            position: sticky;
            top: 64px;
            /* Below Top Nav */
            z-index: 40;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid #e2e8f0;
            padding: 16px 0;
            margin-bottom: 24px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 24px;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-right: 16px;
        }

        .data-table {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            overflow: hidden;
            border: 1px solid #e2e8f0;
        }

        .data-table table {
            width: 100%;
            border-collapse: collapse;
        }

        .data-table th,
        .data-table td {
            padding: 14px 20px;
            text-align: left;
            border-bottom: 1px solid #f1f5f9;
        }

        .data-table th {
            background: #f8fafc;
            font-weight: 600;
            color: #475569;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.05em;
        }

        /* Zebra striping */
        .data-table tbody tr:nth-child(even) {
            background-color: #fafaf9;
        }

        .data-table tbody tr:hover {
            background-color: #f1f5f9;
        }

        /* Kebab Dropdown */
        .kebab-menu {
            position: relative;
            display: inline-block;
        }

        .kebab-button {
            background: transparent;
            border: none;
            color: #64748b;
            font-size: 1.5rem;
            cursor: pointer;
            padding: 4px 8px;
            border-radius: 4px;
        }

        .kebab-button:hover {
            background: #e2e8f0;
            color: #0f172a;
        }

        .kebab-dropdown {
            display: none;
            position: absolute;
            right: 0;
            top: 100%;
            background: white;
            min-width: 160px;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            z-index: 50;
            overflow: hidden;
        }

        .kebab-menu.active .kebab-dropdown {
            display: block;
        }

        .kebab-item {
            display: block;
            width: 100%;
            text-align: left;
            padding: 10px 16px;
            background: none;
            border: none;
            font-size: 0.9rem;
            color: #334155;
            cursor: pointer;
        }

        .kebab-item:hover {
            background: #f1f5f9;
        }

        .kebab-item.danger {
            color: #e11d48;
        }

        .kebab-item.danger:hover {
            background: #ffe4e6;
        }

        /* Floating Bulk Action Bar */
        .bulk-action-bar {
            position: fixed;
            bottom: -100px;
            left: 50%;
            transform: translateX(-50%);
            background: #1e293b;
            color: white;
            padding: 16px 24px;
            border-radius: 50px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.2);
            display: flex;
            align-items: center;
            gap: 20px;
            z-index: 100;
            transition: bottom 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .bulk-action-bar.visible {
            bottom: 30px;
        }

        .btn-bulk {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-bulk:hover {
            background: rgba(255, 255, 255, 0.2);
        }

        .btn-bulk.danger {
            color: #fca5a5;
        }

        .btn-bulk.danger:hover {
            background: rgba(239, 68, 68, 0.2);
        }

        /* Loader */
        .loader {
            border: 3px solid #f3f3f3;
            border-top: 3px solid #3b82f6;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            animation: spin 1s linear infinite;
            display: inline-block;
            vertical-align: middle;
        }

        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        /* Modal Styles inline override */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(4px);
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }

        .modal-content {
            background: white;
            padding: 32px;
            border-radius: 16px;
            width: 450px;
            max-width: 90%;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }
    </style>
</head>

<body>
    <?php include 'nav.php'; ?>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

        <div class="flex justify-between items-end mb-8">
            <div>
                <h1 class="text-3xl font-bold text-slate-900">Student Management</h1>
                <p class="text-slate-500 mt-1">High-performance roster operations and batch control.</p>
            </div>
            <div class="flex gap-3">
                <a href="sample_students.csv"
                    class="flex items-center gap-2 px-4 py-2 bg-white border border-slate-300 text-slate-700 rounded-lg hover:bg-slate-50 font-medium transition"
                    download>
                    <i class="ph-bold ph-download-simple"></i> Template
                </a>
                <button onclick="openImportModal()"
                    class="flex items-center gap-2 px-4 py-2 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 font-medium transition shadow-sm">
                    <i class="ph-bold ph-upload-simple"></i> Bulk Import
                </button>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon bg-blue-100 text-blue-600"><i class="ph-fill ph-users"></i></div>
                <div>
                    <p class="text-sm font-medium text-slate-500 uppercase tracking-wider">Total Students</p>
                    <p class="text-2xl font-bold text-slate-900"><?php echo number_format($stats['total_students']); ?>
                    </p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-amber-100 text-amber-600"><i class="ph-fill ph-warning-circle"></i></div>
                <div>
                    <p class="text-sm font-medium text-slate-500 uppercase tracking-wider">Unassigned</p>
                    <p class="text-2xl font-bold text-slate-900">
                        <?php echo number_format($stats['unassigned_students']); ?></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bg-emerald-100 text-emerald-600"><i class="ph-fill ph-check-circle"></i></div>
                <div>
                    <p class="text-sm font-medium text-slate-500 uppercase tracking-wider">Active In Exam</p>
                    <p class="text-2xl font-bold text-slate-900"><?php echo number_format($stats['active_in_exam']); ?>
                    </p>
                </div>
            </div>
        </div>
        <p class="text-xs text-slate-400 mb-6 text-right">Stats last cached:
            <?php echo htmlspecialchars($stats['last_updated']); ?></p>

        <!-- Sticky Toolbar for Filters -->
        <div class="sticky-toolbar">
            <div class="flex flex-wrap gap-4 items-center">
                <div class="relative flex-1 min-w-[250px] max-w-md">
                    <i class="ph-bold ph-magnifying-glass absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input type="text" id="searchInput" placeholder="Search by name or email..."
                        class="w-full pl-10 pr-4 py-2.5 border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500">
                </div>

                <select id="batchFilter"
                    class="py-2.5 px-4 border border-slate-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500">
                    <option value="">All Batches</option>
                    <option value="A">Batch A</option>
                    <option value="B">Batch B</option>
                    <option value="C">Batch C</option>
                </select>

                <select id="yearFilter"
                    class="py-2.5 px-4 border border-slate-300 rounded-lg bg-white focus:ring-2 focus:ring-indigo-500">
                    <option value="">All Years</option>
                    <?php
                    $options = YearHelper::getYearDropdownOptions();
                    foreach ($options as $val => $label) {
                        $actualYear = YearHelper::getGradYearFromLabel($val);
                        echo "<option value=\"$actualYear\">$label</option>";
                    }
                    ?>
                </select>

                <button id="applyFiltersBtn"
                    class="px-5 py-2.5 bg-indigo-600 text-white rounded-lg font-medium hover:bg-indigo-700 transition shadow-sm">
                    Filter
                </button>
            </div>
        </div>

        <!-- Data Table -->
        <div class="data-table">
            <table id="studentsTable">
                <thead>
                    <tr>
                        <th style="width: 40px;"><input type="checkbox" id="selectAll"
                                class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"></th>
                        <th style="width: 110px;">ID</th>
                        <th>Student Name</th>
                        <th>Email</th>
                        <th>Batch</th>
                        <th>Academic Year</th>
                        <th style="text-align: center;">Avg Score</th>
                        <th style="text-align: center;">Exams</th>
                        <th style="width: 80px; text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    <tr>
                        <td colspan="7" class="text-center py-10">
                            <div class="loader"></div> Loading students...
                        </td>
                    </tr>
                </tbody>
            </table>

            <!-- Pagination Footer -->
            <div class="bg-slate-50 px-6 py-4 flex items-center justify-between border-t border-slate-200">
                <div class="text-sm text-slate-500">
                    Showing <span id="pageStart" class="font-medium text-slate-900">0</span> to <span id="pageEnd"
                        class="font-medium text-slate-900">0</span> of <span id="totalItems"
                        class="font-medium text-slate-900">0</span> results
                </div>
                <div class="flex gap-2">
                    <button id="prevPageBtn"
                        class="px-4 py-2 border border-slate-300 rounded text-sm font-medium bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed">Previous</button>
                    <button id="nextPageBtn"
                        class="px-4 py-2 border border-slate-300 rounded text-sm font-medium bg-white text-slate-700 hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed">Next</button>
                </div>
            </div>
        </div>

    </div>

    <!-- Floating Bulk Action Bar -->
    <div id="bulkActionBar" class="bulk-action-bar">
        <div>
            <span id="selectedCount" class="font-bold text-indigo-300">0</span> students selected
        </div>
        <div class="h-6 w-px bg-slate-600 mx-2"></div>
        <button onclick="bulkOpenYearModal()" class="btn-bulk"><i class="ph-bold ph-calendar"></i> Set Year</button>
        <button onclick="bulkRemoveBatch()" class="btn-bulk"><i class="ph-bold ph-minus-circle"></i> Remove
            Batch</button>
        <button onclick="bulkDelete()" class="btn-bulk danger"><i class="ph-bold ph-trash"></i> Delete Selected</button>
        <button onclick="clearSelection()" class="btn-bulk"
            style="margin-left:auto; background: none; color: #94a3b8;"><i class="ph-bold ph-x"></i></button>
    </div>

    <!-- Edit Single Student Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <h3 class="text-xl font-bold mb-4 text-slate-900">Edit Student</h3>
            <form id="editForm" onsubmit="handleUpdate(event)">
                <input type="hidden" name="id" id="edit_id">
                <div class="mb-4">
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Name</label>
                    <input type="text" name="username" id="edit_username"
                        class="w-full px-3 py-2 border border-slate-300 rounded focus:ring-2 focus:ring-indigo-500"
                        required>
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Email</label>
                    <input type="email" name="email" id="edit_email"
                        class="w-full px-3 py-2 border border-slate-300 rounded focus:ring-2 focus:ring-indigo-500"
                        required>
                </div>
                <div class="grid grid-cols-2 gap-4 mb-6">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Batch</label>
                        <select name="batch" id="edit_batch"
                            class="w-full px-3 py-2 border border-slate-300 rounded focus:ring-2 focus:ring-indigo-500">
                            <option value="">None</option>
                            <option value="A">A</option>
                            <option value="B">B</option>
                            <option value="C">C</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1">Year</label>
                        <select name="year" id="edit_year"
                            class="w-full px-3 py-2 border border-slate-300 rounded focus:ring-2 focus:ring-indigo-500">
                            <option value="">None</option>
                            <?php
                            foreach ($options as $val => $label) {
                                $actualYear = YearHelper::getGradYearFromLabel($val);
                                echo "<option value=\"$actualYear\">$label</option>";
                            }
                            ?>
                        </select>
                    </div>
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closeModal('editModal')"
                        class="px-4 py-2 bg-slate-100 text-slate-700 rounded hover:bg-slate-200 font-medium transition">Cancel</button>
                    <button type="submit"
                        class="px-4 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700 font-medium transition">Save
                        Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Bulk Update Year Modal -->
    <div id="bulkYearModal" class="modal">
        <div class="modal-content">
            <h3 class="text-xl font-bold mb-4 text-slate-900">Set Year for Selected Students</h3>
            <div class="mb-6">
                <label class="block text-sm font-semibold text-slate-700 mb-1">Academic Year</label>
                <select id="bulk_year_select"
                    class="w-full px-3 py-2 border border-slate-300 rounded focus:ring-2 focus:ring-indigo-500">
                    <?php
                    foreach ($options as $val => $label) {
                        $actualYear = YearHelper::getGradYearFromLabel($val);
                        echo "<option value=\"$actualYear\">$label</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="flex justify-end gap-3">
                <button type="button" onclick="closeModal('bulkYearModal')"
                    class="px-4 py-2 bg-slate-100 text-slate-700 rounded hover:bg-slate-200 font-medium transition">Cancel</button>
                <button type="button" onclick="executeBulkYear()"
                    class="px-4 py-2 bg-indigo-600 text-white rounded hover:bg-indigo-700 font-medium transition">Update
                    Year</button>
            </div>
        </div>
    </div>

    <!-- Import Modal -->
    <div id="importModal" class="modal">
        <div class="modal-content">
            <h3 class="text-xl font-bold mb-4 text-slate-900">Bulk Import Students</h3>
            <p class="text-sm text-slate-500 mb-6">Upload a CSV with columns: <code>username, email, batch, year</code>.
                Duplicates will be updated.</p>
            <form action="import_students.php" method="POST" enctype="multipart/form-data">
                <input type="file" name="student_file" accept=".csv" required
                    class="block w-full text-sm text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 mb-6">
                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closeModal('importModal')"
                        class="px-4 py-2 bg-slate-100 text-slate-700 rounded hover:bg-slate-200 font-medium transition">Cancel</button>
                    <button type="submit"
                        class="px-4 py-2 bg-emerald-600 text-white rounded hover:bg-emerald-700 font-medium transition">Upload</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Store current state
        let currentPage = 1;
        const limitPerPage = 50;
        let selectedRowIds = new Set();
        let totalPages = 1;

        // Configuration Map for Year Labels generated strictly by YearHelper via PHP array injected to JS
        const yearMap = {
            <?php
            // Create Reverse Map to display labels on frontend
            $currentYearInt = intval(date('Y'));
            for ($i = -5; $i <= 5; $i++) {
                $tgt = $currentYearInt + $i;
                $lbl = YearHelper::getLabelFromGradYear($tgt);
                echo "\"$tgt\": \"$lbl\",\n";
            }
            ?>
        };

        function getYearLabel(yearVal) {
            if (!yearVal) return '-';
            const normalized = String(yearVal).trim();
            if (normalized === '1') return '1st Year';
            if (normalized === '2') return '2nd Year';
            if (normalized === '3') return '3rd Year';
            if (normalized === '4') return '4th Year';
            return yearMap[yearVal] || `${yearVal} (Unknown)`;
        }

        document.addEventListener('DOMContentLoaded', () => {
            fetchStudents();

            document.getElementById('applyFiltersBtn').addEventListener('click', () => {
                currentPage = 1;
                fetchStudents();
            });

            document.getElementById('prevPageBtn').addEventListener('click', () => {
                if (currentPage > 1) { currentPage--; fetchStudents(); }
            });

            document.getElementById('nextPageBtn').addEventListener('click', () => {
                if (currentPage < totalPages) { currentPage++; fetchStudents(); }
            });

            // Handle Select All
            document.getElementById('selectAll').addEventListener('change', (e) => {
                const checkboxes = document.querySelectorAll('.row-checkbox');
                checkboxes.forEach(cb => {
                    cb.checked = e.target.checked;
                    if (e.target.checked) selectedRowIds.add(cb.value);
                    else selectedRowIds.delete(cb.value);
                });
                updateBulkActionBar();
            });

            // Handle clicking anywhere to close kebab menu
            document.addEventListener('click', (e) => {
                if (!e.target.closest('.kebab-menu')) {
                    document.querySelectorAll('.kebab-menu').forEach(i => i.classList.remove('active'));
                }
            });
        });

        async function fetchStudents() {
            const tableBody = document.getElementById('tableBody');
            tableBody.innerHTML = '<tr><td colspan="7" class="text-center py-10"><div class="loader"></div> Loading...</td></tr>';

            const search = document.getElementById('searchInput').value;
            const batch = document.getElementById('batchFilter').value;
            const year = document.getElementById('yearFilter').value;

            try {
                const response = await fetch(`api/manage_students.php?action=fetch_page&page=${currentPage}&limit=${limitPerPage}&search=${encodeURIComponent(search)}&batch=${encodeURIComponent(batch)}&year=${encodeURIComponent(year)}`);
                const result = await response.json();

                if (result.success) {
                    renderTable(result.data.data, result.data);
                    updatePagination(result.data);
                } else {
                    tableBody.innerHTML = `<tr><td colspan="7" class="text-center py-10 text-red-500">Error loading data.</td></tr>`;
                }
            } catch (err) {
                tableBody.innerHTML = `<tr><td colspan="7" class="text-center py-10 text-red-500">Network Error.</td></tr>`;
            }
        }

        function renderTable(data, meta) {
            const tableBody = document.getElementById('tableBody');
            tableBody.innerHTML = '';

            if (data.length === 0) {
                tableBody.innerHTML = '<tr><td colspan="7" class="text-center py-10 text-slate-500">No students found matching the criteria.</td></tr>';
                return;
            }

            data.forEach((user, index) => {
                const tr = document.createElement('tr');
                const isChecked = selectedRowIds.has(user.id.toString()) ? 'checked' : '';
                const serialNumber = meta.total - (((meta.page - 1) * meta.limit) + index);

                const batchBadge = user.batch
                    ? `<span class="bg-slate-100 text-slate-700 py-1 px-3 rounded-md text-xs font-bold border border-slate-200 shadow-sm">${user.batch}</span>`
                    : `<span class="text-slate-400">-</span>`;

                const avgScore = user.avg_score ? parseFloat(user.avg_score).toFixed(1) : '-';
                const examsTaken = user.exams_taken || 0;
                const scoreColor = user.avg_score >= 75 ? 'text-emerald-600' : (user.avg_score < 50 ? 'text-red-600' : 'text-slate-600');

                tr.innerHTML = `
                    <td><input type="checkbox" value="${user.id}" class="row-checkbox rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" ${isChecked}></td>
                    <td class="text-slate-500 font-mono text-xs" title="Database ID: ${user.id}">#${serialNumber}</td>
                    <td class="font-semibold text-slate-800">${user.username}</td>
                    <td class="text-slate-500">${user.email}</td>
                    <td>${batchBadge}</td>
                    <td class="text-slate-600 font-medium">${getYearLabel(user.year)}</td>
                    <td style="text-align: center;" class="font-bold ${scoreColor}">${avgScore}${avgScore !== '-' ? '%' : ''}</td>
                    <td style="text-align: center;" class="font-medium text-slate-600">${examsTaken}</td>
                    <td style="text-align: center;">
                        <div class="kebab-menu">
                            <button onclick="toggleMenu(event, this)" class="kebab-button"><i class="ph-bold ph-dots-three-vertical"></i></button>
                            <div class="kebab-dropdown">
                                <button onclick='openEditModal(${JSON.stringify(user).replace(/'/g, "&#39;")})' class="kebab-item"><i class="ph-bold ph-pencil-simple mr-2"></i> Edit Student</button>
                                <a href="results_history.php?user_id=${user.id}" class="kebab-item"><i class="ph-bold ph-chart-line-up mr-2"></i> View History</a>
                                ${user.batch ? `<button onclick="singleRemoveBatch(${user.id})" class="kebab-item"><i class="ph-bold ph-minus-circle mr-2"></i> Remove Batch</button>` : ''}
                            </div>
                        </div>
                    </td>
                `;
                tableBody.appendChild(tr);
            });

            // Re-bind row checkbox events
            document.querySelectorAll('.row-checkbox').forEach(cb => {
                cb.addEventListener('change', (e) => {
                    if (e.target.checked) selectedRowIds.add(e.target.value);
                    else selectedRowIds.delete(e.target.value);
                    updateBulkActionBar();
                });
            });

            // Ensure select all state is accurate
            const allChecked = data.length > 0 && Array.from(document.querySelectorAll('.row-checkbox')).every(c => c.checked);
            document.getElementById('selectAll').checked = allChecked;
        }

        function updatePagination(meta) {
            document.getElementById('totalItems').innerText = meta.total;
            totalPages = meta.pages || 1;

            let start = 0;
            let end = 0;
            if (meta.total > 0) {
                start = ((meta.page - 1) * meta.limit) + 1;
                end = Math.min(meta.page * meta.limit, meta.total);
            }

            document.getElementById('pageStart').innerText = start;
            document.getElementById('pageEnd').innerText = end;

            document.getElementById('prevPageBtn').disabled = (meta.page <= 1);
            document.getElementById('nextPageBtn').disabled = (meta.page >= meta.pages);
        }

        function toggleMenu(e, btn) {
            e.stopPropagation();
            // Close all
            document.querySelectorAll('.kebab-menu').forEach(i => i.classList.remove('active'));
            // Open clicked
            btn.parentElement.classList.add('active');
        }

        // Bulk Actions
        function updateBulkActionBar() {
            const bar = document.getElementById('bulkActionBar');
            const targetCount = selectedRowIds.size;
            document.getElementById('selectedCount').innerText = targetCount;

            if (targetCount > 0) {
                bar.classList.add('visible');
            } else {
                bar.classList.remove('visible');
            }
        }

        function clearSelection() {
            selectedRowIds.clear();
            document.querySelectorAll('.row-checkbox').forEach(cb => cb.checked = false);
            document.getElementById('selectAll').checked = false;
            updateBulkActionBar();
        }

        // --- Extracted API Call logic ---
        async function runBulkApi(action, extraData = {}) {
            if (selectedRowIds.size === 0) return;
            const ids = Array.from(selectedRowIds);

            const formData = new FormData();
            formData.append('action', action);
            formData.append('ids', JSON.stringify(ids));
            for (let key in extraData) formData.append(key, extraData[key]);

            try {
                const res = await fetch('api/manage_students.php', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.success) {
                    clearSelection();
                    fetchStudents(); // Refresh data quietly
                } else {
                    alert('Error: ' + data.error);
                }
            } catch (err) {
                alert('API Request failed');
            }
        }

        async function bulkRemoveBatch() {
            if (!confirm(`Are you sure you want to remove ${selectedRowIds.size} student(s) from their batch?`)) return;
            await runBulkApi('bulk_remove_batch');
        }

        async function bulkDelete() {
            if (!confirm(`WARNING: Deleting ${selectedRowIds.size} student(s) is permanent. Continue?`)) return;
            await runBulkApi('bulk_delete');
        }

        function bulkOpenYearModal() {
            document.getElementById('bulkYearModal').style.display = 'flex';
        }

        async function executeBulkYear() {
            const y = document.getElementById('bulk_year_select').value;
            closeModal('bulkYearModal');
            await runBulkApi('bulk_update_year', { year: y });
        }

        // Single Actions
        async function singleRemoveBatch(id) {
            if (!confirm('Are you sure you want to remove this student from their batch?')) return;
            const formData = new FormData();
            formData.append('action', 'remove_batch');
            formData.append('id', id);

            try {
                const res = await fetch('api/manage_students.php', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.success) fetchStudents();
                else alert('Error: ' + data.error);
            } catch (err) { alert('Request failed'); }
        }

        // Modals
        function openEditModal(user) {
            document.getElementById('edit_id').value = user.id;
            document.getElementById('edit_username').value = user.username;
            document.getElementById('edit_email').value = user.email;
            document.getElementById('edit_batch').value = user.batch || '';
            document.getElementById('edit_year').value = user.year || '';
            document.getElementById('editModal').style.display = 'flex';
        }

        function openImportModal() { document.getElementById('importModal').style.display = 'flex'; }
        function closeModal(id) { document.getElementById(id).style.display = 'none'; }

        async function handleUpdate(e) {
            e.preventDefault();
            const formData = new FormData(e.target);
            formData.append('action', 'update');
            try {
                const res = await fetch('api/manage_students.php', { method: 'POST', body: formData });
                const data = await res.json();
                if (data.success) {
                    closeModal('editModal');
                    fetchStudents();
                } else {
                    alert('Error: ' + data.error);
                }
            } catch (err) { alert('Request failed'); }
        }

        window.onclick = function (event) {
            if (event.target.classList.contains('modal')) {
                event.target.style.display = 'none';
            }
        }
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
