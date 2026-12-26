<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\inventory\purchase\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('inventory', (($_POST['form_action'] ?? '') === 'get_purchase') ? 'view' : 'entry');
ensure_inventory_purchase_tables($conn);

header('Content-Type: application/json');

function ip_fail($msg)
{
    echo json_encode(['status' => 'error', 'message' => $msg]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ip_fail('Invalid request method.');
}
$action = $_POST['form_action'] ?? '';
if (!in_array($action, ['save_purchase', 'update_purchase', 'get_purchase', 'delete_purchase'], true)) {
    ip_fail('Invalid action.');
}

$uploadDir = __DIR__ . '/../../../../uploads/inventory_purchases/';
$sqlStr = fn($s) => $s !== '' ? "'" . mysqli_real_escape_string($conn, $s) . "'" : 'NULL';

$existing = null;
$existingItemIds = [];
$existingLines = [];
if ($action !== 'save_purchase') {
    $purchaseId = intval($_POST['purchase_id'] ?? 0);
    $res = $purchaseId > 0 ? mysqli_query($conn, "SELECT p.*, v.organization_name AS vendor_name FROM inventory_purchases p LEFT JOIN inventory_vendors v ON v.id = p.vendor_id WHERE p.id = $purchaseId") : null;
    $existing = $res ? mysqli_fetch_assoc($res) : null;
    if (!$existing) {
        ip_fail('Purchase not found.');
    }
    $res = mysqli_query($conn, "SELECT pi.*, i.item_name, i.uom_code FROM inventory_purchase_items pi LEFT JOIN inventory_items i ON i.id = pi.item_id WHERE pi.purchase_id = $purchaseId ORDER BY pi.id ASC");
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $existingLines[] = $r;
        $existingItemIds[] = intval($r['item_id']);
    }
}
$existingAttachments = $existing ? (json_decode($existing['attachments'] ?? '', true) ?: []) : [];

if ($action === 'get_purchase') {
    echo json_encode([
        'status' => 'success',
        'purchase' => [
            'id' => intval($existing['id']),
            'bill_no' => $existing['bill_no'],
            'vendor_id' => intval($existing['vendor_id']),
            'vendor_name' => trim($existing['vendor_name'] ?? ''),
            'bill_date' => $existing['bill_date'],
            'delivery_date' => $existing['delivery_date'] ?: $existing['bill_date'],
            'others_amount' => floatval($existing['others_amount']),
            'others_particulars' => $existing['others_particulars'] ?? '',
            'notes' => $existing['notes'] ?? '',
            'attachments' => $existingAttachments,
            'items' => array_map(fn($r) => [
                'item_id' => intval($r['item_id']),
                'item_name' => trim($r['item_name'] ?? '') . (!empty($r['uom_code']) ? ' (' . $r['uom_code'] . ')' : ''),
                'price' => floatval($r['price']),
                'qty' => floatval($r['qty']),
                'discount' => floatval($r['discount']),
                'tax_amount' => floatval($r['tax_amount']),
                'notes' => $r['notes'] ?? '',
            ], $existingLines),
        ],
    ]);
    exit;
}

$revertStock = function () use ($conn, $existingLines) {
    foreach ($existingLines as $r) {
        if (!mysqli_query($conn, "UPDATE inventory_items SET stock_count = stock_count - " . floatval($r['qty']) . " WHERE id = " . intval($r['item_id']))) return false;
    }
    return true;
};

if ($action === 'delete_purchase') {
    mysqli_begin_transaction($conn);
    $ok = $revertStock()
        && mysqli_query($conn, "DELETE FROM inventory_purchase_items WHERE purchase_id = $purchaseId")
        && mysqli_query($conn, "DELETE FROM inventory_purchases WHERE id = $purchaseId");
    if (!$ok) {
        $dbError = mysqli_error($conn);
        mysqli_rollback($conn);
        ip_fail('Database error: ' . $dbError);
    }
    mysqli_commit($conn);
    foreach ($existingAttachments as $a) @unlink($uploadDir . basename($a['file'] ?? ''));
    echo json_encode(['status' => 'success', 'message' => 'Purchase ' . $existing['bill_no'] . ' deleted successfully.']);
    exit;
}

