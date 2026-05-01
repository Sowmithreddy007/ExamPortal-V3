<?php
require_once __DIR__ . '/../db.php';

class StudentController
{
    private $conn;

    public function __construct($dbConnection = null)
    {
        if ($dbConnection) {
            $this->conn = $dbConnection;
        } else {
            global $conn;
            $this->conn = $conn;
        }
    }

    /**
     * Get paginated students with optional filters
     */
    public function getStudents($page = 1, $limit = 50, $filters = [])
    {
        $offset = ($page - 1) * $limit;

        $sql = "SELECT u.id, u.username, u.email, u.batch, u.year, 
                       COUNT(r.id) as exams_taken, 
                       AVG((r.score / NULLIF(r.total_questions, 0)) * 100) as avg_score 
                FROM ExamPortal_engine_user u 
                LEFT JOIN ExamPortal_exam_results r ON u.id = r.user_id 
                WHERE u.role = 'user'";
        $countSql = "SELECT COUNT(id) as total FROM ExamPortal_engine_user WHERE role = 'user'";

        $types = "";
        $params = [];
        $whereSql = "";

        if (!empty($filters['batch'])) {
            $whereSql .= " AND u.batch = ?";
            $types .= "s";
            $params[] = $filters['batch'];
        }

        if (!empty($filters['year'])) {
            $whereSql .= " AND u.year = ?";
            $types .= "i";
            $params[] = intval($filters['year']);
        }

        if (!empty($filters['search'])) {
            $whereSql .= " AND (u.username LIKE ? OR u.email LIKE ?)";
            $types .= "ss";
            $params[] = "%" . $filters['search'] . "%";
            $params[] = "%" . $filters['search'] . "%";
        }

        $sql .= $whereSql . " GROUP BY u.id ORDER BY avg_score DESC, u.username ASC LIMIT ? OFFSET ?";

        // Execute Count
        $stmtCount = $this->conn->prepare($countSql . $whereSql);
        if (!empty($params)) {
            $stmtCount->bind_param($types, ...$params);
        }
        $stmtCount->execute();
        $totalItems = $stmtCount->get_result()->fetch_assoc()['total'];
        $stmtCount->close();

        // Add limit and offset params for the main query
        $types .= "ii";
        $params[] = $limit;
        $params[] = $offset;

        $stmt = $this->conn->prepare($sql);
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();

        $students = [];
        while ($row = $result->fetch_assoc()) {
            $students[] = $row;
        }
        $stmt->close();

        return [
            'data' => $students,
            'total' => $totalItems,
            'page' => $page,
            'limit' => $limit,
            'pages' => ceil($totalItems / $limit)
        ];
    }

    /**
     * Bulk Action: Remove batch assignment
     */
    public function bulkRemoveBatch($ids)
    {
        if (empty($ids))
            return false;

        $idList = implode(',', array_map('intval', $ids));
        $sql = "UPDATE ExamPortal_engine_user SET batch = NULL, year = NULL WHERE id IN ($idList) AND role = 'user'";
        return $this->conn->query($sql);
    }

    /**
     * Bulk Action: Change Academic Year
     */
    public function bulkUpdateYear($ids, $gradYear)
    {
        if (empty($ids))
            return false;

        $gradYear = intval($gradYear);
        $idList = implode(',', array_map('intval', $ids));
        $sql = "UPDATE ExamPortal_engine_user SET year = $gradYear WHERE id IN ($idList) AND role = 'user'";
        return $this->conn->query($sql);
    }

    /**
     * Bulk Action: Delete Selected Trainees
     */
    public function bulkDelete($ids)
    {
        if (empty($ids))
            return false;

        $idList = implode(',', array_map('intval', $ids));
        // Note: Actual deletion should cascade to results if constraints exist.
        // On shared hosting without explicit cascades, manual cleanup might be needed.
        $this->conn->query("DELETE FROM ExamPortal_exam_results WHERE user_id IN ($idList)");
        $sql = "DELETE FROM ExamPortal_engine_user WHERE id IN ($idList) AND role = 'user'";
        return $this->conn->query($sql);
    }
}
?>