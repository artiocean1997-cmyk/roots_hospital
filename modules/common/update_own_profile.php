<?php
require_once __DIR__ . '/../../config/db.php';
check_auth();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit();
}

$userId = intval($_SESSION['user_id'] ?? 0);
$email = trim($_POST['email'] ?? '');
$username = trim($_POST['username'] ?? '');

if ($userId <= 0 || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address.']);
    exit();
}

$chk = mysqli_prepare($conn, "SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id != ? LIMIT 1");
mysqli_stmt_bind_param($chk, 'si', $email, $userId);
mysqli_stmt_execute($chk);
$chkRes = mysqli_stmt_get_result($chk);
$exists = $chkRes && mysqli_num_rows($chkRes) > 0;
mysqli_stmt_close($chk);

if ($exists) {
    echo json_encode(['status' => 'error', 'message' => 'This email is already in use.']);
    exit();
}

if ($username !== '') {
    $chkU = mysqli_prepare($conn, "SELECT id FROM users WHERE LOWER(username) = LOWER(?) AND id != ? LIMIT 1");
    mysqli_stmt_bind_param($chkU, 'si', $username, $userId);
    mysqli_stmt_execute($chkU);
    $chkURes = mysqli_stmt_get_result($chkU);
    $uExists = $chkURes && mysqli_num_rows($chkURes) > 0;
    mysqli_stmt_close($chkU);
    if ($uExists) {
        echo json_encode(['status' => 'error', 'message' => 'This username is already taken.']);
        exit();
    }
}

$usernameVal = $username !== '' ? $username : null;
$upd = mysqli_prepare($conn, "UPDATE users SET email = ?, username = ? WHERE id = ?");
mysqli_stmt_bind_param($upd, 'ssi', $email, $usernameVal, $userId);
$ok = mysqli_stmt_execute($upd);
mysqli_stmt_close($upd);

if ($ok) {
    $_SESSION['user_email'] = $email;
    $_SESSION['user_username'] = $username;
    echo json_encode(['status' => 'success', 'message' => 'Profile updated successfully.', 'email' => $email, 'username' => $username]);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Unable to update profile.']);
}
