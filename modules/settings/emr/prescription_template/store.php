<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\prescription_template\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE PRESCRIPTION TEMPLATE
if ($action === 'create_template') {
    $name = clean_input($conn, $_POST['name'] ?? '');
    $prescriptions = clean_input($conn, $_POST['prescriptions'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Template Name is required!']);
        exit();
    }

    // Check unique name
    $checkSql = mysqli_query($conn, "SELECT id FROM prescription_templates WHERE LOWER(name) = LOWER('$name') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Prescription Template '$name' already exists!"]);
        exit();
    }

    $insertQuery = "INSERT INTO prescription_templates 
        (name, prescriptions, notes, is_active, status, created_by, updated_by) 
        VALUES 
        ('$name', '$prescriptions', '$notes', $is_active, 'Active', $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Prescription Template '$name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while creating prescription template!']);
    }
    exit();
}

// 2. UPDATE PRESCRIPTION TEMPLATE
if ($action === 'update_template') {
    $id = intval($_POST['template_id'] ?? 0);
    $name = clean_input($conn, $_POST['name'] ?? '');
    $prescriptions = clean_input($conn, $_POST['prescriptions'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid Template ID and Name are required!']);
        exit();
    }

    // Check unique name excluding current id
    $checkSql = mysqli_query($conn, "SELECT id FROM prescription_templates WHERE LOWER(name) = LOWER('$name') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Prescription Template '$name' already exists!"]);
        exit();
    }

    $updateQuery = "UPDATE prescription_templates SET 
        name = '$name', 
        prescriptions = '$prescriptions', 
        notes = '$notes', 
        is_active = $is_active, 
        updated_by = $currentUserId, 
        updated_at = NOW() 
        WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Prescription Template '$name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating prescription template!']);
    }
    exit();
}

// 3. DELETE PRESCRIPTION TEMPLATE
if ($action === 'delete_template') {
    $id = intval($_POST['template_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Template ID!']);
        exit();
    }

    $delQuery = "DELETE FROM prescription_templates WHERE id = $id";

    if (mysqli_query($conn, $delQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Prescription Template deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting prescription template!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Action not recognized!']);
exit();
