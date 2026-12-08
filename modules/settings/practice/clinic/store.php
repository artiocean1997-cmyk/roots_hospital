<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\clinic\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin();

header('Content-Type: application/json');

$action = $_POST['form_action'] ?? '';

if ($action === 'save_clinic_settings') {
    $clinic_name = clean_input($conn, $_POST['clinic_name'] ?? 'Roots dental clinic');
    $billing_name = clean_input($conn, $_POST['billing_name'] ?? 'Roots dental clinic');
    $tagline = clean_input($conn, $_POST['tagline'] ?? '');
    $owner_name = clean_input($conn, $_POST['owner_name'] ?? 'Dr. Ankit I sirodaria');
    $website = clean_input($conn, $_POST['website'] ?? '');

    $center_name = clean_input($conn, $_POST['center_name'] ?? 'Roots dental clinic');
    $center_short_name = clean_input($conn, $_POST['center_short_name'] ?? 'Roots');
    $address_line1 = clean_input($conn, $_POST['address_line1'] ?? '');
    $address_line2 = clean_input($conn, $_POST['address_line2'] ?? '');
    $locality = clean_input($conn, $_POST['locality'] ?? '');
    $city = clean_input($conn, $_POST['city'] ?? '');
    $state = clean_input($conn, $_POST['state'] ?? '');
    $pincode = clean_input($conn, $_POST['pincode'] ?? '');
    $country = clean_input($conn, $_POST['country'] ?? 'India');
    $phone = clean_input($conn, $_POST['phone'] ?? '');

    $primary_color = clean_input($conn, $_POST['primary_color'] ?? '#05004E');
    $secondary_color = clean_input($conn, $_POST['secondary_color'] ?? '#0d6efd');

    // Consolidated single address string for backward compatibility
    $fullAddress = trim("$address_line1 $address_line2, $locality, $city, $state - $pincode");

    // Handle Logo 1 upload
    $uploadDir = __DIR__ . '/../../../../uploads/clinic/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0777, true);
    }

    $logo1Sql = "";
    if (isset($_FILES['logo1']) && $_FILES['logo1']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['logo1']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'svg', 'webp'])) {
            $logo1Name = "logo1_" . time() . "." . $ext;
            if (move_uploaded_file($_FILES['logo1']['tmp_name'], $uploadDir . $logo1Name)) {
                $logo1Sql = ", logo1 = '$logo1Name'";
            }
        }
    }

    // Handle Logo 2 upload
    $logo2Sql = "";
    if (isset($_FILES['logo2']) && $_FILES['logo2']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['logo2']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'svg', 'webp'])) {
            $logo2Name = "logo2_" . time() . "." . $ext;
            if (move_uploaded_file($_FILES['logo2']['tmp_name'], $uploadDir . $logo2Name)) {
                $logo2Sql = ", logo2 = '$logo2Name'";
            }
        }
    }

    // Check if record exists
    $chk = mysqli_query($conn, "SELECT id FROM clinic_settings LIMIT 1");
    if ($chk && mysqli_num_rows($chk) > 0) {
        $row = mysqli_fetch_assoc($chk);
        $cId = intval($row['id']);

        $updateQuery = "UPDATE clinic_settings SET 
            clinic_name = '$clinic_name',
            billing_name = '$billing_name',
            tagline = '$tagline',
            owner_name = '$owner_name',
            website = '$website',
            center_name = '$center_name',
            center_short_name = '$center_short_name',
            address = '$fullAddress',
            address_line1 = '$address_line1',
            address_line2 = '$address_line2',
            locality = '$locality',
            city = '$city',
            state = '$state',
            pincode = '$pincode',
            country = '$country',
            phone = '$phone',
            primary_color = '$primary_color',
            secondary_color = '$secondary_color'
            $logo1Sql
            $logo2Sql
            WHERE id = $cId";

        if (mysqli_query($conn, $updateQuery)) {
            echo json_encode(['status' => 'success', 'message' => 'Clinic settings updated successfully!']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
        }
    } else {
        $insertQuery = "INSERT INTO clinic_settings 
            (clinic_name, billing_name, tagline, owner_name, website, center_name, center_short_name, address, address_line1, address_line2, locality, city, state, pincode, country, phone, primary_color, secondary_color)
            VALUES 
            ('$clinic_name', '$billing_name', '$tagline', '$owner_name', '$website', '$center_name', '$center_short_name', '$fullAddress', '$address_line1', '$address_line2', '$locality', '$city', '$state', '$pincode', '$country', '$phone', '$primary_color', '$secondary_color')";

        if (mysqli_query($conn, $insertQuery)) {
            echo json_encode(['status' => 'success', 'message' => 'Clinic settings saved successfully!']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
        }
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Action not recognized!']);
exit();
