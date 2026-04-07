<?php
require_once __DIR__ . '/../db.php';

echo "Latest users:" . PHP_EOL;
$latest = $conn->query("SELECT id, username, email, role, batch, year FROM ExamPortal_engine_user ORDER BY id DESC LIMIT 15");
while ($row = $latest->fetch_assoc()) {
    echo implode(' | ', [
        $row['id'],
        $row['username'],
        $row['email'],
        $row['role'],
        $row['batch'] ?? '',
        $row['year'] ?? ''
    ]) . PHP_EOL;
}

echo PHP_EOL . "Year distribution:" . PHP_EOL;
$dist = $conn->query("SELECT role, year, COUNT(*) AS total FROM ExamPortal_engine_user GROUP BY role, year ORDER BY role ASC, year DESC LIMIT 30");
while ($row = $dist->fetch_assoc()) {
    echo implode(' | ', [
        $row['role'],
        $row['year'] ?? 'NULL',
        $row['total']
    ]) . PHP_EOL;
}
