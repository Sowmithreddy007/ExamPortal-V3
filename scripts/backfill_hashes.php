<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../controllers/ExamStudioController.php';

echo "Starting SHA1 hash backfill...\n";

$controller = new ExamStudioController($conn);

// Fetch ALL questions to update everything to strict SHA1
$sql = "SELECT id, question_text FROM ExamPortal_exam_questions";
$result = $conn->query($sql);

if ($result->num_rows > 0) {
    echo "Found " . $result->num_rows . " questions to update.\n";

    $count = 0;
    while ($row = $result->fetch_assoc()) {
        $hash = $controller->generateHash($row['question_text']);
        $id = $row['id'];

        $updateSql = "UPDATE ExamPortal_exam_questions SET indexed_hash = '$hash' WHERE id = $id";
        $conn->query($updateSql);

        $count++;
        if ($count % 100 == 0) {
            echo "Processed $count questions...\n";
        }
    }
    echo "Completed! Updated $count questions to SHA1 format.\n";
} else {
    echo "No questions found.\n";
}
?>