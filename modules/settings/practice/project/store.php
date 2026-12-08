<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\project\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE PROJECT
if ($action === 'create_project') {
    $name = clean_input($conn, $_POST['name'] ?? '');
    $status = isset($_POST['status']) ? 'Active' : 'Completed';
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Project Name is required!']);
        exit();
    }

    // Check Unique Project Name
    $checkSql = mysqli_query($conn, "SELECT id FROM projects WHERE LOWER(name) = LOWER('$name') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Project name '$name' already exists! Please choose a unique name."]);
        exit();
    }

    $insertQuery = "INSERT INTO projects (name, status, notes, created_by, updated_by) VALUES ('$name', '$status', '$notes', $currentUserId, $currentUserId)";
    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Project '$name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while adding project!']);
    }
    exit();
}

// 2. UPDATE PROJECT
if ($action === 'update_project') {
    $id = intval($_POST['project_id'] ?? 0);
    $name = clean_input($conn, $_POST['name'] ?? '');
    $status = isset($_POST['status']) ? 'Active' : 'Completed';
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    if ($id <= 0 || empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid Project ID and Name are required!']);
        exit();
    }

    // Check Unique Project Name excluding current ID
    $checkSql = mysqli_query($conn, "SELECT id FROM projects WHERE LOWER(name) = LOWER('$name') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Project name '$name' already exists! Please choose another name."]);
        exit();
    }

    $updateQuery = "UPDATE projects SET name = '$name', status = '$status', notes = '$notes', updated_by = $currentUserId, updated_at = NOW() WHERE id = $id";
    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Project '$name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating project!']);
    }
    exit();
}

// 3. DELETE PROJECT
if ($action === 'delete_project') {
    $id = intval($_POST['project_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Project ID!']);
        exit();
    }

    $deleteQuery = "DELETE FROM projects WHERE id = $id";
    if (mysqli_query($conn, $deleteQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Project deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting project!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action requested!']);
exit();
