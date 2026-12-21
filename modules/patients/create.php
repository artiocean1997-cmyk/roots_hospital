<?php
// C:\xampp\htdocs\roots_hospital\modules\patients\edit.php
require_once __DIR__ . '/../../config/db.php';
check_auth();

$id = intval($_GET['id'] ?? $_POST['patient_id'] ?? 0);
$isEditMode = ($id > 0);
$patient = [];
$patientFirstName = '';
$insData = [];
$morePrefs = [];

if ($isEditMode) {
    $res = mysqli_query($conn, "SELECT * FROM patients WHERE id = $id LIMIT 1");
    if (!$res || mysqli_num_rows($res) === 0) {
        set_flash('danger', "Patient not found.");
        header("Location: " . BASE_URL . "/patients");
        exit();
    }
    $patient = mysqli_fetch_assoc($res);

    $recDate = !empty($patient['registered_at']) ? substr($patient['registered_at'], 0, 10) : date('Y-m-d');
    if (!has_permission('patient', 'edit', $recDate)) {
        set_flash('danger', "You do not have permission to edit this patient record!");
        header("Location: " . BASE_URL . "/patients");
        exit();
    }

    // Separate first name from full name if first_name column doesn't exist
    $patientFirstName = $patient['name'] ?? '';
    if (!empty($patient['title']) && strpos($patientFirstName, $patient['title']) === 0) {
        $patientFirstName = trim(substr($patientFirstName, strlen($patient['title'])));
    }
    if (!empty($patient['middle_name']) && strpos($patientFirstName, $patient['middle_name']) !== false) {
        $patientFirstName = trim(str_replace($patient['middle_name'], '', $patientFirstName));
    }
    if (!empty($patient['surname']) && strpos($patientFirstName, $patient['surname']) !== false) {
        $patientFirstName = trim(str_replace($patient['surname'], '', $patientFirstName));
    }

    // Decode JSON fields
    $insData = !empty($patient['insurance_data']) ? json_decode($patient['insurance_data'], true) : [];
    $morePrefs = !empty($patient['more_preferences']) ? json_decode($patient['more_preferences'], true) : [];
} else {
    if (!has_permission('patient', 'entry')) {
        set_flash('danger', "You do not have permission to add patients!");
        header("Location: " . BASE_URL . "/patients");
        exit();
    }
}
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patient_code = ($isEditMode && trim($patient['patient_code'] ?? '') !== '')
        ? mysqli_real_escape_string($conn, trim($patient['patient_code']))
        : get_next_patient_code($conn);
    $title = clean_input($conn, $_POST['title'] ?? 'Mr.');
    $firstName = clean_input($conn, $_POST['first_name'] ?? '');
    $middleName = clean_input($conn, $_POST['middle_name'] ?? '');
    $surname = clean_input($conn, $_POST['surname'] ?? '');
    $suffix = clean_input($conn, $_POST['suffix'] ?? '');

    $fullName = trim("$title $firstName $middleName $surname");
    if (empty($fullName)) {
        $fullName = clean_input($conn, $_POST['name'] ?? 'Patient');
    }

    $gender = clean_input($conn, $_POST['gender'] ?? 'Male');
    $dob = clean_input($conn, $_POST['dob'] ?? '');
    $age = intval($_POST['age'] ?? 0);
    $marital_status = clean_input($conn, $_POST['marital_status'] ?? '');

    $phone = clean_input($conn, $_POST['phone'] ?? '');
    $other_phone = clean_input($conn, $_POST['other_phone'] ?? '');

    $patient_group = clean_input($conn, $_POST['patient_group'] ?? '');
    $price_list = clean_input($conn, $_POST['price_list'] ?? '');
    $search_tag = clean_input($conn, $_POST['search_tag'] ?? '');
    $source_type = clean_input($conn, $_POST['source_type'] ?? '');
    $source_name = clean_input($conn, $_POST['source_name'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    // Contact step fields
    $address = clean_input($conn, $_POST['address_line1'] ?? '');
    $address_line2 = clean_input($conn, $_POST['address_line2'] ?? '');
    $locality = clean_input($conn, $_POST['locality'] ?? '');
    $city = clean_input($conn, $_POST['city'] ?? 'Rajkot');
    $pincode = clean_input($conn, $_POST['pincode'] ?? '');
    $state = clean_input($conn, $_POST['state'] ?? 'Gujarat');
    $country = clean_input($conn, $_POST['country'] ?? 'India');
    $area_code = clean_input($conn, $_POST['area_code'] ?? '');
    $landline_number = clean_input($conn, $_POST['landline_number'] ?? '');
    $emergency_contact = clean_input($conn, $_POST['emergency_contact'] ?? '');
    $spouse_name = clean_input($conn, $_POST['spouse_name'] ?? '');
    $spouse_phone = clean_input($conn, $_POST['spouse_phone'] ?? '');

    // Insurance, More, Medical, Demographics JSON or serialized fields
    $insurance_data = json_encode([
        'primary_company' => $_POST['ins_company'] ?? '',
        'primary_sub' => $_POST['ins_sub_company'] ?? '',
        'primary_policy' => $_POST['ins_policy'] ?? '',
        'primary_id' => $_POST['ins_id'] ?? '',
        'other_company' => $_POST['other_ins_company'] ?? '',
        'other_sub' => $_POST['other_ins_sub_company'] ?? '',
        'other_policy' => $_POST['other_ins_policy'] ?? '',
        'other_id' => $_POST['other_ins_id'] ?? ''
    ]);

    $more_preferences = json_encode([
        'notification_reminder' => isset($_POST['pref_reminder']) ? 1 : 0,
        'sms_dnd' => isset($_POST['pref_sms_dnd']) ? 1 : 0,
        'email_dnd' => isset($_POST['pref_email_dnd']) ? 1 : 0,
        'tracker_excluded' => isset($_POST['tracker_excluded']) ? 1 : 0,
        'exclude_note' => $_POST['exclude_note'] ?? '',
        'show_treatments' => isset($_POST['portal_treatments']) ? 1 : 0,
        'allow_edit_profile' => isset($_POST['portal_edit_profile']) ? 1 : 0,
        'show_charges' => isset($_POST['portal_charges']) ? 1 : 0,
        'allow_edit_medical' => isset($_POST['portal_edit_medical']) ? 1 : 0,
        'show_files' => isset($_POST['portal_files']) ? 1 : 0
    ]);

    $medical_history = clean_input($conn, $_POST['medical_conditions'] ?? '');
    $dental_conditions = clean_input($conn, $_POST['dental_conditions'] ?? '');
    $current_medications = clean_input($conn, $_POST['current_medications'] ?? '');
    $allergies = clean_input($conn, $_POST['allergies'] ?? '');
    $drug_allergies = clean_input($conn, $_POST['drug_allergies'] ?? '');
    $habits = clean_input($conn, $_POST['habits'] ?? '');

    $blood_group = clean_input($conn, $_POST['blood_group'] ?? 'Unknown');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    // Handle Photo Upload
    $photoSql = "";
    if (isset($_FILES['patient_photo']) && $_FILES['patient_photo']['error'] === UPLOAD_ERR_OK) {
        $fileTmp = $_FILES['patient_photo']['tmp_name'];
        $fileName = $_FILES['patient_photo']['name'];
        $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (in_array($fileExt, $allowedExts)) {
            $uploadDir = __DIR__ . '/../../uploads/patients/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            $newFileName = 'patient_' . time() . '_' . rand(1000, 9999) . '.' . $fileExt;
            $destPath = $uploadDir . $newFileName;
            if (move_uploaded_file($fileTmp, $destPath)) {
                $photoPath = 'uploads/patients/' . $newFileName;
                $photoSql = ", photo = '$photoPath'";
            }
        }
    }

    if (empty($firstName) && empty($fullName)) {
        $error = "Patient First / Full Name is required!";
    } elseif (empty($patient_code)) {
        $error = "Patient Code is required!";
    } elseif (mb_strlen($patient_code) > 10) {
        $error = "Patient Code must not exceed 10 characters!";
    } elseif (mysqli_num_rows(mysqli_query($conn, "SELECT id FROM patients WHERE LOWER(patient_code) = LOWER('$patient_code') AND id != $id LIMIT 1")) > 0) {
        $error = "Patient Code ($patient_code) is already registered with another patient! Please enter a unique code.";
    } else {
        $dobSql = $dob ? "'$dob'" : "NULL";
        $ageSql = $age ?: "NULL";

        $currentUserId = intval($_SESSION['user_id'] ?? 0);
        if ($isEditMode) {
            $sql = "UPDATE patients SET 
                    patient_code = '$patient_code',
                    title = '$title',
                    name = '$fullName',
                    middle_name = '$middleName',
                    surname = '$surname',
                    suffix = '$suffix',
                    gender = '$gender',
                    age = $ageSql,
                    dob = $dobSql,
                    marital_status = '$marital_status',
                    phone = '$phone',
                    other_phone = '$other_phone',
                    patient_group = '$patient_group',
                    price_list = '$price_list',
                    search_tag = '$search_tag',
                    source_type = '$source_type',
                    source_name = '$source_name',
                    notes = '$notes',
                    medical_history = '$medical_history',
                    dental_conditions = '$dental_conditions',
                    current_medications = '$current_medications',
                    allergies = '$allergies',
                    drug_allergies = '$drug_allergies',
                    habits = '$habits',
                    blood_group = '$blood_group',
                    is_active = $is_active,
                    updated_by = $currentUserId
                    $photoSql
                WHERE id = $id";
        } else {
            $insertPhoto = isset($photoPath) ? $photoPath : '';
            $codeToken = '__PCODE_' . bin2hex(random_bytes(8)) . '__';
            $sql = "INSERT INTO patients (
                    patient_code, title, name, middle_name, surname, suffix, photo, gender, age, dob, marital_status,
                    phone, other_phone,
                    patient_group, price_list, search_tag, source_type, source_name, notes,
                    medical_history, dental_conditions, current_medications,
                    allergies, drug_allergies, habits, blood_group, is_active, created_by
                ) VALUES (
                    '{$codeToken}', '$title', '$fullName', '$middleName', '$surname', '$suffix', '$insertPhoto', '$gender', $ageSql, $dobSql, '$marital_status',
                    '$phone', '$other_phone',
                    '$patient_group', '$price_list', '$search_tag', '$source_type', '$source_name', '$notes',
                    '$medical_history', '$dental_conditions', '$current_medications',
                    '$allergies', '$drug_allergies', '$habits', '$blood_group', $is_active, $currentUserId
                )";
        }

        try {
            if ($isEditMode) {
                $saved = mysqli_query($conn, $sql);
            } else {
                $saved = false;
                for ($attempt = 0; $attempt < 10; $attempt++) {
                    $isDupCode = false;
                    try {
                        $saved = mysqli_query($conn, str_replace($codeToken, $patient_code, $sql));
                        if (!$saved) {
                            $isDupCode = mysqli_errno($conn) == 1062 && stripos(mysqli_error($conn), 'patient_code') !== false;
                        }
                    } catch (mysqli_sql_exception $e) {
                        $isDupCode = $e->getCode() == 1062 && stripos($e->getMessage(), 'patient_code') !== false;
                        if (!$isDupCode) {
                            throw $e;
                        }
                    }
                    if ($saved || !$isDupCode) {
                        break;
                    }
                    $patient_code = get_next_patient_code($conn);
                }
            }

            if ($saved) {
                if ($isEditMode) {
                    set_flash('success', "Patient <strong>$fullName</strong> updated successfully!");
                    header("Location: " . BASE_URL . "/patients/view?id=" . $id);
                } else {
                    $insertedId = mysqli_insert_id($conn);
                    try {
                        $regInvNo = 'INV-REG-' . $insertedId;
                        $regDocId = intval($_SESSION['doctor_id'] ?? 0);
                        if ($regDocId <= 0) {
                            $dRes = mysqli_query($conn, "SELECT id FROM doctors ORDER BY id ASC LIMIT 1");
                            if ($dRes && ($dRow = mysqli_fetch_assoc($dRes))) {
                                $regDocId = intval($dRow['id']);
                            }
                        }
                        $regDate = date('Y-m-d');
                        mysqli_query($conn, "INSERT INTO invoices (patient_id, doctor_id, invoice_no, invoice_date, subtotal, total_amount, paid_amount, due_amount, payment_status, notes) VALUES ($insertedId, $regDocId, '$regInvNo', '$regDate', 200.00, 200.00, 0.00, 200.00, 'Pending', 'Registration')");
                        $regInvId = intval(mysqli_insert_id($conn));
                        if ($regInvId > 0) {
                            mysqli_query($conn, "INSERT INTO invoice_items (invoice_id, item_description, tooth_no, quantity, unit_price, total_price) VALUES ($regInvId, 'Registration', '', 1, 200.00, 200.00)");
                        }
                    } catch (Throwable $e) {
                        // Ignore if invoices schema differs
                    }
                    set_flash('success', "Patient <strong>$fullName</strong> ($patient_code) registered successfully!");
                    $redirectUrl = BASE_URL . "/patients/view?id=" . $insertedId;
                    if (!empty($phone)) {
                        $redirectUrl .= "&welcome_wa=1";
                    }
                    header("Location: " . $redirectUrl);
                }
                exit();
            } else {
                $error = "Database Error: " . mysqli_error($conn);
            }
        } catch (mysqli_sql_exception $e) {
            if (strpos($e->getMessage(), 'unique_patient_code') !== false || (strpos($e->getMessage(), 'Duplicate entry') !== false && strpos($e->getMessage(), 'patient_code') !== false)) {
                $error = "Patient Code ($patient_code) is already registered with another patient! Please enter a unique code.";
            } elseif (strpos($e->getMessage(), 'unique_patient_phone') !== false || strpos($e->getMessage(), 'Duplicate entry') !== false && strpos($e->getMessage(), 'phone') !== false) {
                $error = "WhatsApp Number ($phone) is already registered with another patient! Please enter a unique number.";
            } elseif (strpos($e->getMessage(), 'unique_patient_email') !== false || strpos($e->getMessage(), 'Duplicate entry') !== false && strpos($e->getMessage(), 'email') !== false) {
                $error = "Personal Email ($email) is already registered with another patient! Please enter a unique email address.";
            } else {
                $error = "Unable to save patient: " . $e->getMessage();
            }
        }
    }
}

