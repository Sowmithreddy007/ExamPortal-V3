<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../YearHelper.php';

$legacyMap = [
    1 => YearHelper::parseYearValue('1'),
    2 => YearHelper::parseYearValue('2'),
    3 => YearHelper::parseYearValue('3'),
    4 => YearHelper::parseYearValue('4'),
];

$summary = [];

foreach ($legacyMap as $legacyYear => $targetYear) {
    if ($targetYear === null) {
        continue;
    }

    $stmt = $conn->prepare("UPDATE ExamPortal_engine_user SET year = ? WHERE role = 'user' AND year = ?");
    $stmt->bind_param("ii", $targetYear, $legacyYear);
    $stmt->execute();

    $summary[] = [
        'from' => $legacyYear,
        'to' => $targetYear,
        'affected' => $stmt->affected_rows
    ];

    $stmt->close();
}

foreach ($summary as $row) {
    echo "Converted year {$row['from']} to {$row['to']} for {$row['affected']} student(s)." . PHP_EOL;
}
