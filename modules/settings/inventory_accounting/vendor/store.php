<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\vendor\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

$action = clean_input($conn, $_POST['form_action'] ?? '');

if ($action === 'create_vendor') {
    $organization_name = clean_input($conn, $_POST['organization_name'] ?? '');
    $primary_contact_title = clean_input($conn, $_POST['primary_contact_title'] ?? '');
    $primary_contact_name = clean_input($conn, $_POST['primary_contact_name'] ?? '');
    $primary_country_code = clean_input($conn, $_POST['primary_country_code'] ?? '+91');
    $primary_mobile = clean_input($conn, $_POST['primary_mobile'] ?? '');
    $email_personal = clean_input($conn, $_POST['email_personal'] ?? '');
    $is_lab = isset($_POST['is_lab']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $special_instructions = clean_input($conn, $_POST['special_instructions'] ?? '');
    $payment_terms = clean_input($conn, $_POST['payment_terms'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $address_line1 = clean_input($conn, $_POST['address_line1'] ?? '');
    $address_line2 = clean_input($conn, $_POST['address_line2'] ?? '');
    $locality = clean_input($conn, $_POST['locality'] ?? '');
    $city = clean_input($conn, $_POST['city'] ?? '');
    $pin_code = clean_input($conn, $_POST['pin_code'] ?? '');
    $bank1_name = clean_input($conn, $_POST['bank1_name'] ?? '');
    $bank1_branch = clean_input($conn, $_POST['bank1_branch'] ?? '');
    $bank1_account_no = clean_input($conn, $_POST['bank1_account_no'] ?? '');
    $bank1_ifsc = clean_input($conn, $_POST['bank1_ifsc'] ?? '');

    if (empty($organization_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Organization Name is required.']);
        exit;
    }

    // Check unique Organization Name
    $chkStmt = mysqli_prepare($conn, "SELECT id FROM inventory_vendors WHERE LOWER(organization_name) = LOWER(?) LIMIT 1");
    mysqli_stmt_bind_param($chkStmt, "s", $organization_name);
    mysqli_stmt_execute($chkStmt);
    mysqli_stmt_store_result($chkStmt);
    if (mysqli_stmt_num_rows($chkStmt) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Organization Name '$organization_name' already exists! Please choose a unique name."]);
        exit;
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO inventory_vendors 
        (organization_name, primary_contact_title, primary_contact_name, primary_country_code, primary_mobile, email_personal, is_lab, is_active, special_instructions, payment_terms, notes, bank1_name, bank1_branch, bank1_account_no, bank1_ifsc, address_line1, address_line2, locality, city, pin_code) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "ssssssiissssssssssss", 
        $organization_name, $primary_contact_title, $primary_contact_name, 
        $primary_country_code, $primary_mobile, $email_personal, $is_lab, $is_active, 
        $special_instructions, $payment_terms, $notes, $bank1_name, $bank1_branch, $bank1_account_no, 
        $bank1_ifsc, $address_line1, $address_line2, $locality, $city, $pin_code);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Vendor added successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'edit_vendor') {
    $id = intval($_POST['vendor_id'] ?? 0);
    $organization_name = clean_input($conn, $_POST['organization_name'] ?? '');
    $primary_contact_title = clean_input($conn, $_POST['primary_contact_title'] ?? '');
    $primary_contact_name = clean_input($conn, $_POST['primary_contact_name'] ?? '');
    $primary_country_code = clean_input($conn, $_POST['primary_country_code'] ?? '+91');
    $primary_mobile = clean_input($conn, $_POST['primary_mobile'] ?? '');
    $email_personal = clean_input($conn, $_POST['email_personal'] ?? '');
    $is_lab = isset($_POST['is_lab']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $special_instructions = clean_input($conn, $_POST['special_instructions'] ?? '');
    $payment_terms = clean_input($conn, $_POST['payment_terms'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $address_line1 = clean_input($conn, $_POST['address_line1'] ?? '');
    $address_line2 = clean_input($conn, $_POST['address_line2'] ?? '');
    $locality = clean_input($conn, $_POST['locality'] ?? '');
    $city = clean_input($conn, $_POST['city'] ?? '');
    $pin_code = clean_input($conn, $_POST['pin_code'] ?? '');
    $bank1_name = clean_input($conn, $_POST['bank1_name'] ?? '');
    $bank1_branch = clean_input($conn, $_POST['bank1_branch'] ?? '');
    $bank1_account_no = clean_input($conn, $_POST['bank1_account_no'] ?? '');
    $bank1_ifsc = clean_input($conn, $_POST['bank1_ifsc'] ?? '');

    if ($id <= 0 || empty($organization_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid vendor ID or empty organization name.']);
        exit;
    }

    // Check unique Organization Name excluding current ID
    $chkStmt = mysqli_prepare($conn, "SELECT id FROM inventory_vendors WHERE LOWER(organization_name) = LOWER(?) AND id != ? LIMIT 1");
    mysqli_stmt_bind_param($chkStmt, "si", $organization_name, $id);
    mysqli_stmt_execute($chkStmt);
    mysqli_stmt_store_result($chkStmt);
    if (mysqli_stmt_num_rows($chkStmt) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Organization Name '$organization_name' already exists! Please choose another name."]);
        exit;
    }

    $stmt = mysqli_prepare($conn, "UPDATE inventory_vendors SET 
        organization_name = ?, primary_contact_title = ?, primary_contact_name = ?, 
        primary_country_code = ?, primary_mobile = ?, email_personal = ?, is_lab = ?, is_active = ?, 
        special_instructions = ?, payment_terms = ?, notes = ?, bank1_name = ?, bank1_branch = ?, bank1_account_no = ?, 
        bank1_ifsc = ?, address_line1 = ?, address_line2 = ?, locality = ?, city = ?, pin_code = ? 
        WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "ssssssiissssssssssssi", 
        $organization_name, $primary_contact_title, $primary_contact_name, 
        $primary_country_code, $primary_mobile, $email_personal, $is_lab, $is_active, 
        $special_instructions, $payment_terms, $notes, $bank1_name, $bank1_branch, $bank1_account_no, 
        $bank1_ifsc, $address_line1, $address_line2, $locality, $city, $pin_code, $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Vendor updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

if ($action === 'delete_vendor') {
    $id = intval($_POST['vendor_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid vendor ID.']);
        exit;
    }

    $stmt = mysqli_prepare($conn, "DELETE FROM inventory_vendors WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $id);

    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['status' => 'success', 'message' => 'Vendor deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action request.']);
exit;
