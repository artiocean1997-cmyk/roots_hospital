<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\instruction\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE INSTRUCTION
if ($action === 'create_instruction') {
    $name = clean_input($conn, $_POST['name'] ?? '');
    $instruction_text = $_POST['instruction_text'] ?? ''; // rich text HTML allowed
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Instruction Name is required!']);
        exit();
    }

    // Check unique name
    $checkSql = mysqli_query($conn, "SELECT id FROM instructions WHERE LOWER(name) = LOWER('$name') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Instruction '$name' already exists!"]);
        exit();
    }

    $instruction_text_escaped = mysqli_real_escape_string($conn, $instruction_text);

    $insertQuery = "INSERT INTO instructions 
        (name, instruction_text, notes, is_active, status, created_by, updated_by) 
        VALUES 
        ('$name', '$instruction_text_escaped', '$notes', $is_active, 'Active', $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Instruction '$name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while creating instruction!']);
    }
    exit();
}

// 2. UPDATE INSTRUCTION
if ($action === 'update_instruction') {
    $id = intval($_POST['instruction_id'] ?? 0);
    $name = clean_input($conn, $_POST['name'] ?? '');
    $instruction_text = $_POST['instruction_text'] ?? '';
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid Instruction ID and Name are required!']);
        exit();
    }

    // Check unique name excluding current id
    $checkSql = mysqli_query($conn, "SELECT id FROM instructions WHERE LOWER(name) = LOWER('$name') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Instruction '$name' already exists!"]);
        exit();
    }

    $instruction_text_escaped = mysqli_real_escape_string($conn, $instruction_text);

    $updateQuery = "UPDATE instructions SET 
        name = '$name', 
        instruction_text = '$instruction_text_escaped', 
        notes = '$notes', 
        is_active = $is_active, 
        updated_by = $currentUserId, 
        updated_at = NOW() 
        WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Instruction '$name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating instruction!']);
    }
    exit();
}

// 3. DELETE INSTRUCTION
if ($action === 'delete_instruction') {
    $id = intval($_POST['instruction_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Instruction ID!']);
        exit();
    }

    $delQuery = "DELETE FROM instructions WHERE id = $id";

    if (mysqli_query($conn, $delQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Instruction deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting instruction!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Action not recognized!']);
exit();
