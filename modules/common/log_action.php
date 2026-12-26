<?php
// C:\xampp\htdocs\roots_hospital\modules\common\log_action.php
// Logs actions that happen only in the browser (client-side Excel, PDF and print).
require_once __DIR__ . '/../../config/db.php';

header('Content-Type: application/json');

if (empty($_SESSION['user_id']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    echo json_encode(['status' => 'error']);
    exit();
}

$actions = [
    'excel' => ['excel', 'Exported Excel'],
    'pdf' => ['pdf', 'Downloaded PDF'],
    'print' => ['print', 'Printed'],
];
$key = $_POST['log_action'] ?? '';
if (!isset($actions[$key])) {
    echo json_encode(['status' => 'error']);
    exit();
}

[$verb, $label] = $actions[$key];
$module = trim(preg_replace('/[^A-Za-z0-9 &\-]/', '', $_POST['module'] ?? '')) ?: 'General';
$recordId = intval($_POST['record_id'] ?? 0);
$patientId = intval($_POST['patient_id'] ?? 0);

$description = trim($_POST['description'] ?? '');
if ($description === '') {
    $description = $label;
    if ($patientId > 0) {
        $pRes = mysqli_query($conn, "SELECT name FROM patients WHERE id = $patientId LIMIT 1");
        if ($pRes && ($p = mysqli_fetch_assoc($pRes))) {
            $description .= ' of ' . $p['name'];
        }
    }
}

log_activity($verb, mb_substr($module, 0, 100), $description, [
    'action_key' => $key,
    'record_id' => $recordId,
    'patient_id' => $patientId,
]);

echo json_encode(['status' => 'success']);
