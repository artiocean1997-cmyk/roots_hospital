<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\payment_mode\cash\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

$action = clean_input($conn, $_POST['form_action'] ?? '');

if ($action === 'create_cash') {
    $account_name = clean_input($conn, $_POST['account_name'] ?? '');
    $search_words = clean_input($conn, $_POST['search_words'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_default = isset($_POST['is_default']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($account_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Cash name is required.']);
        exit;
    }

    if ($is_default == 1) {
        mysqli_query($conn, "UPDATE cash_accounts SET is_default = 0");
    }

    $sql = "INSERT INTO cash_accounts (account_type, account_name, search_words, notes, is_default, is_active) 
            VALUES ('Assets', '$account_name', '$search_words', '$notes', $is_default, $is_active)";

    if (mysqli_query($conn, $sql)) {
        echo json_encode(['status' => 'success', 'message' => 'Cash account added successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'update_cash') {
    $id = intval($_POST['cash_id'] ?? 0);
    $account_name = clean_input($conn, $_POST['account_name'] ?? '');
    $search_words = clean_input($conn, $_POST['search_words'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_default = isset($_POST['is_default']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid cash account ID.']);
        exit;
    }

    if (empty($account_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Cash name is required.']);
        exit;
    }

    if ($is_default == 1) {
        mysqli_query($conn, "UPDATE cash_accounts SET is_default = 0 WHERE id != $id");
    }

    $sql = "UPDATE cash_accounts SET 
            account_name = '$account_name',
            search_words = '$search_words',
            notes = '$notes',
            is_default = $is_default,
            is_active = $is_active
            WHERE id = $id";

    if (mysqli_query($conn, $sql)) {
        echo json_encode(['status' => 'success', 'message' => 'Cash account updated successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'delete_cash') {
    $id = intval($_POST['cash_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid cash account ID.']);
        exit;
    }

    $sql = "DELETE FROM cash_accounts WHERE id = $id";
    if (mysqli_query($conn, $sql)) {
        echo json_encode(['status' => 'success', 'message' => 'Cash account deleted successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action.']);
exit;
