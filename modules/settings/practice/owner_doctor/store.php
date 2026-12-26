<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\owner_doctor\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE DOCTOR
if ($action === 'create_doctor') {
    $title = clean_input($conn, $_POST['title'] ?? 'Dr.');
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
    $role = clean_input($conn, $_POST['role'] ?? 'Doctor');

    $is_consultant = isset($_POST['is_consultant']) ? 1 : 0;
    $is_orthodontist = isset($_POST['is_orthodontist']) ? 1 : 0;
    $allow_other_charges = isset($_POST['allow_other_charges']) ? 1 : 0;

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
        $userRole = 'doctor';
        if ($role === 'Owner') $userRole = 'admin';
        elseif ($role === 'Staff') $userRole = 'staff';

        // Check if user with this email already exists
        $userCheck = mysqli_query($conn, "SELECT id FROM users WHERE LOWER(email) = LOWER('$email_personal') LIMIT 1");
        if ($userCheck && mysqli_num_rows($userCheck) > 0) {
            $existingUser = mysqli_fetch_assoc($userCheck);
            $uId = intval($existingUser['id']);
            mysqli_query($conn, "UPDATE users SET name = '$fullName', password = '$hashedPassword', role = '$userRole', phone = '$mobile', status = 'active' WHERE id = $uId");
            $user_id = $uId;
        } else {
            $insertUser = mysqli_query($conn, "INSERT INTO users (name, username, email, phone, password, role, speciality, qualification, status) VALUES ('$fullName', '$first_name', '$email_personal', '$mobile', '$hashedPassword', '$userRole', '$speciality', '$qualification', 'active')");
            if ($insertUser) {
                $user_id = mysqli_insert_id($conn);
            }
        }
    }

    $storedPassword = !empty($password_raw) ? md5($password_raw) : '';

    // Handle Doctor Avatar/Photo Upload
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
            $newFileName = 'doctor_' . time() . '_' . rand(1000, 9999) . '.' . $fileExt;
            $destPath = $uploadDir . $newFileName;
            if (move_uploaded_file($fileTmp, $destPath)) {
                $avatarPath = 'uploads/doctors/' . $newFileName;
            }
        }
    }

    $color = clean_input($conn, $_POST['color'] ?? '#09094E');
    if ($color === '') $color = '#09094E';
    $insertQuery = "INSERT INTO doctors 
        (user_id, title, first_name, middle_name, surname, suffix, short_name, gender, date_of_birth, country_code, mobile, second_country_code, second_mobile, email_personal, email_work, role, color, is_consultant, is_orthodontist, allow_other_charges, enable_login, password, regn_no, regn_authority, qualification, speciality, experience_yrs, self_description, avatar, notes, is_active, status, created_by, updated_by) 
        VALUES 
        ($user_id, '$title', '$first_name', '$middle_name', '$surname', '$suffix', '$short_name', '$gender', $dobVal, '$country_code', '$mobile', '$second_country_code', '$second_mobile', '$email_personal', '$email_work', '$role', '$color', $is_consultant, $is_orthodontist, $allow_other_charges, $enable_login, '$storedPassword', '$regn_no', '$regn_authority', '$qualification', '$speciality', '$experience_yrs', '$self_description', '$avatarPath', '$notes', $is_active, 'Active', $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        $newDocId = mysqli_insert_id($conn);

        $defaultPermissionModules = [
            'patient',
            'appointment',
            'treatment_package_settings',
            'clinical_notes',
            'treatment_plan_done',
            'prescription_instruction',
            'receipt_payment'
        ];
        foreach ($defaultPermissionModules as $modSlug) {
            $permissionInsert = mysqli_query($conn, "INSERT INTO user_permissions
                (user_type, entity_id, module_name, allow_entry, entry_days, allow_view, allow_edit, edit_days, allow_delete, delete_days, view_report, report_days, edit_others, delete_others)
                VALUES ('doctor', $newDocId, '$modSlug', 'Access', 1, 'Access', 'Same Day', 1, 'Same Day', 1, 'Same Day', 1, 0, 0)");
            if (!$permissionInsert) {
                echo json_encode(['status' => 'error', 'message' => 'Doctor was created, but default permissions could not be saved: ' . mysqli_error($conn)]);
                exit();
            }
        }

        // Save Working Hours if submitted
        if (isset($_POST['hours']) && is_array($_POST['hours'])) {
            foreach ($_POST['hours'] as $day => $hRow) {
                $isWorking = isset($hRow['is_working']) ? 1 : 0;
                $s1 = clean_input($conn, $hRow['start_time'] ?? '09:00:00');
                $e1 = clean_input($conn, $hRow['end_time'] ?? '13:00:00');
                $s2 = clean_input($conn, $hRow['start_time_2'] ?? '17:00:00');
                $e2 = clean_input($conn, $hRow['end_time_2'] ?? '20:00:00');

                mysqli_query($conn, "INSERT INTO doctor_working_hours 
                    (doctor_id, day_of_week, is_working, start_time, end_time, session_2_enabled, start_time_2, end_time_2) 
                    VALUES ($newDocId, '$day', $isWorking, '$s1', '$e1', 1, '$s2', '$e2') 
                    ON DUPLICATE KEY UPDATE 
                    is_working = $isWorking, start_time = '$s1', end_time = '$e1', start_time_2 = '$s2', end_time_2 = '$e2'");
            }
        }

        echo json_encode(['status' => 'success', 'message' => "Doctor '$first_name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// 2. UPDATE DOCTOR
if ($action === 'update_doctor') {
    $id = intval($_POST['doctor_id'] ?? 0);
    $title = clean_input($conn, $_POST['title'] ?? 'Dr.');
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
    $role = clean_input($conn, $_POST['role'] ?? 'Doctor');

    $is_consultant = isset($_POST['is_consultant']) ? 1 : 0;
    $is_orthodontist = isset($_POST['is_orthodontist']) ? 1 : 0;
    $allow_other_charges = isset($_POST['allow_other_charges']) ? 1 : 0;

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

    // Handle Doctor Avatar/Photo Upload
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
            $newFileName = 'doctor_' . time() . '_' . rand(1000, 9999) . '.' . $fileExt;
            $destPath = $uploadDir . $newFileName;
            if (move_uploaded_file($fileTmp, $destPath)) {
                $avatarPath = 'uploads/doctors/' . $newFileName;
            }
        }
    }

    $fullName = trim($title . ' ' . $first_name . ' ' . $middle_name . ' ' . $surname);
    $userRole = 'doctor';
    if ($role === 'Owner') $userRole = 'admin';
    elseif ($role === 'Staff') $userRole = 'staff';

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
                mysqli_query($conn, "INSERT INTO users (name, username, email, phone, password, role, speciality, qualification, status) VALUES ('$fullName', '$first_name', '$email_personal', '$mobile', '$hashedPassword', '$userRole', '$speciality', '$qualification', 'active')");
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

    $color = clean_input($conn, $_POST['color'] ?? '#09094E');
    if ($color === '') $color = '#09094E';
    $updateQuery = "UPDATE doctors SET 
        user_id = $userIdSql,
        color = '$color',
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
        // Save Working Hours if submitted
        if (isset($_POST['hours']) && is_array($_POST['hours'])) {
            foreach ($_POST['hours'] as $day => $hRow) {
                $isWorking = isset($hRow['is_working']) ? 1 : 0;
                $s1 = clean_input($conn, $hRow['start_time'] ?? '09:00:00');
                $e1 = clean_input($conn, $hRow['end_time'] ?? '13:00:00');
                $s2 = clean_input($conn, $hRow['start_time_2'] ?? '17:00:00');
                $e2 = clean_input($conn, $hRow['end_time_2'] ?? '20:00:00');

                mysqli_query($conn, "INSERT INTO doctor_working_hours 
                    (doctor_id, day_of_week, is_working, start_time, end_time, session_2_enabled, start_time_2, end_time_2) 
                    VALUES ($id, '$day', $isWorking, '$s1', '$e1', 1, '$s2', '$e2') 
                    ON DUPLICATE KEY UPDATE 
                    is_working = $isWorking, start_time = '$s1', end_time = '$e1', start_time_2 = '$s2', end_time_2 = '$e2'");
            }
        }

        echo json_encode(['status' => 'success', 'message' => "Doctor '$first_name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// 3. DELETE DOCTOR
if ($action === 'delete_doctor') {
    $id = intval($_POST['doctor_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Doctor ID!']);
        exit();
    }

    $delQuery = "DELETE FROM doctors WHERE id = $id";

    if (mysqli_query($conn, $delQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Doctor deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting doctor!']);
    }
    exit();
}

// 4. SAVE DOCTOR PERMISSIONS
if ($action === 'save_permissions') {
    $doctorId = intval($_POST['doctor_id'] ?? 0);
    $permissionUserType = clean_input($conn, $_POST['user_type'] ?? 'doctor');
    if (!in_array($permissionUserType, ['doctor', 'staff'], true) || ($_SESSION['user_role'] ?? '') !== 'admin') {
        echo json_encode(['status' => 'error', 'message' => 'Only administrators can manage user permissions.']);
        exit();
    }
    $validDoctorRoles = $permissionUserType === 'staff'
        ? "role = 'Staff'"
        : "role IN ('Owner', 'Doctor', 'Owner and Doctor', 'Owner & Doctor')";
    $doctorRes = mysqli_query($conn, "SELECT id FROM doctors WHERE id = $doctorId AND $validDoctorRoles LIMIT 1");
    if ($doctorId <= 0 || !$doctorRes || mysqli_num_rows($doctorRes) === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Valid doctor is required to save permissions.']);
        exit();
    }

    $permissionModules = [
        'patient',
        'appointment',
        'admin',
        'admin_team',
        'admin_accounting',
        'admin_inventory',
        'admin_lab',
        'admin_tasks',
        'settings',
        'settings_practice',
        'settings_payment',
        'settings_growth',
        'settings_emr',
        'settings_profile',
        'settings_inventory',
        'reports',
        'report_summary',
        'report_patients',
        'report_appointments',
        'report_treatments',
        'report_accounting',
        'report_inventory',
        'report_lab',
        'report_tasks'
    ];
    $entryLevels = ['No Access', 'Access'];
    $accessLevels = ['No Access', 'Same Day', 'Same Day +', 'Any Day'];
    $submittedPermissions = $_POST['perm'] ?? null;
    if (!is_array($submittedPermissions)) {
        echo json_encode(['status' => 'error', 'message' => 'Permission settings are missing.']);
        exit();
    }

    if (!mysqli_begin_transaction($conn)) {
        echo json_encode(['status' => 'error', 'message' => 'Unable to start saving permissions.']);
        exit();
    }

    $existingDeletePermissions = [];
    $existingPermissionsResult = mysqli_query(
        $conn,
        "SELECT module_name, allow_delete, delete_days, delete_others
         FROM user_permissions WHERE user_type = '$permissionUserType' AND entity_id = $doctorId"
    );
    if (!$existingPermissionsResult) {
        mysqli_rollback($conn);
        echo json_encode(['status' => 'error', 'message' => 'Unable to load existing delete permissions: ' . mysqli_error($conn)]);
        exit();
    }
    while ($existingPermission = mysqli_fetch_assoc($existingPermissionsResult)) {
        $existingModule = $existingPermission['module_name'] === 'treatment_package_settings_'
            ? 'treatment_package_settings'
            : $existingPermission['module_name'];
        if ($existingPermission['module_name'] === 'treatment_package_settings_' && isset($existingDeletePermissions[$existingModule])) {
            continue;
        }
        $existingDeletePermissions[$existingModule] = $existingPermission;
    }

    foreach ($permissionModules as $moduleSlug) {
        $row = $submittedPermissions[$moduleSlug] ?? null;
        if (!is_array($row)) {
            mysqli_rollback($conn);
            echo json_encode(['status' => 'error', 'message' => 'Incomplete permission settings submitted.']);
            exit();
        }

        $entry = $row['entry'] ?? '';
        $view = $row['view'] ?? 'Access';
        $edit = $row['edit'] ?? '';
        $existingDelete = $existingDeletePermissions[$moduleSlug] ?? [];
        $deleteProvided = array_key_exists('delete', $row);
        $delete = $deleteProvided ? $row['delete'] : ($existingDelete['allow_delete'] ?? 'No Access');
        $report = $row['report'] ?? '';
        $editLevels = $moduleSlug === 'report_tasks' ? $entryLevels : $accessLevels;
        if (!in_array($entry, $entryLevels, true) ||
            !in_array($view, $entryLevels, true) ||
            !in_array($edit, $editLevels, true) ||
            !in_array($delete, $accessLevels, true) ||
            !in_array($report, $entryLevels, true)) {
            mysqli_rollback($conn);
            echo json_encode(['status' => 'error', 'message' => 'Invalid permission value submitted.']);
            exit();
        }

        $entryDays = max(1, min(365, intval($row['entry_days'] ?? 1)));
        $editDays = max(1, min(365, intval($row['edit_days'] ?? 1)));
        $deleteDays = max(1, min(365, intval($deleteProvided ? ($row['delete_days'] ?? 1) : ($existingDelete['delete_days'] ?? 1))));
        $reportDays = max(1, min(365, intval($row['report_days'] ?? 1)));
        $editOthers = isset($row['edit_others']) ? 1 : 0;
        $deleteOthers = $deleteProvided
            ? (isset($row['delete_others']) ? 1 : 0)
            : intval($existingDelete['delete_others'] ?? 0);
        $moduleEsc = mysqli_real_escape_string($conn, $moduleSlug);
        $query = "INSERT INTO user_permissions
            (user_type, entity_id, module_name, allow_entry, entry_days, allow_view, allow_edit, edit_days, allow_delete, delete_days, view_report, report_days, edit_others, delete_others)
            VALUES ('$permissionUserType', $doctorId, '$moduleEsc', '$entry', $entryDays, '$view', '$edit', $editDays, '$delete', $deleteDays, '$report', $reportDays, $editOthers, $deleteOthers)
            ON DUPLICATE KEY UPDATE
            allow_entry = '$entry', entry_days = $entryDays, allow_view = '$view', allow_edit = '$edit', edit_days = $editDays,
            allow_delete = '$delete', delete_days = $deleteDays, view_report = '$report', report_days = $reportDays,
            edit_others = $editOthers, delete_others = $deleteOthers";
        if (!mysqli_query($conn, $query)) {
            $error = mysqli_error($conn);
            mysqli_rollback($conn);
            echo json_encode(['status' => 'error', 'message' => 'Database error saving permissions: ' . $error]);
            exit();
        }
        if ($moduleSlug === 'treatment_package_settings') {
            $legacyModuleCleanup = mysqli_query(
                $conn,
                "DELETE FROM user_permissions
                 WHERE user_type = '$permissionUserType' AND entity_id = $doctorId
                   AND module_name = 'treatment_package_settings_'"
            );
            if (!$legacyModuleCleanup) {
                $error = mysqli_error($conn);
                mysqli_rollback($conn);
                echo json_encode(['status' => 'error', 'message' => 'Unable to normalize legacy module permissions: ' . $error]);
                exit();
            }
        }
    }

    if (!mysqli_commit($conn)) {
        mysqli_rollback($conn);
        echo json_encode(['status' => 'error', 'message' => 'Unable to complete saving permissions.']);
        exit();
    }

    echo json_encode(['status' => 'success', 'message' => 'User permissions saved successfully.']);
    exit();
}

// 5. GET PERMISSIONS (AJAX)
if ($action === 'get_permissions') {
    $uType = clean_input($conn, $_POST['user_type'] ?? 'doctor');
    $eId = intval($_POST['entity_id'] ?? 0);
    if (($_SESSION['user_role'] ?? '') !== 'admin' || !in_array($uType, ['doctor', 'staff'], true) || $eId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Only administrators can view user permissions.']);
        exit();
    }

    $pQuery = "SELECT * FROM user_permissions WHERE user_type = '$uType' AND entity_id = $eId";
    $pRes = mysqli_query($conn, $pQuery);
    $permissions = [];
    if ($pRes) {
        while ($pRow = mysqli_fetch_assoc($pRes)) {
            $moduleName = $pRow['module_name'] === 'treatment_package_settings_' ? 'treatment_package_settings' : $pRow['module_name'];
            if ($pRow['module_name'] === 'treatment_package_settings_' && isset($permissions[$moduleName])) {
                continue;
            }
            $permissions[$moduleName] = $pRow;
        }
    }

    // Fetch working hours
    $whQuery = "SELECT * FROM doctor_working_hours WHERE doctor_id = $eId";
    $whRes = mysqli_query($conn, $whQuery);
    $workingHours = [];
    if ($whRes) {
        while ($whRow = mysqli_fetch_assoc($whRes)) {
            $workingHours[$whRow['day_of_week']] = $whRow;
        }
    }

    echo json_encode(['status' => 'success', 'permissions' => $permissions, 'working_hours' => $workingHours]);
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Action not recognized!']);
exit();
