<?php
require_once __DIR__ . '/db.php';

$result = $conn->query("SELECT id, option_a, option_b, option_c, option_d FROM ExamPortal_exam_questions");
if (!$result) {
    fwrite(STDERR, "Failed to read questions." . PHP_EOL);
    exit(1);
}

$updated = 0;
$stmt = $conn->prepare("UPDATE ExamPortal_exam_questions SET option_a = ?, option_b = ?, option_c = ?, option_d = ? WHERE id = ?");

while ($row = $result->fetch_assoc()) {
    $options = [
        (string) ($row['option_a'] ?? ''),
        (string) ($row['option_b'] ?? ''),
        (string) ($row['option_c'] ?? ''),
        (string) ($row['option_d'] ?? '')
    ];

    $changed = false;
    for ($i = 0; $i <= 1; $i++) {
        $part1 = trim($options[$i]);
        $part2 = trim($options[$i + 1]);
        $part3 = trim($options[$i + 2]);

        if (strcasecmp($part1, '<img src') === 0
            && preg_match('/^["\']https?:\/\//i', $part2)
            && preg_match('/["\']>$/', $part3)
        ) {
            $options[$i] = $part1 . '=' . $part2 . '=' . $part3;
            $options[$i + 1] = '';
            $options[$i + 2] = '';
            $changed = true;
            break;
        }
    }

    if ($changed) {
        $questionId = (int) $row['id'];
        $stmt->bind_param('ssssi', $options[0], $options[1], $options[2], $options[3], $questionId);
        $stmt->execute();
        $updated++;
        echo "Repaired question ID {$questionId}" . PHP_EOL;
    }
}

echo "Total repaired: {$updated}" . PHP_EOL;