$pageTitle = $isEditMode ? ("Edit Patient - " . htmlspecialchars($patient['name'] ?? '')) : "New Patient Registration";

// Fetch dynamic master options from database
$allPatientGroups = [];
$gQ = mysqli_query($conn, "SELECT id, group_name FROM patient_groups WHERE is_active = 1 ORDER BY group_name ASC");
if ($gQ) {
    while ($r = mysqli_fetch_assoc($gQ)) {
        $allPatientGroups[] = $r;
    }
}

$allRateCards = [];
$rcQ = mysqli_query($conn, "SELECT id, name, value FROM rate_cards WHERE is_active = 1 ORDER BY name ASC");
if ($rcQ) {
    while ($r = mysqli_fetch_assoc($rcQ)) {
        $allRateCards[] = $r;
    }
}

$allSourceTypes = [];
$stQ = mysqli_query($conn, "SELECT id, source_type_name FROM patient_source_types WHERE is_active = 1 ORDER BY source_type_name ASC");
if ($stQ) {
    while ($r = mysqli_fetch_assoc($stQ)) {
        $allSourceTypes[] = $r;
    }
}

$allSources = [];
$sQ = mysqli_query($conn, "SELECT id, source_name FROM patient_sources WHERE is_active = 1 ORDER BY source_name ASC");
if ($sQ) {
    while ($r = mysqli_fetch_assoc($sQ)) {
        $allSources[] = $r;
    }
}

// Fetch all existing patients for "Ref by Patient"
$allPatientsList = [];
$pQ = mysqli_query($conn, "SELECT id, patient_code, name, phone FROM patients ORDER BY name ASC");
if ($pQ) {
    while ($r = mysqli_fetch_assoc($pQ)) {
        $allPatientsList[] = $r;
    }
}

// Fetch internal doctors and staff for "Ref by Internal Drs/Staff"
$allStaffDoctorsList = [];
$dQ = mysqli_query($conn, "SELECT id, first_name, surname, role FROM doctors WHERE is_active = 1 ORDER BY first_name ASC");
if ($dQ) {
    while ($r = mysqli_fetch_assoc($dQ)) {
        $allStaffDoctorsList[] = $r;
    }
}

// Fetch referrals from patient_referrals table
$allReferralsList = [];
$refQ = mysqli_query($conn, "SELECT id, referral_name, mobile FROM patient_referrals WHERE is_active = 1 ORDER BY referral_name ASC");
if ($refQ) {
    while ($r = mysqli_fetch_assoc($refQ)) {
        $allReferralsList[] = $r;
    }
}

$allMedicalConditions = [];
$mcQ = mysqli_query($conn, "SELECT id, name FROM patient_medical_conditions ORDER BY sort_order ASC, name ASC");
if ($mcQ) {
    while ($r = mysqli_fetch_assoc($mcQ)) {
        $allMedicalConditions[] = $r;
    }
}

$allDentalConditions = [];
$dcQ = mysqli_query($conn, "SELECT id, name FROM patient_dental_conditions ORDER BY sort_order ASC, name ASC");
if ($dcQ) {
    while ($r = mysqli_fetch_assoc($dcQ)) {
        $allDentalConditions[] = $r;
    }
}

// Fetch all medications from patient_medications
$allMedicationsList = [];
$medQ = mysqli_query($conn, "SELECT id, name FROM patient_medications ORDER BY sort_order ASC, name ASC");
if ($medQ) {
    while ($r = mysqli_fetch_assoc($medQ)) {
        $allMedicationsList[] = $r;
    }
}

