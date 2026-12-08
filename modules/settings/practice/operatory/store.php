<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\operatory\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE OPERATORY
if ($action === 'create_operatory') {
    $name = clean_input($conn, $_POST['name'] ?? '');
    $is_default = isset($_POST['is_default']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Operatory name is required!']);
        exit();
    }

    // Check if operatory name already exists (Unique validation)
    $checkSql = mysqli_query($conn, "SELECT id FROM operatories WHERE LOWER(name) = LOWER('$name') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Operatory name '$name' already exists! Please enter a unique name."]);
        exit();
    }

    if ($is_default) {
        mysqli_query($conn, "UPDATE operatories SET is_default = 0");
    }

    $insertQuery = "INSERT INTO operatories (name, is_default, is_active, notes, created_by, updated_by) VALUES ('$name', $is_default, $is_active, '$notes', $currentUserId, $currentUserId)";
    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Operatory '$name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while adding operatory!']);
    }
    exit();
}

// 2. UPDATE OPERATORY
if ($action === 'update_operatory') {
    $id = intval($_POST['operatory_id'] ?? 0);
    $name = clean_input($conn, $_POST['name'] ?? '');
    $is_default = isset($_POST['is_default']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    if ($id <= 0 || empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid Operatory name and ID are required!']);
        exit();
    }

    // Check if operatory name already exists for other records (Unique validation)
    $checkSql = mysqli_query($conn, "SELECT id FROM operatories WHERE LOWER(name) = LOWER('$name') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Operatory name '$name' already exists! Please choose another name."]);
        exit();
    }

    if ($is_default) {
        mysqli_query($conn, "UPDATE operatories SET is_default = 0");
    }

    $updateQuery = "UPDATE operatories SET name = '$name', is_default = $is_default, is_active = $is_active, notes = '$notes', updated_by = $currentUserId, updated_at = NOW() WHERE id = $id";
    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Operatory '$name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating operatory!']);
    }
    exit();
}

// 3. DELETE OPERATORY
if ($action === 'delete_operatory') {
    $id = intval($_POST['operatory_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid operatory ID!']);
        exit();
    }

    $deleteQuery = "DELETE FROM operatories WHERE id = $id";
    if (mysqli_query($conn, $deleteQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Operatory deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting operatory!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action requested!']);
exit();
