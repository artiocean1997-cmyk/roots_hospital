<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\staff\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE STAFF (Stored in doctors table with role = 'Staff')
if ($action === 'create_staff') {
    $title = clean_input($conn, $_POST['title'] ?? 'Mr.');
    $first_name = clean_input($conn, $_POST['first_name'] ?? '');
    $middle_name = clean_input($conn, $_POST['middle_name'] ?? '');
    $surname = clean_input($conn, $_POST['surname'] ?? '');
    $suffix = clean_input($conn, $_POST['suffix'] ?? '');
    $short_name = clean_input($conn, $_POST['short_name'] ?? '');
    $gender = clean_input($conn, $_POST['gender'] ?? 'Male');
    $date_of_birth = !empty($_POST['date_of_birth']) ? clean_input($conn, $_POST['date_of_birth']) : 'NULL';
    $dobVal = ($date_of_birth === 'NULL') ? "NULL" : "'$date_of_birth'";

    $country_code = clean_input($conn, $_POST['country_code'] ?? '+91');
    $mobile = clean_input($conn, $_POST['mobile'] ?? '');
    $second_country_code = clean_input($conn, $_POST['second_country_code'] ?? '+91');
    $second_mobile = clean_input($conn, $_POST['second_mobile'] ?? '');
    $email_personal = clean_input($conn, $_POST['email_personal'] ?? '');
    $email_work = clean_input($conn, $_POST['email_work'] ?? '');

    $center = clean_input($conn, $_POST['center'] ?? 'Roots dental clinic');
    $role = 'Staff'; // Fixed Role for Staff module

    $is_consultant = 0;
    $is_orthodontist = 0;
    $allow_other_charges = 0;

    $enable_login = isset($_POST['enable_login']) ? 1 : 0;
    $password_raw = clean_input($conn, $_POST['password'] ?? '');

    $regn_no = clean_input($conn, $_POST['regn_no'] ?? '');
    $regn_authority = clean_input($conn, $_POST['regn_authority'] ?? '');
    $qualification = clean_input($conn, $_POST['qualification'] ?? '');
    $speciality = clean_input($conn, $_POST['speciality'] ?? '');
    $experience_yrs = clean_input($conn, $_POST['experience_yrs'] ?? '');
    $self_description = clean_input($conn, $_POST['self_description'] ?? '');

    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if (empty($first_name)) {
        echo json_encode(['status' => 'error', 'message' => 'First Name is required!']);
        exit();
    }

    if (empty($mobile)) {
        echo json_encode(['status' => 'error', 'message' => 'Mobile number is required!']);
        exit();
    }

    if ($enable_login == 1) {
        if (empty($email_personal)) {
            echo json_encode(['status' => 'error', 'message' => 'Email ID (Personal) is required to enable login!']);
            exit();
        }
        if (empty($password_raw)) {
            echo json_encode(['status' => 'error', 'message' => 'Password is required when Enable Login is checked!']);
            exit();
        }
    }

    $fullName = trim($title . ' ' . $first_name . ' ' . $middle_name . ' ' . $surname);
    $user_id = 'NULL';

    // If Enable Login is ON, create or update user in users table
    if ($enable_login == 1) {
        $hashedPassword = md5($password_raw);
        $userRole = 'staff';

        // Check if user with this email already exists
        $userCheck = mysqli_query($conn, "SELECT id FROM users WHERE LOWER(email) = LOWER('$email_personal') LIMIT 1");
        if ($userCheck && mysqli_num_rows($userCheck) > 0) {
            $existingUser = mysqli_fetch_assoc($userCheck);
            $uId = intval($existingUser['id']);
            mysqli_query($conn, "UPDATE users SET name = '$fullName', password = '$hashedPassword', role = '$userRole', phone = '$mobile', status = 'active' WHERE id = $uId");
            $user_id = $uId;
        } else {
            $insertUser = mysqli_query($conn, "INSERT INTO users (name, email, phone, password, role, speciality, qualification, status) VALUES ('$fullName', '$email_personal', '$mobile', '$hashedPassword', '$userRole', '$speciality', '$qualification', 'active')");
            if ($insertUser) {
                $user_id = mysqli_insert_id($conn);
            }
        }
    }

    $storedPassword = !empty($password_raw) ? md5($password_raw) : '';

    // Handle Staff Avatar/Photo Upload
    $avatarPath = '';
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $fileTmp = $_FILES['avatar']['tmp_name'];
        $fileName = $_FILES['avatar']['name'];
        $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (in_array($fileExt, $allowedExts)) {
            $uploadDir = __DIR__ . '/../../../../uploads/doctors/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            $newFileName = 'staff_' . time() . '_' . rand(1000, 9999) . '.' . $fileExt;
            $destPath = $uploadDir . $newFileName;
            if (move_uploaded_file($fileTmp, $destPath)) {
                $avatarPath = 'uploads/doctors/' . $newFileName;
            }
        }
    }

    $insertQuery = "INSERT INTO doctors 
        (user_id, title, first_name, middle_name, surname, suffix, short_name, gender, date_of_birth, country_code, mobile, second_country_code, second_mobile, email_personal, email_work, role, is_consultant, is_orthodontist, allow_other_charges, enable_login, password, regn_no, regn_authority, qualification, speciality, experience_yrs, self_description, avatar, notes, is_active, status, created_by, updated_by) 
        VALUES 
        ($user_id, '$title', '$first_name', '$middle_name', '$surname', '$suffix', '$short_name', '$gender', $dobVal, '$country_code', '$mobile', '$second_country_code', '$second_mobile', '$email_personal', '$email_work', '$role', $is_consultant, $is_orthodontist, $allow_other_charges, $enable_login, '$storedPassword', '$regn_no', '$regn_authority', '$qualification', '$speciality', '$experience_yrs', '$self_description', '$avatarPath', '$notes', $is_active, 'Active', $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        $newStaffId = mysqli_insert_id($conn);

        // Save Permissions if submitted
        if (isset($_POST['perm']) && is_array($_POST['perm'])) {
            foreach ($_POST['perm'] as $modSlug => $pRow) {
                $allowEntry = clean_input($conn, $pRow['entry'] ?? 'No Access');
                $entryDays = intval($pRow['entry_days'] ?? 1);
                $allowEdit = clean_input($conn, $pRow['edit'] ?? 'No Access');
                $editDays = intval($pRow['edit_days'] ?? 1);
                $allowDelete = clean_input($conn, $pRow['delete'] ?? 'No Access');
                $deleteDays = intval($pRow['delete_days'] ?? 1);
                $viewReport = clean_input($conn, $pRow['report'] ?? 'No Access');
                $reportDays = intval($pRow['report_days'] ?? 1);
                $editOthers = isset($pRow['edit_others']) ? 1 : 0;
                $deleteOthers = isset($pRow['delete_others']) ? 1 : 0;

                mysqli_query($conn, "INSERT INTO user_permissions 
                    (user_type, entity_id, module_name, allow_entry, entry_days, allow_edit, edit_days, allow_delete, delete_days, view_report, report_days, edit_others, delete_others) 
                    VALUES ('staff', $newStaffId, '$modSlug', '$allowEntry', $entryDays, '$allowEdit', $editDays, '$allowDelete', $deleteDays, '$viewReport', $reportDays, $editOthers, $deleteOthers)
                    ON DUPLICATE KEY UPDATE 
                    allow_entry = '$allowEntry', entry_days = $entryDays, allow_edit = '$allowEdit', edit_days = $editDays, allow_delete = '$allowDelete', delete_days = $deleteDays, view_report = '$viewReport', report_days = $reportDays, edit_others = $editOthers, delete_others = $deleteOthers");
            }
        }

        echo json_encode(['status' => 'success', 'message' => "Staff '$first_name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// 2. UPDATE STAFF
if ($action === 'update_staff') {
    $id = intval($_POST['staff_id'] ?? 0);
    $title = clean_input($conn, $_POST['title'] ?? 'Mr.');
    $first_name = clean_input($conn, $_POST['first_name'] ?? '');
    $middle_name = clean_input($conn, $_POST['middle_name'] ?? '');
    $surname = clean_input($conn, $_POST['surname'] ?? '');
    $suffix = clean_input($conn, $_POST['suffix'] ?? '');
    $short_name = clean_input($conn, $_POST['short_name'] ?? '');
    $gender = clean_input($conn, $_POST['gender'] ?? 'Male');
    $date_of_birth = !empty($_POST['date_of_birth']) ? clean_input($conn, $_POST['date_of_birth']) : 'NULL';
    $dobVal = ($date_of_birth === 'NULL') ? "NULL" : "'$date_of_birth'";

    $country_code = clean_input($conn, $_POST['country_code'] ?? '+91');
    $mobile = clean_input($conn, $_POST['mobile'] ?? '');
    $second_country_code = clean_input($conn, $_POST['second_country_code'] ?? '+91');
    $second_mobile = clean_input($conn, $_POST['second_mobile'] ?? '');
    $email_personal = clean_input($conn, $_POST['email_personal'] ?? '');
    $email_work = clean_input($conn, $_POST['email_work'] ?? '');

    $center = clean_input($conn, $_POST['center'] ?? 'Roots dental clinic');
    $role = 'Staff'; // Fixed Role

    $is_consultant = 0;
    $is_orthodontist = 0;
    $allow_other_charges = 0;

    $enable_login = isset($_POST['enable_login']) ? 1 : 0;
    $password_raw = clean_input($conn, $_POST['password'] ?? '');

    $regn_no = clean_input($conn, $_POST['regn_no'] ?? '');
    $regn_authority = clean_input($conn, $_POST['regn_authority'] ?? '');
    $qualification = clean_input($conn, $_POST['qualification'] ?? '');
    $speciality = clean_input($conn, $_POST['speciality'] ?? '');
    $experience_yrs = clean_input($conn, $_POST['experience_yrs'] ?? '');
    $self_description = clean_input($conn, $_POST['self_description'] ?? '');

    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || empty($first_name) || empty($mobile)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid ID, Name and Mobile are required!']);
        exit();
    }

    // Fetch existing doctor record
    $currDocRes = mysqli_query($conn, "SELECT user_id, password, avatar FROM doctors WHERE id = $id LIMIT 1");
    $currDoc = mysqli_fetch_assoc($currDocRes);
    $existingUserId = !empty($currDoc['user_id']) ? intval($currDoc['user_id']) : 0;
    $currentPassword = $currDoc['password'] ?? '';
    $currentAvatar = $currDoc['avatar'] ?? '';

    // Handle Staff Avatar/Photo Upload
    $avatarPath = $currentAvatar;
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $fileTmp = $_FILES['avatar']['tmp_name'];
        $fileName = $_FILES['avatar']['name'];
        $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (in_array($fileExt, $allowedExts)) {
            $uploadDir = __DIR__ . '/../../../../uploads/doctors/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            $newFileName = 'staff_' . time() . '_' . rand(1000, 9999) . '.' . $fileExt;
            $destPath = $uploadDir . $newFileName;
            if (move_uploaded_file($fileTmp, $destPath)) {
                $avatarPath = 'uploads/doctors/' . $newFileName;
            }
        }
    }

    $fullName = trim($title . ' ' . $first_name . ' ' . $middle_name . ' ' . $surname);
    $userRole = 'staff';

    // If Enable Login is ON
    if ($enable_login == 1) {
        if (empty($email_personal)) {
            echo json_encode(['status' => 'error', 'message' => 'Email ID (Personal) is required to enable login!']);
            exit();
        }

        $hashedPassword = !empty($password_raw) ? md5($password_raw) : $currentPassword;
        if (empty($hashedPassword)) {
            echo json_encode(['status' => 'error', 'message' => 'Password is required when Enable Login is checked!']);
            exit();
        }

        if ($existingUserId > 0) {
            // Update existing linked user
            mysqli_query($conn, "UPDATE users SET name = '$fullName', email = '$email_personal', phone = '$mobile', password = '$hashedPassword', role = '$userRole', speciality = '$speciality', qualification = '$qualification', status = 'active' WHERE id = $existingUserId");
            $user_id = $existingUserId;
        } else {
            // Check if user already exists with this email
            $uCheck = mysqli_query($conn, "SELECT id FROM users WHERE LOWER(email) = LOWER('$email_personal') LIMIT 1");
            if ($uCheck && mysqli_num_rows($uCheck) > 0) {
                $found = mysqli_fetch_assoc($uCheck);
                $uId = intval($found['id']);
                mysqli_query($conn, "UPDATE users SET name = '$fullName', password = '$hashedPassword', role = '$userRole', phone = '$mobile', status = 'active' WHERE id = $uId");
                $user_id = $uId;
            } else {
                mysqli_query($conn, "INSERT INTO users (name, email, phone, password, role, speciality, qualification, status) VALUES ('$fullName', '$email_personal', '$mobile', '$hashedPassword', '$userRole', '$speciality', '$qualification', 'active')");
                $user_id = mysqli_insert_id($conn);
            }
        }
        $storedPassword = $hashedPassword;
    } else {
        // If login disabled
        if ($existingUserId > 0) {
            mysqli_query($conn, "UPDATE users SET status = 'inactive' WHERE id = $existingUserId");
        }
        $user_id = $existingUserId > 0 ? $existingUserId : 'NULL';
        $storedPassword = $currentPassword;
    }

    $userIdSql = ($user_id === 'NULL' || empty($user_id)) ? "NULL" : $user_id;

    $updateQuery = "UPDATE doctors SET 
        user_id = $userIdSql,
        title = '$title', 
        first_name = '$first_name', 
        middle_name = '$middle_name', 
        surname = '$surname', 
        suffix = '$suffix', 
        short_name = '$short_name', 
        gender = '$gender', 
        date_of_birth = $dobVal, 
        country_code = '$country_code', 
        mobile = '$mobile', 
        second_country_code = '$second_country_code', 
        second_mobile = '$second_mobile', 
        email_personal = '$email_personal', 
        email_work = '$email_work', 
        role = '$role', 
        is_consultant = $is_consultant, 
        is_orthodontist = $is_orthodontist, 
        allow_other_charges = $allow_other_charges, 
        enable_login = $enable_login, 
        password = '$storedPassword',
        regn_no = '$regn_no', 
        regn_authority = '$regn_authority', 
        qualification = '$qualification', 
        speciality = '$speciality', 
        experience_yrs = '$experience_yrs', 
        self_description = '$self_description', 
        avatar = '$avatarPath', 
        notes = '$notes', 
        is_active = $is_active, 
        updated_by = $currentUserId, 
        updated_at = NOW() 
        WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        // Save Permissions if submitted
        if (isset($_POST['perm']) && is_array($_POST['perm'])) {
            foreach ($_POST['perm'] as $modSlug => $pRow) {
                $allowEntry = clean_input($conn, $pRow['entry'] ?? 'No Access');
                $entryDays = intval($pRow['entry_days'] ?? 1);
                $allowEdit = clean_input($conn, $pRow['edit'] ?? 'No Access');
                $editDays = intval($pRow['edit_days'] ?? 1);
                $allowDelete = clean_input($conn, $pRow['delete'] ?? 'No Access');
                $deleteDays = intval($pRow['delete_days'] ?? 1);
                $viewReport = clean_input($conn, $pRow['report'] ?? 'No Access');
                $reportDays = intval($pRow['report_days'] ?? 1);
                $editOthers = isset($pRow['edit_others']) ? 1 : 0;
                $deleteOthers = isset($pRow['delete_others']) ? 1 : 0;

                mysqli_query($conn, "INSERT INTO user_permissions 
                    (user_type, entity_id, module_name, allow_entry, entry_days, allow_edit, edit_days, allow_delete, delete_days, view_report, report_days, edit_others, delete_others) 
                    VALUES ('staff', $id, '$modSlug', '$allowEntry', $entryDays, '$allowEdit', $editDays, '$allowDelete', $deleteDays, '$viewReport', $reportDays, $editOthers, $deleteOthers)
                    ON DUPLICATE KEY UPDATE 
                    allow_entry = '$allowEntry', entry_days = $entryDays, allow_edit = '$allowEdit', edit_days = $editDays, allow_delete = '$allowDelete', delete_days = $deleteDays, view_report = '$viewReport', report_days = $reportDays, edit_others = $editOthers, delete_others = $deleteOthers");
            }
        }

        echo json_encode(['status' => 'success', 'message' => "Staff '$first_name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// 3. DELETE STAFF
if ($action === 'delete_staff') {
    $id = intval($_POST['staff_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Staff ID!']);
        exit();
    }

    $delQuery = "DELETE FROM doctors WHERE id = $id AND role = 'Staff'";

    if (mysqli_query($conn, $delQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Staff deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting staff!']);
    }
    exit();
}

// 4. GET PERMISSIONS (AJAX)
if ($action === 'get_permissions') {
    $uType = clean_input($conn, $_POST['user_type'] ?? 'staff');
    $eId = intval($_POST['entity_id'] ?? 0);

    $pQuery = "SELECT * FROM user_permissions WHERE user_type = '$uType' AND entity_id = $eId";
    $pRes = mysqli_query($conn, $pQuery);
    $permissions = [];
    if ($pRes) {
        while ($pRow = mysqli_fetch_assoc($pRes)) {
            $permissions[$pRow['module_name']] = $pRow;
        }
    }
    echo json_encode(['status' => 'success', 'permissions' => $permissions]);
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Action not recognized!']);
exit();
