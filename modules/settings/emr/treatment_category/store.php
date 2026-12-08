<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\treatment_category\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE TREATMENT CATEGORY
if ($action === 'create_category') {
    $name = clean_input($conn, $_POST['name'] ?? '');
    $color_code = clean_input($conn, $_POST['color_code'] ?? '#09094e');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Treatment Category name is required!']);
        exit();
    }

    // Check unique category name
    $checkSql = mysqli_query($conn, "SELECT id FROM treatment_categories WHERE LOWER(name) = LOWER('$name') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Treatment category '$name' already exists!"]);
        exit();
    }

    $insertQuery = "INSERT INTO treatment_categories 
        (name, color_code, notes, is_active, status, created_by, updated_by) 
        VALUES 
        ('$name', '$color_code', '$notes', $is_active, 'Active', $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Treatment Category '$name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while creating category!']);
    }
    exit();
}

// 2. UPDATE TREATMENT CATEGORY
if ($action === 'update_category') {
    $id = intval($_POST['category_id'] ?? 0);
    $name = clean_input($conn, $_POST['name'] ?? '');
    $color_code = clean_input($conn, $_POST['color_code'] ?? '#09094e');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid Category ID and Name are required!']);
        exit();
    }

    // Check unique category name excluding current id
    $checkSql = mysqli_query($conn, "SELECT id FROM treatment_categories WHERE LOWER(name) = LOWER('$name') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Treatment category '$name' already exists!"]);
        exit();
    }

    $updateQuery = "UPDATE treatment_categories SET 
        name = '$name', 
        color_code = '$color_code', 
        notes = '$notes', 
        is_active = $is_active, 
        updated_by = $currentUserId, 
        updated_at = NOW() 
        WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Treatment Category '$name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating category!']);
    }
    exit();
}

// 3. DELETE TREATMENT CATEGORY
if ($action === 'delete_category') {
    $id = intval($_POST['category_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Category ID!']);
        exit();
    }

    $deleteQuery = "DELETE FROM treatment_categories WHERE id = $id";
    if (mysqli_query($conn, $deleteQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Treatment Category deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting category!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action requested!']);
exit();
