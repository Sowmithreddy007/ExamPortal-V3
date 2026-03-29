<?php
// Script to simulate and verify student management logic
require_once __DIR__ . '/../db.php';
session_start();
$_SESSION['role'] = 'admin'; // Simulate Admin

echo "--- Starting Verification ---\n";

// 1. Test CSV Import Logic
echo "\n[Test 1] CSV Import Logic...\n";
$csv_content = "username,email,batch,year,password\nTestUser,testimport@example.com,A,2026,pass123\nExistingUser,existing@example.com,B,2025,pass123";
$temp_csv = tempnam(sys_get_temp_dir(), 'test_csv');
file_put_contents($temp_csv, $csv_content);

$handle = fopen($temp_csv, 'r');
fgetcsv($handle); // Header
$map = ['username' => 0, 'email' => 1, 'batch' => 2, 'year' => 3, 'password' => 4];

while (($data = fgetcsv($handle)) !== FALSE) {
    $email = $data[1];
    $username = $data[0];
    $batch = $data[2];
    $year = $data[3];

    // Cleanup first
    $conn->query("DELETE FROM ExamPortal_engine_user WHERE email = '$email'");

    // Insert
    $pass = password_hash('pass123', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO ExamPortal_engine_user (username, email, password, role, batch, year) VALUES (?, ?, ?, 'user', ?, ?)");
    $stmt->bind_param("ssssi", $username, $email, $pass, $batch, $year);
    if ($stmt->execute()) {
        echo "Inserted $email successfully.\n";
    } else {
        echo "Failed to insert $email: " . $conn->error . "\n";
    }
}
fclose($handle);
unlink($temp_csv);

// 2. Test API Update Logic
echo "\n[Test 2] API Update Logic...\n";
// Get the user we just added
$res = $conn->query("SELECT id FROM ExamPortal_engine_user WHERE email = 'testimport@example.com'");
if ($row = $res->fetch_assoc()) {
    $id = $row['id'];
    $new_batch = 'C';

    $stmt = $conn->prepare("UPDATE ExamPortal_engine_user SET batch = ? WHERE id = ?");
    $stmt->bind_param("si", $new_batch, $id);
    if ($stmt->execute()) {
        echo "Updated Batch for ID $id to $new_batch.\n";
    } else {
        echo "Failed to update batch.\n";
    }

    // Verify Update
    $verify = $conn->query("SELECT batch FROM ExamPortal_engine_user WHERE id = $id")->fetch_assoc();
    if ($verify['batch'] === 'C') {
        echo "✅ Update Verified.\n";
    } else {
        echo "❌ Update Verification Failed. Got: " . $verify['batch'] . "\n";
    }
} else {
    echo "❌ Could not find test user for update test.\n";
}

// 3. Test Remove Batch
echo "\n[Test 3] Remove Batch Logic...\n";
if (isset($id)) {
    $stmt = $conn->prepare("UPDATE ExamPortal_engine_user SET batch = NULL, year = NULL WHERE id = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        echo "Removed Batch for ID $id.\n";
    }

    $verify = $conn->query("SELECT batch, year FROM ExamPortal_engine_user WHERE id = $id")->fetch_assoc();
    if (is_null($verify['batch']) && is_null($verify['year'])) {
        echo "✅ Removal Verified.\n";
    } else {
        echo "❌ Removal Verification Failed.\n";
    }

    // Cleanup
    $conn->query("DELETE FROM ExamPortal_engine_user WHERE id = $id");
    echo "Cleaned up test user.\n";
}

echo "\n--- Verification Complete ---\n";
?>