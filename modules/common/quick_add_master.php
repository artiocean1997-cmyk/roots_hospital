<?php
// C:\xampp\htdocs\roots_hospital\modules\common\quick_add_master.php
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

$table = trim($_POST['table'] ?? '');
$name = trim(clean_input($conn, $_POST['name'] ?? ''));

$allowedTables = [
    'surfaces',
    'pulp_sensitivities',
    'clinical_conclusions',
    'chief_complaints',
    'clinical_findings',
    'clinical_investigations',
    'clinical_diagnoses',
    'patient_groups',
    'rate_cards',
    'operatories',
    'treatment_categories',
    'treatments'
];
$tableColumnMap = [
    'patient_groups' => 'group_name',
];
$nameCol = $tableColumnMap[$table] ?? 'name';

if (!in_array($table, $allowedTables, true)) {
    echo json_encode(['status' => 'error', 'message' => 'Table not allowed.']);
    exit;
}

if ($name === '') {
    echo json_encode(['status' => 'error', 'message' => 'Option name is required.']);
    exit;
}

// Check if already exists (case-insensitive)
$chkStmt = mysqli_prepare($conn, "SELECT id, `$nameCol` AS name, is_active FROM `$table` WHERE LOWER(`$nameCol`) = LOWER(?) LIMIT 1");
mysqli_stmt_bind_param($chkStmt, "s", $name);
mysqli_stmt_execute($chkStmt);
$chkRes = mysqli_stmt_get_result($chkStmt);

if ($chkRes && $existing = mysqli_fetch_assoc($chkRes)) {
    if (empty($existing['is_active'])) {
        $updStmt = mysqli_prepare($conn, "UPDATE `$table` SET is_active = 1 WHERE id = ?");
        mysqli_stmt_bind_param($updStmt, "i", $existing['id']);
        mysqli_stmt_execute($updStmt);
    }
    echo json_encode([
        'status' => 'success',
        'id' => intval($existing['id']),
        'name' => $existing['name'],
        'already_exists' => true
    ]);
    exit;
}

$hasSortOrder = false;
$colRes = @mysqli_query($conn, "SHOW COLUMNS FROM `$table` LIKE 'sort_order'");
if ($colRes && mysqli_num_rows($colRes) > 0) {
    $hasSortOrder = true;
}

if ($hasSortOrder) {
    $maxRes = mysqli_query($conn, "SELECT MAX(sort_order) AS max_sort FROM `$table`");
    $nextSort = intval(mysqli_fetch_assoc($maxRes)['max_sort'] ?? 0) + 1;
    $insStmt = mysqli_prepare($conn, "INSERT INTO `$table` (`$nameCol`, `is_active`, `sort_order`) VALUES (?, 1, ?)");
    mysqli_stmt_bind_param($insStmt, "si", $name, $nextSort);
} else {
    $insStmt = mysqli_prepare($conn, "INSERT INTO `$table` (`$nameCol`, `is_active`) VALUES (?, 1)");
    mysqli_stmt_bind_param($insStmt, "s", $name);
}

if (mysqli_stmt_execute($insStmt)) {
    echo json_encode([
        'status' => 'success',
        'id' => mysqli_insert_id($conn),
        'name' => $name,
        'already_exists' => false
    ]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
}
exit;
