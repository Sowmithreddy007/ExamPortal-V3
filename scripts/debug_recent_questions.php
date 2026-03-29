<?php
require_once __DIR__ . '/../db.php';

$res = $conn->query("SELECT id, exam_id, question_text, image_path FROM ExamPortal_exam_questions ORDER BY id DESC LIMIT 40");
if (!$res) {
    echo "Query failed: " . $conn->error . PHP_EOL;
    exit(1);
}

while ($row = $res->fetch_assoc()) {
    echo $row['id'] . " | exam " . $row['exam_id'] . " | " . ($row['image_path'] === null ? 'NULL' : $row['image_path']) . " | " . $row['question_text'] . PHP_EOL;
}

