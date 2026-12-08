<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\source\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

$action = clean_input($conn, $_POST['form_action'] ?? '');

if ($action === 'create_source') {
    $source_name = clean_input($conn, $_POST['source_name'] ?? '');
    $valid_from = !empty($_POST['valid_from']) ? clean_input($conn, $_POST['valid_from']) : null;
    $valid_to = !empty($_POST['valid_to']) ? clean_input($conn, $_POST['valid_to']) : null;
    $is_active = isset($_POST['is_active']) ? 1 : (isset($_POST['has_active_toggle']) ? 0 : 1);

    if (empty($source_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Source Name is required.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO patient_sources (source_name, valid_from, valid_to, is_active) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "sssi", $source_name, $valid_from, $valid_to, $is_active);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Source added successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'edit_source') {
    $id = intval($_POST['source_id'] ?? 0);
    $source_name = clean_input($conn, $_POST['source_name'] ?? '');
    $valid_from = !empty($_POST['valid_from']) ? clean_input($conn, $_POST['valid_from']) : null;
    $valid_to = !empty($_POST['valid_to']) ? clean_input($conn, $_POST['valid_to']) : null;
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($source_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid source ID or empty source name.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "UPDATE patient_sources SET source_name = ?, valid_from = ?, valid_to = ?, is_active = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "sssii", $source_name, $valid_from, $valid_to, $is_active, $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Source updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'delete_source') {
    $id = intval($_POST['source_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid source ID.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "DELETE FROM patient_sources WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Source deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action request.']);
exit;
