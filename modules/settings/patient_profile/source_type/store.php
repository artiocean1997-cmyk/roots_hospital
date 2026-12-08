<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\source_type\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

$action = clean_input($conn, $_POST['form_action'] ?? '');

if ($action === 'create_source_type') {
    $source_type_name = clean_input($conn, $_POST['source_type_name'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($source_type_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Source Type Name is required.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO patient_source_types (source_type_name, is_active) VALUES (?, ?)");
    mysqli_stmt_bind_param($stmt, "si", $source_type_name, $is_active);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Source type added successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'edit_source_type') {
    $id = intval($_POST['source_type_id'] ?? 0);
    $source_type_name = clean_input($conn, $_POST['source_type_name'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($source_type_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid source type ID or empty name.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "UPDATE patient_source_types SET source_type_name = ?, is_active = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "sii", $source_type_name, $is_active, $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Source type updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'delete_source_type') {
    $id = intval($_POST['source_type_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid source type ID.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "DELETE FROM patient_source_types WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Source type deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action request.']);
exit;
