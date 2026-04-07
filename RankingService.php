<?php
require_once 'db.php';

class RankingService
{
    private $params;

    public function __construct()
    {
        // No connection needed for file-based system
    }

    private function leaderboardFilePath($exam_id, $batch, $year, $schedule_id = 0)
    {
        $schedule_id = intval($schedule_id);
        if ($schedule_id > 0) {
            return __DIR__ . "/storage/rankings/leaderboard_{$exam_id}_{$schedule_id}_{$batch}_{$year}.json";
        }
        return __DIR__ . "/storage/rankings/leaderboard_{$exam_id}_{$batch}_{$year}.json";
    }

    /**
     * Get a single student's rank and percentile from the static JSON file
     */
    public function getStudentStats($exam_id, $user_id, $batch, $year, $schedule_id = 0)
    {
        // Look for the leaderboard file
        $file = $this->leaderboardFilePath($exam_id, $batch, $year, $schedule_id);

        if (!file_exists($file)) {
            return ['rank' => 'Pending', 'percentile' => 'Pending', 'total' => 0];
        }

        $json_data = file_get_contents($file);
        $leaderboard = json_decode($json_data, true);

        if (!$leaderboard) {
            return ['rank' => 'Pending', 'percentile' => 'Pending', 'total' => 0];
        }

        // Find the user in the leaderboard
        // Since it's an array of objects, we might need to search. 
        // For O(1) lookup, the cron should ideally save a map, but for now we iterate or array_column
        // Optimization: The JSON could be a map "user_id" => data. 
        // Assuming the file structure from the Requirement: "Write results into... leaderboard_{exam_id}.json"

        $total_participants = count($leaderboard);
        $rank = 'N/A';
        $percentile = 'N/A';
        $found = false;

        foreach ($leaderboard as $entry) {
            if ($entry['user_id'] == $user_id) {
                $rank = $entry['rank'];
                $found = true;
                break;
            }
        }

        if ($found) {
            $percentile = (($total_participants - $rank) / $total_participants) * 100;
        }

        return [
            'rank' => $rank,
            'percentile' => is_numeric($percentile) ? round($percentile, 1) : $percentile,
            'total' => $total_participants
        ];
    }

    /**
     * Get leaderboard for Admin/Trainer View
     */
    public function getLeaderboard($exam_id, $batch, $year, $page = 1, $per_page = 50, $schedule_id = 0)
    {
        $file = $this->leaderboardFilePath($exam_id, $batch, $year, $schedule_id);

        if (!file_exists($file)) {
            return [];
        }

        $json_data = file_get_contents($file);
        $leaderboard = json_decode($json_data, true);

        if (!$leaderboard) {
            return [];
        }

        // Pagination
        $start = ($page - 1) * $per_page;
        return array_slice($leaderboard, $start, $per_page);
    }

    /**
     * Get Top N for Student View
     */
    public function getTopN($exam_id, $batch, $year, $n = 5, $schedule_id = 0)
    {
        $file = $this->leaderboardFilePath($exam_id, $batch, $year, $schedule_id);

        if (!file_exists($file)) {
            return [];
        }

        $json_data = file_get_contents($file);
        $leaderboard = json_decode($json_data, true);


        return array_slice($leaderboard, 0, $n);
    }

