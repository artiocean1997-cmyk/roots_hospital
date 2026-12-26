<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\inventory_item\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();
ensure_inventory_item_reorder_columns($conn);

header('Content-Type: application/json');

$action = clean_input($conn, $_POST['form_action'] ?? '');
$optionalQty = fn($key) => trim($_POST[$key] ?? '') === '' ? null : max(0, intval($_POST[$key]));

if ($action === 'create_item') {
    $item_name = clean_input($conn, $_POST['item_name'] ?? '');
    $category_id = !empty($_POST['category_id']) ? intval($_POST['category_id']) : null;
    $preferred_brands = clean_input($conn, $_POST['preferred_brands'] ?? '');
    $uom_code = clean_input($conn, $_POST['uom_code'] ?? '');
    $uom_description = clean_input($conn, $_POST['uom_description'] ?? '');
    $stock_count = max(0, intval($_POST['stock_count'] ?? 0));
    $reorder_level = $optionalQty('reorder_level');
    $reorder_qty = $optionalQty('reorder_qty');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($item_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Inventory Item Name is required.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO inventory_items (item_name, category_id, preferred_brands, uom_code, uom_description, stock_count, reorder_level, reorder_qty, notes, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "sisssiiisi", $item_name, $category_id, $preferred_brands, $uom_code, $uom_description, $stock_count, $reorder_level, $reorder_qty, $notes, $is_active);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Inventory item added successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'edit_item') {
    $id = intval($_POST['item_id'] ?? 0);
    $item_name = clean_input($conn, $_POST['item_name'] ?? '');
    $category_id = !empty($_POST['category_id']) ? intval($_POST['category_id']) : null;
    $preferred_brands = clean_input($conn, $_POST['preferred_brands'] ?? '');
    $uom_code = clean_input($conn, $_POST['uom_code'] ?? '');
    $uom_description = clean_input($conn, $_POST['uom_description'] ?? '');
    $stock_count = max(0, intval($_POST['stock_count'] ?? 0));
    $reorder_level = $optionalQty('reorder_level');
    $reorder_qty = $optionalQty('reorder_qty');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($item_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid item ID or empty item name.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "UPDATE inventory_items SET item_name = ?, category_id = ?, preferred_brands = ?, uom_code = ?, uom_description = ?, stock_count = ?, reorder_level = ?, reorder_qty = ?, notes = ?, is_active = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "sisssiiisii", $item_name, $category_id, $preferred_brands, $uom_code, $uom_description, $stock_count, $reorder_level, $reorder_qty, $notes, $is_active, $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Inventory item updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'delete_item') {
    $id = intval($_POST['item_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid item ID.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "DELETE FROM inventory_items WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Inventory item deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action request.']);
exit;
