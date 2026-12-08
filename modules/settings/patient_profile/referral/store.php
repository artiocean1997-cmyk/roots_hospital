<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\referral\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

$action = clean_input($conn, $_POST['form_action'] ?? '');

if ($action === 'create_referral') {
    $referral_name = clean_input($conn, $_POST['referral_name'] ?? '');
    $country_code = clean_input($conn, $_POST['country_code'] ?? '+91');
    $mobile = clean_input($conn, $_POST['mobile'] ?? '');
    $email = clean_input($conn, $_POST['email'] ?? '');
    $date_of_birth = !empty($_POST['date_of_birth']) ? clean_input($conn, $_POST['date_of_birth']) : null;
    $anniversary_date = !empty($_POST['anniversary_date']) ? clean_input($conn, $_POST['anniversary_date']) : null;
    $address_line1 = clean_input($conn, $_POST['address_line1'] ?? '');
    $address_line2 = clean_input($conn, $_POST['address_line2'] ?? '');
    $locality = clean_input($conn, $_POST['locality'] ?? '');
    $city = clean_input($conn, $_POST['city'] ?? '');
    $zip_code = clean_input($conn, $_POST['zip_code'] ?? '');
    $dnd_status = isset($_POST['dnd_status']) ? 1 : 0;
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($referral_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Referral Name is required.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO patient_referrals 
        (referral_name, country_code, mobile, email, date_of_birth, anniversary_date, address_line1, address_line2, locality, city, zip_code, dnd_status, notes, is_active) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "ssssssssssiisi", 
        $referral_name, $country_code, $mobile, $email, $date_of_birth, $anniversary_date, 
        $address_line1, $address_line2, $locality, $city, $zip_code, $dnd_status, $notes, $is_active);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Referral added successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'edit_referral') {
    $id = intval($_POST['referral_id'] ?? 0);
    $referral_name = clean_input($conn, $_POST['referral_name'] ?? '');
    $country_code = clean_input($conn, $_POST['country_code'] ?? '+91');
    $mobile = clean_input($conn, $_POST['mobile'] ?? '');
    $email = clean_input($conn, $_POST['email'] ?? '');
    $date_of_birth = !empty($_POST['date_of_birth']) ? clean_input($conn, $_POST['date_of_birth']) : null;
    $anniversary_date = !empty($_POST['anniversary_date']) ? clean_input($conn, $_POST['anniversary_date']) : null;
    $address_line1 = clean_input($conn, $_POST['address_line1'] ?? '');
    $address_line2 = clean_input($conn, $_POST['address_line2'] ?? '');
    $locality = clean_input($conn, $_POST['locality'] ?? '');
    $city = clean_input($conn, $_POST['city'] ?? '');
    $zip_code = clean_input($conn, $_POST['zip_code'] ?? '');
    $dnd_status = isset($_POST['dnd_status']) ? 1 : 0;
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($referral_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid referral ID or empty referral name.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "UPDATE patient_referrals SET 
        referral_name = ?, country_code = ?, mobile = ?, email = ?, date_of_birth = ?, anniversary_date = ?, 
        address_line1 = ?, address_line2 = ?, locality = ?, city = ?, zip_code = ?, dnd_status = ?, notes = ?, is_active = ? 
        WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "ssssssssssiisii", 
        $referral_name, $country_code, $mobile, $email, $date_of_birth, $anniversary_date, 
        $address_line1, $address_line2, $locality, $city, $zip_code, $dnd_status, $notes, $is_active, $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Referral updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'delete_referral') {
    $id = intval($_POST['referral_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid referral ID.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "DELETE FROM patient_referrals WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Referral deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action request.']);
exit;
