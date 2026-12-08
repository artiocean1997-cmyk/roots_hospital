<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\payment_mode\bank_account\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

$action = clean_input($conn, $_POST['form_action'] ?? '');

if ($action === 'create_bank') {
    $bank_name = clean_input($conn, $_POST['bank_name'] ?? '');
    $account_no = clean_input($conn, $_POST['account_no'] ?? '');
    $account_name = clean_input($conn, $_POST['account_name'] ?? '');
    $ifsc_code = clean_input($conn, $_POST['ifsc_code'] ?? '');
    $branch = clean_input($conn, $_POST['branch'] ?? '');
    $city = clean_input($conn, $_POST['city'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($bank_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Bank Name is required.']);
        exit;
    }

    $sql = "INSERT INTO bank_accounts (bank_name, account_no, account_name, ifsc_code, branch, city, notes, is_active) 
            VALUES ('$bank_name', '$account_no', '$account_name', '$ifsc_code', '$branch', '$city', '$notes', $is_active)";

    if (mysqli_query($conn, $sql)) {
        echo json_encode(['status' => 'success', 'message' => 'Bank account added successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'update_bank') {
    $id = intval($_POST['bank_id'] ?? 0);
    $bank_name = clean_input($conn, $_POST['bank_name'] ?? '');
    $account_no = clean_input($conn, $_POST['account_no'] ?? '');
    $account_name = clean_input($conn, $_POST['account_name'] ?? '');
    $ifsc_code = clean_input($conn, $_POST['ifsc_code'] ?? '');
    $branch = clean_input($conn, $_POST['branch'] ?? '');
    $city = clean_input($conn, $_POST['city'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid bank account ID.']);
        exit;
    }

    if (empty($bank_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Bank Name is required.']);
        exit;
    }

    $sql = "UPDATE bank_accounts SET 
            bank_name = '$bank_name',
            account_no = '$account_no',
            account_name = '$account_name',
            ifsc_code = '$ifsc_code',
            branch = '$branch',
            city = '$city',
            notes = '$notes',
            is_active = $is_active
            WHERE id = $id";

    if (mysqli_query($conn, $sql)) {
        echo json_encode(['status' => 'success', 'message' => 'Bank account updated successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'delete_bank') {
    $id = intval($_POST['bank_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid bank account ID.']);
        exit;
    }

    $sql = "DELETE FROM bank_accounts WHERE id = $id";
    if (mysqli_query($conn, $sql)) {
        echo json_encode(['status' => 'success', 'message' => 'Bank account deleted successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action.']);
exit;
