<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\sitting_note_template\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE SITTING NOTE TEMPLATE
if ($action === 'create_template') {
    $treatment_category_id = !empty($_POST['treatment_category_id']) ? intval($_POST['treatment_category_id']) : NULL;
    $template_name = clean_input($conn, $_POST['template_name'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    if (empty($template_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Sitting Note Template name is required!']);
        exit();
    }

    $catIdVal = $treatment_category_id ? $treatment_category_id : "NULL";

    // Unique template_name check
    $checkSql = mysqli_query($conn, "SELECT id FROM sitting_note_templates WHERE LOWER(template_name) = LOWER('$template_name') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Sitting Note Template '$template_name' already exists!"]);
        exit();
    }

    $insertQuery = "INSERT INTO sitting_note_templates 
        (treatment_category_id, template_name, notes, is_active, created_by, updated_by) 
        VALUES 
        ($catIdVal, '$template_name', '$notes', 1, $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Sitting Note Template added successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while adding template!']);
    }
    exit();
}

// 2. UPDATE SITTING NOTE TEMPLATE
if ($action === 'update_template') {
    $id = intval($_POST['template_id'] ?? 0);
    $treatment_category_id = !empty($_POST['treatment_category_id']) ? intval($_POST['treatment_category_id']) : NULL;
    $template_name = clean_input($conn, $_POST['template_name'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    if ($id <= 0 || empty($template_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid Template ID and Name are required!']);
        exit();
    }

    // Unique template_name check excluding current id
    $checkSql = mysqli_query($conn, "SELECT id FROM sitting_note_templates WHERE LOWER(template_name) = LOWER('$template_name') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Sitting Note Template '$template_name' already exists!"]);
        exit();
    }

    $catIdVal = $treatment_category_id ? $treatment_category_id : "NULL";
    $updateQuery = "UPDATE sitting_note_templates SET 
        treatment_category_id = $catIdVal, 
        template_name = '$template_name', 
        notes = '$notes', 
        updated_by = $currentUserId, 
        updated_at = NOW() 
        WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Sitting Note Template updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating template!']);
    }
    exit();
}

// 3. DELETE SITTING NOTE TEMPLATE
if ($action === 'delete_template') {
    $id = intval($_POST['template_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Template ID!']);
        exit();
    }

    $deleteQuery = "DELETE FROM sitting_note_templates WHERE id = $id";
    if (mysqli_query($conn, $deleteQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Sitting Note Template deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting template!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action requested!']);
exit();
