<?php
session_start();
require_once '../db.php';
require_once '../controllers/StudentController.php';

header('Content-Type: application/json');

if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['admin', 'trainer'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

$action = $_POST['action'] ?? ($_GET['action'] ?? '');
$controller = new StudentController($conn);

if ($action === 'fetch_page') {
    $page = isset($_GET['page']) ? intval($_GET['page']) : 1;
    $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;

    $filters = [
        'batch' => $_GET['batch'] ?? '',
        'year' => $_GET['year'] ?? '',
        'search' => $_GET['search'] ?? ''
    ];

    $result = $controller->getStudents($page, $limit, $filters);
    echo json_encode(['success' => true, 'data' => $result]);
} elseif ($action === 'update') {
    $id = intval($_POST['id']);
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $batch = !empty($_POST['batch']) ? $_POST['batch'] : NULL;
    $year = !empty($_POST['year']) ? intval($_POST['year']) : NULL;

    if (empty($username) || empty($email)) {
        echo json_encode(['success' => false, 'error' => 'Name and Email required']);
        exit();
    }

    $check = $conn->prepare("SELECT id FROM ExamPortal_engine_user WHERE email = ? AND id != ?");
    $check->bind_param("si", $email, $id);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        echo json_encode(['success' => false, 'error' => 'Email already taken']);
        exit();
    }

    $stmt = $conn->prepare("UPDATE ExamPortal_engine_user SET username = ?, email = ?, batch = ?, year = ? WHERE id = ?");
    $stmt->bind_param("sssii", $username, $email, $batch, $year, $id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => $conn->error]);
    }
    $stmt->close();
} elseif ($action === 'bulk_remove_batch') {
    $ids = json_decode($_POST['ids'] ?? '[]');
    if ($controller->bulkRemoveBatch($ids)) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to remove batch']);
    }
} elseif ($action === 'bulk_update_year') {
    $ids = json_decode($_POST['ids'] ?? '[]');
    $year = intval($_POST['year']);
    if ($controller->bulkUpdateYear($ids, $year)) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to update year']);
    }
} elseif ($action === 'bulk_delete') {
    $ids = json_decode($_POST['ids'] ?? '[]');
    if ($controller->bulkDelete($ids)) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Failed to delete students']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid action']);
}
?>