<?php
require_once __DIR__ . '/db.php';

if (isset($argv[1]) && $argv[1] === 'db') {
    $examRes = $conn->query("SELECT id, title, created_at FROM ExamPortal_exams ORDER BY id DESC LIMIT 5");
    while ($exam = $examRes->fetch_assoc()) {
        echo "EXAM {$exam['id']}: {$exam['title']} ({$exam['created_at']})" . PHP_EOL;
    }

    echo str_repeat('=', 60) . PHP_EOL;

    $result = $conn->query("SELECT exam_id, id, question_text, option_a, option_b, option_c, option_d FROM ExamPortal_exam_questions ORDER BY id DESC LIMIT 6");

    while ($row = $result->fetch_assoc()) {
        echo "Exam ID: " . $row['exam_id'] . " | QID: " . $row['id'] . PHP_EOL;
        echo "Q: " . $row['question_text'] . PHP_EOL;
        echo "A: " . $row['option_a'] . PHP_EOL;
        echo "B: " . $row['option_b'] . PHP_EOL;
        echo "C: " . $row['option_c'] . PHP_EOL;
        echo "D: " . $row['option_d'] . PHP_EOL;
        echo str_repeat('-', 40) . PHP_EOL;
    }
    exit(0);
}

$file = $argv[1] ?? '';
$start = isset($argv[2]) ? max(1, (int) $argv[2]) : 1;
$end = isset($argv[3]) ? max($start, (int) $argv[3]) : $start + 80;

if ($file === '' || !is_file($file)) {
    fwrite(STDERR, "Usage: php tmp_inspect_options.php <file> <start> <end> OR php tmp_inspect_options.php db" . PHP_EOL);
    exit(1);
}

$lines = file($file);
for ($lineNumber = $start; $lineNumber <= $end; $lineNumber++) {
    $idx = $lineNumber - 1;
    if (isset($lines[$idx])) {
        echo $lineNumber . ':' . $lines[$idx];
    }
}
