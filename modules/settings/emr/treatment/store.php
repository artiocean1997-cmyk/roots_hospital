<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\treatment\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE TREATMENT
if ($action === 'create_treatment') {
    $name = clean_input($conn, $_POST['name'] ?? '');
    $treatment_category_id = intval($_POST['treatment_category_id'] ?? 0);
    $default_charges = !empty($_POST['default_charges']) ? floatval($_POST['default_charges']) : 0.00;
    $is_per_unit = isset($_POST['is_per_unit']) ? 1 : 0;
    $charges_include_tax = isset($_POST['charges_include_tax']) ? 1 : 0;
    $usual_sittings = !empty($_POST['usual_sittings']) ? intval($_POST['usual_sittings']) : 1;
    $auto_prescription_id = !empty($_POST['auto_prescription_id']) ? intval($_POST['auto_prescription_id']) : 'NULL';
    $instruction_id = !empty($_POST['instruction_id']) ? intval($_POST['instruction_id']) : 'NULL';
    $charting_icon = clean_input($conn, $_POST['charting_icon'] ?? '');
    $lab_task_applicable = isset($_POST['lab_task_applicable']) ? 1 : 0;
    $lab_default_charges = !empty($_POST['lab_default_charges']) ? floatval($_POST['lab_default_charges']) : 0.00;
    $usual_lab_return_days = !empty($_POST['usual_lab_return_days']) ? intval($_POST['usual_lab_return_days']) : 0;
    $warranty_lab_months = !empty($_POST['warranty_lab_months']) ? intval($_POST['warranty_lab_months']) : 0;
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Treatment Name is required!']);
        exit();
    }

    if ($treatment_category_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Please select a Treatment Category!']);
        exit();
    }

    // Check unique name
    $checkSql = mysqli_query($conn, "SELECT id FROM treatments WHERE LOWER(name) = LOWER('$name') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Treatment '$name' already exists!"]);
        exit();
    }

    $insertQuery = "INSERT INTO treatments 
        (name, treatment_category_id, default_charges, is_per_unit, charges_include_tax, usual_sittings, auto_prescription_id, instruction_id, charting_icon, lab_task_applicable, lab_default_charges, usual_lab_return_days, warranty_lab_months, notes, is_active, status, created_by, updated_by) 
        VALUES 
        ('$name', $treatment_category_id, $default_charges, $is_per_unit, $charges_include_tax, $usual_sittings, $auto_prescription_id, $instruction_id, '$charting_icon', $lab_task_applicable, $lab_default_charges, $usual_lab_return_days, $warranty_lab_months, '$notes', $is_active, 'Active', $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Treatment '$name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while creating treatment!']);
    }
    exit();
}

// 2. UPDATE TREATMENT
if ($action === 'update_treatment') {
    $id = intval($_POST['treatment_id'] ?? 0);
    $name = clean_input($conn, $_POST['name'] ?? '');
    $treatment_category_id = intval($_POST['treatment_category_id'] ?? 0);
    $default_charges = !empty($_POST['default_charges']) ? floatval($_POST['default_charges']) : 0.00;
    $is_per_unit = isset($_POST['is_per_unit']) ? 1 : 0;
    $charges_include_tax = isset($_POST['charges_include_tax']) ? 1 : 0;
    $usual_sittings = !empty($_POST['usual_sittings']) ? intval($_POST['usual_sittings']) : 1;
    $auto_prescription_id = !empty($_POST['auto_prescription_id']) ? intval($_POST['auto_prescription_id']) : 'NULL';
    $instruction_id = !empty($_POST['instruction_id']) ? intval($_POST['instruction_id']) : 'NULL';
    $charting_icon = clean_input($conn, $_POST['charting_icon'] ?? '');
    $lab_task_applicable = isset($_POST['lab_task_applicable']) ? 1 : 0;
    $lab_default_charges = !empty($_POST['lab_default_charges']) ? floatval($_POST['lab_default_charges']) : 0.00;
    $usual_lab_return_days = !empty($_POST['usual_lab_return_days']) ? intval($_POST['usual_lab_return_days']) : 0;
    $warranty_lab_months = !empty($_POST['warranty_lab_months']) ? intval($_POST['warranty_lab_months']) : 0;
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid Treatment ID and Name are required!']);
        exit();
    }

    // Check unique name excluding current id
    $checkSql = mysqli_query($conn, "SELECT id FROM treatments WHERE LOWER(name) = LOWER('$name') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Treatment '$name' already exists!"]);
        exit();
    }

    $updateQuery = "UPDATE treatments SET 
        name = '$name', 
        treatment_category_id = $treatment_category_id, 
        default_charges = $default_charges, 
        is_per_unit = $is_per_unit, 
        charges_include_tax = $charges_include_tax, 
        usual_sittings = $usual_sittings, 
        auto_prescription_id = $auto_prescription_id, 
        instruction_id = $instruction_id, 
        charting_icon = '$charting_icon', 
        lab_task_applicable = $lab_task_applicable, 
        lab_default_charges = $lab_default_charges, 
        usual_lab_return_days = $usual_lab_return_days, 
        warranty_lab_months = $warranty_lab_months, 
        notes = '$notes', 
        is_active = $is_active, 
        updated_by = $currentUserId, 
        updated_at = NOW() 
        WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Treatment '$name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating treatment!']);
    }
    exit();
}

// 3. DELETE TREATMENT
if ($action === 'delete_treatment') {
    $id = intval($_POST['treatment_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Treatment ID!']);
        exit();
    }

    $delQuery = "DELETE FROM treatments WHERE id = $id";

    if (mysqli_query($conn, $delQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Treatment deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting treatment!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Action not recognized!']);
exit();
