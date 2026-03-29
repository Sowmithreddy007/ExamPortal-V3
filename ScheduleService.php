<?php
require_once 'db.php';

class ScheduleService
{
    /**
     * Check if a specific user (Batch/Year) can take an exam at the current time
     */
    public function checkExamWindow($exam_id, $batch, $year)
    {
        global $conn;

        $now = date('Y-m-d H:i:s');

        $sql = "SELECT id FROM ExamPortal_exam_schedules 
                WHERE exam_id = ? 
                AND batch_name = ? 
                AND grad_year = ? 
                AND start_time <= ? 
                AND end_time >= ?
                AND is_active = 1
                LIMIT 1";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("isiss", $exam_id, $batch, $year, $now, $now);
        $stmt->execute();
        $result = $stmt->get_result();

        $isActive = $result->num_rows > 0;
        $stmt->close();

        return $isActive;
    }

    /**
     * Get all active exams for a specific batch/year (for Notification)
     * Returns exams starting soon or currently active
     */
    public function getActiveExamsForUser($batch, $year)
    {
        global $conn;
        $now = date('Y-m-d H:i:s');
        // Look ahead 60 mins for notifications
        $look_ahead = date('Y-m-d H:i:s', strtotime('+60 minutes'));

        // Join with exams table to get title
        $sql = "SELECT s.*, e.title, e.duration_minutes 
                FROM ExamPortal_exam_schedules s
                JOIN ExamPortal_exams e ON s.exam_id = e.id
                WHERE s.batch_name = ? 
                AND s.grad_year = ? 
                AND s.is_active = 1
                AND (
                    (s.start_time <= ? AND s.end_time >= ?) -- Currently Active
                    OR 
                    (s.start_time > ? AND s.start_time <= ?) -- Starting Soon
                )
                ORDER BY s.start_time ASC";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param("sissss", $batch, $year, $now, $now, $now, $look_ahead);
        $stmt->execute();
        $result = $stmt->get_result();

        $exams = [];
        while ($row = $result->fetch_assoc()) {
            $exams[] = $row;
        }
        $stmt->close();

        return $exams;
    }
}
?>