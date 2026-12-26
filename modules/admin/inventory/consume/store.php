<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\inventory\consume\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('inventory', 'entry');
ensure_inventory_consume_tables($conn);

header('Content-Type: application/json');

function ic_fail($msg)
{
    echo json_encode(['status' => 'error', 'message' => $msg]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ic_fail('Invalid request method.');
}
$action = $_POST['form_action'] ?? '';

if ($action === 'update_item' || $action === 'delete_item') {
    $lineId = intval($_POST['line_id'] ?? 0);
    mysqli_begin_transaction($conn);
    $fail = function ($msg) use ($conn) {
        mysqli_rollback($conn);
        ic_fail($msg);
    };
    $res = mysqli_query($conn, "SELECT ci.*, c.consume_date, c.doctor_id FROM inventory_consumption_items ci
                                INNER JOIN inventory_consumptions c ON c.id = ci.consumption_id
                                WHERE ci.id = $lineId FOR UPDATE");
    $line = $res ? mysqli_fetch_assoc($res) : null;
    if (!$line) {
        $fail('Consumption entry not found.');
    }
    $oldItemId = intval($line['item_id']);
    $oldQty = intval($line['qty']);
    $consumptionId = intval($line['consumption_id']);

    if ($action === 'delete_item') {
        $ok = mysqli_query($conn, "UPDATE inventory_items SET stock_count = stock_count + $oldQty WHERE id = $oldItemId")
            && mysqli_query($conn, "DELETE FROM inventory_consumption_items WHERE id = $lineId");
        $left = $ok ? mysqli_query($conn, "SELECT id FROM inventory_consumption_items WHERE consumption_id = $consumptionId LIMIT 1") : false;
        if ($ok && $left && mysqli_num_rows($left) === 0) {
            $ok = mysqli_query($conn, "DELETE FROM inventory_consumptions WHERE id = $consumptionId");
        }
        if (!$ok) {
            $fail('Database error: ' . mysqli_error($conn));
        }
        mysqli_commit($conn);
        echo json_encode(['status' => 'success', 'message' => 'Consumption entry deleted successfully.']);
        exit;
    }

    $consumeDate = trim($_POST['consume_date'] ?? '');
    $doctorId = intval($_POST['doctor_id'] ?? 0);
    $itemId = intval($_POST['item_id'] ?? 0);
    $rawQty = trim($_POST['qty'] ?? '');
    $lineNotes = trim($_POST['item_notes'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $consumeDate) || !strtotime($consumeDate)) {
        $fail('Please select a valid Consumption Date.');
    }
    if ($consumeDate > date('Y-m-d')) {
        $fail('Consumption Date cannot be in the future.');
    }
    if ($doctorId <= 0 || !(($r = mysqli_query($conn, "SELECT id FROM doctors WHERE id = $doctorId")) && mysqli_num_rows($r) > 0)) {
        $fail('Please select a valid Doctor.');
    }
    if (!ctype_digit($rawQty) || intval($rawQty) <= 0) {
        $fail('Please enter a valid Quantity.');
    }
    $qty = intval($rawQty);
    $dup = mysqli_query($conn, "SELECT id FROM inventory_consumption_items WHERE consumption_id = $consumptionId AND item_id = $itemId AND id <> $lineId LIMIT 1");
    if ($dup && mysqli_num_rows($dup) > 0) {
        $fail('This Inventory Item is already in the same consumption.');
    }
    $res = mysqli_query($conn, "SELECT id, item_name, stock_count FROM inventory_items WHERE id = $itemId FOR UPDATE");
    $item = $res ? mysqli_fetch_assoc($res) : null;
    if (!$item) {
        $fail('Please select an Inventory Item.');
    }
    $available = intval($item['stock_count']) + ($itemId === $oldItemId ? $oldQty : 0);
    if ($qty > $available) {
        $fail("Quantity for \"{$item['item_name']}\" exceeds stock on hand ($available).");
    }

    $notesSql = $lineNotes !== '' ? "'" . mysqli_real_escape_string($conn, $lineNotes) . "'" : 'NULL';
    $ok = mysqli_query($conn, "UPDATE inventory_items SET stock_count = stock_count + $oldQty WHERE id = $oldItemId")
        && mysqli_query($conn, "UPDATE inventory_items SET stock_count = stock_count - $qty WHERE id = $itemId")
        && mysqli_query($conn, "UPDATE inventory_consumption_items SET item_id = $itemId, qty = $qty, notes = $notesSql WHERE id = $lineId")
        && mysqli_query($conn, "UPDATE inventory_consumptions SET consume_date = '$consumeDate', doctor_id = " . ($doctorId > 0 ? $doctorId : 'NULL') . " WHERE id = $consumptionId");
    if (!$ok) {
        $fail('Database error: ' . mysqli_error($conn));
    }
    mysqli_commit($conn);
    echo json_encode(['status' => 'success', 'message' => 'Consumption entry updated successfully.']);
    exit;
}

if ($action !== 'save_consume') {
    ic_fail('Invalid action.');
}

$consumeDate = trim($_POST['consume_date'] ?? '');
$doctorId = intval($_POST['doctor_id'] ?? 0);
$notes = trim($_POST['notes'] ?? '');

$exists = fn($sql) => ($r = mysqli_query($conn, $sql)) && mysqli_num_rows($r) > 0;
$res = mysqli_query($conn, "SELECT id, clinic_name, center_name FROM clinic_settings ORDER BY id ASC LIMIT 1");
$clinic = $res ? (mysqli_fetch_assoc($res) ?: []) : [];
$clinicId = intval($clinic['id'] ?? 0);
$centerName = trim($clinic['center_name'] ?? '') ?: trim($clinic['clinic_name'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $consumeDate) || !strtotime($consumeDate)) {
    ic_fail('Please select a valid Consumption Date.');
}
if ($consumeDate > date('Y-m-d')) {
    ic_fail('Consumption Date cannot be in the future.');
}
if ($doctorId <= 0 || !$exists("SELECT id FROM doctors WHERE id = $doctorId AND is_active = 1")) {
    ic_fail('Please select a valid Doctor.');
}

$itemIds = (array)($_POST['item_id'] ?? []);
if (!$itemIds) {
    ic_fail('Please add at least one Inventory Item.');
}
$lines = [];
foreach ($itemIds as $i => $rawId) {
    $itemId = intval($rawId);
    $rowNo = $i + 1;
    $rawQty = trim($_POST['qty'][$i] ?? '');
    if ($itemId <= 0) {
        ic_fail("Please select an Inventory Item in row $rowNo.");
    }
    if (isset($lines[$itemId])) {
        ic_fail("Inventory Item in row $rowNo is already selected.");
    }
    if (!ctype_digit($rawQty) || intval($rawQty) <= 0) {
        ic_fail("Please enter a valid Quantity in row $rowNo.");
    }
    $lines[$itemId] = ['rowNo' => $rowNo, 'qty' => intval($rawQty), 'notes' => trim($_POST['item_notes'][$i] ?? '')];
}

$sqlStr = fn($s) => $s !== '' ? "'" . mysqli_real_escape_string($conn, $s) . "'" : 'NULL';
$userId = intval($_SESSION['user_id'] ?? 0);

mysqli_begin_transaction($conn);
$fail = function ($msg) use ($conn) {
    mysqli_rollback($conn);
    ic_fail($msg);
};

$idList = implode(',', array_keys($lines));
$res = mysqli_query($conn, "SELECT id, item_name, stock_count FROM inventory_items WHERE id IN ($idList) AND is_active = 1 FOR UPDATE");
$stockRows = [];
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $stockRows[intval($r['id'])] = $r;
}
foreach ($lines as $itemId => $l) {
    if (!isset($stockRows[$itemId])) {
        $fail("Please select an Inventory Item in row {$l['rowNo']}.");
    }
    $onHand = intval($stockRows[$itemId]['stock_count']);
    if ($onHand <= 0) {
        $fail("\"{$stockRows[$itemId]['item_name']}\" is out of stock.");
    }
    if ($l['qty'] > $onHand) {
        $fail("Quantity for \"{$stockRows[$itemId]['item_name']}\" exceeds stock on hand ($onHand).");
    }
}

$ok = mysqli_query($conn, "INSERT INTO inventory_consumptions (clinic_id, center_name, consume_date, doctor_id, notes, created_by)
    VALUES (" . ($clinicId > 0 ? $clinicId : 'NULL') . ", " . $sqlStr($centerName) . ", '$consumeDate', " . ($doctorId > 0 ? $doctorId : 'NULL') . ", " . $sqlStr($notes) . ", " . ($userId > 0 ? $userId : 'NULL') . ")");
$consumptionId = $ok ? mysqli_insert_id($conn) : 0;
$newStock = [];
foreach ($lines as $itemId => $l) {
    if (!$ok) break;
    $ok = mysqli_query($conn, "INSERT INTO inventory_consumption_items (consumption_id, item_id, qty, notes)
        VALUES ($consumptionId, $itemId, {$l['qty']}, " . $sqlStr($l['notes']) . ")");
    if ($ok) {
        $ok = mysqli_query($conn, "UPDATE inventory_items SET stock_count = stock_count - {$l['qty']} WHERE id = $itemId");
        $newStock[$itemId] = intval($stockRows[$itemId]['stock_count']) - $l['qty'];
    }
}
if (!$ok) {
    $fail('Database error: ' . mysqli_error($conn));
}
mysqli_commit($conn);

echo json_encode([
    'status' => 'success',
    'message' => 'Inventory consumption saved successfully.',
    'id' => $consumptionId,
    'stock' => (object)$newStock,
]);
exit;
