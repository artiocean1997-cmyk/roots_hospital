<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\accounting\settlement\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('accounting', 'entry');
ensure_payment_settlements_table($conn);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

$action = clean_input($conn, $_POST['form_action'] ?? '');

if ($action === 'set_settled') {
    $ids = array_values(array_filter(array_map('intval', (array) ($_POST['payment_ids'] ?? [])), fn($v) => $v > 0));
    $settled = intval($_POST['settled'] ?? 0) === 1;

    if (empty($ids)) {
        echo json_encode(['status' => 'error', 'message' => 'No receipts selected.']);
        exit;
    }

    $idList = implode(',', $ids);
    if ($settled) {
        $userId = intval($_SESSION['user_id'] ?? 0);
        $values = implode(',', array_map(fn($id) => "($id, $userId)", $ids));
        $ok = mysqli_query($conn, "INSERT IGNORE INTO payment_settlements (payment_id, settled_by) VALUES $values");
    } else {
        $ok = mysqli_query($conn, "DELETE FROM payment_settlements WHERE payment_id IN ($idList)");
    }

    if ($ok) {
        $count = count($ids);
        $label = $count === 1 ? 'Receipt' : "$count receipts";
        echo json_encode(['status' => 'success', 'message' => $label . ($settled ? ' marked as settled.' : ' marked as unsettled.')]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action.']);
exit;
