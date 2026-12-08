<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\account\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

$action = $_POST['action'] ?? '';

if ($action === 'create_account') {
    $accountName = clean_input($conn, $_POST['account_name'] ?? '');
    $rawGroupId = $_POST['group_id'] ?? '';
    $groupId = is_numeric($rawGroupId) ? intval($rawGroupId) : 0;
    $accountGroup = clean_input($conn, $_POST['account_group'] ?? '');
    $accountType = clean_input($conn, $_POST['account_type'] ?? '');
    $searchWords = clean_input($conn, $_POST['search_words'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $isDefault = isset($_POST['is_default']) ? 1 : 0;

    if (empty($accountName)) {
        echo json_encode(['status' => 'error', 'message' => 'Account Name is required.']);
        exit;
    }

    if (empty($accountGroup)) {
        if (!empty($rawGroupId)) {
            $accountGroup = clean_input($conn, $rawGroupId);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Account Group is required.']);
            exit;
        }
    }

    // If accountType is not provided directly, lookup from account_groups
    if (empty($accountType) && $groupId > 0) {
        $gQ = mysqli_query($conn, "SELECT account_type FROM account_groups WHERE id = '$groupId'");
        if ($gQ && $gRow = mysqli_fetch_assoc($gQ)) {
            $accountType = $gRow['account_type'];
        }
    }

    // If this account is marked as default, reset all other accounts' is_default to 0
    if ($isDefault === 1) {
        mysqli_query($conn, "UPDATE accounts SET is_default = 0");
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO accounts (account_name, group_id, account_group, account_type, search_words, notes, is_default, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "sissssii", $accountName, $groupId, $accountGroup, $accountType, $searchWords, $notes, $isDefault, $isActive);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Account added successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to add account: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'edit_account') {
    $id = intval($_POST['id'] ?? 0);
    $accountName = clean_input($conn, $_POST['account_name'] ?? '');
    $rawGroupId = $_POST['group_id'] ?? '';
    $groupId = is_numeric($rawGroupId) ? intval($rawGroupId) : 0;
    $accountGroup = clean_input($conn, $_POST['account_group'] ?? '');
    $accountType = clean_input($conn, $_POST['account_type'] ?? '');
    $searchWords = clean_input($conn, $_POST['search_words'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $isDefault = isset($_POST['is_default']) ? 1 : 0;

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid account ID.']);
        exit;
    }

    if (empty($accountName)) {
        echo json_encode(['status' => 'error', 'message' => 'Account Name is required.']);
        exit;
    }

    if (empty($accountGroup)) {
        if (!empty($rawGroupId)) {
            $accountGroup = clean_input($conn, $rawGroupId);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Account Group is required.']);
            exit;
        }
    }

    if (empty($accountType) && $groupId > 0) {
        $gQ = mysqli_query($conn, "SELECT account_type FROM account_groups WHERE id = '$groupId'");
        if ($gQ && $gRow = mysqli_fetch_assoc($gQ)) {
            $accountType = $gRow['account_type'];
        }
    }

    // If this account is marked as default, reset all other accounts' is_default to 0
    if ($isDefault === 1) {
        mysqli_query($conn, "UPDATE accounts SET is_default = 0 WHERE id != '$id'");
    }

    $stmt = mysqli_prepare($conn, "UPDATE accounts SET account_name = ?, group_id = ?, account_group = ?, account_type = ?, search_words = ?, notes = ?, is_default = ?, is_active = ? WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "sissssiii", $accountName, $groupId, $accountGroup, $accountType, $searchWords, $notes, $isDefault, $isActive, $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Account updated successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to update account: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'delete_account') {
    $id = intval($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid account ID.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "DELETE FROM accounts WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Account deleted successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to delete account: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action.']);
exit;
