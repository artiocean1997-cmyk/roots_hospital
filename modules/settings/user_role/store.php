<?php
require_once __DIR__ . '/../../../config/db.php';
check_auth();

header('Content-Type: application/json; charset=utf-8');

function user_role_response($status, $message, $httpCode = 200)
{
    http_response_code($httpCode);
    echo json_encode(['status' => $status, 'message' => $message]);
    exit();
}

if (strtolower($_SESSION['user_role'] ?? '') !== 'admin') {
    user_role_response('error', 'Only administrators can change user passwords.', 403);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    user_role_response('error', 'Invalid request method.', 405);
}

$action = $_POST['form_action'] ?? '';
$userId = intval($_POST['user_id'] ?? 0);
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';

if ($action !== 'change_password' || $userId <= 0) {
    user_role_response('error', 'Invalid password change request.', 400);
}
if (!is_string($password) || $password === '' || strlen($password) > 255) {
    user_role_response('error', 'Enter a password between 1 and 255 characters.', 400);
}
if (!is_string($confirmPassword) || !hash_equals($password, $confirmPassword)) {
    user_role_response('error', 'Password confirmation does not match.', 400);
}

if (!mysqli_begin_transaction($conn)) {
    user_role_response('error', 'Unable to start the password update.', 500);
}

$userStatement = mysqli_prepare($conn, 'SELECT id FROM users WHERE id = ? FOR UPDATE');
if (!$userStatement) {
    mysqli_rollback($conn);
    user_role_response('error', 'Unable to check the user account.', 500);
}
mysqli_stmt_bind_param($userStatement, 'i', $userId);
if (!mysqli_stmt_execute($userStatement)) {
    mysqli_stmt_close($userStatement);
    mysqli_rollback($conn);
    user_role_response('error', 'Unable to check the user account.', 500);
}
$userResult = mysqli_stmt_get_result($userStatement);
$userFound = $userResult && mysqli_fetch_assoc($userResult);
mysqli_stmt_close($userStatement);
if (!$userResult) {
    mysqli_rollback($conn);
    user_role_response('error', 'Unable to read the user account.', 500);
}
if (!$userFound) {
    mysqli_rollback($conn);
    user_role_response('error', 'User account not found.', 404);
}

$passwordHash = md5($password);
$updateStatement = mysqli_prepare($conn, 'UPDATE users SET password = ? WHERE id = ?');
if (!$updateStatement) {
    mysqli_rollback($conn);
    user_role_response('error', 'Unable to prepare the password update.', 500);
}
mysqli_stmt_bind_param($updateStatement, 'si', $passwordHash, $userId);
$updated = mysqli_stmt_execute($updateStatement);
mysqli_stmt_close($updateStatement);
if (!$updated || !mysqli_commit($conn)) {
    mysqli_rollback($conn);
    user_role_response('error', 'Unable to change the user password.', 500);
}

user_role_response('success', 'User password changed successfully.');
