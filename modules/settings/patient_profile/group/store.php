<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\group\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

$action = clean_input($conn, $_POST['form_action'] ?? '');

if ($action === 'create_group') {
    $group_name = clean_input($conn, $_POST['group_name'] ?? '');
    $discount = floatval($_POST['discount'] ?? 0);
    $color = clean_input($conn, $_POST['color'] ?? '#000000');
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    if (empty($group_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Patient group name is required.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO patient_groups (group_name, discount, color, is_active, notes) VALUES (?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "sdsis", $group_name, $discount, $color, $is_active, $notes);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Patient group added successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'edit_group') {
    $id = intval($_POST['group_id'] ?? 0);
    $group_name = clean_input($conn, $_POST['group_name'] ?? '');
    $discount = floatval($_POST['discount'] ?? 0);
    $color = clean_input($conn, $_POST['color'] ?? '#000000');
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    if ($id <= 0 || empty($group_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid patient group ID or empty group name.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "UPDATE patient_groups SET group_name = ?, discount = ?, color = ?, is_active = ?, notes = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "sdsisi", $group_name, $discount, $color, $is_active, $notes, $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Patient group updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'delete_group') {
    $id = intval($_POST['group_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid patient group ID.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "DELETE FROM patient_groups WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Patient group deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action request.']);
exit;
