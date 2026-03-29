<?php
session_start();
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    header("Location: login.php");
    exit();
}
require_once 'db.php';

// Handle Delete
if (isset($_POST['delete_id'])) {
    $id = intval($_POST['delete_id']);
    // Cascade delete questions first (manual safety)
    $conn->query("DELETE FROM ExamPortal_exam_questions WHERE exam_id = $id");
    $conn->query("DELETE FROM ExamPortal_exams WHERE id = $id");
    header("Location: manage_exams.php?msg=deleted");
    exit();
}

// Handle Toggle Active
if (isset($_POST['toggle_id'])) {
    $id = intval($_POST['toggle_id']);
    $current = intval($_POST['current_status']);
    $new = $current ? 0 : 1;
    $conn->query("UPDATE ExamPortal_exams SET is_active = $new WHERE id = $id");
    header("Location: manage_exams.php?msg=updated");
    exit();
}

// Fetch Exams
$sql = "SELECT e.*, COUNT(q.id) as question_count 
        FROM ExamPortal_exams e 
        LEFT JOIN ExamPortal_exam_questions q ON e.id = q.exam_id 
        GROUP BY e.id 
        ORDER BY e.created_at DESC";
$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Exams - ENGINE</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <link rel="stylesheet" href="styles/style.css">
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
        body { font-family: 'Inter', sans-serif; background: var(--bg-body); color: var(--text-main); display: flex; min-height: 100vh; }
        .sidebar { width: 260px; background: white; padding: 30px 20px; border-right: 1px solid #e2e8f0; }
        .sidebar ul { list-style: none; padding: 0; }
        .sidebar li a { display: block; padding: 12px; color: #64748b; text-decoration: none; font-weight: 600; border-radius: 8px; margin-bottom: 5px; }
        .sidebar li a:hover { background: var(--primary-light); color: var(--primary); }
        .main { flex: 1; padding: 40px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .header h1 { color: var(--primary); font-size: 2rem; font-weight: 800; }
        
        .btn { padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 600; font-size: 0.9rem; border: none; cursor: pointer; transition: 0.2s; }
        .btn-primary { background: var(--primary); color: white; }
        .btn-edit { background: var(--warning); color: white; margin-right: 5px; }
        .btn-delete { background: var(--danger); color: white; }
        .btn-toggle { background: #cbd5e1; color: #475569; }
        .btn-active { background: var(--success); color: white; }
        
        .table-container { background: white; border-radius: 20px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 15px 20px; text-align: left; border-bottom: 1px solid #f1f5f9; }
        th { background: #f8fafc; font-weight: 700; color: #475569; font-size: 0.85rem; text-transform: uppercase; }
        tr:last-child td { border-bottom: none; }
        tr:hover { background: #f8fafc; }
        
        .badge { padding: 4px 10px; border-radius: 50px; font-size: 0.75rem; font-weight: 700; }
        .badge-active { background: #d1fae5; color: #065f46; }
        .badge-inactive { background: #f1f5f9; color: #64748b; }
    </style>
</head>
<body>
    <div class="sidebar">
        <h3 style="color:var(--text-main); margin-bottom:20px;"><?php echo strtoupper($_SESSION['role']); ?></h3>
        <ul>
            <li><a href="<?php echo $_SESSION['role'] == 'admin' ? 'admin_dashboard.php' : 'trainer_dashboard.php'; ?>"><i class="ph-bold ph-arrow-left"></i> Dashboard</a></li>
            <li><a href="upload_exam.php"><i class="ph-bold ph-plus-circle"></i> Create New Exam</a></li>
        </ul>
    </div>
    
    <div class="main">
        <div class="header">
            <h1>Manage Exams 🛠️</h1>
            <a href="upload_exam.php" class="btn btn-primary">+ Create New</a>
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
                    <?php if ($result->num_rows > 0): ?>
                        <?php while($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td>#<?php echo $row['id']; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['title']); ?></strong>
                                    <div style="font-size:0.8rem; color:#64748b;"><?php echo date('M d, Y', strtotime($row['created_at'])); ?></div>
                                </td>
                                <td><?php echo $row['duration_minutes']; ?> mins</td>
                                <td><?php echo $row['question_count']; ?></td>
                                <td>
                                    <span class="badge <?php echo $row['is_active'] ? 'badge-active' : 'badge-inactive'; ?>">
                                        <?php echo $row['is_active'] ? 'ACTIVE' : 'HIDDEN'; ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="display:flex; gap:5px;">
                                        <form method="POST" style="display:inline;">
                                            <input type="hidden" name="toggle_id" value="<?php echo $row['id']; ?>">
                                            <input type="hidden" name="current_status" value="<?php echo $row['is_active']; ?>">
                                            <button type="submit" class="btn <?php echo $row['is_active'] ? 'btn-active' : 'btn-toggle'; ?>" title="Toggle Visibility">
                                                <?php echo $row['is_active'] ? '👁️' : '🚫'; ?>
                                            </button>
                                        </form>
                                        
                                        <a href="edit_exam.php?id=<?php echo $row['id']; ?>" class="btn btn-edit">✏️ Edit</a>
                                        
                                        <form method="POST" onsubmit="return confirm('Are you sure? This will delete the exam and all its questions.');" style="display:inline;">
                                            <input type="hidden" name="delete_id" value="<?php echo $row['id']; ?>">
                                            <button type="submit" class="btn btn-delete">🗑️</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="6" style="text-align:center; padding:30px;">No exams found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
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