    /**
     * Process Buffer and Update Rankings (Can be called via Cron or Web)
     */
    public function processBuffer()
    {
        global $conn; // Use global db connection

        // Prevent concurrent runs (basic lock)
        $lock_file = __DIR__ . '/cron/process_ranks.lock';
        if (file_exists($lock_file) && (time() - filemtime($lock_file)) < 60) {
            return "Process already running or ran recently.";
        }
        touch($lock_file);

        $buffer_dir = __DIR__ . '/storage/exam_buffer/';
        $rankings_dir = __DIR__ . '/storage/rankings/';

        if (!is_dir($rankings_dir))
            mkdir($rankings_dir, 0755, true);

        // 1. Scan and Import
        $files = glob($buffer_dir . '*.json');
        $processed_count = 0;
        $updated_exams = [];
        $batch_size = 100;
        $files_chunked = array_chunk($files, $batch_size);

        foreach ($files_chunked as $chunk) {
            foreach ($chunk as $file) {
                $data = json_decode(file_get_contents($file), true);
                if (!$data) {
                    @unlink($file);
                    continue;
                }

                $user_id = $data['user_id'];
                $exam_id = $data['exam_id'];
                $schedule_id = intval($data['schedule_id'] ?? 0);
                $score = $data['score'];
                $total_questions = $data['total_questions'];
                $time_taken = $data['time_taken'];
                $exam_name = trim((string) ($data['exam_title'] ?? ''));
                if ($exam_name === '') {
                    $exam_name = ucfirst($data['category']) . " Exam";
                }

                $category = $data['category'] ?? null;

                // Insert result with category so downstream reporting can split by category.
                $stmt = $conn->prepare("INSERT INTO ExamPortal_exam_results (user_id, exam_id, schedule_id, exam_name, category, score, total_questions, time_taken) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("iiissiii", $user_id, $exam_id, $schedule_id, $exam_name, $category, $score, $total_questions, $time_taken);
                $stmt->execute();
                $stmt->close();

                $batch = $data['batch'] ?? 'A';
                $year = $data['year'] ?? date('Y');
                $key = "{$exam_id}_{$schedule_id}_{$batch}_{$year}";
                $updated_exams[$key] = [
                    'exam_id' => $exam_id,
                    'schedule_id' => $schedule_id,
                    'exam_name' => $exam_name,
                    'batch' => $batch,
                    'year' => $year
                ];

                unlink($file);
                $processed_count++;
            }
        }

        // 2. Generate Leaderboards
        foreach ($updated_exams as $meta) {
            $exam_id = $meta['exam_id'];
            $schedule_id = intval($meta['schedule_id'] ?? 0);
            $batch = $meta['batch'];
            $year = $meta['year'];

            $sql = "SELECT u.id as user_id, u.username, r.score, r.time_taken, r.total_questions, (r.score + (1 - (r.time_taken / (r.total_questions * 60)))) as composite_score
                    FROM ExamPortal_exam_results r
                    JOIN ExamPortal_engine_user u ON r.user_id = u.id
                    WHERE u.batch = ? AND u.year = ? AND r.exam_id = ?
                    AND (
                        (? > 0 AND r.schedule_id = ?)
                        OR
                        (? = 0 AND (r.schedule_id IS NULL OR r.schedule_id = 0))
                    )
                    ORDER BY r.score DESC, r.time_taken ASC";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param("siiiii", $batch, $year, $exam_id, $schedule_id, $schedule_id, $schedule_id);
            $stmt->execute();
            $result = $stmt->get_result();

            $leaderboard = [];
            $rank = 1;
            while ($row = $result->fetch_assoc()) {
                $leaderboard[] = [
                    'rank' => $rank++,
                    'user_id' => $row['user_id'],
                    'username' => $row['username'],
                    'score_actual' => $row['score'],
                    'time_taken' => $row['time_taken'],
                    'score_composite' => number_format($row['composite_score'], 4)
                ];
            }
            $stmt->close();

            $targetPath = $this->leaderboardFilePath($exam_id, $batch, $year, $schedule_id);
            file_put_contents($targetPath, json_encode($leaderboard));

            // Backward-compatible aggregate leaderboard (all schedules of same exam).
            $aggregateSql = "SELECT u.id as user_id, u.username, r.score, r.time_taken, r.total_questions, (r.score + (1 - (r.time_taken / (r.total_questions * 60)))) as composite_score
                             FROM ExamPortal_exam_results r
                             JOIN ExamPortal_engine_user u ON r.user_id = u.id
                             WHERE u.batch = ? AND u.year = ? AND r.exam_id = ?
                             ORDER BY r.score DESC, r.time_taken ASC";
            $aggStmt = $conn->prepare($aggregateSql);
            $aggStmt->bind_param("sii", $batch, $year, $exam_id);
            $aggStmt->execute();
            $aggResult = $aggStmt->get_result();

            $aggregateBoard = [];
            $aggregateRank = 1;
            while ($aggRow = $aggResult->fetch_assoc()) {
                $aggregateBoard[] = [
                    'rank' => $aggregateRank++,
                    'user_id' => $aggRow['user_id'],
                    'username' => $aggRow['username'],
                    'score_actual' => $aggRow['score'],
                    'time_taken' => $aggRow['time_taken'],
                    'score_composite' => number_format($aggRow['composite_score'], 4)
                ];
            }
            $aggStmt->close();

            $legacyPath = $this->leaderboardFilePath($exam_id, $batch, $year, 0);
            file_put_contents($legacyPath, json_encode($aggregateBoard));
        }

        unlink($lock_file);
        return "Processed $processed_count submissions.";
    }
}
?>
