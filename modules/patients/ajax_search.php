<?php
require_once __DIR__ . '/../../config/db.php';
check_auth();

header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
if (mb_strlen($q) < 3) {
    echo json_encode([]);
    exit();
}

$like = '%' . $q . '%';
$stmt = mysqli_prepare($conn, "SELECT id, name, phone, patient_code FROM patients WHERE name LIKE ? OR phone LIKE ? OR patient_code LIKE ? ORDER BY name ASC LIMIT 10");
if (!$stmt) {
    echo json_encode([]);
    exit();
}

mysqli_stmt_bind_param($stmt, 'sss', $like, $like, $like);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$patients = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $patients[] = [
            'id' => intval($row['id']),
            'name' => $row['name'] ?? '',
            'phone' => $row['phone'] ?? '',
            'patient_code' => $row['patient_code'] ?? '',
        ];
    }
}
mysqli_stmt_close($stmt);

echo json_encode($patients);
