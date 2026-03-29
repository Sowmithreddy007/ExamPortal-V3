<?php
// Script to prefix all tables with ExamPortal_
// Run this from the root of the project: php scripts/rename_tables.php

$root = __DIR__ . '/../';
$prefix = 'ExamPortal_';

$tables = [
    'engine_user' => 'ExamPortal_engine_user',
    'exam_questions' => 'ExamPortal_exam_questions',
    'exam_results' => 'ExamPortal_exam_results',
    'exam_schedules' => 'ExamPortal_exam_schedules',
    'exams' => 'ExamPortal_exams'
];

$extensions = ['php', 'sql'];
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)
);

echo "Starting table rename...\n";

foreach ($files as $file) {
    if (!in_array($file->getExtension(), $extensions)) {
        continue;
    }

    // Skip this script itself and the full_install.sql which is already updated (or we should skip artifacts dir)
    if (strpos($file->getPathname(), 'rename_tables.php') !== false)
        continue;
    if (strpos($file->getPathname(), '.gemini') !== false)
        continue;

    $content = file_get_contents($file->getPathname());
    $original_content = $content;

    foreach ($tables as $old => $new) {
        // Special handling for 'exams' to avoid variables like $exams
        if ($old === 'exams') {
            // Regex to match 'exams' that is NOT preceded by $
            // And usually surrounded by SQL markers or whitespace
            // We'll replace mostly known SQL patterns

            $patterns = [
                "/\bFROM\s+exams\b/i",
                "/\bJOIN\s+exams\b/i",
                "/\bUPDATE\s+exams\b/i",
                "/\bINTO\s+exams\b/i",
                "/\bTABLE\s+exams\b/i",
                "/`exams`/", // Backticked
                "/\bexams\.id\b/", // Alias usage
                "/\bexams\.title\b/",
                "/\bexams\.is_active\b/",
                "/\bexams\.created_at\b/"
            ];

            foreach ($patterns as $p) {
                // Determine replacement string based on what was matched, but easier to just use callbacks or specific strings
                // Actually, for specific sql keywords it's easier:
                $content = preg_replace_callback($p, function ($matches) use ($new) {
                    return str_ireplace('exams', $new, $matches[0]);
                }, $content);
            }
        } else {
            // content-based replacement for others (they are unique enough)
            // But strict word boundary is better
            // Also avoid replacing if already prefixed (idempotency)
            if (strpos($content, $new) === false) {
                $content = preg_replace("/(?<!\$)\b" . preg_quote($old, '/') . "\b/", $new, $content);
            }
        }
    }

    if ($content !== $original_content) {
        file_put_contents($file->getPathname(), $content);
        echo "Updated: " . $file->getFilename() . "\n";
    }
}

echo "Done!\n";
?>