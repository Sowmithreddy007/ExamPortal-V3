<?php
session_start();
require_once 'db.php';
require_once 'YearHelper.php';

// Disable time limit for large uploads
set_time_limit(0);

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    die("Unauthorized");
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['student_file'])) {
    die("No file uploaded");
}

$file = $_FILES['student_file'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

if ($ext !== 'csv') {
    die("Only CSV files are allowed.");
}

$handle = fopen($file['tmp_name'], 'r');
if (!$handle) {
    die("Could not open file.");
}

// Read Header
$header = fgetcsv($handle, 1000, ",", "\"", "\\");
// normalized header check
$expected = ['username', 'email', 'batch', 'year'];

// Map header positions
$map = [];
foreach ($header as $i => $col) {
    // Remove BOM and non-printable characters from the first column or all columns
    $col = preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $col);
    $map[strtolower(trim($col))] = $i;
}

// Check required columns
foreach ($expected as $col) {
    if (!isset($map[$col])) {
        die("Missing required column: $col");
    }
}

$stats = [
    'added' => 0,
    'updated' => 0,
    'errors' => 0,
    'error_details' => []
];

$row_num = 1;
while (($data = fgetcsv($handle, 1000, ",", "\"", "\\")) !== FALSE) {
    $row_num++;

    // Skip empty rows
    if (empty(array_filter($data)))
        continue;

    $username = trim($data[$map['username']] ?? '');
    $email = trim($data[$map['email']] ?? '');
    $batch = trim($data[$map['batch']] ?? '');
    $rawYear = trim($data[$map['year']] ?? '');
    $year = YearHelper::parseYearValue($rawYear);
    $password = trim($data[$map['password']] ?? 'student123'); // Optional

    if (empty($email) || empty($username)) {
        $stats['errors']++;
        $stats['error_details'][] = "Row $row_num: Missing email or username";
        continue;
    }

    if ($year === null) {
        $stats['errors']++;
        $stats['error_details'][] = "Row $row_num: Invalid year value '{$rawYear}'";
        continue;
    }

    // Check if user exists
    $stmt = $conn->prepare("SELECT id FROM ExamPortal_engine_user WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $res = $stmt->get_result();

    if ($res->num_rows > 0) {
        // Update
        $u_row = $res->fetch_assoc();
        $uid = $u_row['id'];

        $update = $conn->prepare("UPDATE ExamPortal_engine_user SET batch = ?, year = ? WHERE id = ?");
        $update->bind_param("sii", $batch, $year, $uid);
        if ($update->execute()) {
            $stats['updated']++;
        } else {
            $stats['errors']++;
            $stats['error_details'][] = "Row $row_num: Update failed - " . $conn->error;
        }
        $update->close();
    } else {
        // Insert
        // Default role = user
        $role = 'user';
        $hashed_pass = password_hash($password, PASSWORD_DEFAULT);

        $insert = $conn->prepare("INSERT INTO ExamPortal_engine_user (username, email, password, role, batch, year) VALUES (?, ?, ?, ?, ?, ?)");
        $insert->bind_param("sssssi", $username, $email, $hashed_pass, $role, $batch, $year);

        if ($insert->execute()) {
            $stats['added']++;
        } else {
            $stats['errors']++;
            $stats['error_details'][] = "Row $row_num: Insert failed - " . $conn->error;
        }
        $insert->close();
    }
    $stmt->close();
}

fclose($handle);

// Output stats page (simple for now)
?>
<!DOCTYPE html>
<html>

<head>
    <title>Import Result</title>
    <link rel="stylesheet" href="styles/style.css">
    <style>
        body {
            padding: 40px;
            background: #f8fafc;
            font-family: 'Inter', sans-serif;
        }

        .card {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            max-width: 600px;
            margin: 0 auto;
        }

        .stat {
            font-size: 1.1rem;
            margin-bottom: 10px;
        }

        .success {
            color: #166534;
        }

        .warning {
            color: #854d0e;
        }

        .error {
            color: #991b1b;
        }
    </style>
</head>

<body>
    <div class="card">
        <h2 style="margin-top:0;">Import Complete</h2>
        <div class="stat success">✅ Added:
            <?php echo $stats['added']; ?>
        </div>
        <div class="stat warning">🔄 Updated:
            <?php echo $stats['updated']; ?>
        </div>
        <div class="stat error">❌ Errors:
            <?php echo $stats['errors']; ?>
        </div>

        <?php if (!empty($stats['error_details'])): ?>
            <div
                style="background:#fef2f2; padding:15px; border-radius:8px; margin-top:20px; max-height:200px; overflow-y:auto;">
                <h4 style="margin-top:0; color:#991b1b;">Error Log:</h4>
                <?php foreach ($stats['error_details'] as $err): ?>
                    <div style="font-size:0.9rem; margin-bottom:5px; color:#ef4444;">
                        <?php echo htmlspecialchars($err); ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <a href="student_list.php" class="btn"
            style="background:var(--accent); color:white; text-decoration:none; display:inline-block; margin-top:20px; padding:10px 20px; border-radius:6px;">Back
            to Student List</a>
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
