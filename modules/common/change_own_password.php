<?php
require_once __DIR__ . '/../../config/db.php';
check_auth();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit();
}

$userId = intval($_SESSION['user_id'] ?? 0);
$current = $_POST['current_password'] ?? '';
$newPass = $_POST['new_password'] ?? '';
$confirm = $_POST['confirm_password'] ?? '';

if ($userId <= 0 || $current === '' || $newPass === '' || $confirm === '') {
    echo json_encode(['status' => 'error', 'message' => 'All password fields are required.']);
    exit();
}
if ($newPass !== $confirm) {
    echo json_encode(['status' => 'error', 'message' => 'New password and confirmation do not match.']);
    exit();
}

$stmt = mysqli_prepare($conn, "SELECT password FROM users WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$user = $res ? mysqli_fetch_assoc($res) : null;
mysqli_stmt_close($stmt);

if (!$user || $user['password'] !== md5($current)) {
    echo json_encode(['status' => 'error', 'message' => 'Current password is incorrect.']);
    exit();
}

$newHash = md5($newPass);
$upd = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE id = ?");
mysqli_stmt_bind_param($upd, 'si', $newHash, $userId);
$ok = mysqli_stmt_execute($upd);
mysqli_stmt_close($upd);

if ($ok) {
    echo json_encode(['status' => 'success', 'message' => 'Password changed successfully.']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Unable to update password.']);
}
