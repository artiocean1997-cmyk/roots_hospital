<?php
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
    exit;
}

$table = isset($_POST['table']) ? trim($_POST['table']) : '';
$id = isset($_POST['id']) ? intval($_POST['id']) : 0;
$status = isset($_POST['status']) ? intval($_POST['status']) : null;

if (empty($table) || $id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'Invalid table or record ID']);
    exit;
}

// Whitelist allowed tables to prevent SQL injection
$allowedTables = [
    'patients',
    'doctors',
    'patient_medications',
    'drug_masters',
    'patient_groups',
    'patient_sources',
    'patient_source_types',
    'patient_referrals',
    'patient_dental_conditions',
    'patient_medical_conditions',
    'vendors',
    'inventory_vendors',
    'inventory_categories',
    'inventory_items',
    'accounts',
    'card_machines',
    'bank_accounts',
    'cash_accounts',
    'wallets',
    'rate_cards',
    'packages',
    'treatment_categories',
    'treatments',
    'clinical_notes',
    'clinical_notes_masters',
    'surfaces',
    'pulp_sensitivities',
    'clinical_conclusions',
    'chief_complaints',
    'clinical_findings',
    'clinical_investigations',
    'clinical_diagnoses',
    'sitting_note_templates',
    'drug_categories',
    'instructions',
    'prescription_templates',
    'task_masters',
    'appointment_series',
    'projects',
    'holidays',
    'operatories',
    'staff',
    'owner_doctors',
    'users'
];

if (!in_array($table, $allowedTables, true)) {
    echo json_encode(['status' => 'error', 'message' => 'Table not allowed']);
    exit;
}

try {
    // Check if table has is_active or status column
    $colRes = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE 'is_active'");
    $hasIsActive = ($colRes && mysqli_num_rows($colRes) > 0);

    $statusCol = 'is_active';
    if (!$hasIsActive) {
        $colRes2 = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE 'status'");
        if ($colRes2 && mysqli_num_rows($colRes2) > 0) {
            $statusCol = 'status';
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Status column not found in table']);
            exit;
        }
    }

    // Determine current status value type (some tables use 'Active'/'Inactive' for status column like projects)
    $stmtCur = mysqli_query($conn, "SELECT `{$statusCol}` FROM `{$table}` WHERE `id` = {$id} LIMIT 1");
    if (!$stmtCur || mysqli_num_rows($stmtCur) === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Record not found']);
        exit;
    }
    $currRow = mysqli_fetch_assoc($stmtCur);
    $currVal = $currRow[$statusCol];

    $isStringStatus = ($statusCol === 'status' && !is_numeric($currVal));

    if ($status === null) {
        if ($isStringStatus) {
            $newVal = (strcasecmp($currVal, 'Active') === 0) ? 'Inactive' : 'Active';
        } else {
            $newVal = ($currVal == 1) ? 0 : 1;
        }
    } else {
        if ($isStringStatus) {
            $newVal = ($status == 1) ? 'Active' : 'Inactive';
        } else {
            $newVal = ($status == 1) ? 1 : 0;
        }
    }

    if ($isStringStatus) {
        $escapedVal = mysqli_real_escape_string($conn, $newVal);
        $updateSql = "UPDATE `{$table}` SET `{$statusCol}` = '{$escapedVal}' WHERE `id` = {$id}";
    } else {
        $updateSql = "UPDATE `{$table}` SET `{$statusCol}` = {$newVal} WHERE `id` = {$id}";
    }

    if (mysqli_query($conn, $updateSql)) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Status updated successfully',
            'is_active' => ($isStringStatus ? ($newVal === 'Active' ? 1 : 0) : $newVal),
            'table' => $table,
            'id' => $id
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Failed to update record: ' . mysqli_error($conn)]);
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]);
}
