<?php
// C:\xampp\htdocs\roots_hospital\modules\patients\check_unique.php
require_once __DIR__ . '/../../config/db.php';
header('Content-Type: application/json');

$type = clean_input($conn, $_GET['type'] ?? '');
$value = clean_input($conn, $_GET['value'] ?? '');
$exclude_id = intval($_GET['exclude_id'] ?? 0);

if (empty($type) || empty($value)) {
    echo json_encode(['exists' => false]);
    exit();
}

$exists = false;
$patient_name = '';

if ($type === 'phone') {
    $sql = "SELECT id, name FROM patients WHERE phone = '$value'";
    if ($exclude_id > 0) {
        $sql .= " AND id != $exclude_id";
    }
    $sql .= " LIMIT 1";
    $res = mysqli_query($conn, $sql);
    if ($res && mysqli_num_rows($res) > 0) {
        $row = mysqli_fetch_assoc($res);
        $exists = true;
        $patient_name = $row['name'];
    }
} elseif ($type === 'email') {
    $sql = "SELECT id, name FROM patients WHERE email = '$value'";
    if ($exclude_id > 0) {
        $sql .= " AND id != $exclude_id";
    }
    $sql .= " LIMIT 1";
    $res = mysqli_query($conn, $sql);
    if ($res && mysqli_num_rows($res) > 0) {
        $row = mysqli_fetch_assoc($res);
        $exists = true;
        $patient_name = $row['name'];
    }
} elseif ($type === 'patient_code') {
    $sql = "SELECT id, name FROM patients WHERE LOWER(patient_code) = LOWER('$value')";
    if ($exclude_id > 0) {
        $sql .= " AND id != $exclude_id";
    }
    $sql .= " LIMIT 1";
    $res = mysqli_query($conn, $sql);
    if ($res && mysqli_num_rows($res) > 0) {
        $row = mysqli_fetch_assoc($res);
        $exists = true;
        $patient_name = $row['name'];
    }
}

echo json_encode([
    'exists' => $exists,
    'patient_name' => $patient_name,
    'type' => $type
]);
exit();
