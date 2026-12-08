<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\task_master\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE TASK MASTER
if ($action === 'create_task') {
    $name = clean_input($conn, $_POST['name'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Task Name is required!']);
        exit();
    }

    // Check unique name
    $checkSql = mysqli_query($conn, "SELECT id FROM task_masters WHERE LOWER(name) = LOWER('$name') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Task '$name' already exists!"]);
        exit();
    }

    $insertQuery = "INSERT INTO task_masters 
        (name, is_active, status, created_by, updated_by) 
        VALUES 
        ('$name', $is_active, 'Active', $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Task '$name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while creating task!']);
    }
    exit();
}

// 2. UPDATE TASK MASTER
if ($action === 'update_task') {
    $id = intval($_POST['task_id'] ?? 0);
    $name = clean_input($conn, $_POST['name'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid Task ID and Name are required!']);
        exit();
    }

    // Check unique name excluding current id
    $checkSql = mysqli_query($conn, "SELECT id FROM task_masters WHERE LOWER(name) = LOWER('$name') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Task '$name' already exists!"]);
        exit();
    }

    $updateQuery = "UPDATE task_masters SET 
        name = '$name', 
        is_active = $is_active, 
        updated_by = $currentUserId, 
        updated_at = NOW() 
        WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Task '$name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating task!']);
    }
    exit();
}

// 3. DELETE TASK MASTER
if ($action === 'delete_task') {
    $id = intval($_POST['task_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Task ID!']);
        exit();
    }

    $delQuery = "DELETE FROM task_masters WHERE id = $id";

    if (mysqli_query($conn, $delQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Task deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting task!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Action not recognized!']);
exit();
