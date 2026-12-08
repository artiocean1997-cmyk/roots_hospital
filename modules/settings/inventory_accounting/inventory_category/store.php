<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\inventory_category\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

$action = clean_input($conn, $_POST['form_action'] ?? '');

if ($action === 'create_category') {
    $category_name = clean_input($conn, $_POST['category_name'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 1;

    if (empty($category_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Inventory Category Name is required.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO inventory_categories (category_name, notes, is_active) VALUES (?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "ssi", $category_name, $notes, $is_active);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Inventory category added successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'edit_category') {
    $id = intval($_POST['category_id'] ?? 0);
    $category_name = clean_input($conn, $_POST['category_name'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($category_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid category ID or empty name.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "UPDATE inventory_categories SET category_name = ?, notes = ?, is_active = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "ssii", $category_name, $notes, $is_active, $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Inventory category updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'delete_category') {
    $id = intval($_POST['category_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid category ID.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "DELETE FROM inventory_categories WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Inventory category deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action request.']);
exit;
