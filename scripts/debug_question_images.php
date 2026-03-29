<?php
require_once __DIR__ . '/../db.php';

$filter = isset($argv[1]) ? trim((string) $argv[1]) : '';

if ($filter === '') {
    $sql = "SELECT id, exam_id, question_text, image_path
            FROM ExamPortal_exam_questions
            WHERE image_path IS NOT NULL AND image_path <> ''
            ORDER BY id DESC
            LIMIT 20";
    $stmt = $conn->prepare($sql);
} else {
    $sql = "SELECT id, exam_id, question_text, image_path
            FROM ExamPortal_exam_questions
            WHERE question_text LIKE CONCAT('%', ?, '%')
            ORDER BY id DESC
            LIMIT 20";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $filter);
}

if (!$stmt) {
    echo "Failed to prepare statement: " . $conn->error . PHP_EOL;
    exit(1);
}

$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    echo "No matching rows found." . PHP_EOL;
    exit(0);
}

while ($row = $res->fetch_assoc()) {
    $id = intval($row['id']);
    $examId = intval($row['exam_id']);
    $text = trim((string) ($row['question_text'] ?? ''));
    $imagePath = trim((string) ($row['image_path'] ?? ''));

    $localPath = '';
    $exists = 'NO';
    if ($imagePath !== '' && !preg_match('/^https?:\/\//i', $imagePath)) {
        $normalized = ltrim(str_replace('\\', '/', $imagePath), '/');
        $localPath = realpath(__DIR__ . '/../' . $normalized);
        $exists = $localPath && file_exists($localPath) ? 'YES' : 'NO';
    }

    echo "Q#{$id} | Exam {$examId}" . PHP_EOL;
    echo "  Text: " . $text . PHP_EOL;
    echo "  image_path: " . ($imagePath === '' ? '(empty)' : $imagePath) . PHP_EOL;
    if ($localPath !== '') {
        echo "  local_file: " . $localPath . PHP_EOL;
        echo "  file_exists: " . $exists . PHP_EOL;
    }
    echo str_repeat('-', 60) . PHP_EOL;
}

$stmt->close();

