<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\drug_category\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE DRUG CATEGORY
if ($action === 'create_drug_category') {
    $name = clean_input($conn, $_POST['name'] ?? '');
    $type_name = clean_input($conn, $_POST['type_name'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Drug Category Name is required!']);
        exit();
    }

    // Check unique name
    $checkSql = mysqli_query($conn, "SELECT id FROM drug_categories WHERE LOWER(name) = LOWER('$name') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Drug category '$name' already exists!"]);
        exit();
    }

    $insertQuery = "INSERT INTO drug_categories 
        (name, type_name, is_active, status, created_by, updated_by) 
        VALUES 
        ('$name', '$type_name', $is_active, 'Active', $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Drug Category '$name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while creating drug category!']);
    }
    exit();
}

// 2. UPDATE DRUG CATEGORY
if ($action === 'update_drug_category') {
    $id = intval($_POST['drug_category_id'] ?? 0);
    $name = clean_input($conn, $_POST['name'] ?? '');
    $type_name = clean_input($conn, $_POST['type_name'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid Drug Category ID and Name are required!']);
        exit();
    }

    // Check unique name excluding current id
    $checkSql = mysqli_query($conn, "SELECT id FROM drug_categories WHERE LOWER(name) = LOWER('$name') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Drug category '$name' already exists!"]);
        exit();
    }

    $updateQuery = "UPDATE drug_categories SET 
        name = '$name', 
        type_name = '$type_name', 
        is_active = $is_active, 
        updated_by = $currentUserId, 
        updated_at = NOW() 
        WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Drug Category '$name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating drug category!']);
    }
    exit();
}

// 3. DELETE DRUG CATEGORY
if ($action === 'delete_drug_category') {
    $id = intval($_POST['drug_category_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Drug Category ID!']);
        exit();
    }

    $delQuery = "DELETE FROM drug_categories WHERE id = $id";

    if (mysqli_query($conn, $delQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Drug Category deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting drug category!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Action not recognized!']);
exit();
