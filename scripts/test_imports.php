<?php
// scripts/test_imports.php

function test_csv_parsing($file, $type)
{
    echo "Testing $type CSV: $file\n";
    if (!file_exists($file)) {
        echo "❌ File not found!\n";
        return;
    }

    $handle = fopen($file, "r");
    if (!$handle) {
        echo "❌ Could not open file!\n";
        return;
    }

    $row_count = 0;
    while (($data = fgetcsv($handle, 1000, ",", "\"", "\\")) !== FALSE) {
        $row_count++;

        // Simulate the logic used in the actual scripts
        if ($row_count === 1) {
            $data[0] = preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $data[0]);
            echo "Row 1 (Header Candidate): " . implode(" | ", $data) . "\n";
        }

        if ($type == 'exam') {
            if ($row_count === 1 && stripos(trim($data[0]), 'Question Text') !== false) {
                echo "ℹ️ Skipped Header Row\n";
                continue;
            }
            if (count($data) < 6) {
                echo "⚠️ Row $row_count skipped (insufficient columns)\n";
                continue;
            }
            echo "✅ Row $row_count parsed: {$data[0]} (Ans: {$data[5]})\n";
        } elseif ($type == 'student') {
            // Header mapping logic
            if ($row_count === 1) {
                $map = [];
                foreach ($data as $i => $col) {
                    $col = preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $col);
                    $map[strtolower(trim($col))] = $i;
                }
                print_r($map);
                $expected = ['username', 'email', 'batch', 'year'];
                foreach ($expected as $col) {
                    if (!isset($map[$col])) {
                        echo "❌ Missing column: $col\n";
                    } else {
                        echo "✅ Found column: $col\n";
                    }
                }
                continue;
            }
            echo "✅ Row $row_count parsed.\n";
        }
    }
    fclose($handle);
    echo "\n";
}

test_csv_parsing(__DIR__ . '/../sample_exam.csv', 'exam');
test_csv_parsing(__DIR__ . '/../sample_students.csv', 'student');
?>