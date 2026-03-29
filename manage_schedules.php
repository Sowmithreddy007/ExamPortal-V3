<?php
session_start();
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    header("Location: login.php");
    exit();
}
require_once 'db.php';
require_once 'YearHelper.php';

// Handle Creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_schedule'])) {
    $exam_id = intval($_POST['exam_id']);
    $batches = $_POST['batches'] ?? []; // Array
    $grad_year_label = $_POST['grad_year_label'];
    $grad_year = YearHelper::getGradYearFromLabel($grad_year_label);
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];
    $is_active = intval($_POST['is_active']);
    
    if (empty($batches)) {
        $error = "Please select at least one batch.";
    } else {
        $sql = "INSERT INTO ExamPortal_exam_schedules (exam_id, batch_name, grad_year, start_time, end_time, is_active) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        
        if ($stmt) {
            foreach ($batches as $batch) {
                $stmt->bind_param("isissi", $exam_id, $batch, $grad_year, $start_time, $end_time, $is_active);
                $stmt->execute();
            }
            $stmt->close();
            $msg = "Schedule created successfully!";
        } else {
            $error = "Error creating schedule.";
        }
    }
}

// Handle Delete
if (isset($_GET['delete_id'])) {
    $id = intval($_GET['delete_id']);
    $conn->query("DELETE FROM ExamPortal_exam_schedules WHERE id = $id");
    header("Location: manage_schedules.php");
    exit();
}

// Fetch Schedules
$sql = "SELECT s.*, e.title 
        FROM ExamPortal_exam_schedules s 
        JOIN ExamPortal_exams e ON s.exam_id = e.id 
        ORDER BY s.start_time DESC";
$result = $conn->query($sql);

// Fetch Active Exams for Dropdown
$exams_res = $conn->query("SELECT id, title FROM ExamPortal_exams WHERE is_active = 1");

$dashboardLink = $_SESSION['role'] == 'admin' ? 'admin_dashboard.php' : 'trainer_dashboard.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Schedules - ENGINE</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <link rel="stylesheet" href="styles/style.css">
    <style>
        body {
            background-color: #f8fafc;
            margin: 0;
            padding: 0;
        }

        .full-width-canvas {
            max-width: 1200px;
            margin: 0 auto;
            padding: 40px 20px;
        }

        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.95rem;
            font-weight: 500;
            color: #64748b;
            margin-bottom: 30px;
        }

        .breadcrumb a {
            color: var(--accent, #3b82f6);
            text-decoration: none;
            transition: color 0.2s;
        }

        .breadcrumb a:hover {
            color: #2563eb;
            text-decoration: underline;
        }

        .breadcrumb span {
            color: #cbd5e1;
        }

        .page-header {
            margin-bottom: 30px;
        }

        .form-card {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
            margin-bottom: 40px;
        }

        .form-card h3 {
            margin-top: 0;
            margin-bottom: 25px;
            font-size: 1.25rem;
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 15px;
            color: #0f172a;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 24px;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        label {
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 0.9rem;
            color: #475569;
        }

        input,
        select {
            padding: 12px 16px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-family: inherit;
            background-color: #f8fafc;
            color: #1e293b;
            transition: all 0.2s ease;
        }

        input:focus, select:focus {
            outline: none;
            border-color: #3b82f6;
            background-color: white;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }

        .checkbox-group {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            padding: 12px 16px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background-color: #f8fafc;
        }

        .checkbox-group label {
            margin-bottom: 0;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
        }

        .btn-submit {
            background: var(--accent, #3b82f6);
            color: white;
            border: none;
            margin-top: 30px;
            padding: 14px 28px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 1rem;
            cursor: pointer;
            transition: background-color 0.2s, transform 0.1s;
            display: block;
            width: 100%;
        }

        .btn-submit:hover {
            background: #2563eb;
        }

        .btn-submit:active {
            transform: scale(0.98);
        }

        .table-section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .live-filter {
            position: relative;
            width: 300px;
        }

        .live-filter input {
            width: 100%;
            padding-left: 40px;
            background-color: white;
        }

        .live-filter i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 1.2rem;
        }

        .table-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 16px 24px;
            text-align: left;
            border-bottom: 1px solid #f1f5f9;
        }

        th {
            background: #f8fafc;
            font-weight: 600;
            color: #475569;
            text-transform: uppercase;
            font-size: 0.8rem;
            letter-spacing: 0.05em;
        }

        tbody tr:hover {
            background-color: #f8fafc;
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            display: inline-block;
        }

        .status-active {
            background: #d1fae5;
            color: #065f46;
        }

        .status-upcoming {
            background: #eff6ff;
            color: #1e40af;
        }

        .status-ended {
            background: #f1f5f9;
            color: #64748b;
        }
    </style>
