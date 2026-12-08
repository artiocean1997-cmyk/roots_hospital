<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice_growth\rate_card\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE RATE CARD
if ($action === 'create_rate_card') {
    $name = clean_input($conn, $_POST['name'] ?? '');
    $value = floatval($_POST['value'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $status = $is_active ? 'Active' : 'Inactive';

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Rate Card Name is required!']);
        exit();
    }

    // Check unique name
    $checkSql = mysqli_query($conn, "SELECT id FROM rate_cards WHERE LOWER(name) = LOWER('$name') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Rate Card '$name' already exists!"]);
        exit();
    }

    $insertQuery = "INSERT INTO rate_cards (name, value, status, is_active, created_by, updated_by) 
                    VALUES ('$name', $value, '$status', $is_active, $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Rate Card '$name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// 2. UPDATE RATE CARD
if ($action === 'update_rate_card') {
    $id = intval($_POST['rate_card_id'] ?? 0);
    $name = clean_input($conn, $_POST['name'] ?? '');
    $value = floatval($_POST['value'] ?? 0);
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $status = $is_active ? 'Active' : 'Inactive';

    if ($id <= 0 || empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid ID and Name are required!']);
        exit();
    }

    // Check unique name excluding current ID
    $checkSql = mysqli_query($conn, "SELECT id FROM rate_cards WHERE LOWER(name) = LOWER('$name') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Rate Card '$name' already exists!"]);
        exit();
    }

    $updateQuery = "UPDATE rate_cards SET 
                    name = '$name', 
                    value = $value, 
                    status = '$status', 
                    is_active = $is_active, 
                    updated_by = $currentUserId, 
                    updated_at = NOW() 
                    WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Rate Card '$name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// 3. DELETE RATE CARD
if ($action === 'delete_rate_card') {
    $id = intval($_POST['rate_card_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Rate Card ID!']);
        exit();
    }

    $delQuery = "DELETE FROM rate_cards WHERE id = $id";
    if (mysqli_query($conn, $delQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Rate Card deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action!']);
exit();
