<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\accounting\payment_made\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('accounting', 'entry');
ensure_payments_made_table($conn);

header('Content-Type: application/json');

function pm_fail($msg)
{
    echo json_encode(['status' => 'error', 'message' => $msg]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    pm_fail('Invalid request method.');
}
if (($_POST['form_action'] ?? '') !== 'make_payment') {
    pm_fail('Invalid action.');
}

$modeGroups = [
    'Bank' => 'Bank Accounts',
    'Cash' => 'Cash Accounts',
    'Wallet' => 'Online Wallets',
];

$payDate = trim($_POST['payment_date'] ?? '');
$centerName = trim($_POST['center_name'] ?? '');
$madeTo = trim($_POST['made_to'] ?? '');
$vendorId = intval($_POST['vendor_id'] ?? 0);
$doctorId = intval($_POST['doctor_id'] ?? 0);
$expenseAccountId = intval($_POST['expense_account_id'] ?? 0);
$mode = trim($_POST['payment_mode'] ?? 'Cash');
$paymentAccountId = intval($_POST['payment_account_id'] ?? 0);
$referenceNo = trim($_POST['reference_no'] ?? '');
$amount = round(floatval($_POST['amount'] ?? 0), 2);
$notes = trim($_POST['notes'] ?? '');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payDate) || !strtotime($payDate)) {
    pm_fail('Please select a valid Date.');
}
if ($amount <= 0) {
    pm_fail('Please enter a valid Amount.');
}
if (!isset($modeGroups[$mode])) {
    pm_fail('Please select a valid Payment Mode.');
}

$exists = fn($sql) => ($r = mysqli_query($conn, $sql)) && mysqli_num_rows($r) > 0;
switch ($madeTo) {
    case 'vendor':
        if ($vendorId <= 0 || !$exists("SELECT id FROM inventory_vendors WHERE id = $vendorId AND is_active = 1")) pm_fail('Please select a Vendor.');
        $doctorId = $expenseAccountId = 0;
        break;
    case 'staff':
        if ($doctorId <= 0 || !$exists("SELECT id FROM doctors WHERE id = $doctorId AND is_active = 1")) pm_fail('Please select a Doctor/Staff.');
        $vendorId = $expenseAccountId = 0;
        break;
    case 'expense':
        if ($expenseAccountId <= 0 || !$exists("SELECT id FROM accounts WHERE id = $expenseAccountId AND is_active = 1")) pm_fail('Please select an Expense Account.');
        $vendorId = $doctorId = 0;
        break;
    default:
        pm_fail('Please select whom the payment is made to.');
}

$groupEsc = mysqli_real_escape_string($conn, $modeGroups[$mode]);
$accRes = $paymentAccountId > 0 ? mysqli_query($conn, "SELECT account_name FROM accounts WHERE id = $paymentAccountId AND is_active = 1 AND account_group = '$groupEsc' LIMIT 1") : false;
$accRow = $accRes ? mysqli_fetch_assoc($accRes) : null;
if (!$accRow) {
    pm_fail('Please select a valid account for ' . $mode . '.');
}
if ($mode === 'Cash') {
    $referenceNo = '';
}

$allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx'];
$maxSize = 3 * 1024 * 1024;
$pending = [];
if (!empty($_FILES['attachments']['name']) && is_array($_FILES['attachments']['name'])) {
    foreach ($_FILES['attachments']['name'] as $i => $origName) {
        $err = intval($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) continue;
        if ($err !== UPLOAD_ERR_OK || $_FILES['attachments']['size'][$i] > $maxSize) pm_fail('"' . $origName . '" could not be uploaded. Maximum file size allowed is 3 MB.');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) pm_fail('"' . $origName . '" has an unsupported file type.');
        $pending[] = ['tmp' => $_FILES['attachments']['tmp_name'][$i], 'ext' => $ext, 'name' => $origName];
    }
}

$uploadDir = __DIR__ . '/../../../../uploads/payments_made/';
if ($pending && !is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}
$attachments = [];
foreach ($pending as $f) {
    $newName = 'pm_' . time() . '_' . mt_rand(1000, 9999) . '.' . $f['ext'];
    if (!move_uploaded_file($f['tmp'], $uploadDir . $newName)) {
        foreach ($attachments as $a) @unlink($uploadDir . $a['file']);
        pm_fail('Unable to save "' . $f['name'] . '".');
    }
    $attachments[] = ['file' => $newName, 'name' => $f['name']];
}

$sqlStr = fn($s) => $s !== '' ? "'" . mysqli_real_escape_string($conn, $s) . "'" : 'NULL';
$sqlId = fn($n) => $n > 0 ? $n : 'NULL';
$userId = intval($_SESSION['user_id'] ?? 0);

$ok = mysqli_query($conn, "INSERT INTO payments_made (payment_date, center_name, made_to, vendor_id, doctor_id, expense_account_id, payment_mode, payment_account_id, payment_account, reference_no, amount, notes, attachments, created_by)
    VALUES ('$payDate', " . $sqlStr($centerName) . ", '$madeTo', " . $sqlId($vendorId) . ", " . $sqlId($doctorId) . ", " . $sqlId($expenseAccountId) . ", " . $sqlStr($mode) . ", $paymentAccountId, " . $sqlStr($accRow['account_name']) . ", " . $sqlStr($referenceNo) . ", $amount, " . $sqlStr($notes) . ", " . $sqlStr($attachments ? json_encode($attachments) : '') . ", " . $sqlId($userId) . ")");
if (!$ok) {
    foreach ($attachments as $a) @unlink($uploadDir . $a['file']);
    pm_fail('Database error: ' . mysqli_error($conn));
}

echo json_encode([
    'status' => 'success',
    'message' => '₹' . number_format($amount, 2) . ' payment saved successfully.',
    'id' => mysqli_insert_id($conn),
]);
exit;