</head>

<body>
    <div class="full-width-canvas">
        
        <div class="breadcrumb">
            <a href="<?php echo $dashboardLink; ?>"><i class="ph-bold ph-house"></i> Dashboard</a>
            <span>/</span>
            <span style="color: #0f172a; font-weight: 600;">Manage Schedules</span>
        </div>

        <div class="page-header">
            <h1 class="page-title" style="margin-top: 0; font-size: 2.25rem;">Exam Schedules</h1>
            <p class="page-subtitle" style="color: #64748b; font-size: 1.1rem; margin-top: 8px;">Create and control access windows for each batch.</p>
        </div>

        <?php if (isset($msg)): ?>
            <div style="background:#dcfce7; color:#166534; padding:16px; border-radius:8px; margin-bottom:24px; font-weight: 500; border: 1px solid #bbf7d0;">
                <i class="ph-bold ph-check-circle" style="vertical-align: middle; margin-right: 8px; font-size: 1.2rem;"></i> <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error)): ?>
            <div style="background:#fee2e2; color:#b91c1c; padding:16px; border-radius:8px; margin-bottom:24px; font-weight: 500; border: 1px solid #fecaca;">
                <i class="ph-bold ph-warning-circle" style="vertical-align: middle; margin-right: 8px; font-size: 1.2rem;"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="form-card">
            <h3><i class="ph-bold ph-calendar-plus" style="vertical-align: middle; margin-right: 8px; color: var(--accent, #3b82f6);"></i> Create New Schedule</h3>
            <form method="POST">
                <input type="hidden" name="create_schedule" value="1">
                <div class="form-grid">
                    <div class="form-group" style="grid-column: 1 / -1;">
                        <label>Exam</label>
                        <select name="exam_id" required>
                            <option value="">Select Exam</option>
                            <?php while ($ex = $exams_res->fetch_assoc()): ?>
                                <option value="<?php echo $ex['id']; ?>"><?php echo htmlspecialchars($ex['title']); ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Batches</label>
                        <div class="checkbox-group">
                            <label><input type="checkbox" name="batches[]" value="A"> Batch A</label>
                            <label><input type="checkbox" name="batches[]" value="B"> Batch B</label>
                            <label><input type="checkbox" name="batches[]" value="C"> Batch C</label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Academic Year</label>
                        <select name="grad_year_label" required>
                            <?php 
                            $options = YearHelper::getYearDropdownOptions();
                            foreach ($options as $val => $label) {
                                echo "<option value=\"".htmlspecialchars($val)."\">".htmlspecialchars($label)."</option>";
                            }
                            ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Start Time</label>
                        <input type="datetime-local" name="start_time" required>
                    </div>

                    <div class="form-group">
                        <label>End Time</label>
                        <input type="datetime-local" name="end_time" required>
                    </div>

                    <div class="form-group" style="grid-column: 1 / -1;">
                        <label>Status</label>
                        <select name="is_active">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>
                
                <button type="submit" class="btn-submit">
                    <i class="ph-bold ph-check" style="vertical-align: middle; margin-right: 5px;"></i> Create Schedule
                </button>
            </form>
        </div>

        <div class="table-section-header">
            <h3 style="margin: 0; font-size: 1.25rem; color: #0f172a;">Active & Upcoming Schedules</h3>
            <div class="live-filter">
                <i class="ph-bold ph-magnifying-glass"></i>
                <input type="text" id="scheduleFilter" placeholder="Filter by target..." autocomplete="off">
            </div>
        </div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Exam</th>
                        <th>Target</th>
                        <th>Start Time</th>
                        <th>End Time</th>
                        <th>Active</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="scheduleTableBody">
                    <?php
                    $now = time();
                    while ($row = $result->fetch_assoc()):
                        $status = 'ended';
                        $start = strtotime($row['start_time']);
                        $end = strtotime($row['end_time']);

                        if ($now >= $start && $now <= $end)
                            $status = 'active';
                        elseif ($now < $start)
                            $status = 'upcoming';
                            
                        // Use YearHelper to display the user-friendly label
                        $yearLabel = YearHelper::getLabelFromGradYear($row['grad_year']);
                        ?>
                        <tr class="schedule-row">
                            <td style="font-weight:600; color: #1e293b;"><?php echo htmlspecialchars($row['title']); ?></td>
                            <td class="target-col">
                                <span style="background:#f1f5f9; padding:4px 10px; border-radius:6px; font-size:0.85rem; font-weight: 500; color: #475569; border: 1px solid #e2e8f0;">
                                    Batch <?php echo htmlspecialchars($row['batch_name']); ?> / <?php echo htmlspecialchars($yearLabel); ?>
                                </span>
                            </td>
                            <td style="color: #475569;"><?php echo date('M d, Y H:i', $start); ?></td>
                            <td style="color: #475569;"><?php echo date('M d, Y H:i', $end); ?></td>
                            <td>
                                <?php if ($row['is_active']): ?>
                                    <span style="color:var(--success, #10b981); font-weight:bold;"><i class="ph-fill ph-check-circle" style="vertical-align: middle;"></i> Yes</span>
                                <?php else: ?>
                                    <span style="color:var(--danger, #ef4444); font-weight:bold;"><i class="ph-fill ph-x-circle" style="vertical-align: middle;"></i> No</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $status; ?>"><?php echo ucfirst($status); ?></span>
                            </td>
                            <td>
                                <a href="?delete_id=<?php echo $row['id']; ?>"
                                    style="color:var(--danger, #ef4444); text-decoration:none; font-weight:600; padding: 6px 12px; border-radius: 6px; background: #fee2e2; transition: background 0.2s;"
                                    onclick="return confirm('Are you sure you want to delete this schedule?')"
                                    onmouseover="this.style.background='#fecaca'"
                                    onmouseout="this.style.background='#fee2e2'">
                                    <i class="ph-bold ph-trash" style="vertical-align: middle; margin-right: 4px;"></i> Delete
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    
                    <?php if ($result->num_rows === 0): ?>
                        <tr>
                            <td colspan="7" style="text-align: center; padding: 40px; color: #64748b;">
                                <i class="ph-thin ph-calendar-blank" style="font-size: 3rem; margin-bottom: 10px; display: block; color: #cbd5e1;"></i>
                                No schedules found. Create one above!
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <script>
        // Vanilla JS Live Filter Implementation
        document.addEventListener('DOMContentLoaded', () => {
            const filterInput = document.getElementById('scheduleFilter');
            const tableRows = document.querySelectorAll('.schedule-row');

            filterInput.addEventListener('input', function() {
                const searchTerm = this.value.toLowerCase().trim();

                tableRows.forEach(row => {
                    // Check search term against Exam title and Target (Batch/Year)
                    const titleText = row.querySelector('td:nth-child(1)').textContent.toLowerCase();
                    const targetText = row.querySelector('.target-col').textContent.toLowerCase();
                    
                    if (titleText.includes(searchTerm) || targetText.includes(searchTerm)) {
                        row.style.display = '';
                    } else {
                        row.style.display = 'none';
                    }
                });
            });
        });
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