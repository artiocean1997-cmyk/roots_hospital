<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\holiday\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE HOLIDAY
if ($action === 'create_holiday') {
    $reason = clean_input($conn, $_POST['reason'] ?? '');
    $holiday_date = clean_input($conn, $_POST['holiday_date'] ?? '');
    $is_recurring = isset($_POST['is_recurring']) ? 1 : 0;
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    if (empty($reason)) {
        echo json_encode(['status' => 'error', 'message' => 'Holiday reason is required!']);
        exit();
    }

    if (empty($holiday_date)) {
        echo json_encode(['status' => 'error', 'message' => 'Holiday date is required!']);
        exit();
    }

    $insertQuery = "INSERT INTO holidays 
        (reason, holiday_date, is_recurring, notes, is_active, status, created_by, updated_by) 
        VALUES 
        ('$reason', '$holiday_date', $is_recurring, '$notes', 1, 'Active', $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Holiday '$reason' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while creating holiday!']);
    }
    exit();
}

// 2. UPDATE HOLIDAY
if ($action === 'update_holiday') {
    $id = intval($_POST['holiday_id'] ?? 0);
    $reason = clean_input($conn, $_POST['reason'] ?? '');
    $holiday_date = clean_input($conn, $_POST['holiday_date'] ?? '');
    $is_recurring = isset($_POST['is_recurring']) ? 1 : 0;
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    if ($id <= 0 || empty($reason) || empty($holiday_date)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid Holiday ID, reason, and date are required!']);
        exit();
    }

    $updateQuery = "UPDATE holidays SET 
        reason = '$reason', 
        holiday_date = '$holiday_date', 
        is_recurring = $is_recurring, 
        notes = '$notes', 
        updated_by = $currentUserId, 
        updated_at = NOW() 
        WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Holiday '$reason' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating holiday!']);
    }
    exit();
}

// 3. DELETE HOLIDAY
if ($action === 'delete_holiday') {
    $id = intval($_POST['holiday_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Holiday ID!']);
        exit();
    }

    $delQuery = "DELETE FROM holidays WHERE id = $id";

    if (mysqli_query($conn, $delQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Holiday deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting holiday!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Action not recognized!']);
exit();
