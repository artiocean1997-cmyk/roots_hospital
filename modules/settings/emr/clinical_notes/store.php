<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\clinical_notes\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE CLINICAL NOTE MASTER
if ($action === 'create_note') {
    $type_id = intval($_POST['type_id'] ?? 0);
    $note = clean_input($conn, $_POST['note'] ?? '');
    $remark = clean_input($conn, $_POST['remark'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($type_id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Please select Clinical Notes Type!']);
        exit();
    }

    if (empty($note)) {
        echo json_encode(['status' => 'error', 'message' => 'Note field is required!']);
        exit();
    }

    // Check duplicate note in the same type
    $checkSql = mysqli_query($conn, "SELECT id FROM clinical_notes_masters WHERE type_id = $type_id AND LOWER(note) = LOWER('$note') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Clinical Note '$note' already exists in this type!"]);
        exit();
    }

    $insertQuery = "INSERT INTO clinical_notes_masters (type_id, note, remark, is_active, created_by, updated_by) VALUES ($type_id, '$note', '$remark', $is_active, $currentUserId, $currentUserId)";
    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Clinical Note added successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while adding clinical note!']);
    }
    exit();
}

// 2. UPDATE CLINICAL NOTE MASTER
if ($action === 'update_note') {
    $id = intval($_POST['note_id'] ?? 0);
    $type_id = intval($_POST['type_id'] ?? 0);
    $note = clean_input($conn, $_POST['note'] ?? '');
    $remark = clean_input($conn, $_POST['remark'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || $type_id <= 0 || empty($note)) {
        echo json_encode(['status' => 'error', 'message' => 'Please provide valid note details!']);
        exit();
    }

    // Check duplicate excluding current id
    $checkSql = mysqli_query($conn, "SELECT id FROM clinical_notes_masters WHERE type_id = $type_id AND LOWER(note) = LOWER('$note') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Clinical Note '$note' already exists in this type!"]);
        exit();
    }

    $updateQuery = "UPDATE clinical_notes_masters SET type_id = $type_id, note = '$note', remark = '$remark', is_active = $is_active, updated_by = $currentUserId, updated_at = NOW() WHERE id = $id";
    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Clinical Note updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating clinical note!']);
    }
    exit();
}

// 3. DELETE CLINICAL NOTE MASTER
if ($action === 'delete_note') {
    $id = intval($_POST['note_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Clinical Note ID!']);
        exit();
    }

    $deleteQuery = "DELETE FROM clinical_notes_masters WHERE id = $id";
    if (mysqli_query($conn, $deleteQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Clinical Note deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting clinical note!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action requested!']);
exit();