$validDate = fn($d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
$centerName = trim($_POST['center_name'] ?? '');
$vendorId = intval($_POST['vendor_id'] ?? 0);
$billDate = trim($_POST['bill_date'] ?? '');
$deliveryDate = trim($_POST['delivery_date'] ?? '');
$othersAmount = round(max(0, floatval($_POST['others_amount'] ?? 0)), 2);
$othersParticulars = trim($_POST['others_particulars'] ?? '');
$notes = trim($_POST['notes'] ?? '');

$exists = fn($sql) => ($r = mysqli_query($conn, $sql)) && mysqli_num_rows($r) > 0;
$vendorAllowed = $existing && $vendorId === intval($existing['vendor_id']);
if ($vendorId <= 0 || (!$vendorAllowed && !$exists("SELECT id FROM inventory_vendors WHERE id = $vendorId AND is_active = 1"))) {
    ip_fail('Please select a Vendor.');
}
if (!$validDate($deliveryDate)) {
    ip_fail('Please select a valid Delivery Date.');
}
if (!$validDate($billDate)) {
    ip_fail('Please select a valid Bill Date.');
}

$itemIds = (array)($_POST['item_id'] ?? []);
if (!$itemIds) {
    ip_fail('Please add at least one Inventory Item.');
}
$lines = [];
$subTotal = $discountTotal = $taxTotal = $linesTotal = 0;
foreach ($itemIds as $i => $rawId) {
    $itemId = intval($rawId);
    $rowNo = $i + 1;
    $itemAllowed = in_array($itemId, $existingItemIds, true);
    if ($itemId <= 0 || (!$itemAllowed && !$exists("SELECT id FROM inventory_items WHERE id = $itemId AND is_active = 1"))) {
        ip_fail("Please select an Inventory Item in row $rowNo.");
    }
    if (in_array($itemId, array_column($lines, 'itemId'), true)) {
        ip_fail("Inventory Item in row $rowNo is already selected.");
    }
    $price = round(max(0, floatval($_POST['price'][$i] ?? 0)), 2);
    $qty = round(floatval($_POST['qty'][$i] ?? 0), 2);
    $disc = round(max(0, floatval($_POST['discount'][$i] ?? 0)), 2);
    $tax = round(max(0, floatval($_POST['tax_amount'][$i] ?? 0)), 2);
    if ($price <= 0) {
        ip_fail("Please enter a valid Price in row $rowNo.");
    }
    if ($qty <= 0) {
        ip_fail("Please enter a valid Qty in row $rowNo.");
    }
    $gross = round($price * $qty, 2);
    if ($disc > $gross) {
        ip_fail("Discount cannot exceed the amount in row $rowNo.");
    }
    $net = round($gross - $disc, 2);
    $total = round($net + $tax, 2);
    if ($total <= 0) {
        ip_fail("Total must be greater than 0 in row $rowNo.");
    }
    $lines[] = compact('itemId', 'price', 'qty', 'disc', 'net', 'tax', 'total') + ['notes' => trim($_POST['item_notes'][$i] ?? '')];
    $subTotal += $gross;
    $discountTotal += $disc;
    $taxTotal += $tax;
    $linesTotal += $total;
}
$totalAmount = round($linesTotal + $othersAmount, 2);

$allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx'];
$maxSize = 3 * 1024 * 1024;
$pending = [];
if (!empty($_FILES['attachments']['name']) && is_array($_FILES['attachments']['name'])) {
    foreach ($_FILES['attachments']['name'] as $i => $origName) {
        $err = intval($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        if ($err !== UPLOAD_ERR_OK || $_FILES['attachments']['size'][$i] > $maxSize) ip_fail('"' . $origName . '" could not be uploaded. Maximum file size allowed is 3 MB.');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) ip_fail('"' . $origName . '" has an unsupported file type.');
        $pending[] = ['tmp' => $_FILES['attachments']['tmp_name'][$i], 'ext' => $ext, 'name' => $origName];
    }
}

if ($pending && !is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}
$attachments = [];
foreach ($pending as $f) {
    $newName = 'ip_' . time() . '_' . mt_rand(1000, 9999) . '.' . $f['ext'];
    if (!move_uploaded_file($f['tmp'], $uploadDir . $newName)) {
        foreach ($attachments as $a) @unlink($uploadDir . $a['file']);
        ip_fail('Unable to save "' . $f['name'] . '".');
    }
    $attachments[] = ['file' => $newName, 'name' => $f['name']];
}

$userId = intval($_SESSION['user_id'] ?? 0);
$insertLines = function ($purchaseId) use ($conn, $lines, $sqlStr) {
    foreach ($lines as $l) {
        $ok = mysqli_query($conn, "INSERT INTO inventory_purchase_items (purchase_id, item_id, price, qty, discount, net_amount, tax_amount, total_amount, notes)
            VALUES ($purchaseId, {$l['itemId']}, {$l['price']}, {$l['qty']}, {$l['disc']}, {$l['net']}, {$l['tax']}, {$l['total']}, " . $sqlStr($l['notes']) . ")")
            && mysqli_query($conn, "UPDATE inventory_items SET stock_count = stock_count + {$l['qty']} WHERE id = {$l['itemId']}");
        if (!$ok) return false;
    }
    return true;
};

if ($action === 'update_purchase') {
    $keep = array_map('strval', (array)($_POST['keep_attachments'] ?? []));
    $kept = array_values(array_filter($existingAttachments, fn($a) => in_array($a['file'] ?? '', $keep, true)));
    $removed = array_filter($existingAttachments, fn($a) => !in_array($a['file'] ?? '', $keep, true));
    $allAttachments = array_merge($kept, $attachments);

    mysqli_begin_transaction($conn);
    $ok = $revertStock()
        && mysqli_query($conn, "DELETE FROM inventory_purchase_items WHERE purchase_id = $purchaseId")
        && mysqli_query($conn, "UPDATE inventory_purchases SET vendor_id = $vendorId, bill_date = '$billDate', delivery_date = '$deliveryDate',
            sub_total = " . round($subTotal, 2) . ", discount_total = " . round($discountTotal, 2) . ", tax_total = " . round($taxTotal, 2) . ",
            others_amount = $othersAmount, others_particulars = " . $sqlStr($othersParticulars) . ", total_amount = $totalAmount,
            notes = " . $sqlStr($notes) . ", attachments = " . $sqlStr($allAttachments ? json_encode($allAttachments) : '') . "
            WHERE id = $purchaseId")
        && $insertLines($purchaseId);
    if (!$ok) {
        $dbError = mysqli_error($conn);
        mysqli_rollback($conn);
        foreach ($attachments as $a) @unlink($uploadDir . $a['file']);
        ip_fail('Database error: ' . $dbError);
    }
    mysqli_commit($conn);
    foreach ($removed as $a) @unlink($uploadDir . basename($a['file'] ?? ''));

    echo json_encode([
        'status' => 'success',
        'message' => 'Purchase ' . $existing['bill_no'] . ' of ₹' . number_format($totalAmount, 2) . ' updated successfully.',
        'id' => $purchaseId,
        'bill_no' => $existing['bill_no'],
    ]);
    exit;
}

$lockRes = mysqli_query($conn, "SELECT GET_LOCK('inventory_purchase_bill_no', 10) AS l");
if (!$lockRes || intval(mysqli_fetch_assoc($lockRes)['l'] ?? 0) !== 1) {
    foreach ($attachments as $a) @unlink($uploadDir . $a['file']);
    ip_fail('Unable to generate Bill No. Please try again.');
}
$billNo = next_inventory_purchase_bill_no($conn);
$billNoEsc = mysqli_real_escape_string($conn, $billNo);

mysqli_begin_transaction($conn);
$ok = mysqli_query($conn, "INSERT INTO inventory_purchases (center_name, vendor_id, bill_no, bill_date, delivery_date, sub_total, discount_total, tax_total, others_amount, others_particulars, total_amount, notes, attachments, created_by)
    VALUES (" . $sqlStr($centerName) . ", $vendorId, '$billNoEsc', '$billDate', '$deliveryDate', " . round($subTotal, 2) . ", " . round($discountTotal, 2) . ", " . round($taxTotal, 2) . ", $othersAmount, " . $sqlStr($othersParticulars) . ", $totalAmount, " . $sqlStr($notes) . ", " . $sqlStr($attachments ? json_encode($attachments) : '') . ", " . ($userId > 0 ? $userId : 'NULL') . ")");
$purchaseId = $ok ? mysqli_insert_id($conn) : 0;
$ok = $ok && $insertLines($purchaseId);
if (!$ok) {
    $dbError = mysqli_error($conn);
    mysqli_rollback($conn);
    mysqli_query($conn, "SELECT RELEASE_LOCK('inventory_purchase_bill_no')");
    foreach ($attachments as $a) @unlink($uploadDir . $a['file']);
    ip_fail('Database error: ' . $dbError);
}
mysqli_commit($conn);
$nextBillNo = next_inventory_purchase_bill_no($conn);
mysqli_query($conn, "SELECT RELEASE_LOCK('inventory_purchase_bill_no')");

echo json_encode([
    'status' => 'success',
    'message' => 'Purchase ' . $billNo . ' of ₹' . number_format($totalAmount, 2) . ' saved successfully.',
    'id' => $purchaseId,
    'bill_no' => $billNo,
    'next_bill_no' => $nextBillNo,
]);
exit;
