<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\drug_master\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE DRUG MASTER
if ($action === 'create_drug') {
    $drug_code = clean_input($conn, $_POST['drug_code'] ?? '');
    $drug_name = clean_input($conn, $_POST['drug_name'] ?? '');
    $drug_type = clean_input($conn, $_POST['drug_type'] ?? '');
    $strength = clean_input($conn, $_POST['strength'] ?? '');
    $composition = clean_input($conn, $_POST['composition'] ?? '');
    $drug_category_id = !empty($_POST['drug_category_id']) ? intval($_POST['drug_category_id']) : 'NULL';
    $drug_amount = !empty($_POST['drug_amount']) ? floatval($_POST['drug_amount']) : 0.00;
    $morning_qty = clean_input($conn, $_POST['morning_qty'] ?? '');
    $noon_qty = clean_input($conn, $_POST['noon_qty'] ?? '');
    $night_qty = clean_input($conn, $_POST['night_qty'] ?? '');
    $duration_val = clean_input($conn, $_POST['duration_val'] ?? '');
    $duration_unit = clean_input($conn, $_POST['duration_unit'] ?? '');
    $calculate_total_qty = isset($_POST['calculate_total_qty']) ? 1 : 0;
    $total_qty = clean_input($conn, $_POST['total_qty'] ?? '');
    $food = clean_input($conn, $_POST['food'] ?? 'None');
    $language = clean_input($conn, $_POST['language'] ?? 'English');
    $instruction = clean_input($conn, $_POST['instruction'] ?? '');
    $route_of_admin = clean_input($conn, $_POST['route_of_admin'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $remark = clean_input($conn, $_POST['remark'] ?? '');
    $is_active = isset($_POST['is_active']) ? intval($_POST['is_active']) : 1;

    if (empty($drug_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Drug Name is required!']);
        exit();
    }

    $insertQuery = "INSERT INTO drug_masters 
        (drug_code, drug_name, drug_type, strength, composition, drug_category_id, drug_amount, morning_qty, noon_qty, night_qty, duration_val, duration_unit, calculate_total_qty, total_qty, food, language, instruction, route_of_admin, notes, remark, is_active, status, created_by, updated_by) 
        VALUES 
        ('$drug_code', '$drug_name', '$drug_type', '$strength', '$composition', $drug_category_id, $drug_amount, '$morning_qty', '$noon_qty', '$night_qty', '$duration_val', '$duration_unit', $calculate_total_qty, '$total_qty', '$food', '$language', '$instruction', '$route_of_admin', '$notes', '$remark', $is_active, 'Active', $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Drug '$drug_name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while creating drug!']);
    }
    exit();
}

// 2. UPDATE DRUG MASTER
if ($action === 'update_drug') {
    $id = intval($_POST['drug_id'] ?? 0);
    $drug_code = clean_input($conn, $_POST['drug_code'] ?? '');
    $drug_name = clean_input($conn, $_POST['drug_name'] ?? '');
    $drug_type = clean_input($conn, $_POST['drug_type'] ?? '');
    $strength = clean_input($conn, $_POST['strength'] ?? '');
    $composition = clean_input($conn, $_POST['composition'] ?? '');
    $drug_category_id = !empty($_POST['drug_category_id']) ? intval($_POST['drug_category_id']) : 'NULL';
    $drug_amount = !empty($_POST['drug_amount']) ? floatval($_POST['drug_amount']) : 0.00;
    $morning_qty = clean_input($conn, $_POST['morning_qty'] ?? '');
    $noon_qty = clean_input($conn, $_POST['noon_qty'] ?? '');
    $night_qty = clean_input($conn, $_POST['night_qty'] ?? '');
    $duration_val = clean_input($conn, $_POST['duration_val'] ?? '');
    $duration_unit = clean_input($conn, $_POST['duration_unit'] ?? '');
    $calculate_total_qty = isset($_POST['calculate_total_qty']) ? 1 : 0;
    $total_qty = clean_input($conn, $_POST['total_qty'] ?? '');
    $food = clean_input($conn, $_POST['food'] ?? 'None');
    $language = clean_input($conn, $_POST['language'] ?? 'English');
    $instruction = clean_input($conn, $_POST['instruction'] ?? '');
    $route_of_admin = clean_input($conn, $_POST['route_of_admin'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $remark = clean_input($conn, $_POST['remark'] ?? '');
    $is_active = isset($_POST['is_active']) ? intval($_POST['is_active']) : 1;

    if ($id <= 0 || empty($drug_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid Drug ID and Name are required!']);
        exit();
    }

    $updateQuery = "UPDATE drug_masters SET 
        drug_code = '$drug_code', 
        drug_name = '$drug_name', 
        drug_type = '$drug_type', 
        strength = '$strength', 
        composition = '$composition', 
        drug_category_id = $drug_category_id, 
        drug_amount = $drug_amount, 
        morning_qty = '$morning_qty', 
        noon_qty = '$noon_qty', 
        night_qty = '$night_qty', 
        duration_val = '$duration_val', 
        duration_unit = '$duration_unit', 
        calculate_total_qty = $calculate_total_qty, 
        total_qty = '$total_qty', 
        food = '$food', 
        language = '$language', 
        instruction = '$instruction', 
        route_of_admin = '$route_of_admin', 
        notes = '$notes', 
        remark = '$remark', 
        is_active = $is_active, 
        updated_by = $currentUserId, 
        updated_at = NOW() 
        WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Drug '$drug_name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating drug!']);
    }
    exit();
}

// 3. DELETE DRUG MASTER
if ($action === 'delete_drug') {
    $id = intval($_POST['drug_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Drug ID!']);
        exit();
    }

    $delQuery = "DELETE FROM drug_masters WHERE id = $id";

    if (mysqli_query($conn, $delQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Drug deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting drug!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Action not recognized!']);
exit();
