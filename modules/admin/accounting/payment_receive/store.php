<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\accounting\payment_receive\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('accounting', 'entry');
ensure_payments_invoice_nullable($conn);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

$action = clean_input($conn, $_POST['form_action'] ?? '');
if ($action !== 'receive_payment') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid action.']);
    exit;
}

$paymentModes = ['Bank' => 'Bank', 'Cash' => 'Cash', 'Wallet' => 'Wallet'];

$payDate = trim($_POST['payment_date'] ?? '');
$patientId = intval($_POST['patient_id'] ?? 0);
$doctorId = intval($_POST['doctor_id'] ?? 0);
$amount = round(floatval($_POST['amount'] ?? 0), 2);
$modeKey = trim($_POST['payment_mode'] ?? 'Cash');
$paymentAccount = trim($_POST['payment_account'] ?? '');
$additionalInfo = trim($_POST['payment_additional_info'] ?? '');
$notes = trim($_POST['notes'] ?? '');

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payDate) || !strtotime($payDate)) {
    echo json_encode(['status' => 'error', 'message' => 'Please select a valid Date.']);
    exit;
}
if ($amount <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Please enter a valid Amount.']);
    exit;
}
if (!isset($paymentModes[$modeKey])) {
    echo json_encode(['status' => 'error', 'message' => 'Please select a valid Payment Mode.']);
    exit;
}
$paymentMethod = $paymentModes[$modeKey];

$docChk = $doctorId > 0 ? mysqli_query($conn, "SELECT id FROM doctors WHERE id = $doctorId LIMIT 1") : false;
if (!$docChk || mysqli_num_rows($docChk) === 0) {
    echo json_encode(['status' => 'error', 'message' => 'Please select a Doctor.']);
    exit;
}
$fmt = fn($n) => '₹' . number_format($n, 2);

$patRes = $patientId > 0 ? mysqli_query($conn, "SELECT id, name FROM patients WHERE id = $patientId LIMIT 1") : false;
if (!$patRes || mysqli_num_rows($patRes) === 0) {
    echo json_encode(['status' => 'error', 'message' => 'Please select a Patient.']);
    exit;
}

$opts = [
    'doctor_id' => $doctorId,
    'payment_method' => $paymentMethod,
    'payment_account' => $paymentAccount,
    'payment_additional_info' => $additionalInfo,
    'payment_date' => $payDate,
    'notes' => $notes !== '' ? $notes : 'Payment received',
];

$billedInvoiceNo = '';
mysqli_begin_transaction($conn);
try {
    $existingAdvance = get_patient_advance_balance($conn, $patientId);
    $dueBefore = get_patient_outstanding_due($conn, $patientId);
    if ($amount + $existingAdvance > $dueBefore + 0.005) {
        $newInvId = bill_patient_unbilled_items($conn, $patientId, $payDate, $doctorId);
        if ($newInvId > 0) {
            $noRes = mysqli_query($conn, "SELECT invoice_no FROM invoices WHERE id = $newInvId");
            $billedInvoiceNo = $noRes ? (mysqli_fetch_assoc($noRes)['invoice_no'] ?? '') : '';
        }
    }
    if ($existingAdvance > 0) {
        apply_patient_advance($conn, $patientId);
    }
    $remaining = allocate_patient_payment($conn, $patientId, $amount, $opts);
    if ($remaining > 0) {
        $docSql = $doctorId > 0 ? $doctorId : 'NULL';
        $methodEsc = mysqli_real_escape_string($conn, $paymentMethod);
        $accSql = $paymentAccount !== '' ? "'" . mysqli_real_escape_string($conn, $paymentAccount) . "'" : 'NULL';
        $addSql = $additionalInfo !== '' ? "'" . mysqli_real_escape_string($conn, $additionalInfo) . "'" : 'NULL';
        $notesEsc = mysqli_real_escape_string($conn, $notes !== '' ? $notes : 'Advance payment received');
        $ok = mysqli_query($conn, "INSERT INTO payments (invoice_id, patient_id, doctor_id, amount, payment_method, payment_account, payment_additional_info, payment_date, notes)
                                   VALUES (NULL, $patientId, $docSql, $remaining, '$methodEsc', $accSql, $addSql, '$payDate', '$notesEsc')");
        if (!$ok) throw new Exception('Database error: ' . mysqli_error($conn));
    }
    mysqli_commit($conn);
} catch (Throwable $e) {
    mysqli_rollback($conn);
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    exit;
}

$adjusted = round($amount - $remaining, 2);
if ($adjusted > 0 && $remaining > 0) {
    $msg = $fmt($adjusted) . ' adjusted against pending bills and ' . $fmt($remaining) . ' credited as advance.';
} elseif ($adjusted > 0) {
    $msg = $fmt($adjusted) . ' received and adjusted against pending bills.';
} else {
    $msg = $fmt($remaining) . ' credited to patient as advance.';
}
if ($billedInvoiceNo !== '') {
    $msg = "Invoice $billedInvoiceNo created for unbilled treatments. " . $msg;
}
echo json_encode(['status' => 'success', 'message' => $msg]);
exit;