// Fetch all drugs from drug_masters table for "Select Allergic to Drugs"
$allDrugsList = [];
$drgQ = mysqli_query($conn, "SELECT id, drug_name, drug_type, strength FROM drug_masters WHERE status = 'Active' OR is_active = 1 ORDER BY drug_name ASC");
if ($drgQ) {
    while ($r = mysqli_fetch_assoc($drgQ)) {
        $allDrugsList[] = $r;
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="patient-form-container bg-white p-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="operatory-title mb-0"><?= $isEditMode ? "Edit Patient" : "New Patient Registration" ?></h4>
        <a href="<?php echo BASE_URL; ?>/patients" class="btn btn-outline-secondary btn-sm">
            <i class="fa-solid fa-arrow-left me-1"></i> Back
        </a>
    </div>
    <!-- Step Navigation Tabs: BASIC INFO, MEDICAL -->
    <div class="step-nav-bar">
        <button type="button" class="step-tab-btn active" onclick="switchStep('basic')">BASIC INFO</button>
        <button type="button" class="step-tab-btn" onclick="switchStep('medical')">MEDICAL</button>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger py-2 small mb-3"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="POST" action="<?php echo $isEditMode ? BASE_URL . '/patients/edit?id=' . $id : BASE_URL . '/patients/create'; ?>" id="multiStepPatientForm" enctype="multipart/form-data">
        <input type="hidden" name="patient_id" value="<?php echo $id; ?>">

        <!-- ================= 1. STEP: BASIC INFO ================= -->
        <div id="step-basic" class="step-content-section">
            <!-- Row: Avatar + Title, First Name, Surname, Middle, Suffix -->
            <div class="form-section-row">
                <div class="form-label-col">
                    <div class="form-avatar-box position-relative" id="avatarPreviewContainer" onclick="document.getElementById('patientPhotoInput').click();" title="Click to upload photo">
                        <?php if (!empty($patient['photo']) && file_exists(__DIR__ . '/../../' . $patient['photo'])): ?>
                            <img id="avatarImagePreview" src="../../<?php echo htmlspecialchars($patient['photo']); ?>" alt="Patient Photo" class="w-100 h-100 rounded-3 object-fit-cover">
                            <i class="fa-regular fa-user d-none" id="avatarDefaultIcon"></i>
                        <?php else: ?>
                            <i class="fa-regular fa-user" id="avatarDefaultIcon"></i>
                            <img id="avatarImagePreview" src="" alt="Patient Photo" class="d-none w-100 h-100 rounded-3 object-fit-cover">
                        <?php endif; ?>
                        <span class="avatar-edit-icon" title="Upload Photo"><i class="fa-solid fa-pen"></i></span>
                    </div>
                    <input type="file" name="patient_photo" id="patientPhotoInput" class="d-none" accept="image/*" onchange="previewPatientPhoto(this)">
                </div>
                <div class="form-inputs-col">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Title</span>
                                <select name="title" class="outline-select">
                                    <option value="Mr." <?php echo ($patient['title'] ?? '') === 'Mr.' ? 'selected' : ''; ?>>Mr.</option>
                                    <option value="Mrs." <?php echo ($patient['title'] ?? '') === 'Mrs.' ? 'selected' : ''; ?>>Mrs.</option>
                                    <option value="Ms." <?php echo ($patient['title'] ?? '') === 'Ms.' ? 'selected' : ''; ?>>Ms.</option>
                                    <option value="Dr." <?php echo ($patient['title'] ?? '') === 'Dr.' ? 'selected' : ''; ?>>Dr.</option>
                                    <option value="Master" <?php echo ($patient['title'] ?? '') === 'Master' ? 'selected' : ''; ?>>Master</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">First/Full Name <span class="required-star">*</span></span>
                                <input type="text" name="first_name" class="outline-input" required placeholder="First Name" value="<?php echo htmlspecialchars($patientFirstName); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="outline-field-wrap">
                                <input type="text" name="surname" class="outline-input" placeholder="Surname" value="<?php echo htmlspecialchars($patient['surname'] ?? ''); ?>">
                            </div>
                        </div>

                        <div class="col-md-5">
                            <div class="outline-field-wrap">
                                <input type="text" name="middle_name" class="outline-input" placeholder="Middle Names" value="<?php echo htmlspecialchars($patient['middle_name'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="outline-field-wrap">
                                <input type="text" name="suffix" class="outline-input" placeholder="Suffix" value="<?php echo htmlspecialchars($patient['suffix'] ?? ''); ?>">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Patient Code <span class="required-star">*</span></span>
                                <?php if ($isEditMode): ?>
                                    <input type="text" name="patient_code" id="patient_code_input" class="outline-input bg-light" placeholder="Patient Code *" maxlength="10" readonly value="<?php echo htmlspecialchars(trim($patient['patient_code'] ?? '') !== '' ? $patient['patient_code'] : get_next_patient_code($conn)); ?>" title="Auto-generated">
                                <?php else: ?>
                                    <input type="text" name="patient_code" id="patient_code_input" class="outline-input bg-light" placeholder="Patient Code *" maxlength="10" readonly value="<?php echo htmlspecialchars(get_next_patient_code($conn)); ?>" title="Auto-generated">
                                <?php endif; ?>
                                <div id="patient_code_unique_feedback" class="text-danger small mt-1 d-none"></div>
                            </div>
                        </div>

                        <!-- Gender & Date of Birth -->
                        <div class="col-md-6">
                            <div class="outline-field-wrap p-2 border rounded">
                                <span class="outline-floating-label">Gender <span class="required-star">*</span></span>
                                <div class="custom-radio-group">
                                    <label class="custom-radio-item"><input type="radio" name="gender" value="Male" <?php echo ($patient['gender'] ?? 'Male') === 'Male' ? 'checked' : ''; ?>> Male</label>
                                    <label class="custom-radio-item"><input type="radio" name="gender" value="Female" <?php echo ($patient['gender'] ?? '') === 'Female' ? 'checked' : ''; ?>> Female</label>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="outline-field-wrap p-2 border rounded">
                                <span class="outline-floating-label"></span>
                                <div class="d-flex align-items-center gap-2">
                                    <label class="custom-radio-item"><input type="radio" name="dob_type" value="dob" <?php echo !empty($patient['dob']) ? 'checked' : ''; ?>> DOB</label>
                                    <input type="date" name="dob" class="outline-input" style="height: 32px;" value="<?php echo htmlspecialchars($patient['dob'] ?? ''); ?>">
                                    <label class="custom-radio-item ms-2"><input type="radio" name="dob_type" value="age" <?php echo empty($patient['dob']) && !empty($patient['age']) ? 'checked' : ''; ?>> Age</label>
                                    <input type="number" name="age" class="outline-input" placeholder="Yrs" style="height: 32px; width: 65px;" value="<?php echo htmlspecialchars($patient['age'] ?? ''); ?>">
                                </div>
                            </div>
                        </div>

                        <!-- Marital status -->
                        <div class="col-md-12">
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Marital Status</span>
                                <select name="marital_status" class="outline-select">
                                    <option value="">Select Marital Status</option>
                                    <option value="Single" <?php echo ($patient['marital_status'] ?? '') === 'Single' ? 'selected' : ''; ?>>Single</option>
                                    <option value="Married" <?php echo ($patient['marital_status'] ?? '') === 'Married' ? 'selected' : ''; ?>>Married</option>
                                    <option value="Divorced" <?php echo ($patient['marital_status'] ?? '') === 'Divorced' ? 'selected' : ''; ?>>Divorced</option>
                                    <option value="Widowed" <?php echo ($patient['marital_status'] ?? '') === 'Widowed' ? 'selected' : ''; ?>>Widowed</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Contact Section -->
            <div class="form-section-row">
                <div class="form-label-col">Contact <span class="required-star text-danger">*</span></div>
                <div class="form-inputs-col">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <div class="phone-input-group">
                                <select class="phone-code-select">
                                    <option>+91</option>
                                </select>
                                <input type="text" name="phone" id="patient_phone_input" class="phone-raw-input" placeholder="WhatsApp Number" value="<?php echo htmlspecialchars($patient['phone'] ?? ''); ?>">
                            </div>
                            <div id="phone_unique_feedback" class="text-danger small mt-1 d-none"></div>
                        </div>
                        <div class="col-md-6">
                            <div class="phone-input-group">
                                <select class="phone-code-select">
                                    <option>+91</option>
                                </select>
                                <input type="text" name="other_phone" class="phone-raw-input" placeholder="Other Mobile" value="<?php echo htmlspecialchars($patient['other_phone'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Relationship Section -->
            <div class="form-section-row">
                <div class="form-label-col">Relationship</div>
                <div class="form-inputs-col">
                    <div class="row g-2">
                        <div class="col-md-12">
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Group</span>
                                <select name="patient_group" class="outline-select" data-creatable-table="patient_groups">
                                    <option value="">Select Group</option>
                                    <?php if (!empty($allPatientGroups)): ?>
                                        <?php foreach ($allPatientGroups as $grp): ?>
                                            <option value="<?php echo htmlspecialchars($grp['group_name']); ?>" <?php echo ($patient['patient_group'] ?? '') === $grp['group_name'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($grp['group_name']); ?></option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="VIP" <?php echo ($patient['patient_group'] ?? '') === 'VIP' ? 'selected' : ''; ?>>VIP</option>
                                        <option value="Family Plan" <?php echo ($patient['patient_group'] ?? '') === 'Family Plan' ? 'selected' : ''; ?>>Family Plan</option>
                                        <option value="Corporate" <?php echo ($patient['patient_group'] ?? '') === 'Corporate' ? 'selected' : ''; ?>>Corporate</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Rate Card</span>
                                <select name="price_list" class="outline-select" data-creatable-table="rate_cards">
                                    <option value="">Select Rate Card</option>
                                    <?php
                                    $savedRateCard = trim($patient['price_list'] ?? '');
                                    $rateCardMatched = false;
                                    foreach ($allRateCards as $rc):
                                        $isSel = (strcasecmp($savedRateCard, $rc['name']) === 0);
                                        if ($isSel) $rateCardMatched = true;
                                    ?>
                                        <option value="<?php echo htmlspecialchars($rc['name']); ?>" <?php echo $isSel ? 'selected' : ''; ?>><?php echo htmlspecialchars($rc['name']); ?></option>
                                    <?php endforeach; ?>
                                    <?php if (!empty($savedRateCard) && !$rateCardMatched): ?>
                                        <option value="<?php echo htmlspecialchars($savedRateCard); ?>" selected><?php echo htmlspecialchars($savedRateCard); ?></option>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-12">
                            <input type="text" name="search_tag" class="outline-input" placeholder="Search Tag" value="<?php echo htmlspecialchars($patient['search_tag'] ?? ''); ?>">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Source Section -->
            <div class="form-section-row">
                <div class="form-label-col">Source</div>
                <div class="form-inputs-col">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Source Type</span>
                                <select name="source_type" id="source_type_select" class="outline-select" onchange="handleSourceTypeChange(this.value)">
                                    <option value="">Select Source Type</option>
                                    <!-- 3 Static Options as shown in screenshot -->
                                    <option value="Ref by Patient" <?php echo ($patient['source_type'] ?? '') === 'Ref by Patient' ? 'selected' : ''; ?>>Ref by Patient</option>
                                    <option value="Ref by Internal Drs/Staff" <?php echo ($patient['source_type'] ?? '') === 'Ref by Internal Drs/Staff' ? 'selected' : ''; ?>>Ref by Internal Drs/Staff</option>
                                    <option value="Ref by External Drs/Other" <?php echo ($patient['source_type'] ?? '') === 'Ref by External Drs/Other' ? 'selected' : ''; ?>>Ref by External Drs/Other</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <!-- Container 1: General Sources Dropdown (Default / for other source types) -->
                            <div class="outline-field-wrap" id="source_dropdown_wrap">
                                <span class="outline-floating-label">Source</span>
                                <select name="source_name" id="source_name_default" class="outline-select source-input-field">
                                    <option value="">Select Source</option>
                                    <?php foreach ($allSources as $src): ?>
                                        <option value="<?php echo htmlspecialchars($src['source_name']); ?>" <?php echo ($patient['source_name'] ?? '') === $src['source_name'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($src['source_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Container 2: Patients Dropdown (Ref by Patient) -->
                            <div class="outline-field-wrap d-none" id="source_patient_wrap">
                                <span class="outline-floating-label">Select Patient</span>
                                <select name="source_name" id="source_name_patient" class="outline-select source-input-field" disabled>
                                    <option value="">Select Patient</option>
                                    <?php foreach ($allPatientsList as $pt): ?>
                                        <?php
                                        $ptExtra = trim(($pt['patient_code'] ?? '') . ($pt['phone'] ? ((!empty($pt['patient_code']) ? ' - ' : '') . $pt['phone']) : ''));
                                        $ptLabel = htmlspecialchars($pt['name'] . ($ptExtra !== '' ? ' (' . $ptExtra . ')' : ''));
                                        $savedSrc = (string)($patient['source_name'] ?? '');
                                        $isPtSel = ($savedSrc === (string)$pt['id'] || $savedSrc === $pt['name'] || $savedSrc === html_entity_decode($ptLabel, ENT_QUOTES));
                                        ?>
                                        <option value="<?php echo $pt['id']; ?>" <?php echo $isPtSel ? 'selected' : ''; ?>><?php echo $ptLabel; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Container 3: Doctors / Staff Dropdown (Ref by Internal Drs/Staff) -->
                            <div class="outline-field-wrap d-none" id="source_doctor_wrap">
                                <span class="outline-floating-label">Select Doctor / Staff</span>
                                <select name="source_name" id="source_name_doctor" class="outline-select source-input-field" disabled>
                                    <option value="">Select Doctor / Staff</option>
                                    <?php foreach ($allStaffDoctorsList as $doc): ?>
                                        <?php
                                        $dName = trim($doc['first_name'] . ' ' . $doc['surname']);
                                        $roleTag = !empty($doc['role']) ? ' (' . $doc['role'] . ')' : '';
                                        $dLabel = htmlspecialchars($dName . $roleTag);
                                        $savedSrc = (string)($patient['source_name'] ?? '');
                                        $isDocSel = ($savedSrc === (string)$doc['id'] || $savedSrc === $dName || $savedSrc === ($dName . $roleTag));
                                        ?>
                                        <option value="<?php echo $doc['id']; ?>" <?php echo $isDocSel ? 'selected' : ''; ?>><?php echo $dLabel; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Container 4: Referral Dropdown with + Add button (Ref by External Drs/Other) -->
                            <div class="outline-field-wrap d-none" id="source_textbox_wrap">
                                <div class="d-flex align-items-center gap-2 w-100">
                                    <div class="flex-grow-1 position-relative">
                                        <span class="outline-floating-label">Select Referral</span>
                                        <select name="source_name" id="source_name_text" class="outline-select source-input-field" disabled>
                                            <option value="">Select Referral</option>
                                            <?php foreach ($allReferralsList as $refItem): ?>
                                                <?php
                                                $refLabel = $refItem['referral_name'] . (!empty($refItem['mobile']) ? ' (' . $refItem['mobile'] . ')' : '');
                                                $savedSrc = (string)($patient['source_name'] ?? '');
                                                $isSel = ($savedSrc === (string)$refItem['id'] || $savedSrc === $refLabel || $savedSrc === $refItem['referral_name']);
                                                ?>
                                                <option value="<?php echo $refItem['id']; ?>" <?php echo $isSel ? 'selected' : ''; ?>><?php echo htmlspecialchars($refLabel); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <button type="button" class="btn-add-gp-pill" title="Add Referral" onclick="openReferralModal()">+</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Notes & Status Section -->
            <div class="form-section-row">
                <div class="form-label-col">Notes & Status</div>
                <div class="form-inputs-col">
                    <textarea name="notes" class="outline-textarea mb-3" placeholder="Notes"><?php echo htmlspecialchars($patient['notes'] ?? ''); ?></textarea>
                    <div class="d-flex align-items-center gap-2">
                        <label class="custom-radio-item mb-0">
                            <input type="checkbox" name="is_active" value="1" <?php echo (!$isEditMode || !empty($patient['is_active'])) ? 'checked' : ''; ?>> Active
                        </label>
                        <span class="text-muted small">(Uncheck to mark patient as inactive)</span>
                    </div>
                </div>
            </div>

            <div class="form-footer-actions justify-content-end">
                <div class="d-flex align-items-center gap-3">
                    <button type="submit" class="btn-step-save"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                    <button type="button" class="btn-step-next" onclick="goToStep('medical')">Next <i class="fa-solid fa-arrow-right"></i></button>
                </div>
            </div>
        </div>

        <!-- ================= 5. STEP: MEDICAL ================= -->
        <div id="step-medical" class="step-content-section d-none">
            <!-- Medical Conditions -->
            <div class="form-section-row">
                <div class="form-label-col">Medical Conditions</div>
                <div class="form-inputs-col">
                    <input type="text" id="medical_conditions_input" name="medical_conditions" class="outline-input" placeholder="Type or select conditions..." value="<?php echo htmlspecialchars($patient['medical_history'] ?? ''); ?>" onchange="handleMedicalConditionsInputChange(this)" onblur="handleMedicalConditionsInputChange(this)">
                    <div class="pill-condition-box" id="medical_pill_box">
                        <?php if (!empty($allMedicalConditions)): ?>
                            <?php foreach ($allMedicalConditions as $mc): ?>
                                <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')"><?php echo htmlspecialchars($mc['name']); ?></span>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')">Diabetes</span>
                            <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')">Blood Pressure</span>
                            <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')">Thyroid</span>
                            <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')">Epilepsy</span>
                            <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')">Heart Disease</span>
                            <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')">Asthma</span>
                            <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')">Dental History</span>
                            <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')">Acidity</span>
                            <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')">Cholesterol</span>
                            <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')">Kidney Disease</span>
                            <span class="condition-pill" onclick="toggleCondition(this, 'medical_conditions_input')">Pregnant/Breast Feeding</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Dental Conditions (Searchable Multi-Select with on-the-fly add) -->
            <div class="form-section-row">
                <div class="form-label-col">Dental Conditions</div>
                <div class="form-inputs-col">
                    <div class="position-relative">
                        <!-- Selected Tags Box -->
                        <div class="attach-tags-container" id="dentalConditionsTagsBox" onclick="toggleDentalConditionDropdown(event)">
                            <div id="dentalConditionsTagsList" class="d-flex flex-wrap gap-2">
                                <span class="text-muted font-size-85">Select Dental Conditions</span>
                            </div>
                        </div>

                        <!-- Dropdown Panel with Search & Checkboxes -->
                        <div class="attach-dropdown-panel d-none" id="dentalConditionsDropdownPanel">
                            <div class="attach-search-wrap">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" id="dentalConditionSearchInput" class="attach-search-input" placeholder="Search or add dental condition..." autocomplete="off" oninput="filterDentalConditions(this.value)">
                            </div>
                            <ul class="attach-treatment-list" id="dentalConditionList"></ul>
                            <div class="attach-dropdown-footer">
                                <button type="button" class="btn-attach-cancel-text" onclick="closeDentalConditionDropdown()">Cancel</button>
                                <button type="button" class="btn-attach-done-text" onclick="applyDentalConditionSelection()">Done</button>
                            </div>
                        </div>

                        <!-- Hidden input to store comma-separated dental condition names -->
                        <input type="hidden" name="dental_conditions" id="dental_conditions_input" value="<?php echo htmlspecialchars($patient['dental_conditions'] ?? ''); ?>">
                    </div>
                </div>
            </div>

            <!-- Current Medications (Searchable Multi-Select with on-the-fly add) -->
            <div class="form-section-row">
                <div class="form-label-col">Current Medications</div>
                <div class="form-inputs-col">
                    <div class="position-relative">
                        <!-- Selected Tags Box -->
                        <div class="attach-tags-container" id="medicationTagsBox" onclick="toggleMedicationDropdown(event)">
                            <div id="medicationTagsList" class="d-flex flex-wrap gap-2">
                                <span class="text-muted font-size-85">Select Current Medications</span>
                            </div>
                        </div>

                        <!-- Dropdown Panel with Search & Checkboxes -->
                        <div class="attach-dropdown-panel d-none" id="medicationDropdownPanel">
                            <div class="attach-search-wrap">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" id="medicationSearchInput" class="attach-search-input" placeholder="Search or add medication..." autocomplete="off" oninput="filterMedications(this.value)">
                            </div>
                            <ul class="attach-treatment-list" id="medicationList"></ul>
                            <div class="attach-dropdown-footer">
                                <button type="button" class="btn-attach-cancel-text" onclick="closeMedicationDropdown()">Cancel</button>
                                <button type="button" class="btn-attach-done-text" onclick="applyMedicationSelection()">Done</button>
                            </div>
                        </div>

                        <!-- Hidden input to store comma-separated medication names -->
                        <input type="hidden" name="current_medications" id="current_medications_input" value="<?php echo htmlspecialchars($patient['current_medications'] ?? ''); ?>">
                    </div>
                </div>
            </div>

            <!-- Allergies (Multi-Select with on-the-fly add) -->
            <div class="form-section-row">
                <div class="form-label-col">Allergies</div>
                <div class="form-inputs-col">
                    <!-- Multi-Select Drug Allergies Dropdown (Matching My Gallery Treatments Multi-Select) -->
                    <div class="position-relative">
                        <!-- Selected Tags Box -->
                        <div class="attach-tags-container" id="drugAllergyTagsBox" onclick="toggleDrugAllergyDropdown(event)">
                            <div id="drugAllergyTagsList" class="d-flex flex-wrap gap-2">
                                <span class="text-muted font-size-85">Select Allergic to Drugs</span>
                            </div>
                        </div>

                        <!-- Dropdown Panel with Search & Checkboxes -->
                        <div class="attach-dropdown-panel d-none" id="drugAllergyDropdownPanel">
                            <div class="attach-search-wrap">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" id="drugAllergySearchInput" class="attach-search-input" placeholder="Search or add allergic drugs..." autocomplete="off" oninput="filterDrugAllergies(this.value)">
                            </div>
                            <ul class="attach-treatment-list" id="drugAllergyList"></ul>
                            <div class="attach-dropdown-footer">
                                <button type="button" class="btn-attach-cancel-text" onclick="closeDrugAllergyDropdown()">Cancel</button>
                                <button type="button" class="btn-attach-done-text" onclick="applyDrugAllergySelection()">Done</button>
                            </div>
                        </div>

                        <!-- Hidden input to store comma-separated or multiple drug names -->
                        <input type="hidden" name="drug_allergies" id="drug_allergies_input" value="<?php echo htmlspecialchars($patient['drug_allergies'] ?? ''); ?>">
                    </div>
                </div>
            </div>

            <!-- Habits Matrix -->
            <div class="form-section-row">
                <div class="form-label-col">Habits</div>
                <div class="form-inputs-col habits-full-col">
                    <div class="d-flex align-items-center gap-4 mb-3">
                        <span class="text-muted small">Select habits<span class="required-star text-danger">*</span></span>
                        <div class="custom-radio-group m-0 p-0">
                            <label class="custom-radio-item">
                                <input type="radio" name="habit_general" value="Unknown" onchange="toggleHabitsMatrix(this)"> Unknown
                            </label>
                            <label class="custom-radio-item">
                                <input type="radio" name="habit_general" value="No Habits" onchange="toggleHabitsMatrix(this)"> No Habits
                            </label>
                            <label class="custom-radio-item">
                                <input type="radio" name="habit_general" value="Have Habits" checked onchange="toggleHabitsMatrix(this)"> Have Habits
                            </label>
                        </div>
                    </div>

                    <!-- Habit Matrix Container: only shown when Have Habits is checked -->
                    <div id="habits_matrix_container">
                        <?php
                        $habitItems = [
                            'Aerated Drinks',
                            'Alcohol',
                            'Coffee',
                            'Drugs',
                            'Shisha / Hookah',
                            'Smoking',
                            'Tea',
                            'Paan / Betel Nuts',
                            'Tobacco',
                            'Bruxism',
                            'Lip Sucking'
                        ];
                        foreach ($habitItems as $habit):
                            $hSlug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $habit));
                        ?>
                            <div class="habit-matrix-row">
                                <span class="habit-name-label"><?php echo $habit; ?></span>
                                <select name="habit_status_<?php echo $hSlug; ?>" class="habit-status-select" onchange="handleHabitStatusChange(this, '<?php echo $hSlug; ?>')">
                                    <option value="">Select Status</option>
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                    <option value="To Be Confirmed">To Be Confirmed</option>
                                </select>
                                <div class="habit-level-group disabled" id="habit_levels_<?php echo $hSlug; ?>">
                                    <button type="button" class="habit-level-btn" data-level="Never" onclick="selectHabitLevel(this, '<?php echo $hSlug; ?>', 'Never')">Never</button>
                                    <button type="button" class="habit-level-btn" data-level="Rare" onclick="selectHabitLevel(this, '<?php echo $hSlug; ?>', 'Rare')">Rare</button>
                                    <button type="button" class="habit-level-btn" data-level="Occasional" onclick="selectHabitLevel(this, '<?php echo $hSlug; ?>', 'Occasional')">Occasional</button>
                                    <button type="button" class="habit-level-btn" data-level="Low" onclick="selectHabitLevel(this, '<?php echo $hSlug; ?>', 'Low')">Low</button>
                                    <button type="button" class="habit-level-btn" data-level="Medium" onclick="selectHabitLevel(this, '<?php echo $hSlug; ?>', 'Medium')">Medium</button>
                                    <button type="button" class="habit-level-btn" data-level="High" onclick="selectHabitLevel(this, '<?php echo $hSlug; ?>', 'High')">High</button>
                                    <button type="button" class="habit-level-btn" data-level="Other" onclick="selectHabitLevel(this, '<?php echo $hSlug; ?>', 'Other')">Other</button>
                                    <button type="button" class="habit-level-btn" data-level="Unknown" onclick="selectHabitLevel(this, '<?php echo $hSlug; ?>', 'Unknown')">Unknown</button>
                                </div>
                                <input type="hidden" name="habit_level_<?php echo $hSlug; ?>" id="habit_level_<?php echo $hSlug; ?>" value="">
                                <input type="hidden" name="habit_level_<?php echo $hSlug; ?>" id="habit_level_<?php echo $hSlug; ?>" value="">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <!-- Hidden input to serialize habits string before form submission -->
                    <input type="hidden" name="habits" id="habits_serialized_input" value="<?php echo htmlspecialchars($patient['habits'] ?? ''); ?>">
                </div>
            </div>

            <div class="form-footer-actions justify-content-between">
                <button type="button" class="btn-step-prev" onclick="goToStep('basic')"><i class="fa-solid fa-arrow-left"></i> Previous</button>
                <div class="d-flex align-items-center gap-3">
                    <a href="<?php echo BASE_URL; ?>/patients" class="btn-form-cancel">CANCEL</a>
                    <button type="submit" class="btn-form-save"><i class="fa-solid fa-floppy-disk"></i> SAVE</button>
                </div>
            </div>
        </div>
    </form>
</div>

<!-- ================= MODAL: ADD REFERRAL ================= -->
<div id="referralModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog category-modal-dialog-md">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <i class="fa-solid fa-user-plus modal-bestosys-icon"></i>
                <h5 class="modal-title-text">Add Referral</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeReferralModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="referralFormModal" class="series-modal-body" onsubmit="saveReferralModal(event)" autocomplete="off">
            <input type="hidden" name="form_action" value="create_referral">

            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Referral Name</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <input type="text" name="referral_name" id="ref_modal_input_name" class="outline-input" placeholder="Referral Name*" required>
                    </div>
                </div>
            </div>

            <div class="series-form-row mt-2">
                <div class="series-row-label">
                    <span>Contact Number</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <input type="tel" name="mobile" id="ref_modal_input_phone" class="outline-input" placeholder="Contact Number*" maxlength="15" required>
                    </div>
                </div>
            </div>

            <div class="custom-modal-footer">
                <button type="button" class="btn-form-cancel" onclick="closeReferralModal()">CANCEL</button>
                <button type="submit" class="btn-form-save" id="btnSaveReferralModal">SAVE</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: ADD GENERAL PRACTITIONER (2nd Image Replica) ================= -->
<div id="gpModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog">
        <!-- Header -->
        <div class="modal-header-bestosys">
            <div class="modal-header-left">
                <i class="fa-solid fa-stethoscope modal-bestosys-icon"></i>
                <h5 class="modal-title-text">Add General Practitioner</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeGpModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <!-- Modal Body Form -->
        <form id="gpModalForm" onsubmit="saveGpModal(event)">
            <!-- Practitioner Row -->
            <div class="form-section-row">
                <div class="form-label-col">Practitioner</div>
                <div class="form-inputs-col">
                    <div class="row g-2">
                        <div class="col-md-12">
                            <input type="text" id="gp_name_input" class="outline-input" placeholder="Name*" required>
                        </div>
                        <div class="col-md-6">
                            <div class="phone-input-group">
                                <select class="phone-code-select">
                                    <option>+91</option>
                                </select>
                                <input type="text" id="gp_phone_input" class="phone-raw-input" placeholder="Mobile">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="phone-input-group">
                                <select class="phone-code-select">
                                    <option>+91</option>
                                </select>
                                <input type="text" class="phone-raw-input" placeholder="Second Mobile">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <input type="email" class="outline-input" placeholder="Email ID (Personal)">
                        </div>
                        <div class="col-md-6">
                            <input type="email" class="outline-input" placeholder="Email ID (Work)">
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <input type="date" class="outline-input" placeholder="Date Of Birth">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <input type="date" class="outline-input" placeholder="Anniversary">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Address Row -->
            <div class="form-section-row">
                <div class="form-label-col">Address</div>
                <div class="form-inputs-col">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <input type="text" class="outline-input" placeholder="Area Code">
                        </div>
                        <div class="col-md-6">
                            <input type="text" class="outline-input" placeholder="Land line">
                        </div>
                        <div class="col-md-6">
                            <input type="text" class="outline-input" placeholder="Address Line 1">
                        </div>
                        <div class="col-md-6">
                            <input type="text" class="outline-input" placeholder="Address Line 2">
                        </div>
                        <div class="col-md-4">
                            <input type="text" class="outline-input" placeholder="City" value="Rajkot">
                        </div>
                        <div class="col-md-4">
                            <input type="text" class="outline-input" placeholder="State" value="Gujarat">
                        </div>
                        <div class="col-md-4">
                            <input type="text" class="outline-input" placeholder="ZipCode">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Notes Row -->
            <div class="form-section-row">
                <div class="form-label-col">Notes</div>
                <div class="form-inputs-col">
                    <textarea class="outline-textarea" placeholder="Notes"></textarea>
                </div>
            </div>

            <!-- Modal Action Buttons -->
            <div class="d-flex align-items-center justify-content-center gap-3 mt-4 pt-2 border-top">
                <button type="button" class="btn-form-cancel" onclick="closeGpModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<!-- Multi-step switching logic (pure JS without inline styles) -->
<script>
    const stepOrder = ['basic', 'medical'];

    function handleSourceTypeChange(typeVal) {
        const defaultWrap = document.getElementById('source_dropdown_wrap');
        const patientWrap = document.getElementById('source_patient_wrap');
        const doctorWrap = document.getElementById('source_doctor_wrap');
        const textboxWrap = document.getElementById('source_textbox_wrap');

        // First hide all and disable all to avoid sending duplicate name="source_name"
        defaultWrap.classList.add('d-none');
        document.getElementById('source_name_default').disabled = true;

        patientWrap.classList.add('d-none');
        document.getElementById('source_name_patient').disabled = true;

        doctorWrap.classList.add('d-none');
        document.getElementById('source_name_doctor').disabled = true;

        textboxWrap.classList.add('d-none');
        document.getElementById('source_name_text').disabled = true;

        if (typeVal === 'Ref by Patient') {
            patientWrap.classList.remove('d-none');
            document.getElementById('source_name_patient').disabled = false;
        } else if (typeVal === 'Ref by Internal Drs/Staff') {
            doctorWrap.classList.remove('d-none');
            document.getElementById('source_name_doctor').disabled = false;
        } else if (typeVal === 'Ref by External Drs/Other') {
            textboxWrap.classList.remove('d-none');
            document.getElementById('source_name_text').disabled = false;
        } else {
            // Any other source type: show standard source tbl dropdown
            defaultWrap.classList.remove('d-none');
            document.getElementById('source_name_default').disabled = false;
        }
    }

    function validateStep1() {
        const nameInput = document.querySelector('input[name="first_name"]');
        const patientCodeInput = document.getElementById('patient_code_input');
        const phoneInput = document.querySelector('input[name="phone"]');
        const patientCodeInvalid = document.getElementById('patient_code_unique_feedback');
        const phoneInvalid = document.getElementById('phone_unique_feedback');
        const emailInvalid = document.getElementById('email_unique_feedback');

        // 1. First/Full Name
        if (!nameInput || !nameInput.value.trim()) {
            alert('Please enter First / Full Name in BASIC INFO.');
            if (nameInput) nameInput.focus();
            return false;
        }

        // 2. Patient Code
        if (!patientCodeInput || !patientCodeInput.value.trim()) {
            alert('Please enter Patient Code in BASIC INFO.');
            if (patientCodeInput) patientCodeInput.focus();
            return false;
        }
        if (patientCodeInput.value.trim().length > 10) {
            alert('Patient Code must not exceed 10 characters.');
            patientCodeInput.focus();
            return false;
        }
        if (patientCodeInvalid && !patientCodeInvalid.classList.contains('d-none')) {
            alert('Patient Code is already registered with another patient! Please enter a unique code.');
            patientCodeInput.focus();
            return false;
        }

        // 5. Personal Email uniqueness error check
        if (emailInvalid && !emailInvalid.classList.contains('d-none')) {
            alert('Personal Email is already registered with another patient! Please enter a unique email address.');
            const emailInput = document.getElementById('patient_email_input');
            if (emailInput) emailInput.focus();
            return false;
        }

        return true;
    }

    function previewPatientPhoto(input) {
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const img = document.getElementById('avatarImagePreview');
                const icon = document.getElementById('avatarDefaultIcon');
                if (img) {
                    img.src = e.target.result;
                    img.classList.remove('d-none');
                }
                if (icon) {
                    icon.classList.add('d-none');
                }
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    function switchStep(stepName) {
        if (stepName !== 'basic') {
            if (!validateStep1()) {
                return;
            }
        }
        goToStep(stepName);
    }

    function goToStep(stepName) {
        if (stepName !== 'basic') {
            if (!validateStep1()) {
                return;
            }
        }

        // Hide all step sections
        const sections = document.querySelectorAll('.step-content-section');
        sections.forEach(function(sec) {
            sec.classList.add('d-none');
        });

        // Show targeted step section
        const target = document.getElementById('step-' + stepName);
        if (target) {
            target.classList.remove('d-none');
        }

        // Update active tab buttons
        const buttons = document.querySelectorAll('.step-tab-btn');
        const stepIdx = stepOrder.indexOf(stepName);
        buttons.forEach(function(btn, idx) {
            if (idx === stepIdx) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });

        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    }

    function toggleOtherInsurance() {
        const sec = document.getElementById('other-insurance-section');
        if (sec) {
            sec.classList.toggle('d-none');
        }
    }

    function toggleReminderFields(checkbox) {
        const extraFields = document.getElementById('reminder_extra_fields');
        if (extraFields) {
            if (checkbox.checked) {
                extraFields.classList.add('d-none');
            } else {
                extraFields.classList.remove('d-none');
            }
        }
    }

    // Modal open/close and save logic
    function openGpModal() {
        const modal = document.getElementById('gpModal');
        if (modal) {
            modal.classList.remove('d-none');
        }
    }

    function closeGpModal() {
        const modal = document.getElementById('gpModal');
        if (modal) {
            modal.classList.add('d-none');
        }
    }

    function saveGpModal(e) {
        e.preventDefault();
        const nameInput = document.getElementById('gp_name_input');
        if (nameInput && nameInput.value.trim()) {
            const docName = nameInput.value.trim();
            const select = document.getElementById('gp_select_dropdown');
            if (select) {
                const opt = document.createElement('option');
                opt.value = docName;
                opt.innerText = docName;
                opt.selected = true;
                select.appendChild(opt);
            }
            closeGpModal();
        }
    }

    function openReferralModal() {
        const modal = document.getElementById('referralModal');
        if (modal) {
            modal.classList.remove('d-none');
            const nInput = document.getElementById('ref_modal_input_name');
            if (nInput) {
                nInput.value = '';
                setTimeout(() => nInput.focus(), 50);
            }
            const pInput = document.getElementById('ref_modal_input_phone');
            if (pInput) pInput.value = '';
        }
    }

    function closeReferralModal() {
        const modal = document.getElementById('referralModal');
        if (modal) modal.classList.add('d-none');
    }

    function saveReferralModal(e) {
        e.preventDefault();
        const nameInput = document.getElementById('ref_modal_input_name');
        const phoneInput = document.getElementById('ref_modal_input_phone');
        const refName = nameInput ? nameInput.value.trim() : '';
        const refPhone = phoneInput ? phoneInput.value.trim() : '';

        if (!refName || !refPhone) {
            alert('Please enter both Referral Name and Contact Number.');
            return;
        }

        const btn = document.getElementById('btnSaveReferralModal');
        const origText = btn ? btn.innerText : 'SAVE';
        if (btn) {
            btn.innerText = 'SAVING...';
            btn.disabled = true;
        }

        const formData = new FormData();
        formData.append('form_action', 'create_referral');
        formData.append('referral_name', refName);
        formData.append('mobile', refPhone);

        fetch('<?php echo BASE_URL; ?>/patient-referrals/store.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (btn) {
                    btn.innerText = origText;
                    btn.disabled = false;
                }
                if (data.status === 'success' || (data.message && data.message.includes('already exists'))) {
                    const label = refName + (refPhone ? ' (' + refPhone + ')' : '');
                    const select = document.getElementById('source_name_text');
                    if (select) {
                        const opt = document.createElement('option');
                        opt.value = label;
                        opt.innerText = label;
                        opt.selected = true;
                        select.appendChild(opt);
                    }
                    closeReferralModal();
                } else {
                    alert(data.message || 'Error saving referral.');
                }
            })
            .catch(err => {
                console.error('Error saving referral:', err);
                if (btn) {
                    btn.innerText = origText;
                    btn.disabled = false;
                }
                const label = refName + (refPhone ? ' (' + refPhone + ')' : '');
                const select = document.getElementById('source_name_text');
                if (select) {
                    const opt = document.createElement('option');
                    opt.value = label;
                    opt.innerText = label;
                    opt.selected = true;
                    select.appendChild(opt);
                }
                closeReferralModal();
            });
    }

    function toggleHabitsMatrix(radio) {
        const container = document.getElementById('habits_matrix_container');
        if (container) {
            if (radio.value === 'Have Habits') {
                container.classList.remove('d-none');
            } else {
                container.classList.add('d-none');
            }
        }
    }

    function selectHabitLevel(btn, slug, level) {
        if (btn.parentElement && btn.parentElement.classList.contains('disabled')) {
            return;
        }
        const parent = btn.parentElement;
        parent.querySelectorAll('.habit-level-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        const hiddenInput = document.getElementById('habit_level_' + slug);
        if (hiddenInput) {
            hiddenInput.value = level;
        }
    }

    function handleHabitStatusChange(selectEl, slug) {
        const levelGroup = document.getElementById('habit_levels_' + slug);
        const hiddenInput = document.getElementById('habit_level_' + slug);
        if (!levelGroup) return;

        // Enable levels if any status (Active, Inactive, To Be Confirmed) is selected
        if (selectEl.value !== '') {
            levelGroup.classList.remove('disabled');
            // If no level is currently selected, set 'Unknown' as default
            const currentActiveBtn = levelGroup.querySelector('.habit-level-btn.active');
            if (!currentActiveBtn) {
                const unknownBtn = levelGroup.querySelector('.habit-level-btn[data-level="Unknown"]');
                if (unknownBtn) {
                    unknownBtn.classList.add('active');
                }
                if (hiddenInput) {
                    hiddenInput.value = 'Unknown';
                }
            }
        } else {
            // When status is empty (Select Status), disable group and reset level selection
            levelGroup.classList.add('disabled');
            levelGroup.querySelectorAll('.habit-level-btn').forEach(b => b.classList.remove('active'));
            if (hiddenInput) {
                hiddenInput.value = '';
            }
        }
    }

    function toggleCondition(pill, inputId) {
        pill.classList.toggle('active');
        const input = document.getElementById(inputId);
        if (!input) return;

        let values = input.value ? input.value.split(',').map(s => s.trim()).filter(Boolean) : [];
        const text = pill.innerText.trim();

        if (pill.classList.contains('active')) {
            if (!values.some(v => v.toLowerCase() === text.toLowerCase())) values.push(text);
        } else {
            values = values.filter(v => v.toLowerCase() !== text.toLowerCase());
        }
        input.value = values.join(', ');
    }

    function handleMedicalConditionsInputChange(inputEl, boxId = 'medical_pill_box') {
        if (!inputEl) return;
        const box = document.getElementById(boxId);
        if (!box) return;

        const rawVal = inputEl.value || '';
        const items = rawVal.split(',').map(s => s.trim()).filter(Boolean);

        // Update active states on existing pills
        const existingPills = box.querySelectorAll('.condition-pill');
        const existingNames = [];
        existingPills.forEach(pill => {
            const pName = pill.innerText.trim();
            existingNames.push(pName.toLowerCase());
            if (items.some(item => item.toLowerCase() === pName.toLowerCase())) {
                pill.classList.add('active');
            } else {
                pill.classList.remove('active');
            }
        });

        // Check for any new typed items that don't exist in pills yet
        items.forEach(item => {
            if (!existingNames.includes(item.toLowerCase())) {
                // 1. Create and append the new pill immediately
                const newPill = document.createElement('span');
                newPill.className = 'condition-pill active';
                newPill.innerText = item;
                newPill.onclick = function() {
                    toggleCondition(this, inputEl.id);
                };
                box.appendChild(newPill);
                existingNames.push(item.toLowerCase());

                // 2. Save directly into patient_medical_conditions table via AJAX
                const formData = new FormData();
                formData.append('form_action', 'create_condition');
                formData.append('name', item);

                fetch('<?php echo BASE_URL; ?>/medical-conditions/store.php', {
                        method: 'POST',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: formData
                    })
                    .then(res => res.json())
                    .catch(err => {
                        console.error('Error saving new condition:', err);
                    });
            }
        });
    }

    // Habit matrix level buttons toggle
    document.addEventListener("DOMContentLoaded", function() {
        const urlParams = new URLSearchParams(window.location.search);
        const requestedStep = urlParams.get('step');
        if (requestedStep === 'basic' || requestedStep === 'medical') {
            if (requestedStep === 'basic') {
                goToStep('basic');
            } else {
                switchStep(requestedStep);
            }
        }

        const habitBtns = document.querySelectorAll('.habit-level-btn');
        habitBtns.forEach(btn => {
            btn.addEventListener('click', function(e) {
                if (this.parentElement && this.parentElement.classList.contains('disabled')) {
                    e.preventDefault();
                    e.stopPropagation();
                    return false;
                }
            });
        });
    });

    // ==========================================
    // Multi-Select Drug Allergies (Matching My Gallery Treatments)
    // ==========================================
    const availableDrugs = <?php
                            $drugsArr = [];
                            foreach ($allDrugsList as $d) {
                                $name = $d['drug_name'];
                                if (!empty($d['strength']) && strpos($name, $d['strength']) === false) {
                                    $name .= ' (' . $d['strength'] . ')';
                                }
                                $drugsArr[] = ['id' => $d['id'], 'name' => $name];
                            }
                            echo json_encode($drugsArr);
                            ?>;
    const selectedDrugNames = new Set();
    let tempSelectedDrugNames = new Set();

    function toggleDrugAllergyDropdown(e) {
        if (e) e.stopPropagation();
        const panel = document.getElementById('drugAllergyDropdownPanel');
        if (!panel) return;

        if (panel.classList.contains('d-none')) {
            openDrugAllergyDropdown();
        } else {
            closeDrugAllergyDropdown();
        }
    }

    function openDrugAllergyDropdown() {
        const panel = document.getElementById('drugAllergyDropdownPanel');
        if (!panel) return;
        // Copy confirmed selections to temporary staging set
        tempSelectedDrugNames = new Set(selectedDrugNames);
        panel.classList.remove('d-none');
        renderDrugAllergyList(document.getElementById('drugAllergySearchInput') ? document.getElementById('drugAllergySearchInput').value : '');
        setTimeout(() => {
            const sInput = document.getElementById('drugAllergySearchInput');
            if (sInput) sInput.focus();
        }, 50);
    }

    function closeDrugAllergyDropdown() {
        const panel = document.getElementById('drugAllergyDropdownPanel');
        if (panel) panel.classList.add('d-none');
        // Drop temporary unconfirmed selections
        tempSelectedDrugNames = new Set(selectedDrugNames);
    }

    function applyDrugAllergySelection() {
        // Confirmed when clicking "Done"
        selectedDrugNames.clear();
        tempSelectedDrugNames.forEach(name => selectedDrugNames.add(name));
        renderDrugTags();
        closeDrugAllergyDropdown();
    }

    function filterDrugAllergies(keyword) {
        renderDrugAllergyList(keyword);
    }

    function toggleDrugSelection(e, name) {
        if (e) e.stopPropagation();
        if (tempSelectedDrugNames.has(name)) {
            tempSelectedDrugNames.delete(name);
        } else {
            tempSelectedDrugNames.add(name);
        }
        renderDrugAllergyList(document.getElementById('drugAllergySearchInput') ? document.getElementById('drugAllergySearchInput').value : '');
    }

    function removeDrugTag(e, name) {
        if (e) e.stopPropagation();
        selectedDrugNames.delete(name);
        tempSelectedDrugNames.delete(name);
        renderDrugTags();
        renderDrugAllergyList(document.getElementById('drugAllergySearchInput') ? document.getElementById('drugAllergySearchInput').value : '');
    }

    function renderDrugTags() {
        const tagsContainer = document.getElementById('drugAllergyTagsList');
        const hiddenInput = document.getElementById('drug_allergies_input');
        if (!tagsContainer) return;
        tagsContainer.innerHTML = '';

        if (selectedDrugNames.size === 0) {
            tagsContainer.innerHTML = '<span class="text-muted font-size-85">Select Allergic to Drugs</span>';
            if (hiddenInput) hiddenInput.value = '';
            return;
        }

        const namesList = Array.from(selectedDrugNames);
        if (hiddenInput) {
            hiddenInput.value = namesList.join(', ');
        }

        namesList.forEach(name => {
            const tag = document.createElement('span');
            tag.className = 'attach-tag-item';
            tag.innerHTML = `
                <span>${escapeHtml(name)}</span>
                <i class="fa-solid fa-xmark attach-tag-close"></i>
            `;
            tag.querySelector('.attach-tag-close').onclick = (e) => removeDrugTag(e, name);
            tagsContainer.appendChild(tag);
        });
    }

    function renderDrugAllergyList(keyword = '') {
        const list = document.getElementById('drugAllergyList');
        if (!list) return;
        list.innerHTML = '';
        const search = (keyword || '').toLowerCase().trim();

        const filtered = availableDrugs.filter(d => d.name.toLowerCase().includes(search));

        filtered.forEach(d => {
            const isSelected = tempSelectedDrugNames.has(d.name);
            const li = document.createElement('li');
            li.className = 'attach-treatment-item' + (isSelected ? ' selected' : '');
            li.onclick = (e) => toggleDrugSelection(e, d.name);

            li.innerHTML = `
                <div class="attach-custom-checkbox">
                    ${isSelected ? '<i class="fa-solid fa-check font-size-75"></i>' : ''}
                </div>
                <span>${escapeHtml(d.name)}</span>
            `;
            list.appendChild(li);
        });

        // If search keyword is entered and exact match does not exist, provide "+ Add new drug" button
        if (search) {
            const exactExists = availableDrugs.some(d => d.name.toLowerCase() === search);
            if (!exactExists) {
                const addLi = document.createElement('li');
                addLi.className = 'attach-treatment-item text-primary';
                addLi.onclick = (e) => addNewDrugFromSearch(e, keyword.trim());
                addLi.innerHTML = `
                    <i class="fa-solid fa-plus me-2"></i>
                    <span>Add "<strong>${escapeHtml(keyword.trim())}</strong>" as new allergic drug</span>
                `;
                list.appendChild(addLi);
            }
        } else if (filtered.length === 0) {
            list.innerHTML = '<li class="p-3 text-center text-muted font-size-85">No drugs found</li>';
        }
    }

    function addNewDrugFromSearch(e, newName) {
        if (e) e.stopPropagation();
        if (!newName) return;

        // AJAX POST to drug_master/store.php
        const formData = new FormData();
        formData.append('form_action', 'create_drug');
        formData.append('drug_name', newName);
        formData.append('is_active', '1');

        fetch('<?php echo BASE_URL; ?>/drug-master/store.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success' || (data.message && data.message.includes('already exists'))) {
                    if (!availableDrugs.some(d => d.name.toLowerCase() === newName.toLowerCase())) {
                        availableDrugs.push({
                            id: Date.now(),
                            name: newName
                        });
                    }
                    tempSelectedDrugNames.add(newName);
                    selectedDrugNames.add(newName);
                    renderDrugTags();
                    const sInput = document.getElementById('drugAllergySearchInput');
                    if (sInput) sInput.value = '';
                    renderDrugAllergyList('');
                } else {
                    if (!availableDrugs.some(d => d.name.toLowerCase() === newName.toLowerCase())) {
                        availableDrugs.push({
                            id: Date.now(),
                            name: newName
                        });
                    }
                    tempSelectedDrugNames.add(newName);
                    selectedDrugNames.add(newName);
                    renderDrugTags();
                    const sInput = document.getElementById('drugAllergySearchInput');
                    if (sInput) sInput.value = '';
                    renderDrugAllergyList('');
                }
            })
            .catch(err => {
                console.error('Error adding drug:', err);
                if (!availableDrugs.some(d => d.name.toLowerCase() === newName.toLowerCase())) {
                    availableDrugs.push({
                        id: Date.now(),
                        name: newName
                    });
                }
                tempSelectedDrugNames.add(newName);
                selectedDrugNames.add(newName);
                renderDrugTags();
                renderDrugAllergyList('');
            });
    }

    function escapeHtml(str) {
        return (str || '').replace(/[&<>"']/g, function(m) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            } [m];
        });
    }

    // Real-time Unique check for WhatsApp Number and Personal Email
    function clearUniqueFeedback(type) {
        const map = {
            phone: ['phone_unique_feedback', 'patient_phone_input'],
            email: ['email_unique_feedback', 'patient_email_input'],
            patient_code: ['patient_code_unique_feedback', 'patient_code_input']
        };
        const ids = map[type];
        if (!ids) return;
        const feedbackEl = document.getElementById(ids[0]);
        const inputEl = document.getElementById(ids[1]);
        if (feedbackEl) {
            feedbackEl.classList.add('d-none');
            feedbackEl.innerText = '';
        }
        if (inputEl) inputEl.classList.remove('is-invalid');
    }

    function checkFieldUnique(type, value) {
        val = (value || '').trim();
        const feedbackMap = {
            phone: 'phone_unique_feedback',
            email: 'email_unique_feedback',
            patient_code: 'patient_code_unique_feedback'
        };
        const inputMap = {
            phone: 'patient_phone_input',
            email: 'patient_email_input',
            patient_code: 'patient_code_input'
        };
        const labelMap = {
            phone: 'WhatsApp Number',
            email: 'Personal Email',
            patient_code: 'Patient Code'
        };
        const feedbackEl = document.getElementById(feedbackMap[type]);
        const inputEl = document.getElementById(inputMap[type]);
        if (!feedbackEl) return;

        if (!val) {
            feedbackEl.classList.add('d-none');
            feedbackEl.innerText = '';
            if (inputEl) inputEl.classList.remove('is-invalid');
            return;
        }

        fetch(`<?php echo BASE_URL; ?>/patients/check-unique?type=${encodeURIComponent(type)}&value=${encodeURIComponent(val)}&exclude_id=<?php echo $id; ?>`)
            .then(res => res.json())
            .then(data => {
                if (data.exists) {
                    const label = labelMap[type] || type;
                    feedbackEl.innerHTML = `<i class="fa-solid fa-circle-exclamation me-1"></i> ${label} is already registered with <strong>${escapeHtml(data.patient_name)}</strong>! Please enter a unique one.`;
                    feedbackEl.classList.remove('d-none');
                    if (inputEl) inputEl.classList.add('is-invalid');
                } else {
                    feedbackEl.classList.add('d-none');
                    feedbackEl.innerText = '';
                    if (inputEl) inputEl.classList.remove('is-invalid');
                }
            })
            .catch(err => {
                console.error('Error checking uniqueness:', err);
            });
    }

    // Dynamic Form Submission Handler (Allows saving from any step)
    document.getElementById('multiStepPatientForm').addEventListener('submit', function(e) {
        // Validate required basic info before submitting
        const nameInput = document.querySelector('input[name="first_name"]');
        const patientCodeInput = document.getElementById('patient_code_input');
        const phoneInput = document.querySelector('input[name="phone"]');

        if (!nameInput || !nameInput.value.trim()) {
            e.preventDefault();
            alert('Please enter First / Full Name in BASIC INFO step before saving.');
            goToStep('basic');
            if (nameInput) nameInput.focus();
            return false;
        }

        if (!patientCodeInput || !patientCodeInput.value.trim()) {
            e.preventDefault();
            alert('Please enter Patient Code in BASIC INFO step before saving.');
            goToStep('basic');
            if (patientCodeInput) patientCodeInput.focus();
            return false;
        }

        if (patientCodeInput.value.trim().length > 10) {
            e.preventDefault();
            alert('Patient Code must not exceed 10 characters.');
            goToStep('basic');
            patientCodeInput.focus();
            return false;
        }

        const patientCodeInvalid = document.getElementById('patient_code_unique_feedback');
        if (patientCodeInvalid && !patientCodeInvalid.classList.contains('d-none')) {
            e.preventDefault();
            alert('Please resolve the uniqueness error on Patient Code before saving.');
            goToStep('basic');
            patientCodeInput.focus();
            return false;
        }

        // Check if there is an active validation error flagged
        const phoneInvalid = document.getElementById('phone_unique_feedback');
        const emailInvalid = document.getElementById('email_unique_feedback');
        if (phoneInvalid && !phoneInvalid.classList.contains('d-none')) {
            e.preventDefault();
            alert('Please resolve the uniqueness error on WhatsApp Number before saving.');
            goToStep('basic');
            return false;
        }

        // Serialize habits before submitting
        const habitRadio = document.querySelector('input[name="habit_general"]:checked');
        const habitType = habitRadio ? habitRadio.value : 'Unknown';
        let finalHabitsVal = habitType;
        if (habitType === 'Have Habits') {
            let habitsArr = [];
            document.querySelectorAll('[name^="habit_status_"]').forEach(sel => {
                const val = sel.value;
                const slug = sel.name.replace('habit_status_', '');
                const lvlInput = document.getElementById('habit_level_' + slug);
                const lvl = lvlInput ? lvlInput.value : '';
                if (val) {
                    habitsArr.push(slug.replace(/_/g, ' ') + ': ' + val + (lvl ? ' (' + lvl + ')' : ''));
                }
            });
            finalHabitsVal = habitsArr.length > 0 ? habitsArr.join('; ') : 'No Habits';
        }
        const habitsHidden = document.getElementById('habits_serialized_input');
        if (habitsHidden) {
            habitsHidden.value = finalHabitsVal;
        }
    });

    // Close dropdown on outside click
    document.addEventListener('click', function(e) {
        const panel = document.getElementById('drugAllergyDropdownPanel');
        const box = document.getElementById('drugAllergyTagsBox');
        if (panel && !panel.classList.contains('d-none')) {
            if (!panel.contains(e.target) && !box.contains(e.target)) {
                closeDrugAllergyDropdown();
            }
        }

        const dentalPanel = document.getElementById('dentalConditionsDropdownPanel');
        const dentalBox = document.getElementById('dentalConditionsTagsBox');
        if (dentalPanel && !dentalPanel.classList.contains('d-none')) {
            if (!dentalPanel.contains(e.target) && !dentalBox.contains(e.target)) {
                closeDentalConditionDropdown();
            }
        }

        const medPanel = document.getElementById('medicationDropdownPanel');
        const medBox = document.getElementById('medicationTagsBox');
        if (medPanel && !medPanel.classList.contains('d-none')) {
            if (!medPanel.contains(e.target) && !medBox.contains(e.target)) {
                closeMedicationDropdown();
            }
        }
    });

    // ==========================================
    // Multi-Select Dental Conditions with Search & Quick-Add
    // ==========================================
    const availableDentalConditions = <?php
                                        $dcArr = [];
                                        foreach ($allDentalConditions as $dc) {
                                            $dcArr[] = ['id' => $dc['id'], 'name' => $dc['name']];
                                        }
                                        echo json_encode($dcArr);
                                        ?>;
    const selectedDentalConditionNames = new Set();
    let tempSelectedDentalConditionNames = new Set();

    function toggleDentalConditionDropdown(e) {
        if (e) e.stopPropagation();
        const panel = document.getElementById('dentalConditionsDropdownPanel');
        if (!panel) return;

        if (panel.classList.contains('d-none')) {
            openDentalConditionDropdown();
        } else {
            closeDentalConditionDropdown();
        }
    }

    function openDentalConditionDropdown() {
        const panel = document.getElementById('dentalConditionsDropdownPanel');
        if (!panel) return;
        tempSelectedDentalConditionNames = new Set(selectedDentalConditionNames);
        panel.classList.remove('d-none');
        renderDentalConditionList(document.getElementById('dentalConditionSearchInput') ? document.getElementById('dentalConditionSearchInput').value : '');
        setTimeout(() => {
            const sInput = document.getElementById('dentalConditionSearchInput');
            if (sInput) sInput.focus();
        }, 50);
    }

    function closeDentalConditionDropdown() {
        const panel = document.getElementById('dentalConditionsDropdownPanel');
        if (panel) panel.classList.add('d-none');
        tempSelectedDentalConditionNames = new Set(selectedDentalConditionNames);
    }

    function applyDentalConditionSelection() {
        selectedDentalConditionNames.clear();
        tempSelectedDentalConditionNames.forEach(name => selectedDentalConditionNames.add(name));
        renderDentalConditionTags();
        closeDentalConditionDropdown();
    }

    function filterDentalConditions(keyword) {
        renderDentalConditionList(keyword);
    }

    function toggleDentalConditionSelection(e, name) {
        if (e) e.stopPropagation();
        if (tempSelectedDentalConditionNames.has(name)) {
            tempSelectedDentalConditionNames.delete(name);
        } else {
            tempSelectedDentalConditionNames.add(name);
        }
        renderDentalConditionList(document.getElementById('dentalConditionSearchInput') ? document.getElementById('dentalConditionSearchInput').value : '');
    }

    function removeDentalConditionTag(e, name) {
        if (e) e.stopPropagation();
        selectedDentalConditionNames.delete(name);
        tempSelectedDentalConditionNames.delete(name);
        renderDentalConditionTags();
        renderDentalConditionList(document.getElementById('dentalConditionSearchInput') ? document.getElementById('dentalConditionSearchInput').value : '');
    }

    function renderDentalConditionTags() {
        const tagsContainer = document.getElementById('dentalConditionsTagsList');
        const hiddenInput = document.getElementById('dental_conditions_input');
        if (!tagsContainer) return;
        tagsContainer.innerHTML = '';

        if (selectedDentalConditionNames.size === 0) {
            tagsContainer.innerHTML = '<span class="text-muted font-size-85">Select Dental Conditions</span>';
            if (hiddenInput) hiddenInput.value = '';
            return;
        }

        const namesList = Array.from(selectedDentalConditionNames);
        if (hiddenInput) {
            hiddenInput.value = namesList.join(', ');
        }

        namesList.forEach(name => {
            const tag = document.createElement('span');
            tag.className = 'attach-tag-item';
            tag.innerHTML = `
                <span>${escapeHtml(name)}</span>
                <i class="fa-solid fa-xmark attach-tag-close"></i>
            `;
            tag.querySelector('.attach-tag-close').onclick = (e) => removeDentalConditionTag(e, name);
            tagsContainer.appendChild(tag);
        });
    }

    function renderDentalConditionList(keyword = '') {
        const list = document.getElementById('dentalConditionList');
        if (!list) return;
        list.innerHTML = '';
        const search = (keyword || '').toLowerCase().trim();

        const filtered = availableDentalConditions.filter(d => d.name.toLowerCase().includes(search));

        filtered.forEach(d => {
            const isSelected = tempSelectedDentalConditionNames.has(d.name);
            const li = document.createElement('li');
            li.className = 'attach-treatment-item' + (isSelected ? ' selected' : '');
            li.onclick = (e) => toggleDentalConditionSelection(e, d.name);

            li.innerHTML = `
                <div class="attach-custom-checkbox">
                    ${isSelected ? '<i class="fa-solid fa-check font-size-75"></i>' : ''}
                </div>
                <span>${escapeHtml(d.name)}</span>
            `;
            list.appendChild(li);
        });

        // If search keyword is entered and exact match does not exist, provide "+ Add new condition" button
        if (search) {
            const exactExists = availableDentalConditions.some(d => d.name.toLowerCase() === search);
            if (!exactExists) {
                const addLi = document.createElement('li');
                addLi.className = 'attach-treatment-item text-primary';
                addLi.onclick = (e) => addNewDentalConditionFromSearch(e, keyword.trim());
                addLi.innerHTML = `
                    <i class="fa-solid fa-plus me-2"></i>
                    <span>Add "<strong>${escapeHtml(keyword.trim())}</strong>" as new condition</span>
                `;
                list.appendChild(addLi);
            }
        } else if (filtered.length === 0) {
            list.innerHTML = '<li class="p-3 text-center text-muted font-size-85">No dental conditions found</li>';
        }
    }

    function addNewDentalConditionFromSearch(e, newName) {
        if (e) e.stopPropagation();
        if (!newName) return;

        // AJAX POST to dental_conditions/store.php
        const formData = new FormData();
        formData.append('form_action', 'create_condition');
        formData.append('name', newName);

        fetch('<?php echo BASE_URL; ?>/dental-conditions/store.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success' || (data.message && data.message.includes('already exists'))) {
                    // Add to availableDentalConditions if not already there
                    if (!availableDentalConditions.some(d => d.name.toLowerCase() === newName.toLowerCase())) {
                        availableDentalConditions.push({
                            id: Date.now(),
                            name: newName
                        });
                    }
                    // Mark selected in temporary set
                    tempSelectedDentalConditionNames.add(newName);
                    selectedDentalConditionNames.add(newName);
                    renderDentalConditionTags();
                    const sInput = document.getElementById('dentalConditionSearchInput');
                    if (sInput) sInput.value = '';
                    renderDentalConditionList('');
                } else {
                    alert(data.message || 'Error adding dental condition.');
                }
            })
            .catch(err => {
                console.error('Error adding dental condition:', err);
                // Fallback: add to selection anyway
                tempSelectedDentalConditionNames.add(newName);
                selectedDentalConditionNames.add(newName);
                renderDentalConditionTags();
                renderDentalConditionList('');
            });
    }

    // ==========================================
    // Multi-Select Medications with Search & Quick-Add
    // ==========================================
    const availableMedications = <?php
                                    $medArr = [];
                                    foreach ($allMedicationsList as $m) {
                                        $medArr[] = ['id' => $m['id'], 'name' => $m['name']];
                                    }
                                    echo json_encode($medArr);
                                    ?>;
    const selectedMedicationNames = new Set();
    let tempSelectedMedicationNames = new Set();

    function toggleMedicationDropdown(e) {
        if (e) e.stopPropagation();
        const panel = document.getElementById('medicationDropdownPanel');
        if (!panel) return;

        if (panel.classList.contains('d-none')) {
            openMedicationDropdown();
        } else {
            closeMedicationDropdown();
        }
    }

    function openMedicationDropdown() {
        const panel = document.getElementById('medicationDropdownPanel');
        if (!panel) return;
        tempSelectedMedicationNames = new Set(selectedMedicationNames);
        panel.classList.remove('d-none');
        renderMedicationList(document.getElementById('medicationSearchInput') ? document.getElementById('medicationSearchInput').value : '');
        setTimeout(() => {
            const sInput = document.getElementById('medicationSearchInput');
            if (sInput) sInput.focus();
        }, 50);
    }

    function closeMedicationDropdown() {
        const panel = document.getElementById('medicationDropdownPanel');
        if (panel) panel.classList.add('d-none');
        tempSelectedMedicationNames = new Set(selectedMedicationNames);
    }

    function applyMedicationSelection() {
        selectedMedicationNames.clear();
        tempSelectedMedicationNames.forEach(name => selectedMedicationNames.add(name));
        renderMedicationTags();
        closeMedicationDropdown();
    }

    function filterMedications(keyword) {
        renderMedicationList(keyword);
    }

    function toggleMedicationSelection(e, name) {
        if (e) e.stopPropagation();
        if (tempSelectedMedicationNames.has(name)) {
            tempSelectedMedicationNames.delete(name);
        } else {
            tempSelectedMedicationNames.add(name);
        }
        renderMedicationList(document.getElementById('medicationSearchInput') ? document.getElementById('medicationSearchInput').value : '');
    }

    function removeMedicationTag(e, name) {
        if (e) e.stopPropagation();
        selectedMedicationNames.delete(name);
        tempSelectedMedicationNames.delete(name);
        renderMedicationTags();
        renderMedicationList(document.getElementById('medicationSearchInput') ? document.getElementById('medicationSearchInput').value : '');
    }

    function renderMedicationTags() {
        const tagsContainer = document.getElementById('medicationTagsList');
        const hiddenInput = document.getElementById('current_medications_input');
        if (!tagsContainer) return;
        tagsContainer.innerHTML = '';

        if (selectedMedicationNames.size === 0) {
            tagsContainer.innerHTML = '<span class="text-muted font-size-85">Select Current Medications</span>';
            if (hiddenInput) hiddenInput.value = '';
            return;
        }

        const namesList = Array.from(selectedMedicationNames);
        if (hiddenInput) {
            hiddenInput.value = namesList.join(', ');
        }

        namesList.forEach(name => {
            const tag = document.createElement('span');
            tag.className = 'attach-tag-item';
            tag.innerHTML = `
                <span>${escapeHtml(name)}</span>
                <i class="fa-solid fa-xmark attach-tag-close"></i>
            `;
            tag.querySelector('.attach-tag-close').onclick = (e) => removeMedicationTag(e, name);
            tagsContainer.appendChild(tag);
        });
    }

    function renderMedicationList(keyword = '') {
        const list = document.getElementById('medicationList');
        if (!list) return;
        list.innerHTML = '';
        const search = (keyword || '').toLowerCase().trim();

        const filtered = availableMedications.filter(m => m.name.toLowerCase().includes(search));

        filtered.forEach(m => {
            const isSelected = tempSelectedMedicationNames.has(m.name);
            const li = document.createElement('li');
            li.className = 'attach-treatment-item' + (isSelected ? ' selected' : '');
            li.onclick = (e) => toggleMedicationSelection(e, m.name);

            li.innerHTML = `
                <div class="attach-custom-checkbox">
                    ${isSelected ? '<i class="fa-solid fa-check font-size-75"></i>' : ''}
                </div>
                <span>${escapeHtml(m.name)}</span>
            `;
            list.appendChild(li);
        });

        // If search keyword is entered and exact match does not exist, provide "+ Add new medication" button
        if (search) {
            const exactExists = availableMedications.some(m => m.name.toLowerCase() === search);
            if (!exactExists) {
                const addLi = document.createElement('li');
                addLi.className = 'attach-treatment-item text-primary';
                addLi.onclick = (e) => addNewMedicationFromSearch(e, keyword.trim());
                addLi.innerHTML = `
                    <i class="fa-solid fa-plus me-2"></i>
                    <span>Add "<strong>${escapeHtml(keyword.trim())}</strong>" as new medication</span>
                `;
                list.appendChild(addLi);
            }
        } else if (filtered.length === 0) {
            list.innerHTML = '<li class="p-3 text-center text-muted font-size-85">No medications found</li>';
        }
    }

    function addNewMedicationFromSearch(e, newName) {
        if (e) e.stopPropagation();
        if (!newName) return;

        // AJAX POST to medications/store.php
        const formData = new FormData();
        formData.append('form_action', 'create_medication');
        formData.append('name', newName);

        fetch('<?php echo BASE_URL; ?>/medications/store.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success' || (data.message && data.message.includes('already exists'))) {
                    // Add to availableMedications if not already there
                    if (!availableMedications.some(m => m.name.toLowerCase() === newName.toLowerCase())) {
                        availableMedications.push({
                            id: Date.now(),
                            name: newName
                        });
                    }
                    // Mark selected in temporary and confirmed set
                    tempSelectedMedicationNames.add(newName);
                    selectedMedicationNames.add(newName);
                    renderMedicationTags();
                    const sInput = document.getElementById('medicationSearchInput');
                    if (sInput) sInput.value = '';
                    renderMedicationList('');
                } else {
                    alert(data.message || 'Error adding medication.');
                }
            })
            .catch(err => {
                console.error('Error adding medication:', err);
                tempSelectedMedicationNames.add(newName);
                selectedMedicationNames.add(newName);
                renderMedicationTags();
                renderMedicationList('');
            });
    }

    // ==========================================
    // PREFILL EXISTING PATIENT DATA ON LOAD
    // ==========================================
    document.addEventListener('DOMContentLoaded', function() {
        // 1. Prefill Source Type & Container
        const currentSourceType = <?php echo json_encode($patient['source_type'] ?? ''); ?>;
        const currentSourceName = <?php echo json_encode($patient['source_name'] ?? ''); ?>;
        if (currentSourceType) {
            handleSourceTypeChange(currentSourceType);
            const defSel = document.getElementById('source_name_default');
            const ptSel = document.getElementById('source_name_patient');
            const docSel = document.getElementById('source_name_doctor');
            const txtInp = document.getElementById('source_name_text');

            if (currentSourceType === 'Ref by Patient' && ptSel) {
                ptSel.value = currentSourceName;
            } else if (currentSourceType === 'Ref by Internal Drs/Staff' && docSel) {
                docSel.value = currentSourceName;
            } else if (currentSourceType === 'Ref by External Drs/Other' && txtInp) {
                // If value doesn't match an option directly, search by prefix/lowercase or create option
                let matched = false;
                for (let opt of txtInp.options) {
                    if (opt.value === currentSourceName || opt.value.toLowerCase().startsWith(currentSourceName.toLowerCase())) {
                        txtInp.value = opt.value;
                        matched = true;
                        break;
                    }
                }
                if (!matched && currentSourceName) {
                    const newOpt = document.createElement('option');
                    newOpt.value = currentSourceName;
                    newOpt.innerText = currentSourceName;
                    newOpt.selected = true;
                    txtInp.appendChild(newOpt);
                }
            } else if (defSel) {
                defSel.value = currentSourceName;
            }
        }

        // 2. Highlight Condition Pills for Medical Conditions
        const medInput = document.getElementById('medical_conditions_input');
        if (medInput && medInput.value) {
            const medVals = medInput.value.split(',').map(s => s.trim().toLowerCase()).filter(Boolean);
            document.querySelectorAll('#medical_pill_box .condition-pill:not(.condition-pill-add)').forEach(pill => {
                if (medVals.includes(pill.innerText.trim().toLowerCase())) {
                    pill.classList.add('active');
                }
            });
        }

        // 3. Prefill Dental Conditions Multi-Select
        const savedDentalStr = <?php echo json_encode($patient['dental_conditions'] ?? ''); ?>;
        if (savedDentalStr) {
            savedDentalStr.split(',').map(s => s.trim()).filter(Boolean).forEach(cond => {
                selectedDentalConditionNames.add(cond);
            });
            renderDentalConditionTags();
        }

        // 3.1 Prefill Current Medications Multi-Select
        const savedMedStr = <?php echo json_encode($patient['current_medications'] ?? ''); ?>;
        if (savedMedStr) {
            savedMedStr.split(',').map(s => s.trim()).filter(Boolean).forEach(med => {
                selectedMedicationNames.add(med);
            });
            renderMedicationTags();
        }

        // 4. Prefill Drug Allergies Multi-Select
        const savedDrugsStr = <?php echo json_encode($patient['drug_allergies'] ?? ''); ?>;
        if (savedDrugsStr) {
            savedDrugsStr.split(',').map(s => s.trim()).filter(Boolean).forEach(drug => {
                selectedDrugNames.add(drug);
            });
            renderDrugTags();
        }

        // 5. Prefill Habits Matrix
        const habitsStr = <?php echo json_encode($patient['habits'] ?? ''); ?>;
        if (habitsStr) {
            if (habitsStr.trim() === 'No Habits') {
                const r = document.querySelector('input[name="habit_general"][value="No Habits"]');
                if (r) {
                    r.checked = true;
                    toggleHabitsMatrix(r);
                }
            } else if (habitsStr.trim() === 'Unknown') {
                const r = document.querySelector('input[name="habit_general"][value="Unknown"]');
                if (r) {
                    r.checked = true;
                    toggleHabitsMatrix(r);
                }
            } else {
                const r = document.querySelector('input[name="habit_general"][value="Have Habits"]');
                if (r) {
                    r.checked = true;
                    toggleHabitsMatrix(r);
                }

                // Parse individual habits format: "aerated drinks: Active (High); alcohol: Inactive"
                const parts = habitsStr.split(';').map(s => s.trim()).filter(Boolean);
                parts.forEach(part => {
                    const colonIdx = part.indexOf(':');
                    if (colonIdx !== -1) {
                        const habitName = part.substring(0, colonIdx).trim().toLowerCase();
                        const slug = habitName.replace(/[^a-z0-9]/g, '_');
                        const rest = part.substring(colonIdx + 1).trim();

                        let status = rest;
                        let level = '';
                        if (rest.includes('(') && rest.includes(')')) {
                            status = rest.substring(0, rest.indexOf('(')).trim();
                            level = rest.substring(rest.indexOf('(') + 1, rest.indexOf(')')).trim();
                        }

                        const statusSelect = document.querySelector(`select[name="habit_status_${slug}"]`);
                        const levelGroup = document.getElementById(`habit_levels_${slug}`);
                        const hiddenInput = document.getElementById(`habit_level_${slug}`);

                        if (statusSelect && status) {
                            for (let opt of statusSelect.options) {
                                if (opt.value.toLowerCase() === status.toLowerCase()) {
                                    statusSelect.value = opt.value;
                                    break;
                                }
                            }

                            if (levelGroup && statusSelect.value !== '') {
                                levelGroup.classList.remove('disabled');
                                levelGroup.querySelectorAll('.habit-level-btn').forEach(btn => {
                                    btn.classList.remove('active');
                                    if (level && btn.getAttribute('data-level').toLowerCase() === level.toLowerCase()) {
                                        btn.classList.add('active');
                                        if (hiddenInput) hiddenInput.value = btn.getAttribute('data-level');
                                    }
                                });
                            }
                        }
                    }
                });
            }
        }
    });
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('input[name="first_name"], input[name="surname"], input[name="middle_name"]').forEach(function(input) {
        input.addEventListener('input', function() {
            const val = this.value;
            if (val.length > 0 && val.charAt(0) !== val.charAt(0).toUpperCase()) {
                const start = this.selectionStart;
                const end = this.selectionEnd;
                this.value = val.charAt(0).toUpperCase() + val.slice(1);
                if (start !== null && end !== null) {
                    this.setSelectionRange(start, end);
                }
            }
        });
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>