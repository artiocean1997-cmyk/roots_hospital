<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\_simple_master\store_template.php
// Expected $masterConfig = ['singular', 'table']
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

$table = $masterConfig['table'];
$singular = $masterConfig['singular'];
$action = clean_input($conn, $_POST['form_action'] ?? '');

if ($action === 'create') {
    $name = trim(clean_input($conn, $_POST['name'] ?? ''));
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($name === '') {
        echo json_encode(['status' => 'error', 'message' => $singular . ' Name is required.']);
        exit;
    }

    $chkStmt = mysqli_prepare($conn, "SELECT id FROM `$table` WHERE LOWER(name) = LOWER(?) LIMIT 1");
    mysqli_stmt_bind_param($chkStmt, "s", $name);
    mysqli_stmt_execute($chkStmt);
    mysqli_stmt_store_result($chkStmt);
    if (mysqli_stmt_num_rows($chkStmt) > 0) {
        echo json_encode(['status' => 'error', 'message' => $singular . ' already exists.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO `$table` (name, is_active) VALUES (?, ?)");
    mysqli_stmt_bind_param($stmt, "si", $name, $is_active);
    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => $singular . ' added successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'edit') {
    $id = intval($_POST['item_id'] ?? 0);
    $name = trim(clean_input($conn, $_POST['name'] ?? ''));
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || $name === '') {
        echo json_encode(['status' => 'error', 'message' => 'Invalid ID or empty name.']);
        exit;
    }

    $chkStmt = mysqli_prepare($conn, "SELECT id FROM `$table` WHERE LOWER(name) = LOWER(?) AND id != ? LIMIT 1");
    mysqli_stmt_bind_param($chkStmt, "si", $name, $id);
    mysqli_stmt_execute($chkStmt);
    mysqli_stmt_store_result($chkStmt);
    if (mysqli_stmt_num_rows($chkStmt) > 0) {
        echo json_encode(['status' => 'error', 'message' => $singular . ' already exists.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "UPDATE `$table` SET name = ?, is_active = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "sii", $name, $is_active, $id);
    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => $singular . ' updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'delete') {
    $id = intval($_POST['item_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid record ID.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "DELETE FROM `$table` WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);
    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => $singular . ' deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action request.']);
exit;
