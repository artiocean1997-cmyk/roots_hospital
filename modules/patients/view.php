<?php
// C:\xampp\htdocs\roots_hospital\modules\patients\view.php
require_once __DIR__ . '/../../config/db.php';
check_auth();

$id = intval($_GET['id'] ?? 0);
$res = mysqli_query($conn, "SELECT * FROM patients WHERE id = $id LIMIT 1");
if (!$res || mysqli_num_rows($res) === 0) {
    set_flash('danger', "Patient not found.");
    header("Location: " . BASE_URL . "/patients");
    exit();
}
$patient = mysqli_fetch_assoc($res);
if (!has_permission('patient', 'view')) {
    set_flash('danger', 'You do not have permission to view this patient.');
    header("Location: " . BASE_URL . "/patients");
    exit();
}

// Fetch Group discount & Rate Card value for Relationship display
$patientGroupName = trim($patient['patient_group'] ?? '');
$patientGroupDiscount = null;
if ($patientGroupName !== '') {
    $pgEsc = mysqli_real_escape_string($conn, $patientGroupName);
    $pgRes = mysqli_query($conn, "SELECT discount FROM patient_groups WHERE LOWER(group_name) = LOWER('$pgEsc') LIMIT 1");
    if ($pgRes && $pgRow = mysqli_fetch_assoc($pgRes)) {
        $patientGroupDiscount = floatval($pgRow['discount']);
    }
}

$patientRatecardName = trim($patient['price_list'] ?? '');
$patientRatecardValue = null;
if ($patientRatecardName !== '') {
    $rcEsc = mysqli_real_escape_string($conn, $patientRatecardName);
    $rcRes = mysqli_query($conn, "SELECT value FROM rate_cards WHERE LOWER(name) = LOWER('$rcEsc') LIMIT 1");
    if ($rcRes && $rcRow = mysqli_fetch_assoc($rcRes)) {
        $patientRatecardValue = floatval($rcRow['value']);
    }
}
$patientGroupDiscountPercent = min(100, max(0, floatval($patientGroupDiscount ?? 0)));
$patientRatecardDiscountPercent = min(100, max(0, floatval($patientRatecardValue ?? 0)));
$billDefaultDiscountPercent = min(100, $patientGroupDiscountPercent + $patientRatecardDiscountPercent);

$formatDiscountBadge = function ($val) {
    if ($val === null) return '';
    $clean = rtrim(rtrim(number_format((float)$val, 2, '.', ''), '0'), '.');
    return ' (' . $clean . '%)';
};

// Get clinic settings
$clinicSettingRes = mysqli_query($conn, "SELECT clinic_name, center_name, phone, currency_symbol, tax_percent FROM clinic_settings LIMIT 1");
$clinicSetting = $clinicSettingRes ? mysqli_fetch_assoc($clinicSettingRes) : null;
$clinicTitle = !empty($clinicSetting['clinic_name']) ? $clinicSetting['clinic_name'] : 'Roots dental clinic';
$clinicPhone = trim($clinicSetting['phone'] ?? '');
$defaultCenterName = !empty($clinicSetting['center_name']) ? $clinicSetting['center_name'] : $clinicTitle;
$clinicTaxPercent = floatval($clinicSetting['tax_percent'] ?? 0);

// Handle Medical Info AJAX update from Popup Modal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_medical_info') {
    $medHistory = clean_input($conn, $_POST['medical_conditions'] ?? '');
    $dentalConditions = clean_input($conn, $_POST['dental_conditions'] ?? '');
    $currentMedications = clean_input($conn, $_POST['current_medications'] ?? '');
    $customAllergies = clean_input($conn, $_POST['allergies'] ?? '');
    $drugAllergies = clean_input($conn, $_POST['drug_allergies'] ?? '');
    $habits = clean_input($conn, $_POST['habits'] ?? '');

    // Handle Detailed Structured Allergies (Since, Type, Allergen, Reaction, Severity, Notes)
    $detailedAllergiesList = [];
    if (isset($_POST['detailed_allergies']) && is_array($_POST['detailed_allergies'])) {
        mysqli_query($conn, "DELETE FROM patient_allergies WHERE patient_id = $id");
        foreach ($_POST['detailed_allergies'] as $da) {
            $sinceDate = !empty($da['since_date']) ? "'" . clean_input($conn, $da['since_date']) . "'" : "NULL";
            $allType = clean_input($conn, $da['allergy_type'] ?? 'Environmental Allergy');
            $allergenName = clean_input($conn, $da['allergen'] ?? '');
            $reaction = clean_input($conn, $da['reaction'] ?? '');
            $severity = clean_input($conn, $da['severity'] ?? '');
            $notes = clean_input($conn, $da['notes'] ?? '');

            if (!empty($allergenName)) {
                mysqli_query($conn, "INSERT INTO patient_allergies (patient_id, since_date, allergy_type, allergen, reaction, severity, notes) VALUES ($id, $sinceDate, '$allType', '$allergenName', '$reaction', '$severity', '$notes')");
                $detailedAllergiesList[] = $allergenName;
            }
        }
    }

    $updSql = "UPDATE patients SET 
                medical_history = '$medHistory', 
                dental_conditions = '$dentalConditions', 
                current_medications = '$currentMedications', 
                allergies = '$customAllergies', 
                drug_allergies = '$drugAllergies', 
                habits = '$habits' 
               WHERE id = $id";

    if (mysqli_query($conn, $updSql)) {
        echo json_encode(['status' => 'success', 'message' => 'Medical Information updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Contact AJAX update from Popup Modal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_contact_info') {
    $addr1 = clean_input($conn, $_POST['address_line1'] ?? '');
    $addr2 = clean_input($conn, $_POST['address_line2'] ?? '');
    $locality = clean_input($conn, $_POST['locality'] ?? '');
    $city = clean_input($conn, $_POST['city'] ?? 'Rajkot');
    $pincode = clean_input($conn, $_POST['pincode'] ?? '');
    $state = clean_input($conn, $_POST['state'] ?? 'Gujarat');
    $country = clean_input($conn, $_POST['country'] ?? 'India');
    $areaCode = clean_input($conn, $_POST['area_code'] ?? '');
    $landline = clean_input($conn, $_POST['landline_number'] ?? '');
    $emergencyName = clean_input($conn, $_POST['emergency_contact_name'] ?? '');
    $emergencyContact = clean_input($conn, $_POST['emergency_contact'] ?? '');
    $spouseName = clean_input($conn, $_POST['spouse_name'] ?? '');
    $spousePhone = clean_input($conn, $_POST['spouse_phone'] ?? '');

    $updContactSql = "UPDATE patients SET 
                        address = '$addr1', 
                        address_line2 = '$addr2', 
                        locality = '$locality', 
                        city = '$city', 
                        pincode = '$pincode', 
                        state = '$state', 
                        country = '$country', 
                        area_code = '$areaCode', 
                        landline_number = '$landline', 
                        emergency_contact = '$emergencyContact', 
                        spouse_name = '$spouseName', 
                        spouse_phone = '$spousePhone' 
                      WHERE id = $id";

    if (mysqli_query($conn, $updContactSql)) {
        echo json_encode(['status' => 'success', 'message' => 'Contact Information updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

$setTreatmentPlanItemCompleted = function ($conn, $patientId, $srcVisitId, $srcPlanIdx, $srcItemIdx, $completedFlag) {
    $srcVisitId = intval($srcVisitId);
    $srcPlanIdx = intval($srcPlanIdx);
    $srcItemIdx = intval($srcItemIdx);
    if ($srcVisitId <= 0 || $srcItemIdx < 0) return;
    $vRes = mysqli_query($conn, "SELECT treatment_plan FROM patient_visits WHERE id = $srcVisitId AND patient_id = $patientId LIMIT 1");
    if (!$vRes || !($vRow = mysqli_fetch_assoc($vRes))) return;
    $rawPlans = json_decode($vRow['treatment_plan'] ?? '[]', true);
    if (!is_array($rawPlans)) return;
    $updated = false;
    if ($srcPlanIdx >= 0 && isset($rawPlans[$srcPlanIdx]['items'][$srcItemIdx])) {
        $rawPlans[$srcPlanIdx]['items'][$srcItemIdx]['is_completed'] = $completedFlag ? 1 : 0;
        $updated = true;
    } elseif (isset($rawPlans[$srcItemIdx])) {
        $rawPlans[$srcItemIdx]['is_completed'] = $completedFlag ? 1 : 0;
        $updated = true;
    }
    if ($updated) {
        $newEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawPlans)));
        mysqli_query($conn, "UPDATE patient_visits SET treatment_plan = '$newEsc' WHERE id = $srcVisitId AND patient_id = $patientId");
    }
};

// Handle Patient Visit AJAX save from Visits Tab
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_patient_visit') {
    header('Content-Type: application/json');
    $visitDate = clean_input($conn, $_POST['visit_date'] ?? date('Y-m-d'));
    $visitDoctorId = intval($_POST['doctor_id'] ?? 0);
    $rawAptVal = $_POST['appointment_id'] ?? '';
    $visitAptId = is_numeric($rawAptVal) && intval($rawAptVal) > 0 ? intval($rawAptVal) : null;
    $clinicalNoteType = clean_input($conn, $_POST['clinical_note_type'] ?? '');
    $clinicalNote = clean_input($conn, $_POST['clinical_note'] ?? '');
    $clinicalDetailsJson = mysqli_real_escape_string($conn, $_POST['clinical_details_json'] ?? '[]');
    $treatmentPlanJson = mysqli_real_escape_string($conn, $_POST['treatment_plan_json'] ?? '[]');
    $treatmentDoneJson = mysqli_real_escape_string($conn, $_POST['treatment_done_json'] ?? '[]');
    $packageId = intval($_POST['package_id'] ?? 0);
    $packageName = clean_input($conn, $_POST['package_name'] ?? '');
    $packageCharges = floatval($_POST['package_charges'] ?? 0);
    $packageDetailsJson = mysqli_real_escape_string($conn, $_POST['package_details_json'] ?? '[]');
    $prescriptionsJson = mysqli_real_escape_string($conn, $_POST['prescriptions_json'] ?? '[]');
    $instructionId = intval($_POST['instruction_id'] ?? 0);
    $instructionText = mysqli_real_escape_string($conn, trim($_POST['instruction_text'] ?? ''));

    if (empty($visitDate) || $visitDoctorId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Visit Date and Doctor are required.']);
        exit();
    }

    $aptSql = $visitAptId !== null ? $visitAptId : "NULL";
    $pkgIdSql = $packageId > 0 ? $packageId : "NULL";
    $instIdSql = $instructionId > 0 ? $instructionId : "NULL";

    $insVisitSql = "INSERT INTO patient_visits (
                        patient_id, doctor_id, appointment_id, visit_date,
                        clinical_note_type, clinical_note, clinical_details, treatment_plan, treatment_done,
                        package_id, package_name, package_charges, package_details, prescriptions,
                        instruction_id, instruction_text
                    ) VALUES (
                        $id, $visitDoctorId, $aptSql, '$visitDate',
                        '$clinicalNoteType', '$clinicalNote', '$clinicalDetailsJson', '$treatmentPlanJson', '$treatmentDoneJson',
                        $pkgIdSql, '$packageName', $packageCharges, '$packageDetailsJson', '$prescriptionsJson',
                        $instIdSql, '$instructionText'
                    )";

    if (mysqli_query($conn, $insVisitSql)) {
        $savedDonesArr = json_decode($_POST['treatment_done_json'] ?? '[]', true);
        if (is_array($savedDonesArr)) {
            foreach ($savedDonesArr as $sdItem) {
                if (!empty($sdItem['source_tp_visit_id']) && isset($sdItem['source_tp_item_index'])) {
                    $setTreatmentPlanItemCompleted(
                        $conn,
                        $id,
                        intval($sdItem['source_tp_visit_id']),
                        intval($sdItem['source_tp_plan_index'] ?? -1),
                        intval($sdItem['source_tp_item_index']),
                        true
                    );
                }
            }
        }
        echo json_encode(['status' => 'success', 'message' => 'Visit saved successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Delete Patient Visit / Entry AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_patient_visit') {
    header('Content-Type: application/json');
    $visitId = intval($_POST['visit_id'] ?? 0);
    $entryType = clean_input($conn, $_POST['entry_type'] ?? 'clinical_note');
    $entryIndex = isset($_POST['entry_index']) && $_POST['entry_index'] !== '' ? intval($_POST['entry_index']) : -1;
    $planIndex = isset($_POST['plan_index']) && $_POST['plan_index'] !== '' ? intval($_POST['plan_index']) : -1;
    if ($visitId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid visit ID.']);
        exit();
    }

    if ($entryType === 'treatment_plan' && $entryIndex >= 0) {
        $vRes = mysqli_query($conn, "SELECT * FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
        if ($vRes && $vRow = mysqli_fetch_assoc($vRes)) {
            $rawPlans = json_decode($vRow['treatment_plan'] ?? '[]', true);
            if (!is_array($rawPlans)) $rawPlans = [];
            $deleted = false;

            if ($planIndex >= 0 && isset($rawPlans[$planIndex]['items']) && is_array($rawPlans[$planIndex]['items']) && isset($rawPlans[$planIndex]['items'][$entryIndex])) {
                array_splice($rawPlans[$planIndex]['items'], $entryIndex, 1);
                if (empty($rawPlans[$planIndex]['items'])) {
                    array_splice($rawPlans, $planIndex, 1);
                }
                $deleted = true;
            } elseif (isset($rawPlans[$entryIndex])) {
                array_splice($rawPlans, $entryIndex, 1);
                $deleted = true;
            }

            if ($deleted) {
                $hasClinical = !empty(json_decode($vRow['clinical_details'] ?? '[]', true)) || !empty($vRow['clinical_note']);
                $hasDones = !empty(json_decode($vRow['treatment_done'] ?? '[]', true));
                $hasPackages = !empty(json_decode($vRow['package_details'] ?? '[]', true)) || !empty($vRow['package_name']);
                $hasRxs = !empty(json_decode($vRow['prescriptions'] ?? '[]', true));
                $hasOther = $hasPackages || !empty($vRow['instruction_text']) || $hasClinical || $hasDones || $hasRxs;

                if (empty($rawPlans) && !$hasOther) {
                    mysqli_query($conn, "DELETE FROM patient_visits WHERE id = $visitId AND patient_id = $id");
                } else {
                    $newPlanJson = mysqli_real_escape_string($conn, json_encode(array_values($rawPlans)));
                    mysqli_query($conn, "UPDATE patient_visits SET treatment_plan = '$newPlanJson' WHERE id = $visitId AND patient_id = $id");
                }
                echo json_encode(['status' => 'success', 'message' => 'Treatment Plan item removed successfully!']);
                exit();
            }
        }
    }

    if ($entryType === 'treatment_done' && $entryIndex >= 0) {
        $vRes = mysqli_query($conn, "SELECT * FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
        if ($vRes && $vRow = mysqli_fetch_assoc($vRes)) {
            $rawDones = json_decode($vRow['treatment_done'] ?? '[]', true);
            if (is_array($rawDones) && isset($rawDones[$entryIndex])) {
                $removedDoneItem = $rawDones[$entryIndex];
                array_splice($rawDones, $entryIndex, 1);
                if (!empty($removedDoneItem['source_tp_visit_id']) && isset($removedDoneItem['source_tp_item_index'])) {
                    $setTreatmentPlanItemCompleted(
                        $conn,
                        $id,
                        intval($removedDoneItem['source_tp_visit_id']),
                        intval($removedDoneItem['source_tp_plan_index'] ?? -1),
                        intval($removedDoneItem['source_tp_item_index']),
                        false
                    );
                }
                $hasClinical = !empty(json_decode($vRow['clinical_details'] ?? '[]', true)) || !empty($vRow['clinical_note']);
                $hasPlans = !empty(json_decode($vRow['treatment_plan'] ?? '[]', true));
                $hasPackages = !empty(json_decode($vRow['package_details'] ?? '[]', true)) || !empty($vRow['package_name']);
                $hasRxs = !empty(json_decode($vRow['prescriptions'] ?? '[]', true));
                $hasOther = $hasPackages || !empty($vRow['instruction_text']) || $hasClinical || $hasPlans || $hasRxs;

                if (empty($rawDones) && !$hasOther) {
                    mysqli_query($conn, "DELETE FROM patient_visits WHERE id = $visitId AND patient_id = $id");
                } else {
                    $newDoneJson = mysqli_real_escape_string($conn, json_encode(array_values($rawDones)));
                    mysqli_query($conn, "UPDATE patient_visits SET treatment_done = '$newDoneJson' WHERE id = $visitId AND patient_id = $id");
                }
                echo json_encode(['status' => 'success', 'message' => 'Treatment Done item removed successfully!']);
                exit();
            }
        }
    }

    if ($entryType === 'clinical_note' && $entryIndex >= 0) {
        $vRes = mysqli_query($conn, "SELECT * FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
        if ($vRes && $vRow = mysqli_fetch_assoc($vRes)) {
            $rawDetails = json_decode($vRow['clinical_details'] ?? '[]', true);
            if (is_array($rawDetails) && isset($rawDetails['teeth'])) {
                $rawDetails = [$rawDetails];
            }
            if (is_array($rawDetails) && isset($rawDetails[$entryIndex])) {
                array_splice($rawDetails, $entryIndex, 1);
                $hasPlans = !empty(json_decode($vRow['treatment_plan'] ?? '[]', true));
                $hasDones = !empty(json_decode($vRow['treatment_done'] ?? '[]', true));
                $hasPackages = !empty(json_decode($vRow['package_details'] ?? '[]', true)) || !empty($vRow['package_name']);
                $hasRxs = !empty(json_decode($vRow['prescriptions'] ?? '[]', true));
                $hasOther = $hasPackages || !empty($vRow['instruction_text']) || $hasPlans || $hasDones || $hasRxs;

                if (empty($rawDetails) && !$hasOther) {
                    mysqli_query($conn, "DELETE FROM patient_visits WHERE id = $visitId AND patient_id = $id");
                } else {
                    $newDetailsJson = mysqli_real_escape_string($conn, json_encode(array_values($rawDetails)));
                    mysqli_query($conn, "UPDATE patient_visits SET clinical_details = '$newDetailsJson', clinical_note = '' WHERE id = $visitId AND patient_id = $id");
                }
                echo json_encode(['status' => 'success', 'message' => 'Clinical Note removed successfully!']);
                exit();
            }
        }
    }

    if (in_array($entryType, ['treatment_package', 'treatment_package_item'], true)) {
        $vRes = mysqli_query($conn, "SELECT * FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
        if ($vRes && $vRow = mysqli_fetch_assoc($vRes)) {
            $rawPkgs = json_decode($vRow['package_details'] ?? '[]', true);
            if (!is_array($rawPkgs)) $rawPkgs = [];
            $modifiedPkg = false;
            $pkgMsg = 'Package removed successfully!';

            if ($entryType === 'treatment_package') {
                if ($entryIndex >= 0 && isset($rawPkgs[$entryIndex])) {
                    array_splice($rawPkgs, $entryIndex, 1);
                    $modifiedPkg = true;
                } elseif ($entryIndex < 0 && !empty($vRow['package_name'])) {
                    $rawPkgs = [];
                    $modifiedPkg = true;
                }
            } elseif ($planIndex >= 0 && $entryIndex >= 0 && isset($rawPkgs[$planIndex]['items'][$entryIndex])) {
                array_splice($rawPkgs[$planIndex]['items'], $entryIndex, 1);
                if (empty($rawPkgs[$planIndex]['items'])) {
                    array_splice($rawPkgs, $planIndex, 1);
                } else {
                    $rawPkgs[$planIndex]['items'] = array_values($rawPkgs[$planIndex]['items']);
                    $sumP = 0.0;
                    foreach ($rawPkgs[$planIndex]['items'] as $remIt) {
                        $sumP += floatval($remIt['price'] ?? 0);
                    }
                    $rawPkgs[$planIndex]['total_price'] = round($sumP, 2);
                    $netP = floatval($rawPkgs[$planIndex]['net_amount'] ?? 0);
                    $rawPkgs[$planIndex]['discount'] = round(max(0, $sumP - $netP), 2);
                }
                $modifiedPkg = true;
                $pkgMsg = 'Package treatment item removed successfully!';
            }

            if ($modifiedPkg) {
                $rawPkgs = array_values($rawPkgs);
                $hasClinical = !empty(json_decode($vRow['clinical_details'] ?? '[]', true)) || !empty($vRow['clinical_note']);
                $hasPlans = !empty(json_decode($vRow['treatment_plan'] ?? '[]', true));
                $hasDones = !empty(json_decode($vRow['treatment_done'] ?? '[]', true));
                $hasRxs = !empty(json_decode($vRow['prescriptions'] ?? '[]', true));
                $hasOther = !empty($vRow['instruction_text']) || $hasClinical || $hasPlans || $hasDones || $hasRxs;

                if (empty($rawPkgs) && !$hasOther) {
                    mysqli_query($conn, "DELETE FROM patient_visits WHERE id = $visitId AND patient_id = $id");
                } else {
                    $firstId = !empty($rawPkgs) ? intval($rawPkgs[0]['package_id'] ?? 0) : 0;
                    $firstIdSql = $firstId > 0 ? $firstId : "NULL";
                    $pkgNames = [];
                    $totalNetPkg = 0.0;
                    foreach ($rawPkgs as $pkBlk) {
                        if (!empty($pkBlk['package_name'])) $pkgNames[] = $pkBlk['package_name'];
                        $totalNetPkg += floatval($pkBlk['net_amount'] ?? 0);
                    }
                    $newNameEsc = mysqli_real_escape_string($conn, implode(', ', $pkgNames));
                    $newDetEsc = mysqli_real_escape_string($conn, json_encode($rawPkgs));
                    mysqli_query($conn, "UPDATE patient_visits SET package_id = $firstIdSql, package_name = '$newNameEsc', package_charges = $totalNetPkg, package_details = '$newDetEsc' WHERE id = $visitId AND patient_id = $id");
                }
                echo json_encode(['status' => 'success', 'message' => $pkgMsg]);
                exit();
            }
        }
    }

    if ($entryType === 'prescription' && $entryIndex >= 0) {
        $vRes = mysqli_query($conn, "SELECT * FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
        if ($vRes && $vRow = mysqli_fetch_assoc($vRes)) {
            $rawRxs = json_decode($vRow['prescriptions'] ?? '[]', true);
            if (is_array($rawRxs) && isset($rawRxs[$entryIndex])) {
                array_splice($rawRxs, $entryIndex, 1);
                $hasClinical = !empty(json_decode($vRow['clinical_details'] ?? '[]', true)) || !empty($vRow['clinical_note']);
                $hasPlans = !empty(json_decode($vRow['treatment_plan'] ?? '[]', true));
                $hasDones = !empty(json_decode($vRow['treatment_done'] ?? '[]', true));
                $hasPackages = !empty(json_decode($vRow['package_details'] ?? '[]', true)) || !empty($vRow['package_name']);
                $hasOther = $hasClinical || $hasPlans || $hasDones || $hasPackages || !empty($vRow['instruction_text']);

                if (empty($rawRxs) && !$hasOther) {
                    mysqli_query($conn, "DELETE FROM patient_visits WHERE id = $visitId AND patient_id = $id");
                } else {
                    $newRxsEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawRxs)));
                    mysqli_query($conn, "UPDATE patient_visits SET prescriptions = '$newRxsEsc' WHERE id = $visitId AND patient_id = $id");
                }
                echo json_encode(['status' => 'success', 'message' => 'Prescription removed successfully!']);
                exit();
            }
        }
    }

    if ($entryType === 'instruction') {
        $vRes = mysqli_query($conn, "SELECT * FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
        if ($vRes && $vRow = mysqli_fetch_assoc($vRes)) {
            $rawInsts = json_decode($vRow['instruction_text'] ?? '', true);
            $modifiedInst = false;
            $newInstJson = '';

            if (is_array($rawInsts) && $entryIndex >= 0 && isset($rawInsts[$entryIndex])) {
                array_splice($rawInsts, $entryIndex, 1);
                $rawInsts = array_values($rawInsts);
                $newInstJson = !empty($rawInsts) ? json_encode($rawInsts) : '';
                $modifiedInst = true;
            } elseif ($entryIndex < 0 && trim($vRow['instruction_text'] ?? '') !== '') {
                $newInstJson = '';
                $modifiedInst = true;
            }

            if ($modifiedInst) {
                $hasClinical = !empty(json_decode($vRow['clinical_details'] ?? '[]', true)) || !empty($vRow['clinical_note']);
                $hasPlans = !empty(json_decode($vRow['treatment_plan'] ?? '[]', true));
                $hasDones = !empty(json_decode($vRow['treatment_done'] ?? '[]', true));
                $hasPackages = !empty(json_decode($vRow['package_details'] ?? '[]', true)) || !empty($vRow['package_name']);
                $hasRxs = !empty(json_decode($vRow['prescriptions'] ?? '[]', true));
                $hasOther = $hasClinical || $hasPlans || $hasDones || $hasPackages || $hasRxs;

                if ($newInstJson === '' && !$hasOther) {
                    mysqli_query($conn, "DELETE FROM patient_visits WHERE id = $visitId AND patient_id = $id");
                } else {
                    $firstInstId = (!empty($rawInsts) && !empty($rawInsts[0]['instruction_id'])) ? intval($rawInsts[0]['instruction_id']) : 0;
                    $firstInstSql = $firstInstId > 0 ? $firstInstId : "NULL";
                    $newInstEsc = mysqli_real_escape_string($conn, $newInstJson);
                    mysqli_query($conn, "UPDATE patient_visits SET instruction_id = $firstInstSql, instruction_text = '$newInstEsc' WHERE id = $visitId AND patient_id = $id");
                }
                echo json_encode(['status' => 'success', 'message' => 'Instruction removed successfully!']);
                exit();
            }
        }
    }

    if (mysqli_query($conn, "DELETE FROM patient_visits WHERE id = $visitId AND patient_id = $id")) {
        echo json_encode(['status' => 'success', 'message' => 'Visit deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Update Patient Clinical Note Entry AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_patient_clinical_note') {
    header('Content-Type: application/json');
    $visitId = intval($_POST['visit_id'] ?? 0);
    $entryIndex = intval($_POST['entry_index'] ?? -1);
    $visitDate = clean_input($conn, $_POST['visit_date'] ?? '');
    $entryJsonRaw = $_POST['entry_json'] ?? '';
    $updatedEntry = json_decode($entryJsonRaw, true);

    if ($visitId <= 0 || $entryIndex < 0 || empty($visitDate) || !is_array($updatedEntry)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid clinical note data or date.']);
        exit();
    }

    $vRes = mysqli_query($conn, "SELECT * FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
    if (!$vRes || mysqli_num_rows($vRes) === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Visit record not found.']);
        exit();
    }
    $vRow = mysqli_fetch_assoc($vRes);
    $rawDetails = json_decode($vRow['clinical_details'] ?? '[]', true);
    if (!is_array($rawDetails)) {
        $rawDetails = [];
    } elseif (!empty($rawDetails) && isset($rawDetails['teeth'])) {
        $rawDetails = [$rawDetails];
    }

    if (empty($rawDetails) && !empty($vRow['clinical_note'])) {
        $rawDetails[] = [
            'doctor_id' => $vRow['doctor_id'],
            'teeth' => '',
            'surface' => '',
            'pain_on_palpation' => '',
            'top' => '',
            'pulp_sensitivity' => '',
            'conclusion' => '',
            'vitals' => [],
            'chief_complaint' => $vRow['clinical_note'],
            'findings' => '',
            'investigation' => '',
            'diagnosis' => '',
            'notes' => ''
        ];
    }

    $rawDetails[$entryIndex] = $updatedEntry;
    $newDetailsEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawDetails)));
    $docIdVal = intval($updatedEntry['doctor_id'] ?? ($vRow['doctor_id'] ?? 0));
    $docSqlPart = $docIdVal > 0 ? ", doctor_id = $docIdVal" : "";

    if (mysqli_query($conn, "UPDATE patient_visits SET visit_date = '$visitDate', clinical_details = '$newDetailsEsc' $docSqlPart WHERE id = $visitId AND patient_id = $id")) {
        echo json_encode(['status' => 'success', 'message' => 'Clinical Note updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Update Patient Treatment Plan / Treatment Done Item AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_patient_visit_treatment') {
    header('Content-Type: application/json');
    $visitId = intval($_POST['visit_id'] ?? 0);
    $entryType = clean_input($conn, $_POST['entry_type'] ?? '');
    $planIndex = isset($_POST['plan_index']) && $_POST['plan_index'] !== '' ? intval($_POST['plan_index']) : -1;
    $entryIndex = intval($_POST['entry_index'] ?? -1);
    $visitDate = clean_input($conn, $_POST['visit_date'] ?? '');
    $planName = trim($_POST['plan_name'] ?? 'Treatment Plan');
    $updatedItem = json_decode($_POST['item_json'] ?? '', true);

    if ($visitId <= 0 || $entryIndex < 0 || empty($visitDate) || !is_array($updatedItem) || !in_array($entryType, ['treatment_plan', 'treatment_done'], true)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid treatment data or date.']);
        exit();
    }

    $vRes = mysqli_query($conn, "SELECT * FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
    if (!$vRes || mysqli_num_rows($vRes) === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Visit record not found.']);
        exit();
    }
    $vRow = mysqli_fetch_assoc($vRes);

    if ($entryType === 'treatment_plan') {
        $rawPlans = json_decode($vRow['treatment_plan'] ?? '[]', true);
        if (!is_array($rawPlans)) $rawPlans = [];

        if ($planIndex >= 0 && isset($rawPlans[$planIndex]['items'][$entryIndex])) {
            $wasCompleted = !empty($rawPlans[$planIndex]['items'][$entryIndex]['is_completed']);
            if ($wasCompleted) {
                $updatedItem['is_completed'] = 1;
            }
            $rawPlans[$planIndex]['plan_name'] = $planName !== '' ? $planName : ($rawPlans[$planIndex]['plan_name'] ?? 'Treatment Plan');
            $rawPlans[$planIndex]['items'][$entryIndex] = $updatedItem;

            $sumDisc = 0;
            $sumNet = 0;
            $sumTotal = 0;
            foreach ($rawPlans[$planIndex]['items'] as $pIt) {
                $sumDisc += floatval($pIt['disc'] ?? 0);
                $sumNet += floatval($pIt['net_amount'] ?? 0);
                $sumTotal += floatval($pIt['total'] ?? 0);
            }
            $rawPlans[$planIndex]['totals'] = [
                'disc' => round($sumDisc, 2),
                'net' => round($sumNet, 2),
                'total' => round($sumTotal, 2)
            ];
        } elseif (isset($rawPlans[$entryIndex])) {
            $rawPlans[$entryIndex] = $updatedItem;
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Treatment plan item not found.']);
            exit();
        }

        $newPlanEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawPlans)));
        if (mysqli_query($conn, "UPDATE patient_visits SET visit_date = '$visitDate', treatment_plan = '$newPlanEsc' WHERE id = $visitId AND patient_id = $id")) {
            echo json_encode(['status' => 'success', 'message' => 'Treatment Plan updated successfully!']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
        }
        exit();
    }

    // treatment_done
    $rawDones = json_decode($vRow['treatment_done'] ?? '[]', true);
    if (!is_array($rawDones) || !isset($rawDones[$entryIndex])) {
        echo json_encode(['status' => 'error', 'message' => 'Treatment done item not found.']);
        exit();
    }

    if (!empty($rawDones[$entryIndex]['files']) && is_array($rawDones[$entryIndex]['files'])) {
        $updatedItem['files'] = $rawDones[$entryIndex]['files'];
    }
    foreach (['source_tp_visit_id', 'source_tp_plan_index', 'source_tp_item_index'] as $srcKey) {
        if (isset($rawDones[$entryIndex][$srcKey])) {
            $updatedItem[$srcKey] = $rawDones[$entryIndex][$srcKey];
        }
    }

    $rawDones[$entryIndex] = $updatedItem;
    $newDoneEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawDones)));
    if (mysqli_query($conn, "UPDATE patient_visits SET visit_date = '$visitDate', treatment_done = '$newDoneEsc' WHERE id = $visitId AND patient_id = $id")) {
        echo json_encode(['status' => 'success', 'message' => 'Treatment Done updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Shared helper to process uploaded files for Treatment Done / Treatment Package items
$processTreatmentItemFileUpload = function (string $prefix, int $visitId, array $indexParts, array $existingFiles) {
    if (empty($_FILES['files']['name']) || (is_array($_FILES['files']['name']) && empty(array_filter($_FILES['files']['name'])))) {
        return ['error' => 'Please select at least one file to upload.'];
    }

    $uploadRelDir = 'uploads/treatment_files/';
    $uploadAbsDir = __DIR__ . '/../../' . $uploadRelDir;
    if (!is_dir($uploadAbsDir)) {
        @mkdir($uploadAbsDir, 0755, true);
    }

    $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt'];
    $uploadedCount = 0;

    $fileNames = is_array($_FILES['files']['name']) ? $_FILES['files']['name'] : [$_FILES['files']['name']];
    $fileTmps  = is_array($_FILES['files']['tmp_name']) ? $_FILES['files']['tmp_name'] : [$_FILES['files']['tmp_name']];
    $fileErrs  = is_array($_FILES['files']['error']) ? $_FILES['files']['error'] : [$_FILES['files']['error']];
    $fileSizes = is_array($_FILES['files']['size']) ? $_FILES['files']['size'] : [$_FILES['files']['size']];

    $idxSlug = implode('_', array_map('intval', $indexParts));
    foreach ($fileNames as $i => $origName) {
        if (empty($origName) || intval($fileErrs[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) continue;

        $safeBase = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', basename($origName));
        $newFileName = $prefix . '_' . $visitId . '_' . $idxSlug . '_' . time() . '_' . mt_rand(100, 999) . '.' . $ext;
        if (move_uploaded_file($fileTmps[$i], $uploadAbsDir . $newFileName)) {
            $existingFiles[] = [
                'name' => $safeBase,
                'path' => $uploadRelDir . $newFileName,
                'size' => intval($fileSizes[$i] ?? 0),
                'uploaded_at' => date('d M, Y h:i A')
            ];
            $uploadedCount++;
        }
    }

    if ($uploadedCount === 0) {
        return ['error' => 'No valid files uploaded (allowed: images, PDF, Office docs).'];
    }
    return ['files' => $existingFiles, 'count' => $uploadedCount];
};

$removeTreatmentItemFile = function (array &$filesArr, int $fileIndex): bool {
    if (!isset($filesArr[$fileIndex])) {
        return false;
    }
    $relPath = $filesArr[$fileIndex]['path'] ?? '';
    if ($relPath !== '' && strpos($relPath, 'uploads/treatment_files/') === 0) {
        $absFile = __DIR__ . '/../../' . $relPath;
        if (is_file($absFile)) @unlink($absFile);
    }
    array_splice($filesArr, $fileIndex, 1);
    $filesArr = array_values($filesArr);
    return true;
};

// Handle Upload Files to Treatment Done Item AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_treatment_done_files') {
    header('Content-Type: application/json');
    $visitId = intval($_POST['visit_id'] ?? 0);
    $entryIndex = intval($_POST['entry_index'] ?? -1);
    if ($visitId <= 0 || $entryIndex < 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid treatment done reference.']);
        exit();
    }

    $vRes = mysqli_query($conn, "SELECT treatment_done FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
    if (!$vRes || !($vRow = mysqli_fetch_assoc($vRes))) {
        echo json_encode(['status' => 'error', 'message' => 'Visit record not found.']);
        exit();
    }
    $rawDones = json_decode($vRow['treatment_done'] ?? '[]', true);
    if (!is_array($rawDones) || !isset($rawDones[$entryIndex])) {
        echo json_encode(['status' => 'error', 'message' => 'Treatment done item not found.']);
        exit();
    }

    $existingFiles = !empty($rawDones[$entryIndex]['files']) && is_array($rawDones[$entryIndex]['files']) ? $rawDones[$entryIndex]['files'] : [];
    $uploadResult = $processTreatmentItemFileUpload('td', $visitId, [$entryIndex], $existingFiles);
    if (!empty($uploadResult['error'])) {
        echo json_encode(['status' => 'error', 'message' => $uploadResult['error']]);
        exit();
    }

    $rawDones[$entryIndex]['files'] = $uploadResult['files'];
    $newDoneEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawDones)));
    if (mysqli_query($conn, "UPDATE patient_visits SET treatment_done = '$newDoneEsc' WHERE id = $visitId AND patient_id = $id")) {
        echo json_encode(['status' => 'success', 'message' => "{$uploadResult['count']} file(s) uploaded successfully!", 'files' => $uploadResult['files']]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Delete File from Treatment Done Item AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_treatment_done_file') {
    header('Content-Type: application/json');
    $visitId = intval($_POST['visit_id'] ?? 0);
    $entryIndex = intval($_POST['entry_index'] ?? -1);
    $fileIndex = intval($_POST['file_index'] ?? -1);

    $vRes = mysqli_query($conn, "SELECT treatment_done FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
    if (!$vRes || !($vRow = mysqli_fetch_assoc($vRes))) {
        echo json_encode(['status' => 'error', 'message' => 'Visit record not found.']);
        exit();
    }
    $rawDones = json_decode($vRow['treatment_done'] ?? '[]', true);
    $filesList = is_array($rawDones) && isset($rawDones[$entryIndex]['files']) && is_array($rawDones[$entryIndex]['files']) ? $rawDones[$entryIndex]['files'] : [];
    if (!$removeTreatmentItemFile($filesList, $fileIndex)) {
        echo json_encode(['status' => 'error', 'message' => 'File not found.']);
        exit();
    }

    $rawDones[$entryIndex]['files'] = $filesList;
    $newDoneEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawDones)));
    if (mysqli_query($conn, "UPDATE patient_visits SET treatment_done = '$newDoneEsc' WHERE id = $visitId AND patient_id = $id")) {
        echo json_encode(['status' => 'success', 'message' => 'File deleted successfully!', 'files' => $filesList]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Upload Files to Treatment Package Item AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_treatment_package_files') {
    header('Content-Type: application/json');
    $visitId = intval($_POST['visit_id'] ?? 0);
    $pkgIndex = intval($_POST['pkg_index'] ?? -1);
    $entryIndex = intval($_POST['entry_index'] ?? -1);
    if ($visitId <= 0 || $pkgIndex < 0 || $entryIndex < 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid treatment package reference.']);
        exit();
    }

    $vRes = mysqli_query($conn, "SELECT package_details FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
    if (!$vRes || !($vRow = mysqli_fetch_assoc($vRes))) {
        echo json_encode(['status' => 'error', 'message' => 'Visit record not found.']);
        exit();
    }
    $rawPkgs = json_decode($vRow['package_details'] ?? '[]', true);
    if (!is_array($rawPkgs) || !isset($rawPkgs[$pkgIndex]['items'][$entryIndex])) {
        echo json_encode(['status' => 'error', 'message' => 'Package treatment item not found.']);
        exit();
    }

    $existingFiles = !empty($rawPkgs[$pkgIndex]['items'][$entryIndex]['files']) && is_array($rawPkgs[$pkgIndex]['items'][$entryIndex]['files'])
        ? $rawPkgs[$pkgIndex]['items'][$entryIndex]['files']
        : [];
    $uploadResult = $processTreatmentItemFileUpload('pkg', $visitId, [$pkgIndex, $entryIndex], $existingFiles);
    if (!empty($uploadResult['error'])) {
        echo json_encode(['status' => 'error', 'message' => $uploadResult['error']]);
        exit();
    }

    $rawPkgs[$pkgIndex]['items'][$entryIndex]['files'] = $uploadResult['files'];
    $newPkgEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawPkgs)));
    if (mysqli_query($conn, "UPDATE patient_visits SET package_details = '$newPkgEsc' WHERE id = $visitId AND patient_id = $id")) {
        echo json_encode(['status' => 'success', 'message' => "{$uploadResult['count']} file(s) uploaded successfully!", 'files' => $uploadResult['files']]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Delete File from Treatment Package Item AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_treatment_package_file') {
    header('Content-Type: application/json');
    $visitId = intval($_POST['visit_id'] ?? 0);
    $pkgIndex = intval($_POST['pkg_index'] ?? -1);
    $entryIndex = intval($_POST['entry_index'] ?? -1);
    $fileIndex = intval($_POST['file_index'] ?? -1);

    $vRes = mysqli_query($conn, "SELECT package_details FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
    if (!$vRes || !($vRow = mysqli_fetch_assoc($vRes))) {
        echo json_encode(['status' => 'error', 'message' => 'Visit record not found.']);
        exit();
    }
    $rawPkgs = json_decode($vRow['package_details'] ?? '[]', true);
    $filesList = is_array($rawPkgs) && isset($rawPkgs[$pkgIndex]['items'][$entryIndex]['files']) && is_array($rawPkgs[$pkgIndex]['items'][$entryIndex]['files'])
        ? $rawPkgs[$pkgIndex]['items'][$entryIndex]['files']
        : [];
    if (!$removeTreatmentItemFile($filesList, $fileIndex)) {
        echo json_encode(['status' => 'error', 'message' => 'File not found.']);
        exit();
    }

    $rawPkgs[$pkgIndex]['items'][$entryIndex]['files'] = $filesList;
    $newPkgEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawPkgs)));
    if (mysqli_query($conn, "UPDATE patient_visits SET package_details = '$newPkgEsc' WHERE id = $visitId AND patient_id = $id")) {
        echo json_encode(['status' => 'success', 'message' => 'File deleted successfully!', 'files' => $filesList]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Toggle Treatment Package Item Status AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_treatment_package_status') {
    header('Content-Type: application/json');
    $visitId = intval($_POST['visit_id'] ?? 0);
    $pkgIndex = intval($_POST['pkg_index'] ?? -1);
    $entryIndex = intval($_POST['entry_index'] ?? -1);
    $newStatus = clean_input($conn, $_POST['status'] ?? '');

    if ($visitId <= 0 || $pkgIndex < 0 || $entryIndex < 0 || !in_array($newStatus, ['completed', 'in_progress'], true)) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid package status request.']);
        exit();
    }

    $vRes = mysqli_query($conn, "SELECT package_details FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
    if (!$vRes || !($vRow = mysqli_fetch_assoc($vRes))) {
        echo json_encode(['status' => 'error', 'message' => 'Visit record not found.']);
        exit();
    }
    $rawPkgs = json_decode($vRow['package_details'] ?? '[]', true);
    if (!is_array($rawPkgs) || !isset($rawPkgs[$pkgIndex]['items'][$entryIndex])) {
        echo json_encode(['status' => 'error', 'message' => 'Package treatment item not found.']);
        exit();
    }

    $rawPkgs[$pkgIndex]['items'][$entryIndex]['status'] = $newStatus;
    $newPkgEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawPkgs)));
    if (mysqli_query($conn, "UPDATE patient_visits SET package_details = '$newPkgEsc' WHERE id = $visitId AND patient_id = $id")) {
        $statusLabel = $newStatus === 'in_progress' ? 'In Progress' : 'Complete Treatment';
        echo json_encode(['status' => 'success', 'item_status' => $newStatus, 'message' => "Status updated to $statusLabel."]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Add / Update / Delete Sitting Note on Treatment Package Item AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['add_treatment_package_sitting_note', 'update_treatment_package_sitting_note', 'delete_treatment_package_sitting_note'], true)) {
    header('Content-Type: application/json');
    $snAction = $_POST['action'];
    $visitId = intval($_POST['visit_id'] ?? 0);
    $pkgIndex = intval($_POST['pkg_index'] ?? -1);
    $entryIndex = intval($_POST['entry_index'] ?? -1);
    $noteIndex = intval($_POST['note_index'] ?? -1);

    if ($visitId <= 0 || $pkgIndex < 0 || $entryIndex < 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid treatment package item reference.']);
        exit();
    }

    $vRes = mysqli_query($conn, "SELECT package_details FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
    if (!$vRes || !($vRow = mysqli_fetch_assoc($vRes))) {
        echo json_encode(['status' => 'error', 'message' => 'Visit record not found.']);
        exit();
    }
    $rawPkgs = json_decode($vRow['package_details'] ?? '[]', true);
    if (!is_array($rawPkgs) || !isset($rawPkgs[$pkgIndex]['items'][$entryIndex])) {
        echo json_encode(['status' => 'error', 'message' => 'Package treatment item not found.']);
        exit();
    }

    if (!isset($rawPkgs[$pkgIndex]['items'][$entryIndex]['sitting_notes']) || !is_array($rawPkgs[$pkgIndex]['items'][$entryIndex]['sitting_notes'])) {
        $rawPkgs[$pkgIndex]['items'][$entryIndex]['sitting_notes'] = [];
    }
    $sittingNotes = &$rawPkgs[$pkgIndex]['items'][$entryIndex]['sitting_notes'];

    $formatSittingNotesForClient = function (array $list): array {
        $out = [];
        foreach (array_values($list) as $sn) {
            $dRaw = $sn['date'] ?? '';
            $out[] = [
                'doctor_id' => intval($sn['doctor_id'] ?? 0),
                'doctor_name' => $sn['doctor_name'] ?? '',
                'date' => $dRaw,
                'date_formatted' => $dRaw ? date('j M, Y', strtotime($dRaw)) : '-',
                'note' => $sn['note'] ?? ''
            ];
        }
        return $out;
    };

    $saveSittingTemplate = function (string $noteText, int $trId) use ($conn): void {
        $tplEsc = mysqli_real_escape_string($conn, $noteText);
        $chkTpl = mysqli_query($conn, "SELECT id FROM sitting_note_templates WHERE LOWER(template_name) = LOWER('$tplEsc') LIMIT 1");
        if (!$chkTpl || mysqli_num_rows($chkTpl) === 0) {
            $catSql = "NULL";
            if ($trId > 0) {
                $tcQ = mysqli_query($conn, "SELECT treatment_category_id FROM treatments WHERE id = $trId LIMIT 1");
                if ($tcQ && ($tcR = mysqli_fetch_assoc($tcQ)) && !empty($tcR['treatment_category_id'])) {
                    $catSql = intval($tcR['treatment_category_id']);
                }
            }
            $curUid = intval($_SESSION['user_id'] ?? 1);
            @mysqli_query($conn, "INSERT INTO sitting_note_templates (treatment_category_id, template_name, notes, is_active, created_by, updated_by) VALUES ($catSql, '$tplEsc', '', 1, $curUid, $curUid)");
        }
    };

    $respMsg = '';
    if ($snAction === 'delete_treatment_package_sitting_note') {
        if ($noteIndex < 0 || !isset($sittingNotes[$noteIndex])) {
            echo json_encode(['status' => 'error', 'message' => 'Sitting note not found.']);
            exit();
        }
        array_splice($sittingNotes, $noteIndex, 1);
        $sittingNotes = array_values($sittingNotes);
        $respMsg = 'Sitting note deleted successfully!';
    } else {
        $docId = intval($_POST['doctor_id'] ?? 0);
        $noteDate = clean_input($conn, $_POST['note_date'] ?? date('Y-m-d'));
        $noteText = trim($_POST['note_text'] ?? '');
        $saveAsTemplate = intval($_POST['save_as_template'] ?? 0) === 1;

        if ($docId <= 0 || empty($noteDate) || $noteText === '') {
            echo json_encode(['status' => 'error', 'message' => 'Doctor, Date, and Note are required.']);
            exit();
        }
        if ($snAction === 'update_treatment_package_sitting_note' && ($noteIndex < 0 || !isset($sittingNotes[$noteIndex]))) {
            echo json_encode(['status' => 'error', 'message' => 'Sitting note not found.']);
            exit();
        }

        $docName = '';
        $dRes = mysqli_query($conn, "SELECT title, first_name, middle_name, surname FROM doctors WHERE id = $docId LIMIT 1");
        if ($dRes && ($dRow = mysqli_fetch_assoc($dRes))) {
            $dPfx = !empty($dRow['title']) ? trim($dRow['title']) . ' ' : 'Dr. ';
            $docName = preg_replace('/\s+/', ' ', trim($dPfx . ($dRow['first_name'] ?? '') . ' ' . ($dRow['middle_name'] ?? '') . ' ' . ($dRow['surname'] ?? '')));
        }

        $entryData = [
            'doctor_id' => $docId,
            'doctor_name' => $docName,
            'date' => $noteDate,
            'note' => $noteText
        ];

        if ($snAction === 'update_treatment_package_sitting_note') {
            $sittingNotes[$noteIndex] = $entryData;
            $respMsg = 'Sitting note updated successfully!';
        } else {
            $sittingNotes[] = $entryData;
            $respMsg = 'Sitting note added successfully!';
        }

        if ($saveAsTemplate) {
            $saveSittingTemplate($noteText, intval($rawPkgs[$pkgIndex]['items'][$entryIndex]['treatment_id'] ?? 0));
        }
    }

    $newPkgEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawPkgs)));
    if (mysqli_query($conn, "UPDATE patient_visits SET package_details = '$newPkgEsc' WHERE id = $visitId AND patient_id = $id")) {
        $formattedList = $formatSittingNotesForClient($sittingNotes);
        echo json_encode([
            'status' => 'success',
            'message' => $respMsg,
            'sitting_notes' => $formattedList
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Update Teeth Numbers on Treatment Package Item AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_treatment_package_teeth') {
    header('Content-Type: application/json');
    $visitId = intval($_POST['visit_id'] ?? 0);
    $pkgIndex = intval($_POST['pkg_index'] ?? -1);
    $entryIndex = intval($_POST['entry_index'] ?? -1);
    $teethText = trim(clean_input($conn, $_POST['teeth'] ?? ''));

    if ($visitId <= 0 || $pkgIndex < 0 || $entryIndex < 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid treatment package item reference.']);
        exit();
    }

    $vRes = mysqli_query($conn, "SELECT package_details FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
    if (!$vRes || !($vRow = mysqli_fetch_assoc($vRes))) {
        echo json_encode(['status' => 'error', 'message' => 'Visit record not found.']);
        exit();
    }
    $rawPkgs = json_decode($vRow['package_details'] ?? '[]', true);
    if (!is_array($rawPkgs) || !isset($rawPkgs[$pkgIndex]['items'][$entryIndex])) {
        echo json_encode(['status' => 'error', 'message' => 'Package treatment item not found.']);
        exit();
    }

    $rawPkgs[$pkgIndex]['items'][$entryIndex]['tooth'] = $teethText;
    $newPkgEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawPkgs)));
    if (mysqli_query($conn, "UPDATE patient_visits SET package_details = '$newPkgEsc' WHERE id = $visitId AND patient_id = $id")) {
        echo json_encode([
            'status' => 'success',
            'tooth' => $teethText,
            'message' => 'Teeth numbers updated successfully!'
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Create Folder in Docs & Images Tab AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_patient_doc_folder') {
    header('Content-Type: application/json');
    $folderName = trim(clean_input($conn, $_POST['folder_name'] ?? ''));
    if ($folderName === '') {
        echo json_encode(['status' => 'error', 'message' => 'Folder Name is required.']);
        exit();
    }

    $builtInFolders = ['All'];
    foreach ($builtInFolders as $bf) {
        if (strcasecmp($folderName, $bf) === 0) {
            echo json_encode(['status' => 'error', 'message' => "Folder '$folderName' already exists."]);
            exit();
        }
    }

    $fnEsc = mysqli_real_escape_string($conn, $folderName);
    $chk = mysqli_query($conn, "SELECT id FROM patient_doc_folders WHERE patient_id = $id AND LOWER(folder_name) = LOWER('$fnEsc') LIMIT 1");
    if ($chk && mysqli_num_rows($chk) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Folder '$folderName' already exists."]);
        exit();
    }

    if (mysqli_query($conn, "INSERT INTO patient_doc_folders (patient_id, folder_name) VALUES ($id, '$fnEsc')")) {
        echo json_encode([
            'status' => 'success',
            'message' => 'Folder created successfully!',
            'folder' => [
                'id' => intval(mysqli_insert_id($conn)),
                'folder_name' => $folderName
            ]
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Upload Files to Docs & Images Folder AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload_patient_doc_file') {
    header('Content-Type: application/json');
    $folderName = trim(clean_input($conn, $_POST['folder_name'] ?? ''));
    if ($folderName === '' || strcasecmp($folderName, 'All') === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Please create and select a folder first.']);
        exit();
    }
    $docTeeth = trim(clean_input($conn, $_POST['teeth'] ?? ''));
    $docNotes = trim(clean_input($conn, $_POST['notes'] ?? ''));
    $sourceModule = trim(clean_input($conn, $_POST['source_module'] ?? ''));
    $sourceName = trim(clean_input($conn, $_POST['source_name'] ?? ''));
    $visitIdRef = (isset($_POST['visit_id']) && $_POST['visit_id'] !== '') ? intval($_POST['visit_id']) : null;
    $pkgIndexRef = (isset($_POST['pkg_index']) && $_POST['pkg_index'] !== '') ? intval($_POST['pkg_index']) : null;
    $entryIndexRef = (isset($_POST['entry_index']) && $_POST['entry_index'] !== '') ? intval($_POST['entry_index']) : null;

    if (empty($_FILES['files']['name']) || (is_array($_FILES['files']['name']) && empty(array_filter($_FILES['files']['name'])))) {
        echo json_encode(['status' => 'error', 'message' => 'Please select at least one file.']);
        exit();
    }

    $uploadRelDir = 'uploads/patient_docs/';
    $uploadAbsDir = __DIR__ . '/../../' . $uploadRelDir;
    if (!is_dir($uploadAbsDir)) {
        @mkdir($uploadAbsDir, 0755, true);
    }

    $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt'];
    $fileNames = is_array($_FILES['files']['name']) ? $_FILES['files']['name'] : [$_FILES['files']['name']];
    $fileTmps  = is_array($_FILES['files']['tmp_name']) ? $_FILES['files']['tmp_name'] : [$_FILES['files']['tmp_name']];
    $fileErrs  = is_array($_FILES['files']['error']) ? $_FILES['files']['error'] : [$_FILES['files']['error']];
    $fileSizes = is_array($_FILES['files']['size']) ? $_FILES['files']['size'] : [$_FILES['files']['size']];

    $uploadedDocs = [];
    $curUid = intval($_SESSION['user_id'] ?? 1);
    $fnEsc = mysqli_real_escape_string($conn, $folderName);
    $teethEsc = mysqli_real_escape_string($conn, $docTeeth);
    $notesEsc = mysqli_real_escape_string($conn, $docNotes);
    $srcModSql = $sourceModule !== '' ? "'" . mysqli_real_escape_string($conn, $sourceModule) . "'" : "NULL";
    $srcNameSql = $sourceName !== '' ? "'" . mysqli_real_escape_string($conn, $sourceName) . "'" : "NULL";
    $visitIdSql = $visitIdRef !== null ? strval($visitIdRef) : "NULL";
    $pkgIndexSql = $pkgIndexRef !== null ? strval($pkgIndexRef) : "NULL";
    $entryIndexSql = $entryIndexRef !== null ? strval($entryIndexRef) : "NULL";

    foreach ($fileNames as $i => $origName) {
        if (empty($origName) || intval($fileErrs[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) continue;

        $safeBase = preg_replace('/[^a-zA-Z0-9_\.-]/', '_', basename($origName));
        $newFileName = 'pdoc_' . $id . '_' . time() . '_' . mt_rand(100, 999) . '.' . $ext;
        if (move_uploaded_file($fileTmps[$i], $uploadAbsDir . $newFileName)) {
            $relPath = $uploadRelDir . $newFileName;
            $fSize = intval($fileSizes[$i] ?? 0);
            $nameEsc = mysqli_real_escape_string($conn, $safeBase);
            $pathEsc = mysqli_real_escape_string($conn, $relPath);
            if (mysqli_query($conn, "INSERT INTO patient_documents (patient_id, folder_name, source_module, source_name, visit_id, pkg_index, entry_index, teeth, notes, file_name, file_path, file_size, uploaded_by) VALUES ($id, '$fnEsc', $srcModSql, $srcNameSql, $visitIdSql, $pkgIndexSql, $entryIndexSql, '$teethEsc', '$notesEsc', '$nameEsc', '$pathEsc', $fSize, $curUid)")) {
                $uploadedDocs[] = [
                    'id' => intval(mysqli_insert_id($conn)),
                    'folder_name' => $folderName,
                    'source_module' => $sourceModule,
                    'source_name' => $sourceName,
                    'visit_id' => $visitIdRef,
                    'pkg_index' => $pkgIndexRef,
                    'entry_index' => $entryIndexRef,
                    'teeth' => $docTeeth,
                    'notes' => $docNotes,
                    'file_name' => $safeBase,
                    'file_path' => $relPath,
                    'file_size' => $fSize,
                    'created_at_formatted' => date('d M, Y')
                ];
            }
        }
    }

    if (empty($uploadedDocs)) {
        echo json_encode(['status' => 'error', 'message' => 'No valid files uploaded (allowed: images, PDF, Office docs).']);
    } else {
        echo json_encode([
            'status' => 'success',
            'message' => count($uploadedDocs) . ' file(s) uploaded successfully!',
            'uploaded' => $uploadedDocs
        ]);
    }
    exit();
}

// Handle Delete Document from Docs & Images Tab AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_patient_doc_file') {
    header('Content-Type: application/json');
    $docId = intval($_POST['doc_id'] ?? 0);
    if ($docId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid document ID.']);
        exit();
    }

    $dRes = mysqli_query($conn, "SELECT file_path FROM patient_documents WHERE id = $docId AND patient_id = $id LIMIT 1");
    if ($dRes && ($dRow = mysqli_fetch_assoc($dRes))) {
        $relPath = $dRow['file_path'] ?? '';
        if ($relPath !== '' && strpos($relPath, 'uploads/patient_docs/') === 0) {
            $absPath = __DIR__ . '/../../' . $relPath;
            if (is_file($absPath)) @unlink($absPath);
        }
        mysqli_query($conn, "DELETE FROM patient_documents WHERE id = $docId AND patient_id = $id");
        echo json_encode(['status' => 'success', 'message' => 'Document deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Document not found.']);
    }
    exit();
}

// Handle Create Bill / Invoice AJAX (from Treatment Done & Treatment Package checkboxes)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_patient_bill_invoice') {
    header('Content-Type: application/json');
    $centerName = trim(clean_input($conn, $_POST['center_name'] ?? ''));
    if ($centerName === '') $centerName = $defaultCenterName;
    $invoiceDate = trim(clean_input($conn, $_POST['invoice_date'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $invoiceDate)) {
        $invoiceDate = date('Y-m-d');
    }
    $notes = trim(clean_input($conn, $_POST['notes'] ?? ''));
    $items = json_decode($_POST['items_json'] ?? '[]', true);
    if (!is_array($items)) {
        $items = [];
    }
    $items = array_values(array_filter($items, function ($it) {
        return is_array($it) && ($it['treatment_name'] ?? '') !== 'Due Amount' && empty($it['existing_invoice_id']);
    }));
    $discountPercent = $_POST['discount_percent'] ?? $billDefaultDiscountPercent;
    if (!is_numeric($discountPercent) || floatval($discountPercent) < 0 || floatval($discountPercent) > 100) {
        echo json_encode(['status' => 'error', 'message' => 'Discount must be between 0 and 100%.']);
        exit();
    }
    $discountPercent = floatval($discountPercent);

    $receivePayment = intval($_POST['receive_payment'] ?? 0) === 1;
    $paymentDoctorId = intval($_POST['payment_doctor_id'] ?? 0);
    $paymentAmount = max(0.0, floatval($_POST['payment_amount'] ?? 0));
    $paymentMethod = trim(clean_input($conn, $_POST['payment_method'] ?? 'Cash'));
    if ($paymentMethod === '') $paymentMethod = 'Cash';
    $paymentAccount = $receivePayment ? trim(clean_input($conn, $_POST['payment_account'] ?? '')) : '';
    $paymentAdditionalInfo = $receivePayment ? trim(clean_input($conn, $_POST['payment_additional_info'] ?? '')) : '';
    $paymentNotes = trim(clean_input($conn, $_POST['payment_notes'] ?? ''));

    $subtotal = 0.0;
    $totalDiscount = 0.0;
    $totalTax = 0.0;
    $finalAmount = 0.0;
    $fallbackDocId = $paymentDoctorId;

    foreach ($items as &$it) {
        if (!is_array($it)) {
            continue;
        }
        $units = max(1, intval($it['units'] ?? 1));
        $charges = max(0.0, floatval($it['price'] ?? 0));
        $gross = round($charges * $units, 2);
        $disc = min($gross, round(max(0.0, floatval($it['disc'] ?? 0)), 2));
        $discountableAmount = round(max(0.0, $gross - $disc), 2);
        $patientDiscount = round($discountableAmount * $discountPercent / 100, 2);
        $net = round(max(0.0, $discountableAmount - $patientDiscount), 2);
        $tax = max(0.0, floatval($it['tax'] ?? 0));
        $rowTotal = round($net + $tax, 2);
        $it['disc'] = $disc;
        $it['patient_discount'] = $patientDiscount;
        $it['net_amount'] = $net;
        $it['total'] = $rowTotal;
        $subtotal += $gross;
        $totalDiscount += $disc + $patientDiscount;
        $totalTax += $tax;
        $finalAmount += $rowTotal;
        if ($fallbackDocId <= 0 && !empty($it['doctor_id'])) {
            $fallbackDocId = intval($it['doctor_id']);
        }
    }
    unset($it);
    if ($fallbackDocId <= 0) {
        $fallbackDocId = intval($_SESSION['user_id'] ?? 1);
    }

    if ($receivePayment && $paymentAmount <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Please enter valid Payment Amount.']);
        exit();
    }

    $finalAmount = round($finalAmount, 2);
    $paidAmount = ($receivePayment && $paymentAmount > 0) ? round($paymentAmount, 2) : 0.0;
    $hasNewItems = !empty($items);
    if (!$hasNewItems && $paidAmount <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Please select at least one item or enter a payment amount.']);
        exit();
    }
    $previousDue = get_patient_outstanding_due($conn, $id);
    $advanceBalance = get_patient_advance_balance($conn, $id);
    $totalPayable = round(max(0.0, $previousDue + ($hasNewItems ? $finalAmount : 0) - $advanceBalance), 2);
    if ($paidAmount > $totalPayable + 0.005) {
        echo json_encode(['status' => 'error', 'message' => 'Payment amount cannot be more than total pending amount (₹' . number_format($totalPayable, 2) . ').']);
        exit();
    }

    $invoiceNo = 'INV-' . date('Y') . '-' . mt_rand(1001, 9999);
    $chkNo = mysqli_query($conn, "SELECT id FROM invoices WHERE invoice_no = '" . mysqli_real_escape_string($conn, $invoiceNo) . "' LIMIT 1");
    if ($chkNo && mysqli_num_rows($chkNo) > 0) {
        $invoiceNo = 'INV-' . date('Ymd-His') . '-' . mt_rand(10, 99);
    }

    $invNoEsc = mysqli_real_escape_string($conn, $invoiceNo);
    $centerEsc = mysqli_real_escape_string($conn, $centerName);
    $methodEsc = mysqli_real_escape_string($conn, $paymentMethod);
    $accEsc = mysqli_real_escape_string($conn, $paymentAccount);
    $addInfoEsc = mysqli_real_escape_string($conn, $paymentAdditionalInfo);
    $dateEsc = mysqli_real_escape_string($conn, $invoiceDate);
    $combinedNotes = $notes !== '' ? $notes : ($receivePayment && $paymentNotes !== '' ? $paymentNotes : 'Generated from Patient Visits');
    $notesEsc = mysqli_real_escape_string($conn, $combinedNotes);

    $invoiceId = 0;
    mysqli_begin_transaction($conn);
    try {
        if ($hasNewItems) {
            $invSql = "INSERT INTO invoices (invoice_no, patient_id, center_name, doctor_id, subtotal, tax_amount, discount, total_amount, paid_amount, due_amount, payment_status, payment_method, payment_account, payment_additional_info, invoice_date, notes)
                       VALUES ('$invNoEsc', $id, '$centerEsc', $fallbackDocId, $subtotal, $totalTax, $totalDiscount, $finalAmount, 0, $finalAmount, '" . invoice_payment_status($finalAmount, 0) . "', '$methodEsc', NULL, NULL, '$dateEsc', '$notesEsc')";
            if (!mysqli_query($conn, $invSql)) {
                throw new Exception('Database error creating invoice: ' . mysqli_error($conn));
            }
            $invoiceId = intval(mysqli_insert_id($conn));
            foreach ($items as $it) {
                $descEsc = mysqli_real_escape_string($conn, trim($it['treatment_name'] ?? 'Treatment'));
                $toothEsc = mysqli_real_escape_string($conn, trim($it['tooth'] ?? ''));
                $qty = max(1, intval($it['units'] ?? 1));
                $unitPrice = max(0.0, floatval($it['price'] ?? 0));
                $rowTotal = isset($it['total']) ? max(0.0, floatval($it['total'])) : ($unitPrice * $qty);
                mysqli_query($conn, "INSERT INTO invoice_items (invoice_id, item_description, tooth_no, quantity, unit_price, total_price)
                                     VALUES ($invoiceId, '$descEsc', '$toothEsc', $qty, $unitPrice, $rowTotal)");
            }
        }

        if ($advanceBalance > 0) {
            apply_patient_advance($conn, $id);
        }

        if ($paidAmount > 0) {
            allocate_patient_payment($conn, $id, $paidAmount, [
                'doctor_id' => $paymentDoctorId > 0 ? $paymentDoctorId : $fallbackDocId,
                'payment_method' => $paymentMethod,
                'payment_account' => $paymentAccount,
                'payment_additional_info' => $paymentAdditionalInfo,
                'payment_date' => $invoiceDate,
                'notes' => $paymentNotes !== '' ? $paymentNotes : ($hasNewItems ? 'Received with invoice ' . $invoiceNo : 'Pending amount received'),
            ]);
        }
        mysqli_commit($conn);
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        exit();
    }

    // Mark selected Treatment Done & Treatment Package items as billed
    $visitUpdates = [];
    foreach ($items as $it) {
        $vId = intval($it['visit_id'] ?? 0);
        $src = trim($it['source'] ?? '');
        $itemIdx = intval($it['item_index'] ?? -1);
        $pkgIdx = intval($it['pkg_index'] ?? -1);
        if ($vId <= 0 || $itemIdx < 0 || ($src !== 'treatment_done' && $src !== 'treatment_package')) continue;
        $visitUpdates[$vId][] = ['source' => $src, 'pkg_index' => $pkgIdx, 'item_index' => $itemIdx];
    }

    foreach ($visitUpdates as $vId => $refs) {
        $vRes = mysqli_query($conn, "SELECT treatment_done, package_details FROM patient_visits WHERE id = $vId AND patient_id = $id LIMIT 1");
        if (!$vRes || !($vRow = mysqli_fetch_assoc($vRes))) continue;
        $dones = json_decode($vRow['treatment_done'] ?? '[]', true);
        $pkgs = json_decode($vRow['package_details'] ?? '[]', true);
        $donesChanged = false;
        $pkgsChanged = false;

        foreach ($refs as $rf) {
            if ($rf['source'] === 'treatment_done' && is_array($dones) && isset($dones[$rf['item_index']])) {
                $dones[$rf['item_index']]['is_billed'] = 1;
                $dones[$rf['item_index']]['invoice_id'] = $invoiceId;
                $dones[$rf['item_index']]['invoice_no'] = $invoiceNo;
                $donesChanged = true;
            } elseif ($rf['source'] === 'treatment_package' && is_array($pkgs) && isset($pkgs[$rf['pkg_index']]['items'][$rf['item_index']])) {
                $pkgs[$rf['pkg_index']]['items'][$rf['item_index']]['is_billed'] = 1;
                $pkgs[$rf['pkg_index']]['items'][$rf['item_index']]['invoice_id'] = $invoiceId;
                $pkgs[$rf['pkg_index']]['items'][$rf['item_index']]['invoice_no'] = $invoiceNo;
                $pkgsChanged = true;
            }
        }

        $sets = [];
        if ($donesChanged) {
            $sets[] = "treatment_done = '" . mysqli_real_escape_string($conn, json_encode(array_values($dones))) . "'";
        }
        if ($pkgsChanged) {
            $sets[] = "package_details = '" . mysqli_real_escape_string($conn, json_encode(array_values($pkgs))) . "'";
        }
        if (!empty($sets)) {
            mysqli_query($conn, "UPDATE patient_visits SET " . implode(', ', $sets) . " WHERE id = $vId AND patient_id = $id");
        }
    }

    echo json_encode([
        'status' => 'success',
        'message' => $hasNewItems ? "Invoice $invoiceNo created successfully!" : 'Payment of ₹' . number_format($paidAmount, 2) . ' received successfully!',
        'invoice_id' => $invoiceId,
        'invoice_no' => $invoiceNo
    ]);
    exit();
}

ensure_refunds_table($conn);

// Handle Update Receipt / Invoice Record AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_patient_invoice_receipt') {
    header('Content-Type: application/json');
    $invId = intval($_POST['invoice_id'] ?? 0);
    $docId = intval($_POST['doctor_id'] ?? 0);
    $invDate = trim(clean_input($conn, $_POST['invoice_date'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $invDate)) {
        $invDate = date('Y-m-d');
    }
    $paidAmt = max(0.0, floatval($_POST['paid_amount'] ?? 0));
    $payMethod = trim(clean_input($conn, $_POST['payment_method'] ?? 'Cash'));
    if ($payMethod === '') $payMethod = 'Cash';
    $payAccount = trim(clean_input($conn, $_POST['payment_account'] ?? ''));
    $payAddInfo = trim(clean_input($conn, $_POST['payment_additional_info'] ?? ''));
    $notes = trim(clean_input($conn, $_POST['notes'] ?? ''));

    $invRes = mysqli_query($conn, "SELECT * FROM invoices WHERE id = $invId AND patient_id = $id LIMIT 1");
    if (!$invRes || !($invRow = mysqli_fetch_assoc($invRes))) {
        echo json_encode(['status' => 'error', 'message' => 'Receipt/Invoice record not found.']);
        exit();
    }

    $totalAmt = floatval($invRow['total_amount'] ?? 0);
    $dueAmt = max(0.0, round($totalAmt - $paidAmt, 2));
    $payStatus = invoice_payment_status($totalAmt, $paidAmt);

    $docSql = $docId > 0 ? $docId : intval($invRow['doctor_id'] ?? 1);
    $dateEsc = mysqli_real_escape_string($conn, $invDate);
    $methodEsc = mysqli_real_escape_string($conn, $payMethod);
    $accSql = $payAccount !== '' ? "'" . mysqli_real_escape_string($conn, $payAccount) . "'" : "NULL";
    $addSql = $payAddInfo !== '' ? "'" . mysqli_real_escape_string($conn, $payAddInfo) . "'" : "NULL";
    $notesEsc = mysqli_real_escape_string($conn, $notes);

    $updSql = "UPDATE invoices SET doctor_id = $docSql, invoice_date = '$dateEsc', paid_amount = $paidAmt, due_amount = $dueAmt, payment_status = '$payStatus', payment_method = '$methodEsc', payment_account = $accSql, payment_additional_info = $addSql, notes = '$notesEsc' WHERE id = $invId AND patient_id = $id";
    if (!mysqli_query($conn, $updSql)) {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
        exit();
    }

    // payments rows hold the gross amount received; invoice paid_amount is net of refunds
    $refSumRes = mysqli_query($conn, "SELECT COALESCE(SUM(amount), 0) AS s FROM refunds WHERE invoice_id = $invId AND patient_id = $id");
    $refundedAmt = round(floatval(($refSumRes ? mysqli_fetch_assoc($refSumRes) : [])['s'] ?? 0), 2);
    $grossPaidAmt = round($paidAmt + $refundedAmt, 2);

    $payChk = mysqli_query($conn, "SELECT id FROM payments WHERE invoice_id = $invId AND patient_id = $id ORDER BY id ASC");
    $payRow = $payChk ? mysqli_fetch_assoc($payChk) : null;
    if ($payChk && mysqli_num_rows($payChk) > 1) {
        mysqli_query($conn, "DELETE FROM payments WHERE invoice_id = $invId AND patient_id = $id");
        $payRow = null;
    }
    if ($grossPaidAmt > 0) {
        if ($payRow) {
            mysqli_query($conn, "UPDATE payments SET doctor_id = $docSql, amount = $grossPaidAmt, payment_method = '$methodEsc', payment_account = $accSql, payment_additional_info = $addSql, payment_date = '$dateEsc', notes = '$notesEsc' WHERE id = " . intval($payRow['id']));
        } else {
            mysqli_query($conn, "INSERT INTO payments (invoice_id, patient_id, doctor_id, amount, payment_method, payment_account, payment_additional_info, payment_date, notes) VALUES ($invId, $id, $docSql, $grossPaidAmt, '$methodEsc', $accSql, $addSql, '$dateEsc', '$notesEsc')");
        }
    } elseif ($payRow) {
        mysqli_query($conn, "DELETE FROM payments WHERE invoice_id = $invId AND patient_id = $id");
    }

    echo json_encode(['status' => 'success', 'message' => 'Receipt/Invoice updated successfully!']);
    exit();
}

// Handle Collect Payment against Invoice AJAX (Payment tab)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'collect_patient_invoice_payment') {
    header('Content-Type: application/json');
    $invId = intval($_POST['invoice_id'] ?? 0);
    $payAmt = round(max(0.0, floatval($_POST['amount'] ?? 0)), 2);
    $payDate = trim($_POST['payment_date'] ?? date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payDate)) {
        $payDate = date('Y-m-d');
    }
    $payMethod = trim($_POST['payment_method'] ?? 'Cash');
    if (!in_array($payMethod, ['Cash', 'Bank', 'Wallet'], true)) {
        $payMethod = 'Cash';
    }
    $notes = trim($_POST['notes'] ?? '');

    $invRes = mysqli_query($conn, "SELECT * FROM invoices WHERE id = $invId AND patient_id = $id LIMIT 1");
    if (!$invRes || !($invRow = mysqli_fetch_assoc($invRes))) {
        echo json_encode(['status' => 'error', 'message' => 'Invoice not found.']);
        exit();
    }
    $totalAmt = floatval($invRow['total_amount'] ?? 0);
    $alreadyPaid = floatval($invRow['paid_amount'] ?? 0);
    $pending = round(max(0.0, $totalAmt - $alreadyPaid), 2);
    if ($payAmt <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Please enter a valid amount.']);
        exit();
    }
    if ($payAmt > $pending) {
        echo json_encode(['status' => 'error', 'message' => 'Amount cannot be more than pending amount (' . number_format($pending, 2) . ').']);
        exit();
    }

    $newPaid = round($alreadyPaid + $payAmt, 2);
    $newDue = round(max(0.0, $totalAmt - $newPaid), 2);
    $payStatus = invoice_payment_status($totalAmt, $newPaid);
    $docSql = intval($invRow['doctor_id'] ?? 1);
    $methodEsc = mysqli_real_escape_string($conn, $payMethod);
    $dateEsc = mysqli_real_escape_string($conn, $payDate);
    $notesEsc = mysqli_real_escape_string($conn, $notes);

    mysqli_begin_transaction($conn);
    $okPay = mysqli_query($conn, "INSERT INTO payments (invoice_id, patient_id, doctor_id, amount, payment_method, payment_date, notes) VALUES ($invId, $id, $docSql, $payAmt, '$methodEsc', '$dateEsc', '$notesEsc')");
    $okInv = $okPay && mysqli_query($conn, "UPDATE invoices SET paid_amount = $newPaid, due_amount = $newDue, payment_status = '$payStatus', payment_method = '$methodEsc' WHERE id = $invId AND patient_id = $id");
    if ($okInv) {
        mysqli_commit($conn);
        echo json_encode(['status' => 'success', 'message' => 'Payment of ' . number_format($payAmt, 2) . ' received successfully!']);
    } else {
        $err = mysqli_error($conn);
        mysqli_rollback($conn);
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $err]);
    }
    exit();
}

// Handle Refund against Invoice AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'refund_patient_invoice_payment') {
    header('Content-Type: application/json');
    $invId = intval($_POST['invoice_id'] ?? 0);
    $refAmt = round(max(0.0, floatval($_POST['amount'] ?? 0)), 2);
    $refDate = trim($_POST['refund_date'] ?? date('Y-m-d'));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $refDate)) {
        $refDate = date('Y-m-d');
    }
    $refMethod = trim($_POST['refund_method'] ?? 'Cash');
    if (!in_array($refMethod, ['Cash', 'Bank', 'Wallet'], true)) {
        $refMethod = 'Cash';
    }
    $reason = trim($_POST['reason'] ?? '');

    if ($reason === '') {
        echo json_encode(['status' => 'error', 'message' => 'Please enter the reason for refund.']);
        exit();
    }
    if ($refAmt <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Please enter a valid refund amount.']);
        exit();
    }

    mysqli_begin_transaction($conn);
    $invRes = mysqli_query($conn, "SELECT * FROM invoices WHERE id = $invId AND patient_id = $id LIMIT 1 FOR UPDATE");
    if (!$invRes || !($invRow = mysqli_fetch_assoc($invRes))) {
        mysqli_rollback($conn);
        echo json_encode(['status' => 'error', 'message' => 'Invoice not found.']);
        exit();
    }
    $totalAmt = round(floatval($invRow['total_amount'] ?? 0), 2);
    $paidAmt = round(floatval($invRow['paid_amount'] ?? 0), 2);
    if ($refAmt > $paidAmt) {
        mysqli_rollback($conn);
        echo json_encode(['status' => 'error', 'message' => 'Refund cannot be more than the amount paid (' . number_format($paidAmt, 2) . ').']);
        exit();
    }

    $newPaid = round($paidAmt - $refAmt, 2);
    $newDue = round(max(0.0, $totalAmt - $newPaid), 2);
    $payStatus = invoice_payment_status($totalAmt, $newPaid);
    $methodEsc = mysqli_real_escape_string($conn, $refMethod);
    $dateEsc = mysqli_real_escape_string($conn, $refDate);
    $reasonEsc = mysqli_real_escape_string($conn, $reason);
    $curUid = intval($_SESSION['user_id'] ?? 0);
    $createdBySql = $curUid > 0 ? $curUid : 'NULL';

    $okRef = mysqli_query($conn, "INSERT INTO refunds (invoice_id, patient_id, amount, refund_method, refund_date, reason, created_by) VALUES ($invId, $id, $refAmt, '$methodEsc', '$dateEsc', '$reasonEsc', $createdBySql)");
    $okInv = $okRef && mysqli_query($conn, "UPDATE invoices SET paid_amount = $newPaid, due_amount = $newDue, payment_status = '$payStatus' WHERE id = $invId AND patient_id = $id");
    if ($okInv) {
        mysqli_commit($conn);
        echo json_encode(['status' => 'success', 'message' => 'Refund of ' . number_format($refAmt, 2) . ' recorded successfully!']);
    } else {
        $err = mysqli_error($conn);
        mysqli_rollback($conn);
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $err]);
    }
    exit();
}

// Handle Delete Receipt / Invoice Record AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_patient_invoice_receipt') {
    header('Content-Type: application/json');
    $invId = intval($_POST['invoice_id'] ?? 0);
    if ($invId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid invoice ID.']);
        exit();
    }

    $invRes = mysqli_query($conn, "SELECT id FROM invoices WHERE id = $invId AND patient_id = $id LIMIT 1");
    if (!$invRes || mysqli_num_rows($invRes) === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Record not found.']);
        exit();
    }

    mysqli_query($conn, "DELETE FROM payments WHERE invoice_id = $invId AND patient_id = $id");
    mysqli_query($conn, "DELETE FROM refunds WHERE invoice_id = $invId AND patient_id = $id");
    mysqli_query($conn, "DELETE FROM invoice_items WHERE invoice_id = $invId");
    if (mysqli_query($conn, "DELETE FROM invoices WHERE id = $invId AND patient_id = $id")) {
        // Unmark is_billed flags on linked Treatment Done & Package items so they become billable again
        $vRes = mysqli_query($conn, "SELECT id, treatment_done, package_details FROM patient_visits WHERE patient_id = $id");
        if ($vRes) {
            while ($vr = mysqli_fetch_assoc($vRes)) {
                $dones = json_decode($vr['treatment_done'] ?? '[]', true);
                $pkgs = json_decode($vr['package_details'] ?? '[]', true);
                $dc = false;
                $pc = false;
                if (is_array($dones)) {
                    foreach ($dones as &$di) {
                        if (intval($di['invoice_id'] ?? 0) === $invId) {
                            unset($di['is_billed'], $di['invoice_id'], $di['invoice_no']);
                            $dc = true;
                        }
                    }
                    unset($di);
                }
                if (is_array($pkgs)) {
                    foreach ($pkgs as &$pk) {
                        if (!empty($pk['items']) && is_array($pk['items'])) {
                            foreach ($pk['items'] as &$pi) {
                                if (intval($pi['invoice_id'] ?? 0) === $invId) {
                                    unset($pi['is_billed'], $pi['invoice_id'], $pi['invoice_no']);
                                    $pc = true;
                                }
                            }
                            unset($pi);
                        }
                    }
                    unset($pk);
                }
                $sets = [];
                if ($dc) $sets[] = "treatment_done = '" . mysqli_real_escape_string($conn, json_encode(array_values($dones))) . "'";
                if ($pc) $sets[] = "package_details = '" . mysqli_real_escape_string($conn, json_encode(array_values($pkgs))) . "'";
                if (!empty($sets)) {
                    mysqli_query($conn, "UPDATE patient_visits SET " . implode(', ', $sets) . " WHERE id = " . intval($vr['id']) . " AND patient_id = $id");
                }
            }
        }
        echo json_encode(['status' => 'success', 'message' => 'Receipt/Invoice deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Handle Update Patient Prescription Item AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_patient_prescription') {
    header('Content-Type: application/json');
    $visitId = intval($_POST['visit_id'] ?? 0);
    $rxIndex = intval($_POST['rx_index'] ?? -1);
    $visitDate = clean_input($conn, $_POST['visit_date'] ?? '');
    $updatedItem = json_decode($_POST['item_json'] ?? '', true);

    if ($visitId <= 0 || $rxIndex < 0 || empty($visitDate) || !is_array($updatedItem) || empty($updatedItem['drug_name'])) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid prescription data or date.']);
        exit();
    }

    $vRes = mysqli_query($conn, "SELECT prescriptions FROM patient_visits WHERE id = $visitId AND patient_id = $id LIMIT 1");
    if (!$vRes || !($vRow = mysqli_fetch_assoc($vRes))) {
        echo json_encode(['status' => 'error', 'message' => 'Visit record not found.']);
        exit();
    }

    $rawRxs = json_decode($vRow['prescriptions'] ?? '[]', true);
    if (!is_array($rawRxs) || !isset($rawRxs[$rxIndex])) {
        echo json_encode(['status' => 'error', 'message' => 'Prescription item not found.']);
        exit();
    }

    $rawRxs[$rxIndex] = $updatedItem;
    $newRxsEsc = mysqli_real_escape_string($conn, json_encode(array_values($rawRxs)));
    if (mysqli_query($conn, "UPDATE patient_visits SET visit_date = '$visitDate', prescriptions = '$newRxsEsc' WHERE id = $visitId AND patient_id = $id")) {
        echo json_encode(['status' => 'success', 'message' => 'Prescription updated successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'quick_book_appointment') {
    header('Content-Type: application/json');
    $aptDoctorId = intval($_POST['doctor_id'] ?? 0);
    $aptDate = clean_input($conn, $_POST['appointment_date'] ?? date('Y-m-d'));
    $aptStartTime = clean_input($conn, $_POST['start_time'] ?? '10:00');
    $aptDurationMin = intval($_POST['duration_min'] ?? 30);
    $aptEndTime = date('H:i:s', strtotime("+$aptDurationMin minutes", strtotime($aptStartTime)));
    $aptOperatory = clean_input($conn, $_POST['operatory'] ?? 'Chair 1');
    $aptChairNo = (stripos($aptOperatory, 'Chair 2') !== false) ? 2 : 1;
    $aptCat = clean_input($conn, $_POST['treatment_cat'] ?? 'Not Specified');
    $aptTreatment = clean_input($conn, $_POST['treatment'] ?? '');
    $aptNotes = clean_input($conn, $_POST['notes'] ?? '');

    $aptPurpose = trim($aptCat . ($aptTreatment !== '' ? ' - ' . $aptTreatment : ''));
    if (empty($aptPurpose) || $aptPurpose === 'Not Specified') {
        $aptPurpose = $aptTreatment !== '' ? $aptTreatment : 'General Dental Consultation';
    }

    if ($aptDoctorId <= 0 || empty($aptDate) || empty($aptStartTime)) {
        echo json_encode(['status' => 'error', 'message' => 'Doctor, Date and Start Time are required.']);
        exit();
    }

    if (!has_permission('appointment', 'entry', $aptDate, $aptDoctorId)) {
        echo json_encode(['status' => 'error', 'message' => 'You do not have permission to book an appointment!']);
        exit();
    }

    $unavail = find_doctor_unavailability($conn, $aptDoctorId, $aptDate, $aptStartTime, $aptEndTime);
    if ($unavail) {
        echo json_encode(['status' => 'error', 'message' => doctor_unavailability_message($conn, $aptDoctorId, $unavail)]);
        exit();
    }

    $insAptSql = "INSERT INTO appointments (patient_id, doctor_id, appointment_date, start_time, end_time, purpose, status, chair_no, notes)
                  VALUES ($id, $aptDoctorId, '$aptDate', '$aptStartTime', '$aptEndTime', '$aptPurpose', 'Scheduled', $aptChairNo, '$aptNotes')";

    if (mysqli_query($conn, $insAptSql)) {
        $newAptId = mysqli_insert_id($conn);
        $aptLabel = date('d M, Y', strtotime($aptDate)) . ' ' . date('h:i A', strtotime($aptStartTime)) . ' - ' . $aptPurpose;
        echo json_encode([
            'status' => 'success',
            'message' => 'Appointment booked successfully!',
            'appointment' => [
                'id' => $newAptId,
                'label' => $aptLabel
            ]
        ]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// Fetch dynamic master lists for modal
$allMedicalConditions = [];
$mcQ = mysqli_query($conn, "SELECT name FROM patient_medical_conditions ORDER BY sort_order ASC, name ASC");
if ($mcQ) {
    while ($r = mysqli_fetch_assoc($mcQ)) $allMedicalConditions[] = $r;
}

$allDentalConditions = [];
$dcQ = mysqli_query($conn, "SELECT id, name FROM patient_dental_conditions ORDER BY sort_order ASC, name ASC");
if ($dcQ) {
    while ($r = mysqli_fetch_assoc($dcQ)) $allDentalConditions[] = $r;
}

$allMedicationsList = [];
$medQ = mysqli_query($conn, "SELECT id, name FROM patient_medications ORDER BY sort_order ASC, name ASC");
if ($medQ) {
    while ($r = mysqli_fetch_assoc($medQ)) $allMedicationsList[] = $r;
}

$allDrugsList = [];
$drgQ = mysqli_query($conn, "SELECT id, drug_name, strength, drug_type, morning_qty, noon_qty, night_qty, duration_val, duration_unit, total_qty, food, language, instruction, notes FROM drug_masters WHERE is_active = 1 ORDER BY drug_name ASC");
if ($drgQ) {
    while ($r = mysqli_fetch_assoc($drgQ)) $allDrugsList[] = $r;
}

// Fetch Payment Mode sub-accounts (Bank, Cash, Wallet) from Settings
$paymentModeAccountsMap = [
    'Bank' => [],
    'Cash' => [],
    'Wallet' => []
];
$bnkQ = mysqli_query($conn, "SELECT id, bank_name, branch, account_no FROM bank_accounts WHERE is_active = 1 ORDER BY id ASC");
if ($bnkQ) {
    while ($br = mysqli_fetch_assoc($bnkQ)) {
        $lbl = trim($br['bank_name'] ?? '');
        if (!empty($br['branch'])) $lbl .= ' - ' . trim($br['branch']);
        if ($lbl !== '') {
            $paymentModeAccountsMap['Bank'][] = ['label' => $lbl, 'is_default' => 0];
        }
    }
}
$cshQ = mysqli_query($conn, "SELECT id, account_name, is_default FROM cash_accounts WHERE is_active = 1 ORDER BY is_default DESC, id ASC");
if ($cshQ) {
    while ($cr = mysqli_fetch_assoc($cshQ)) {
        $lbl = trim($cr['account_name'] ?? '');
        if ($lbl !== '') {
            $paymentModeAccountsMap['Cash'][] = ['label' => $lbl, 'is_default' => intval($cr['is_default'] ?? 0)];
        }
    }
}
$walQ = mysqli_query($conn, "SELECT id, account_name, is_default FROM wallets WHERE is_active = 1 ORDER BY is_default DESC, id ASC");
if ($walQ) {
    while ($wr = mysqli_fetch_assoc($walQ)) {
        $lbl = trim($wr['account_name'] ?? '');
        if ($lbl !== '') {
            $paymentModeAccountsMap['Wallet'][] = ['label' => $lbl, 'is_default' => intval($wr['is_default'] ?? 0)];
        }
    }
}

$allGPs = [];

// Fetch appointments
$appRes = mysqli_query($conn, "SELECT a.*, d.first_name, d.surname FROM appointments a LEFT JOIN doctors d ON a.doctor_id = d.id WHERE a.patient_id = $id ORDER BY a.appointment_date DESC, a.start_time DESC");
$appointmentsList = [];
if ($appRes) {
    while ($ar = mysqli_fetch_assoc($appRes)) {
        $appointmentsList[] = $ar;
    }
}

// Fetch active doctors for Visit Form
$allDoctorsList = [];
$docRes = mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname FROM doctors WHERE is_active = 1 AND (role IS NULL OR role != 'Staff') ORDER BY first_name ASC");
if ($docRes) {
    while ($dr = mysqli_fetch_assoc($docRes)) {
        $allDoctorsList[] = $dr;
    }
}

// Fetch active clinical note types & masters
$allClinicalNoteTypes = [];
$cntRes = mysqli_query($conn, "SELECT id, name FROM clinical_notes_types ORDER BY sort_order ASC, id ASC");
if ($cntRes) {
    while ($cnt = mysqli_fetch_assoc($cntRes)) {
        $allClinicalNoteTypes[] = $cnt;
    }
}

$allClinicalNotesList = [];
$cnRes = mysqli_query($conn, "SELECT cn.id, cn.type_id, cn.note, cn.remark, ct.name AS type_name FROM clinical_notes_masters cn LEFT JOIN clinical_notes_types ct ON cn.type_id = ct.id WHERE cn.is_active = 1 ORDER BY ct.sort_order ASC, cn.id DESC");
if ($cnRes) {
    while ($cn = mysqli_fetch_assoc($cnRes)) {
        $allClinicalNotesList[] = $cn;
    }
}

// Fetch active simple clinical master dropdowns & lists
$fetchSimpleActive = function ($tableName) use ($conn) {
    $rows = [];
    $q = mysqli_query($conn, "SELECT id, name FROM `$tableName` WHERE is_active = 1 ORDER BY sort_order ASC, name ASC");
    if ($q) {
        while ($r = mysqli_fetch_assoc($q)) {
            $rows[] = $r;
        }
    }
    return $rows;
};
$allSurfacesList = $fetchSimpleActive('surfaces');
$allPulpSensitivitiesList = $fetchSimpleActive('pulp_sensitivities');
$allConclusionsList = $fetchSimpleActive('clinical_conclusions');
$allChiefComplaintsList = $fetchSimpleActive('chief_complaints');
$allFindingsMasterList = $fetchSimpleActive('clinical_findings');
$allInvestigationsMasterList = $fetchSimpleActive('clinical_investigations');
$allDiagnosesMasterList = $fetchSimpleActive('clinical_diagnoses');

// Fetch active treatments (with category, unit & tax flags)
$allTreatmentsList = [];
$treatmentsByCategory = [];
$trMasterRes = mysqli_query($conn, "SELECT t.id, t.name, t.default_charges, t.is_per_unit, t.charges_include_tax, COALESCE(tc.name, 'General') AS category_name FROM treatments t LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id WHERE t.is_active = 1 ORDER BY category_name ASC, t.name ASC");
if ($trMasterRes) {
    while ($tm = mysqli_fetch_assoc($trMasterRes)) {
        $allTreatmentsList[] = $tm;
        $catKey = $tm['category_name'] ?: 'General';
        if (!isset($treatmentsByCategory[$catKey])) {
            $treatmentsByCategory[$catKey] = [];
        }
        $treatmentsByCategory[$catKey][] = $tm;
    }
}

// Fetch active packages & their treatments
$allPackagesList = [];
$packageItemsMap = [];
$pkgRes = mysqli_query($conn, "SELECT id, package_name, charges FROM packages WHERE is_active = 1 ORDER BY package_name ASC");
if ($pkgRes) {
    while ($pk = mysqli_fetch_assoc($pkgRes)) {
        $allPackagesList[] = $pk;
        $packageItemsMap[intval($pk['id'])] = [];
    }
}
$ptMapRes = mysqli_query($conn, "SELECT pt.package_id, pt.treatment_id, pt.charges, t.name AS treatment_name, t.default_charges FROM package_treatments pt LEFT JOIN treatments t ON pt.treatment_id = t.id ORDER BY pt.id ASC");
if ($ptMapRes) {
    while ($ptRow = mysqli_fetch_assoc($ptMapRes)) {
        $pid = intval($ptRow['package_id']);
        $unitChg = floatval($ptRow['charges']) > 0 ? floatval($ptRow['charges']) : floatval($ptRow['default_charges'] ?? 0);
        if (isset($packageItemsMap[$pid])) {
            $packageItemsMap[$pid][] = [
                'treatment_id' => intval($ptRow['treatment_id']),
                'treatment_name' => $ptRow['treatment_name'] ?: '-',
                'price' => $unitChg
            ];
        }
    }
}

// Fetch active prescription templates
$allRxTemplates = [];
$rxTplRes = mysqli_query($conn, "SELECT id, name, prescriptions FROM prescription_templates WHERE is_active = 1 ORDER BY name ASC");
if ($rxTplRes) {
    while ($rt = mysqli_fetch_assoc($rxTplRes)) {
        $allRxTemplates[] = $rt;
    }
}

// Fetch active instructions
$allInstructionsList = [];
$instRes = mysqli_query($conn, "SELECT id, name, instruction_text FROM instructions WHERE is_active = 1 ORDER BY name ASC");
if ($instRes) {
    while ($ins = mysqli_fetch_assoc($instRes)) {
        $allInstructionsList[] = $ins;
    }
}

// Fetch saved patient visits
$patientVisitsList = [];
$pvRes = mysqli_query($conn, "SELECT pv.*, d.title AS doc_title, d.first_name AS doc_first, d.surname AS doc_last FROM patient_visits pv LEFT JOIN doctors d ON pv.doctor_id = d.id WHERE pv.patient_id = $id ORDER BY pv.visit_date DESC, pv.id DESC");
if ($pvRes) {
    while ($pv = mysqli_fetch_assoc($pvRes)) {
        $patientVisitsList[] = $pv;
    }
}

// Fetch lists for Add Appointment Modal (from doctors table)
$allAptDoctorsList = get_active_doctors($conn);

$allAptOperatories = [];
$aptOpRes = mysqli_query($conn, "SELECT id, name FROM operatories WHERE status = 'Active' OR is_active = 1 ORDER BY id ASC");
if ($aptOpRes) {
    while ($aop = mysqli_fetch_assoc($aptOpRes)) {
        $allAptOperatories[] = $aop;
    }
}

$allAptCategories = [];
$aptCatRes = mysqli_query($conn, "SELECT id, name FROM treatment_categories WHERE status = 'Active' ORDER BY id ASC");
if ($aptCatRes) {
    while ($acat = mysqli_fetch_assoc($aptCatRes)) {
        $allAptCategories[] = $acat;
    }
}

$allAptTreatments = [];
$aptTrRes = mysqli_query($conn, "SELECT t.id, t.name, COALESCE(tc.name, 'Not Specified') AS category, 30 AS duration_min FROM treatments t LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id WHERE t.is_active = 1 ORDER BY t.name ASC");
if ($aptTrRes) {
    while ($atr = mysqli_fetch_assoc($aptTrRes)) {
        $allAptTreatments[] = $atr;
    }
}

// Fetch treatments
$treatmentsRes = mysqli_query($conn, "SELECT pt.*, d.first_name, d.surname FROM patient_treatments pt LEFT JOIN doctors d ON pt.doctor_id = d.id WHERE pt.patient_id = $id ORDER BY pt.id DESC");

// Charting tab rows: only treatment plan items added from the Dental Chart
$chartingRows = [];
$chartingDoctorNames = [];
foreach ($allDoctorsList as $cdDoc) {
    $cdPfx = !empty($cdDoc['title']) ? trim($cdDoc['title']) . ' ' : 'Dr. ';
    $chartingDoctorNames[intval($cdDoc['id'])] = preg_replace('/\s+/', ' ', trim($cdPfx . $cdDoc['first_name'] . ' ' . ($cdDoc['middle_name'] ?? '') . ' ' . $cdDoc['surname']));
}
foreach ($patientVisitsList as $cpv) {
    $cpvPlans = json_decode($cpv['treatment_plan'] ?? '[]', true);
    if (!is_array($cpvPlans)) {
        continue;
    }
    foreach ($cpvPlans as $cpvPlanIdx => $cpvPlan) {
        if (($cpvPlan['source'] ?? '') !== 'charting' || !is_array($cpvPlan['items'] ?? null)) {
            continue;
        }
        foreach ($cpvPlan['items'] as $cpvItemIdx => $cpvItem) {
            if (empty($cpvItem['treatment_name'])) {
                continue;
            }
            $chartingRows[] = [
                'visit_id' => intval($cpv['id']),
                'plan_index' => $cpvPlanIdx,
                'item_index' => $cpvItemIdx,
                'visit_date' => $cpv['visit_date'],
                'default_doc_id' => intval($cpv['doctor_id']),
                'doctor_name' => $chartingDoctorNames[intval($cpvItem['doctor_id'] ?? 0)] ?? ($chartingDoctorNames[intval($cpv['doctor_id'])] ?? '-'),
                'plan_name' => $cpvPlan['plan_name'] ?? 'Treatment Plan for Charting',
                'is_completed' => !empty($cpvItem['is_completed']),
                'item' => $cpvItem
            ];
        }
    }
}

// Fetch Docs & Images folders and uploaded documents for this patient
$patientDocFolders = [];
$pdfRes = mysqli_query($conn, "SELECT id, folder_name FROM patient_doc_folders WHERE patient_id = $id ORDER BY id ASC");
if ($pdfRes) {
    while ($pfr = mysqli_fetch_assoc($pdfRes)) {
        $patientDocFolders[] = $pfr;
    }
}

$patientDocumentsList = [];
$recordDocsCountMap = [];
$pdocRes = mysqli_query($conn, "SELECT id, folder_name, source_module, source_name, visit_id, pkg_index, entry_index, teeth, notes, file_name, file_path, file_size, created_at FROM patient_documents WHERE patient_id = $id ORDER BY id DESC");
if ($pdocRes) {
    while ($pdr = mysqli_fetch_assoc($pdocRes)) {
        $srcMod = trim($pdr['source_module'] ?? '');
        $srcName = trim($pdr['source_name'] ?? '');
        $vIdRef = $pdr['visit_id'] !== null ? intval($pdr['visit_id']) : null;
        $pIdxRef = $pdr['pkg_index'] !== null ? intval($pdr['pkg_index']) : null;
        $eIdxRef = $pdr['entry_index'] !== null ? intval($pdr['entry_index']) : null;
        if ($srcMod !== '' && $vIdRef !== null && $eIdxRef !== null) {
            $rKey = $srcMod . '_' . $vIdRef . '_' . ($pIdxRef !== null ? $pIdxRef : -1) . '_' . $eIdxRef;
            $recordDocsCountMap[$rKey] = ($recordDocsCountMap[$rKey] ?? 0) + 1;
        }
        $patientDocumentsList[] = [
            'id' => intval($pdr['id']),
            'folder_name' => $pdr['folder_name'] ?: 'Documents',
            'source_module' => $srcMod,
            'source_name' => $srcName,
            'visit_id' => $vIdRef,
            'pkg_index' => $pIdxRef,
            'entry_index' => $eIdxRef,
            'teeth' => $pdr['teeth'] ?? '',
            'notes' => $pdr['notes'] ?? '',
            'file_name' => $pdr['file_name'],
            'file_path' => $pdr['file_path'],
            'file_size' => intval($pdr['file_size'] ?? 0),
            'created_at_formatted' => !empty($pdr['created_at']) ? date('d M, Y', strtotime($pdr['created_at'])) : ''
        ];
    }
}

$legacyRecordFilesMap = [];

// Fetch invoices & receipts
$invRes = mysqli_query($conn, "SELECT i.*, d.title AS doc_title, d.first_name, d.surname FROM invoices i LEFT JOIN doctors d ON i.doctor_id = d.id WHERE i.patient_id = $id ORDER BY i.id DESC");

// Calculate total advance/paid amount
$totalPaid = 0;
$totalDue = 0;
$invoicesList = [];
if ($invRes) {
    while ($row = mysqli_fetch_assoc($invRes)) {
        $invoicesList[] = $row;
        $totalPaid += floatval($row['paid_amount'] ?? 0);
        $totalDue += floatval($row['due_amount'] ?? 0);
    }
}
$pendingAmount = $totalDue;
foreach ($patientVisitsList as $visit) {
    $doneItems = json_decode($visit['treatment_done'] ?? '[]', true);
    if (is_array($doneItems)) {
        foreach ($doneItems as $item) {
            if (!is_array($item) || empty($item['treatment_name']) || !empty($item['is_billed'])) {
                continue;
            }
            $pendingAmount += floatval($item['total'] ?? $item['charges'] ?? 0);
        }
    }

    $packageBlocks = json_decode($visit['package_details'] ?? '[]', true);
    if (is_array($packageBlocks)) {
        foreach ($packageBlocks as $package) {
            $packageItems = $package['items'] ?? [];
            if (!is_array($packageItems)) {
                continue;
            }
            foreach ($packageItems as $item) {
                if (!is_array($item) || empty($item['treatment_name']) || !empty($item['is_billed'])) {
                    continue;
                }
                $pendingAmount += floatval($item['total'] ?? $item['price'] ?? 0);
            }
        }
    }
}

$patientAdvance = get_patient_advance_balance($conn, $id);
$advanceLeft = round(max(0.0, $patientAdvance - $pendingAmount), 2);
$pendingAmount = round(max(0.0, $pendingAmount - $patientAdvance), 2);

// Fetch invoice items & payments for Bills/Receipts ledger modal
$invoiceItemsMap = [];
$iiRes = mysqli_query($conn, "SELECT ii.* FROM invoice_items ii INNER JOIN invoices i ON ii.invoice_id = i.id WHERE i.patient_id = $id ORDER BY ii.id ASC");
if ($iiRes) {
    while ($iiRow = mysqli_fetch_assoc($iiRes)) {
        $invoiceItemsMap[intval($iiRow['invoice_id'])][] = [
            'desc' => trim($iiRow['item_description'] ?? '-'),
            'tooth' => trim($iiRow['tooth_no'] ?? ''),
            'total' => floatval($iiRow['total_price'] ?? 0)
        ];
    }
}

$invoicePaymentsMap = [];
$ipRes = mysqli_query($conn, "SELECT p.invoice_id, p.amount, p.payment_method, p.payment_account, p.payment_date, d.title AS doc_title, d.first_name AS doc_first, d.surname AS doc_last FROM payments p LEFT JOIN doctors d ON d.id = p.doctor_id WHERE p.patient_id = $id ORDER BY p.payment_date ASC, p.id ASC");
if ($ipRes) {
    while ($ipRow = mysqli_fetch_assoc($ipRes)) {
        $ipMode = trim($ipRow['payment_method'] ?: 'Cash');
        if (!empty($ipRow['payment_account'])) {
            $ipMode .= ' (' . trim($ipRow['payment_account']) . ')';
        }
        $invoicePaymentsMap[intval($ipRow['invoice_id'])][] = [
            'date_formatted' => date('j M, Y', strtotime($ipRow['payment_date'])),
            'mode' => $ipMode,
            'doctor_name' => preg_replace('/\s+/', ' ', trim(($ipRow['doc_title'] ?? '') . ' ' . ($ipRow['doc_first'] ?? '') . ' ' . ($ipRow['doc_last'] ?? ''))),
            'amount' => floatval($ipRow['amount'] ?? 0)
        ];
    }
}

$invoiceNoMap = [];
foreach ($invoicesList as $invItem) {
    $invoiceNoMap[intval($invItem['id'])] = $invItem['invoice_no'] ?: strval($invItem['id']);
}

$refundsList = [];
$invoiceRefundsMap = [];
$invoiceRefundTotals = [];
$refRes = mysqli_query($conn, "SELECT * FROM refunds WHERE patient_id = $id ORDER BY refund_date ASC, id ASC");
if ($refRes) {
    while ($refRow = mysqli_fetch_assoc($refRes)) {
        $refInvId = intval($refRow['invoice_id']);
        $refRow['invoice_no'] = $invoiceNoMap[$refInvId] ?? strval($refInvId);
        $refRow['date_formatted'] = date('j M, Y', strtotime($refRow['refund_date']));
        $refundsList[] = $refRow;
        $invoiceRefundsMap[$refInvId][] = [
            'date_formatted' => $refRow['date_formatted'],
            'mode' => $refRow['refund_method'] ?: 'Cash',
            'amount' => floatval($refRow['amount'] ?? 0)
        ];
        $invoiceRefundTotals[$refInvId] = round(($invoiceRefundTotals[$refInvId] ?? 0) + floatval($refRow['amount'] ?? 0), 2);
    }
}

$billsLedgerEntries = [];
$paidInvoiceIdsInPayments = [];
foreach (array_reverse($invoicesList) as $invItem) {
    $invIdInt = intval($invItem['id']);
    $rawDate = !empty($invItem['invoice_date']) ? $invItem['invoice_date'] : date('Y-m-d', strtotime($invItem['created_at'] ?? 'now'));
    $docFull = trim(($invItem['doc_title'] ? $invItem['doc_title'] . ' ' : '') . ($invItem['first_name'] ?? '') . ' ' . ($invItem['surname'] ?? ''));
    if ($docFull === '') $docFull = 'Ankit I sirodaria';
    $billsLedgerEntries[] = [
        'key' => 'inv_' . $invIdInt,
        'type' => 'invoice',
        'sort_order' => 1,
        'id' => $invIdInt,
        'raw_date' => $rawDate,
        'date_formatted' => date('j M, Y', strtotime($rawDate)),
        'voucher' => 'Invoice #' . ($invItem['invoice_no'] ?: $invIdInt),
        'voucher_no' => ($invItem['invoice_no'] ?: strval($invIdInt)),
        'particular' => implode(', ', array_map(fn($x) => $x['desc'], $invoiceItemsMap[$invIdInt] ?? [])),
        'doctor_name' => $docFull,
        'items' => $invoiceItemsMap[$invIdInt] ?? [],
        'payments' => $invoicePaymentsMap[$invIdInt] ?? [],
        'refunds' => $invoiceRefundsMap[$invIdInt] ?? [],
        'mode_text' => '',
        'total_amount' => floatval($invItem['total_amount'] ?? 0),
        'paid_amount' => floatval($invItem['paid_amount'] ?? 0),
        'due_amount' => floatval($invItem['due_amount'] ?? 0),
        'payment_status' => $invItem['payment_status'] ?? '',
        'debit' => floatval($invItem['total_amount'] ?? 0),
        'credit' => 0.0
    ];
}

$payLedgerRes = mysqli_query($conn, "SELECT p.*, d.title AS doc_title, d.first_name, d.surname, i.doctor_id AS inv_doc_id, di.title AS inv_doc_title, di.first_name AS inv_doc_first, di.surname AS inv_doc_last FROM payments p LEFT JOIN doctors d ON p.doctor_id = d.id LEFT JOIN invoices i ON p.invoice_id = i.id LEFT JOIN doctors di ON i.doctor_id = di.id WHERE p.patient_id = $id ORDER BY p.payment_date ASC, p.id ASC");
if ($payLedgerRes) {
    while ($pr = mysqli_fetch_assoc($payLedgerRes)) {
        $payIdInt = intval($pr['id']);
        $paidInvoiceIdsInPayments[intval($pr['invoice_id'] ?? 0)] = true;
        $rawDate = !empty($pr['payment_date']) ? $pr['payment_date'] : date('Y-m-d', strtotime($pr['created_at'] ?? 'now'));
        $docFull = trim(($pr['doc_title'] ? $pr['doc_title'] . ' ' : '') . ($pr['first_name'] ?? '') . ' ' . ($pr['surname'] ?? ''));
        if ($docFull === '') {
            $docFull = trim(($pr['inv_doc_title'] ? $pr['inv_doc_title'] . ' ' : '') . ($pr['inv_doc_first'] ?? '') . ' ' . ($pr['inv_doc_last'] ?? ''));
        }
        if ($docFull === '') $docFull = 'Ankit I sirodaria';
        $modeLine = trim($pr['payment_method'] ?: 'Cash');
        if (!empty($pr['payment_account'])) {
            $modeLine .= ' (' . trim($pr['payment_account']) . ')';
        }
        if (!empty($pr['payment_additional_info'])) {
            $modeLine .= ' - ' . trim($pr['payment_additional_info']);
        }
        $payAmt = floatval($pr['amount'] ?? 0);
        $isAdvance = $pr['invoice_id'] === null;
        $billsLedgerEntries[] = [
            'key' => 'pay_' . $payIdInt,
            'type' => 'receipt',
            'is_advance' => $isAdvance,
            'sort_order' => 2,
            'id' => $payIdInt,
            'raw_date' => $rawDate,
            'date_formatted' => date('j M, Y', strtotime($rawDate)),
            'voucher' => ($isAdvance ? 'Advance Receipt #' : 'Receipt #') . $payIdInt,
            'voucher_no' => strval($payIdInt),
            'particular' => $modeLine,
            'doctor_name' => $docFull,
            'items' => [],
            'mode_text' => $modeLine,
            'notes' => trim($pr['notes'] ?? ''),
            'total_amount' => 0.0,
            'paid_amount' => $isAdvance ? $payAmt : 0.0,
            'due_amount' => 0.0,
            'debit' => 0.0,
            'credit' => $payAmt
        ];
    }
}

foreach (array_reverse($invoicesList) as $invItem) {
    $invIdInt = intval($invItem['id']);
    $paidAmt = round(floatval($invItem['paid_amount'] ?? 0) + ($invoiceRefundTotals[$invIdInt] ?? 0), 2);
    if ($paidAmt > 0 && !isset($paidInvoiceIdsInPayments[$invIdInt])) {
        $rawDate = !empty($invItem['invoice_date']) ? $invItem['invoice_date'] : date('Y-m-d', strtotime($invItem['created_at'] ?? 'now'));
        $docFull = trim(($invItem['doc_title'] ? $invItem['doc_title'] . ' ' : '') . ($invItem['first_name'] ?? '') . ' ' . ($invItem['surname'] ?? ''));
        if ($docFull === '') $docFull = 'Ankit I sirodaria';
        $modeLine = trim($invItem['payment_method'] ?: 'Cash');
        if (!empty($invItem['payment_account'])) {
            $modeLine .= ' (' . trim($invItem['payment_account']) . ')';
        }
        $billsLedgerEntries[] = [
            'key' => 'invpay_' . $invIdInt,
            'type' => 'receipt',
            'sort_order' => 2,
            'id' => $invIdInt,
            'raw_date' => $rawDate,
            'date_formatted' => date('j M, Y', strtotime($rawDate)),
            'voucher' => 'Receipt #' . ($invItem['invoice_no'] ?: $invIdInt),
            'voucher_no' => ($invItem['invoice_no'] ?: strval($invIdInt)),
            'particular' => $modeLine,
            'doctor_name' => $docFull,
            'items' => [],
            'mode_text' => $modeLine,
            'debit' => 0.0,
            'credit' => $paidAmt
        ];
    }
}

foreach ($refundsList as $refRow) {
    $refIdInt = intval($refRow['id']);
    $modeLine = trim($refRow['refund_method'] ?: 'Cash') . ' - Invoice #' . $refRow['invoice_no'];
    if (trim($refRow['reason'] ?? '') !== '') {
        $modeLine .= ' - ' . trim($refRow['reason']);
    }
    $billsLedgerEntries[] = [
        'key' => 'ref_' . $refIdInt,
        'type' => 'refund',
        'sort_order' => 3,
        'id' => $refIdInt,
        'raw_date' => $refRow['refund_date'],
        'date_formatted' => $refRow['date_formatted'],
        'voucher' => 'Refund #' . $refIdInt,
        'voucher_no' => strval($refIdInt),
        'particular' => $modeLine,
        'doctor_name' => '',
        'items' => [],
        'mode_text' => $modeLine,
        'debit' => floatval($refRow['amount'] ?? 0),
        'credit' => 0.0
    ];
}

usort($billsLedgerEntries, function ($a, $b) {
    $cmp = strcmp($a['raw_date'], $b['raw_date']);
    if ($cmp !== 0) return $cmp;
    if ($a['sort_order'] !== $b['sort_order']) return $a['sort_order'] <=> $b['sort_order'];
    return $a['id'] <=> $b['id'];
});

// Generate initials for avatar circle
$nameParts = explode(' ', trim($patient['name']));
$initials = '';
if (count($nameParts) >= 2) {
    $initials = strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[1], 0, 1));
} else {
    $initials = strtoupper(substr($patient['name'], 0, 2));
}

// Format Registration / Patient Since Date
$regDateFormatted = !empty($patient['registered_at']) ? date('d M, Y', strtotime($patient['registered_at'])) : date('d M, Y');

// Fetch master allergen lists
$allAllergenMasters = [];
$almQ = mysqli_query($conn, "SELECT allergy_type, allergen_name FROM allergy_masters WHERE is_active = 1 ORDER BY allergen_name ASC");
if ($almQ) {
    while ($alm = mysqli_fetch_assoc($almQ)) {
        $allAllergenMasters[] = $alm;
    }
}

// Fetch existing patient structured allergies
$existingPatientAllergies = [];
$paQ = mysqli_query($conn, "SELECT * FROM patient_allergies WHERE patient_id = $id ORDER BY id ASC");
if ($paQ) {
    while ($pa = mysqli_fetch_assoc($paQ)) {
        $existingPatientAllergies[] = $pa;
    }
}

$pageTitle = htmlspecialchars($patient['name']) . " - Profile";
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="patient-emr-container pb-4">
    <div class="container-fluid px-3">
        <div class="d-flex gap-3 align-items-start">
            <div class="emr-sidebar">
                <div class="emr-card">
                    <div class="emr-card-body">
                        <div class="d-flex gap-2">
                            <?php if (!empty($patient['photo']) && file_exists(__DIR__ . '/../../' . $patient['photo'])): ?>
                                <img src="../../<?php echo htmlspecialchars($patient['photo']); ?>" alt="Patient Photo" class="emr-avatar-circle object-fit-cover border">
                            <?php else: ?>
                                <div class="emr-avatar-circle">
                                    <?php echo htmlspecialchars($initials); ?>
                                </div>
                            <?php endif; ?>
                            <div class="min-w-0 flex-grow-1">
                                <div class="emr-patient-name text-truncate" title="<?php echo htmlspecialchars($patient['name']); ?>">

                                    <?php echo htmlspecialchars($patient['name']); ?>
                                </div>
                                <div class="emr-patient-sub">
                                    <?php echo htmlspecialchars($patient['gender']); ?>, <?php echo htmlspecialchars($patient['age'] ?? '20'); ?> years
                                </div>
                                <?php if (!empty($patient['patient_code'])): ?>
                                    <div class="emr-patient-uid">
                                        Code: <strong><?php echo htmlspecialchars($patient['patient_code']); ?></strong>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Phone -->
                        <div class="mt-3">
                            <div class="emr-contact-item">
                                <i class="fa-solid fa-phone"></i>
                                <span>+91 <?php echo htmlspecialchars($patient['phone']); ?></span>
                            </div>
                        </div>

                        <!-- Quick Tool Icons Bar -->
                        <div class="emr-quick-tools justify-content-between px-1">
                            <a href="<?php echo BASE_URL; ?>/calendar" class="emr-tool-btn" title="Calendar" aria-label="Open Calendar"><i class="fa-regular fa-calendar"></i></a>
                            <button type="button" class="emr-tool-btn" onclick="openBillsReceiptsModal()" title="Bills/Receipts"><i class="fa-solid fa-file-invoice"></i></button>
                            <button type="button" class="emr-tool-btn d-none" onclick="openPatientLedgerModal()" title="Ledger"><i class="fa-solid fa-bag-shopping"></i></button>
                            <a href="<?php echo BASE_URL; ?>/patients/edit?id=<?php echo $id; ?>" class="emr-tool-btn" title="Edit Patient"><i class="fa-solid fa-pen"></i></a>
                        </div>
                    </div>
                </div>

                <!-- Card 2: Relationship Section -->
                <div class="emr-card">
                    <div class="emr-card-body">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="fw-bold text-navy font-size-82">Relationship</span>
                            <div class="d-flex align-items-center gap-1 text-muted font-size-75">
                                <span><?php echo $regDateFormatted; ?></span>
                                <i class="fa-regular fa-circle-question"></i>
                            </div>
                        </div>

                        <div class="row g-2 font-size-75">
                            <div class="col-6">
                                <span class="text-muted d-block">Group</span>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars(($patientGroupName !== '' ? $patientGroupName : 'None') . $formatDiscountBadge($patientGroupDiscount)); ?></span>
                            </div>
                            <div class="col-6 text-end">
                                <span class="text-muted d-block">Ratecard</span>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars(($patientRatecardName !== '' ? $patientRatecardName : 'Standard') . $formatDiscountBadge($patientRatecardValue)); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Card 3: Active Status with Change link -->
                <div class="emr-card">
                    <div class="emr-card-body py-2 d-flex align-items-center justify-content-between">
                        <span class="text-success fw-bold font-size-80">Active</span>
                        <a href="<?php echo BASE_URL; ?>/patients/edit?id=<?php echo $id; ?>" class="text-primary font-size-75 text-decoration-none fw-semibold">Change</a>
                    </div>
                </div>
            </div>

            <!-- ================= RIGHT MAIN AREA ================= -->
            <div class="emr-main-content">

                <!-- TOP HEADER BANNER (Medical Information, Contact & Advance Payment) -->
                <div class="emr-banner-grid">
                    <!-- Banner Left & Middle: Medical Information -->
                    <div class="emr-banner-card">
                        <div class="emr-banner-left-row">
                            <!-- Medical Information -->
                            <div>
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <div class="emr-banner-title">
                                        <span>Medical Information</span>
                                        <span class="date">[<?php echo $regDateFormatted; ?>]</span>
                                        <button type="button" class="border-0 bg-transparent edit-icon p-0 ms-2" title="Edit Medical Info" onclick="openMedicalModal()"><i class="fa-solid fa-pen"></i></button>
                                    </div>
                                    <?php if (!empty($patient['blood_group']) && strcasecmp(trim($patient['blood_group']), 'Unknown') !== 0): ?>
                                        <div class="font-size-75 text-muted">
                                            Blood Group: <strong class="text-dark"><?php echo htmlspecialchars($patient['blood_group']); ?></strong>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="emr-med-list">
                                    <div><span class="item-label">History:</span> <span><?php echo htmlspecialchars($patient['medical_history'] ?: '-'); ?></span></div>
                                    <div><span class="item-label">Dental:</span> <span><?php echo htmlspecialchars($patient['dental_conditions'] ?: '-'); ?></span></div>
                                    <div><span class="item-label">Medications:</span> <span><?php echo htmlspecialchars($patient['current_medications'] ?: '-'); ?></span></div>
                                    <?php
                                    $displayAllergiesArr = [];
                                    if (!empty($patient['allergies'])) {
                                        foreach (explode(',', $patient['allergies']) as $ap) {
                                            $ap = trim($ap);
                                            if (!empty($ap) && !in_array($ap, $displayAllergiesArr)) $displayAllergiesArr[] = $ap;
                                        }
                                    }
                                    if (!empty($patient['drug_allergies'])) {
                                        foreach (explode(',', $patient['drug_allergies']) as $ap) {
                                            $ap = trim($ap);
                                            if (!empty($ap) && !in_array($ap, $displayAllergiesArr)) $displayAllergiesArr[] = $ap;
                                        }
                                    }
                                    if (!empty($existingPatientAllergies)) {
                                        foreach ($existingPatientAllergies as $ea) {
                                            if (!empty($ea['allergen']) && !in_array($ea['allergen'], $displayAllergiesArr)) {
                                                $displayAllergiesArr[] = $ea['allergen'];
                                            }
                                        }
                                    }
                                    $allergiesDisplayText = !empty($displayAllergiesArr) ? implode(', ', $displayAllergiesArr) : '-';
                                    ?>
                                    <div><span class="item-label">Allergies:</span> <span><?php echo htmlspecialchars($allergiesDisplayText); ?></span></div>
                                    <div><span class="item-label">Habits:</span> <span><?php echo htmlspecialchars($patient['habits'] ?: '-'); ?></span></div>
                                </div>
                            </div>

                            <!-- Contact (Source Type & Source Name) -->
                            <div class="emr-contact-summary">
                                <div class="sec-hdr">
                                    <span>Contact</span>
                                    <a href="<?php echo BASE_URL; ?>/patients/edit?id=<?php echo $id; ?>&step=basic" class="edit-icon" title="Edit Basic Info"><i class="fa-solid fa-pen"></i></a>
                                </div>
                                <div class="emr-contact-list">
                                    <div><span class="item-label">Source Type:</span> <span><?php echo htmlspecialchars(!empty($patient['source_type']) ? $patient['source_type'] : '-'); ?></span></div>
                                    <div><span class="item-label">Source Name:</span> <span><?php echo htmlspecialchars(resolve_patient_source_name($conn, $patient['source_type'] ?? '', $patient['source_name'] ?? '')); ?></span></div>
                                </div>
                                <?php if ($pendingAmount > 0): ?>
                                    <div class="emr-pending-highlight">
                                        <span>Pending Amount</span>
                                        <strong>₹<?php echo number_format($pendingAmount, 2); ?></strong>
                                        <?php if ($pendingAmount > 0): ?>
                                            <button type="button" class="btn btn-primary btn-sm ms-2" onclick="openCreateBillModal(true, <?php echo floatval($pendingAmount); ?>)">Pay</button>
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($advanceLeft > 0): ?>
                                    <div class="emr-pending-highlight" style="background:#ecfdf5;border-color:#a7f3d0;color:#047857;">
                                        <span>Advance Amount</span>
                                        <strong>₹<?php echo number_format($advanceLeft, 2); ?></strong>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- MAIN WORKSPACE TABS: VISITS, DOCS & IMAGES, MEMBERSHIP, CHARTING -->
                <div class="emr-card">
                    <div class="emr-nav-tabs">
                        <div class="emr-nav-item active" onclick="switchEmrTab('visits')">VISITS</div>
                        <div class="emr-nav-item" onclick="switchEmrTab('charting')">CHARTING</div>
                        <div class="emr-nav-item" onclick="switchEmrTab('docs')">DOCS & IMAGES</div>
                        <div class="emr-nav-item" onclick="switchEmrTab('payment')">PAYMENT</div>
                        <!-- <div class="emr-nav-item" onclick="switchEmrTab('membership')">MEMBERSHIP</div> -->
                        <div class="ms-auto d-flex align-items-center">
                            <button type="button" class="btn btn-sm btn-primary" onclick="printPatientSummary()" title="Print full patient summary">
                                <i class="fa-solid fa-print me-1"></i> Summary
                            </button>
                        </div>
                    </div>

                    <!-- TAB CONTENT: VISITS -->
                    <div id="tab_visits" class="p-3">
                        <!-- Visit Entry Form Design -->
                        <div class="visit-entry-card" id="visitEntryCard">
                            <form id="patientVisitEntryForm" onsubmit="savePatientVisit(event)">
                                <input type="hidden" name="action" value="save_patient_visit">
                                <input type="hidden" name="clinical_note_type" id="visitClinicalNoteTypeHidden" value="">
                                <input type="hidden" name="clinical_note" id="visitClinicalNoteSummaryHidden" value="">
                                <input type="hidden" name="clinical_details_json" id="visitClinicalDetailsJson" value="{}">
                                <input type="hidden" name="treatment_plan_json" id="visitTreatmentPlanJson" value="[]">
                                <input type="hidden" name="treatment_done_json" id="visitTreatmentDoneJson" value="[]">
                                <input type="hidden" name="prescriptions_json" id="visitPrescriptionsJson" value="[]">
                                <input type="hidden" name="package_id" id="visitPackageIdHidden" value="0">
                                <input type="hidden" name="package_name" id="visitPackageNameHidden" value="">
                                <input type="hidden" name="package_charges" id="visitPackageChargesHidden" value="0">
                                <input type="hidden" name="package_details_json" id="visitPackageDetailsJson" value="[]">

                                <!-- Top 3 Fields: Visit Date*, Doctor*, Appointment -->
                                <div class="visit-top-fields-grid">
                                    <div class="outline-field-wrap">
                                        <span class="outline-floating-label">Visit Date<span class="required-star">*</span></span>
                                        <div class="visit-date-input-wrap">
                                            <i class="fa-regular fa-calendar visit-date-cal-icon" onclick="const el = document.getElementById('visitDateInput'); if(el && el.showPicker){ el.showPicker(); } else if(el){ el.focus(); }"></i>
                                            <input type="date" id="visitDateInput" name="visit_date" class="outline-input visit-date-field" value="<?php echo date('Y-m-d'); ?>" required>
                                            <button type="button" class="visit-date-clear-btn" onclick="clearVisitDate()" title="Clear Date"><i class="fa-solid fa-xmark"></i></button>
                                        </div>
                                    </div>

                                    <div class="outline-field-wrap">
                                        <span class="outline-floating-label">Doctor<span class="required-star">*</span></span>
                                        <select name="doctor_id" id="visitDoctorSelect" class="outline-select" data-search-placeholder="Search Doctor" required>
                                            <option value="">Select Doctor</option>
                                            <?php foreach ($allDoctorsList as $dIdx => $docItem): ?>
                                                <?php
                                                $docPrefix = !empty($docItem['title']) ? trim($docItem['title']) . ' ' : 'Dr. ';
                                                $docFullName = trim($docPrefix . $docItem['first_name'] . ' ' . ($docItem['middle_name'] ?? '') . ' ' . $docItem['surname']);
                                                $docFullName = preg_replace('/\s+/', ' ', $docFullName);
                                                ?>
                                                <option value="<?php echo $docItem['id']; ?>" <?php echo $dIdx === 0 ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($docFullName); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="outline-field-wrap">
                                        <span class="outline-floating-label">Appointment</span>
                                        <select name="appointment_id" id="visitAppointmentSelect" class="outline-select" data-search-placeholder="Search Appointment" onchange="handleVisitAppointmentChange(this)">
                                            <option value="">Select Appointment</option>
                                            <option value="add_new">Add Appointment</option>
                                            <?php foreach ($appointmentsList as $aptItem): ?>
                                                <?php
                                                $aptText = date('d M, Y', strtotime($aptItem['appointment_date']));
                                                if (!empty($aptItem['start_time'])) {
                                                    $aptText .= ' ' . date('h:i A', strtotime($aptItem['start_time']));
                                                }
                                                if (!empty($aptItem['purpose'])) {
                                                    $aptText .= ' - ' . $aptItem['purpose'];
                                                }
                                                ?>
                                                <option value="<?php echo $aptItem['id']; ?>"><?php echo htmlspecialchars($aptText); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <!-- Update Medical History Link -->
                                <div class="visit-med-link-row">
                                    <button type="button" class="visit-med-link-btn" onclick="openMedicalModal()">Update Medical History, Habits, Allergies</button>
                                </div>

                                <!-- 6 Expandable Sections -->
                                <div class="visit-accordion-list">
                                    <!-- 1. Clinical Note -->
                                    <div class="visit-accordion-item">
                                        <button type="button" class="visit-section-bar" onclick="toggleVisitSection('clinical')">
                                            <span>Clinical Note</span>
                                            <i class="fa-solid fa-plus visit-section-plus" id="visitIcon_clinical"></i>
                                        </button>
                                        <div class="visit-section-body d-none" id="visitBody_clinical">
                                            <!-- Clinical Note Entries (Each card has its own Form + Options panel) -->
                                            <div class="cn-entries-container" id="cnEntriesContainer"></div>
                                            <div class="cn-add-more-bar">
                                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="addClinicalNoteEntry()">
                                                    <i class="fa-solid fa-plus me-1"></i> Add More
                                                </button>
                                            </div>

                                            <!-- Reusable Template for Clinical Note Card -->
                                            <template id="cnEntryTemplate">
                                                <div class="cn-entry-card" onclick="setActiveCnCard(this)">
                                                    <div class="cn-card-top-bar">
                                                        <button type="button" class="cn-clear-btn" onclick="event.stopPropagation(); removeOrClearCnCard(this)" title="Remove / Clear Clinical Note">
                                                            <i class="fa-solid fa-trash-can"></i>
                                                        </button>
                                                    </div>
                                                    <div class="cn-split-grid">
                                                        <!-- Left Form Pane -->
                                                        <div class="cn-left-pane">

                                                            <!-- Doctor* -->
                                                            <div class="outline-field-wrap">
                                                                <span class="outline-floating-label">Doctor<span class="required-star">*</span></span>
                                                                <select class="outline-select cn-doctor-select" data-search-placeholder="Search Doctor">
                                                                    <option value="">Select Doctor</option>
                                                                    <?php foreach ($allDoctorsList as $dIdx => $docItem): ?>
                                                                        <?php
                                                                        $docPrefix = !empty($docItem['title']) ? trim($docItem['title']) . ' ' : 'Dr. ';
                                                                        $docFullName = preg_replace('/\s+/', ' ', trim($docPrefix . $docItem['first_name'] . ' ' . ($docItem['middle_name'] ?? '') . ' ' . $docItem['surname']));
                                                                        ?>
                                                                        <option value="<?php echo $docItem['id']; ?>" <?php echo $dIdx === 0 ? 'selected' : ''; ?>>
                                                                            <?php echo htmlspecialchars($docFullName); ?>
                                                                        </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>

                                                            <!-- Teeth & Surface -->
                                                            <div class="cn-two-col-grid">
                                                                <div class="outline-field-wrap mb-0 cn-teeth-picker-wrap">
                                                                    <span class="outline-floating-label">Teeth</span>
                                                                    <input type="text" class="outline-input cn-teeth-input" placeholder="Teeth" autocomplete="off" onfocus="openCnTeethDropdownForCard(this)" onclick="event.stopPropagation(); openCnTeethDropdownForCard(this);" oninput="syncCnTeethButtonsForCard(this.closest('.cn-entry-card'))">

                                                                    <!-- FDI Tooth Picker Dropdown -->
                                                                    <div class="cn-teeth-dropdown d-none" onclick="event.stopPropagation()">
                                                                        <div class="cn-teeth-quad-grid">
                                                                            <!-- Upper Right (UR) -->
                                                                            <div class="cn-teeth-quad-cell cn-teeth-quad-ur">
                                                                                <div class="cn-teeth-subrow">
                                                                                    <button type="button" class="cn-quad-btn" data-quad="UR" onclick="toggleCnQuadrantInCard(this, 'UR')">UR</button>
                                                                                    <div class="cn-teeth-deciduous-right">
                                                                                        <?php foreach ([55, 54, 53, 52, 51] as $tNum): ?>
                                                                                            <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                                                        <?php endforeach; ?>
                                                                                    </div>
                                                                                </div>
                                                                                <div class="cn-teeth-subrow cn-teeth-subrow-right">
                                                                                    <?php foreach ([18, 17, 16, 15, 14, 13, 12, 11] as $tNum): ?>
                                                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                                                    <?php endforeach; ?>
                                                                                </div>
                                                                            </div>

                                                                            <!-- Upper Left (UL) -->
                                                                            <div class="cn-teeth-quad-cell cn-teeth-quad-ul">
                                                                                <div class="cn-teeth-subrow">
                                                                                    <?php foreach ([61, 62, 63, 64, 65] as $tNum): ?>
                                                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                                                    <?php endforeach; ?>
                                                                                    <button type="button" class="cn-quad-btn cn-quad-btn-right" data-quad="UL" onclick="toggleCnQuadrantInCard(this, 'UL')">UL</button>
                                                                                </div>
                                                                                <div class="cn-teeth-subrow">
                                                                                    <?php foreach ([21, 22, 23, 24, 25, 26, 27, 28] as $tNum): ?>
                                                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                                                    <?php endforeach; ?>
                                                                                </div>
                                                                            </div>

                                                                            <!-- Lower Right (LR) -->
                                                                            <div class="cn-teeth-quad-cell cn-teeth-quad-lr">
                                                                                <div class="cn-teeth-subrow cn-teeth-subrow-right">
                                                                                    <?php foreach ([48, 47, 46, 45, 44, 43, 42, 41] as $tNum): ?>
                                                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                                                    <?php endforeach; ?>
                                                                                </div>
                                                                                <div class="cn-teeth-subrow">
                                                                                    <button type="button" class="cn-quad-btn" data-quad="LR" onclick="toggleCnQuadrantInCard(this, 'LR')">LR</button>
                                                                                    <div class="cn-teeth-deciduous-right">
                                                                                        <?php foreach ([85, 84, 83, 82, 81] as $tNum): ?>
                                                                                            <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                                                        <?php endforeach; ?>
                                                                                    </div>
                                                                                </div>
                                                                            </div>

                                                                            <!-- Lower Left (LL) -->
                                                                            <div class="cn-teeth-quad-cell cn-teeth-quad-ll">
                                                                                <div class="cn-teeth-subrow">
                                                                                    <?php foreach ([31, 32, 33, 34, 35, 36, 37, 38] as $tNum): ?>
                                                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                                                    <?php endforeach; ?>
                                                                                </div>
                                                                                <div class="cn-teeth-subrow">
                                                                                    <?php foreach ([71, 72, 73, 74, 75] as $tNum): ?>
                                                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                                                    <?php endforeach; ?>
                                                                                    <button type="button" class="cn-quad-btn cn-quad-btn-right" data-quad="LL" onclick="toggleCnQuadrantInCard(this, 'LL')">LL</button>
                                                                                </div>
                                                                            </div>
                                                                        </div>

                                                                        <div class="cn-teeth-footer">
                                                                            <button type="button" class="cn-full-mouth-btn" onclick="toggleCnFullMouthInCard(this)">Full Mouth</button>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                                <div class="outline-field-wrap mb-0">
                                                                    <span class="outline-floating-label">Surface</span>
                                                                    <select class="outline-select cn-surface-select" data-search-placeholder="Search Surface" data-creatable-table="surfaces">
                                                                        <option value="">Select Surface</option>
                                                                        <?php foreach ($allSurfacesList as $surfRow): ?>
                                                                            <option value="<?php echo htmlspecialchars($surfRow['name']); ?>"><?php echo htmlspecialchars($surfRow['name']); ?></option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                </div>
                                                            </div>

                                                            <!-- Pain On Palpation & TOP -->
                                                            <div class="cn-two-col-grid">
                                                                <div class="outline-field-wrap mb-0">
                                                                    <span class="outline-floating-label">Pain On Palpation</span>
                                                                    <select class="outline-select cn-pain-palpation-select" data-search-placeholder="Search...">
                                                                        <option value="">Select Pain On Palpation</option>
                                                                        <option value="Yes">Yes</option>
                                                                        <option value="No">No</option>
                                                                    </select>
                                                                </div>
                                                                <div class="outline-field-wrap mb-0">
                                                                    <span class="outline-floating-label">TOP</span>
                                                                    <select class="outline-select cn-top-select" data-search-placeholder="Search...">
                                                                        <option value="">Select TOP</option>
                                                                        <option value="Yes">Yes</option>
                                                                        <option value="No">No</option>
                                                                    </select>
                                                                </div>
                                                            </div>

                                                            <!-- Pulp Sensitivity & Conclusion -->
                                                            <div class="cn-two-col-grid">
                                                                <div class="outline-field-wrap mb-0">
                                                                    <span class="outline-floating-label">Pulp Sensitivity</span>
                                                                    <select class="outline-select cn-pulp-sensitivity-select" data-search-placeholder="Search Pulp Sensitivity" data-creatable-table="pulp_sensitivities">
                                                                        <option value="">Select Pulp Sensitivity</option>
                                                                        <?php foreach ($allPulpSensitivitiesList as $psRow): ?>
                                                                            <option value="<?php echo htmlspecialchars($psRow['name']); ?>"><?php echo htmlspecialchars($psRow['name']); ?></option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                </div>
                                                                <div class="outline-field-wrap mb-0">
                                                                    <span class="outline-floating-label">Conclusion</span>
                                                                    <select class="outline-select cn-conclusion-select" data-search-placeholder="Search Conclusion" data-creatable-table="clinical_conclusions">
                                                                        <option value="">Select Conclusion</option>
                                                                        <?php foreach ($allConclusionsList as $concRow): ?>
                                                                            <option value="<?php echo htmlspecialchars($concRow['name']); ?>"><?php echo htmlspecialchars($concRow['name']); ?></option>
                                                                        <?php endforeach; ?>
                                                                    </select>
                                                                </div>
                                                            </div>

                                                            <!-- Vitals Box -->
                                                            <div class="cn-vitals-box">
                                                                <div class="cn-vitals-header" onclick="toggleCnVitalsInCard(this)">
                                                                    <span>Vitals</span>
                                                                    <i class="fa-solid fa-chevron-up text-primary cn-vitals-chevron"></i>
                                                                </div>
                                                                <div class="cn-vitals-grid">
                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-resp-rate" placeholder="Respiratory Rate">
                                                                        <span class="cn-vital-unit-suffix">bpm</span>
                                                                    </div>
                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-heart-rate" placeholder="Heart Rate">
                                                                        <span class="cn-vital-unit-suffix">bpm</span>
                                                                    </div>
                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-plain cn-vital-o2" placeholder="O2 % BldC Oximetry">
                                                                    </div>
                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-plain cn-vital-temp" placeholder="Body Temperature">
                                                                    </div>
                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-bp-sys" placeholder="BP Systolic">
                                                                        <span class="cn-vital-unit-suffix">mmHg</span>
                                                                    </div>
                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-bp-dia" placeholder="BP Diastolic">
                                                                        <span class="cn-vital-unit-suffix">mmHg</span>
                                                                    </div>

                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-bs-fasting" placeholder="Blood Sugar Fasting">
                                                                        <span class="cn-vital-unit-suffix">mg/dL</span>
                                                                    </div>
                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-bs-pp" placeholder="Blood Sugar Postprandial">
                                                                        <span class="cn-vital-unit-suffix">mg/dL</span>
                                                                    </div>
                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-plain cn-vital-height" placeholder="Height">
                                                                    </div>
                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-plain cn-vital-height-lying" placeholder="Height (Lying)">
                                                                    </div>
                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-plain cn-vital-weight" placeholder="Weight Measured">
                                                                    </div>
                                                                    <div class="cn-vital-unit-wrap">
                                                                        <input type="text" class="outline-input cn-vital-plain cn-vital-head-circ" placeholder="Head Circumference">
                                                                    </div>
                                                                </div>
                                                            </div>

                                                            <!-- Chief Complaint -->
                                                            <div class="outline-field-wrap">
                                                                <span class="outline-floating-label">Chief Complaint</span>
                                                                <input type="text" class="outline-input cn-chief-complaint" placeholder="Chief Complaint" onfocus="focusCnField(this, 'Complaints')">
                                                            </div>

                                                            <!-- Findings -->
                                                            <div class="outline-field-wrap">
                                                                <span class="outline-floating-label">Findings</span>
                                                                <input type="text" class="outline-input cn-findings" placeholder="Findings" onfocus="focusCnField(this, 'Findings')">
                                                            </div>

                                                            <!-- Investigation -->
                                                            <div class="outline-field-wrap">
                                                                <span class="outline-floating-label">Investigation</span>
                                                                <input type="text" class="outline-input cn-investigation" placeholder="Investigation" onfocus="focusCnField(this, 'Investigations')">
                                                            </div>

                                                            <!-- Diagnosis -->
                                                            <div class="outline-field-wrap">
                                                                <span class="outline-floating-label">Diagnosis</span>
                                                                <input type="text" class="outline-input cn-diagnosis" placeholder="Diagnosis" onfocus="focusCnField(this, 'Diagnoses')">
                                                            </div>

                                                            <!-- Notes -->
                                                            <div class="outline-field-wrap mb-0">
                                                                <span class="outline-floating-label">Notes</span>
                                                                <textarea class="outline-textarea cn-notes" placeholder="Notes" onfocus="focusCnField(this, 'Notes')"></textarea>
                                                            </div>
                                                        </div>

                                                        <!-- Right Options Panel (Per Individual Clinical Note Card) -->
                                                        <div class="cn-right-pane">
                                                            <div class="outline-field-wrap">
                                                                <span class="outline-floating-label">Options</span>
                                                                <select class="outline-select cn-options-type-select" data-search-placeholder="Search Options" onchange="renderCnOptionsListForCard(this.closest('.cn-entry-card'))">
                                                                    <option value="Complaints" selected>Chief Complaint</option>
                                                                    <option value="Findings">Findings</option>
                                                                    <option value="Investigations">Investigation</option>
                                                                    <option value="Diagnoses">Diagnosis</option>
                                                                    <option value="Notes">Notes</option>
                                                                </select>
                                                            </div>

                                                            <div class="cn-options-search-wrap">
                                                                <i class="fa-solid fa-magnifying-glass cn-options-search-icon"></i>
                                                                <input type="text" class="cn-options-search-input" placeholder="Search" oninput="renderCnOptionsListForCard(this.closest('.cn-entry-card'))">
                                                                <button type="button" class="cn-options-search-clear" onclick="clearCnCardSearch(this)" title="Clear Search">
                                                                    <i class="fa-solid fa-xmark"></i>
                                                                </button>
                                                            </div>

                                                            <ul class="cn-options-list"></ul>
                                                        </div>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>

                                    <!-- 2. Treatment Plan -->
                                    <div class="visit-accordion-item">
                                        <button type="button" class="visit-section-bar" onclick="toggleVisitSection('treatment_plan')">
                                            <span>Treatment Plan</span>
                                            <i class="fa-solid fa-plus visit-section-plus" id="visitIcon_treatment_plan"></i>
                                        </button>
                                        <div class="visit-section-body d-none" id="visitBody_treatment_plan">
                                            <div class="tp-section-scroll">
                                                <div class="tp-columns-header">
                                                    <span></span>
                                                    <span>Tooth</span>
                                                    <span class="tp-col-treatment-head">
                                                        <span>Treatment</span>
                                                        <button type="button" class="tp-col-add-btn" onclick="addTpRowToActivePlan()" title="Add Treatment">[ + ]</button>
                                                    </span>
                                                    <span class="text-end">Price</span>
                                                    <span class="text-center">Units</span>
                                                    <span class="text-end">Total</span>
                                                    <span class="tp-col-notes-head">Notes</span>
                                                    <span></span>
                                                </div>
                                                <div id="visitPlansContainer"></div>
                                            </div>
                                            <div class="tp-add-plan-bar">
                                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="addTreatmentPlanCard()">
                                                    <i class="fa-solid fa-plus me-1"></i> Add Plan
                                                </button>
                                            </div>

                                            <!-- Reusable Template for Treatment Plan Card -->
                                            <template id="tpPlanCardTemplate">
                                                <div class="tp-plan-card" onclick="setActiveTpCard(this)">
                                                    <div class="tp-plan-header">
                                                        <div class="tp-plan-header-inputs">
                                                            <input type="text" class="outline-input tp-plan-name-input" value="Treatment Plan A" placeholder="Plan Name">                                                        </div>
                                                        <div class="tp-plan-header-actions">
                                                            <button type="button" class="tp-add-row-inline-btn" onclick="event.stopPropagation(); addTpRowToPlan(this.closest('.tp-plan-card'))" title="Add Treatment Row">
                                                                <i class="fa-solid fa-plus"></i> Treatment
                                                            </button>
                                                            <button type="button" class="tp-delete-plan-btn" onclick="event.stopPropagation(); removeOrClearTpPlan(this)" title="Remove Plan">
                                                                <i class="fa-solid fa-trash-can"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <div class="tp-rows-container"></div>
                                                    <div class="tp-plan-total-row">
                                                        <span></span>
                                                        <span></span>
                                                        <span></span>
                                                        <span></span>
                                                        <span class="tp-total-label">Total</span>
                                                        <span class="tp-plan-total-grand">0.00</span>
                                                        <span></span>
                                                        <span></span>
                                                    </div>
                                                </div>
                                            </template>

                                            <!-- Reusable Template for Single Treatment Plan Row -->
                                            <template id="tpRowTemplate">
                                                <div class="tp-treatment-row">
                                                    <div class="tp-row-doc-wrap">
                                                        <input type="hidden" class="tp-row-doc-id" value="">
                                                        <button type="button" class="tp-row-doc-btn" onclick="event.stopPropagation(); toggleTpRowDocPopover(this)" title="Select Doctor">
                                                            <i class="fa-solid fa-user-doctor"></i>
                                                        </button>
                                                        <div class="tp-row-doc-popover d-none" onclick="event.stopPropagation()">
                                                            <select class="outline-select no-search-select tp-row-doc-select" onchange="onTpRowDocSelectChange(this)">
                                                                <?php foreach ($allDoctorsList as $dIdx => $docItem): ?>
                                                                    <?php
                                                                    $docPrefix = !empty($docItem['title']) ? trim($docItem['title']) . ' ' : 'Dr. ';
                                                                    $docFullName = preg_replace('/\s+/', ' ', trim($docPrefix . $docItem['first_name'] . ' ' . ($docItem['middle_name'] ?? '') . ' ' . $docItem['surname']));
                                                                    ?>
                                                                    <option value="<?php echo $docItem['id']; ?>" <?php echo $dIdx === 0 ? 'selected' : ''; ?>>
                                                                        <?php echo htmlspecialchars($docFullName); ?>
                                                                    </option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <div class="tp-tooth-picker-wrap">
                                                        <input type="text" class="outline-input tp-tooth-input" placeholder="#" autocomplete="off" onfocus="openTpTeethDropdownForRow(this)" onclick="event.stopPropagation(); openTpTeethDropdownForRow(this);" oninput="onTpToothTextInput(this)">
                                                    </div>
                                                    <div class="tp-treatment-select-wrap">
                                                        <div class="outline-field-wrap mb-0">
                                                            <span class="outline-floating-label">Select Treatment</span>
                                                            <select class="outline-select tp-treatment-select" data-search-placeholder="Search Treatment" onchange="onTpTreatmentChange(this)">
                                                                <option value="">Select Treatment</option>
                                                                <?php foreach ($treatmentsByCategory as $catName => $catItems): ?>
                                                                    <optgroup label="<?php echo htmlspecialchars($catName); ?>">
                                                                        <?php foreach ($catItems as $trOpt): ?>
                                                                            <option value="<?php echo $trOpt['id']; ?>"
                                                                                data-name="<?php echo htmlspecialchars($trOpt['name']); ?>"
                                                                                data-charges="<?php echo htmlspecialchars($trOpt['default_charges'] ?? 0); ?>"
                                                                                data-per-unit="<?php echo intval($trOpt['is_per_unit'] ?? 1); ?>"
                                                                                data-include-tax="<?php echo intval($trOpt['charges_include_tax'] ?? 0); ?>">
                                                                                <?php echo htmlspecialchars($trOpt['name']); ?>
                                                                            </option>
                                                                        <?php endforeach; ?>
                                                                    </optgroup>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                    </div>
                                                    <input type="text" class="outline-input tp-price-input tp-readonly-input text-end" value="0.00" readonly>
                                                    <input type="text" class="outline-input tp-units-input tp-readonly-input text-center" value="1" readonly>
                                                    <input type="hidden" class="tp-disc-pct-input" value="0.00">
                                                    <input type="hidden" class="tp-disc-amt-input" value="0.00">
                                                    <input type="hidden" class="tp-net-input" value="0.00">
                                                    <input type="text" class="outline-input tp-total-input tp-readonly-input text-end" value="0.00" readonly>
                                                    <input type="text" class="outline-input tp-notes-input" placeholder="Plan Notes">
                                                    <div class="tp-row-actions">
                                                        <button type="button" class="tp-row-copy-btn d-none" onclick="duplicateTdRow(this)" title="Duplicate Treatment">
                                                            <i class="fa-regular fa-copy"></i>
                                                        </button>
                                                        <button type="button" class="tp-row-remove-btn" onclick="removeTpRow(this)" title="Remove Treatment">
                                                            <i class="fa-solid fa-trash-can"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>

                                    <!-- 3. Treatment Done -->
                                    <div class="visit-accordion-item">
                                        <button type="button" class="visit-section-bar" onclick="toggleVisitSection('treatment_done')">
                                            <span>Treatment Done</span>
                                            <i class="fa-solid fa-plus visit-section-plus" id="visitIcon_treatment_done"></i>
                                        </button>
                                        <div class="visit-section-body d-none" id="visitBody_treatment_done">
                                            <div class="tp-section-scroll td-section-wrap">
                                                <div class="tp-columns-header">
                                                    <span></span>
                                                    <span>Tooth</span>
                                                    <span class="tp-col-treatment-head">
                                                        <span>Treatment</span>
                                                        <button type="button" class="tp-col-add-btn" onclick="addTreatmentDoneRow()" title="Add Treatment Done">[ + ]</button>
                                                    </span>
                                                    <span class="text-end">Price</span>
                                                    <span class="text-center">Units</span>
                                                    <span class="text-end">Total</span>
                                                    <span class="tp-col-notes-head">Notes</span>
                                                    <span></span>
                                                </div>
                                                <div class="td-done-card" id="visitDoneCard">
                                                    <div id="visitDoneRowsContainer" class="tp-rows-container"></div>
                                                    <div class="tp-plan-total-row">
                                                        <span></span>
                                                        <span></span>
                                                        <span></span>
                                                        <span></span>
                                                        <span class="tp-total-label">Total</span>
                                                        <span class="tp-plan-total-grand">0.00</span>
                                                        <span></span>
                                                        <span></span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- 4. Package -->
                                    <div class="visit-accordion-item">
                                        <button type="button" class="visit-section-bar" onclick="toggleVisitSection('package')">
                                            <span>Package</span>
                                            <i class="fa-solid fa-plus visit-section-plus" id="visitIcon_package"></i>
                                        </button>
                                        <div class="visit-section-body d-none" id="visitBody_package">
                                            <div id="visitPackageCardsContainer"></div>

                                            <template id="pkgEntryCardTemplate">
                                                <div class="pkg-entry-card">
                                                    <div class="pkg-select-top-row">
                                                        <div class="outline-field-wrap mb-0">
                                                            <span class="outline-floating-label">Select Package<span class="required-star">*</span></span>
                                                            <select class="outline-select pkg-select" data-search-placeholder="Search Package" onchange="onVisitPackageSelectChange(this)">
                                                                <option value="">Select Package</option>
                                                                <?php foreach ($allPackagesList as $pkgItem): ?>
                                                                    <option value="<?php echo $pkgItem['id']; ?>" data-name="<?php echo htmlspecialchars($pkgItem['package_name']); ?>" data-charges="<?php echo htmlspecialchars($pkgItem['charges']); ?>">
                                                                        <?php echo htmlspecialchars($pkgItem['package_name']); ?>
                                                                    </option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                        </div>
                                                        <button type="button" class="pkg-clear-btn" onclick="removeOrClearPackageCard(this)" title="Remove / Clear Package">
                                                            <i class="fa-regular fa-circle-xmark"></i>
                                                        </button>
                                                    </div>

                                                    <div class="pkg-details-box d-none">
                                                        <div class="pkg-columns-header">
                                                            <span>Tooth</span>
                                                            <span>Treatment</span>
                                                            <span class="text-end">Price</span>
                                                            <span class="text-end">Total</span>
                                                        </div>
                                                        <div class="pkg-items-container"></div>
                                                        <div class="pkg-summary-wrap">
                                                            <div class="pkg-summary-row">
                                                                <span class="pkg-summary-label">Total</span>
                                                                <span class="pkg-summary-val pkg-sum-price">0.00</span>
                                                                <span class="pkg-summary-val pkg-sum-total">0.00</span>
                                                            </div>
                                                            <div class="pkg-summary-row">
                                                                <span class="pkg-summary-label">Discount</span>
                                                                <span></span>
                                                                <span class="pkg-summary-val pkg-sum-discount">0.00</span>
                                                            </div>
                                                            <div class="pkg-summary-row">
                                                                <span class="pkg-summary-label">Net Amount</span>
                                                                <span></span>
                                                                <span class="pkg-summary-val pkg-sum-net">0.00</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>

                                    <!-- 5. Prescriptions -->
                                    <div class="visit-accordion-item">
                                        <button type="button" class="visit-section-bar" onclick="toggleVisitSection('prescriptions')">
                                            <span>Prescriptions</span>
                                            <i class="fa-solid fa-plus visit-section-plus" id="visitIcon_prescriptions"></i>
                                        </button>
                                        <div class="visit-section-body d-none" id="visitBody_prescriptions">
                                            <div class="row g-2 rx-template-bar">
                                                <div class="col-md-6">
                                                    <div class="outline-field-wrap mb-0">
                                                        <span class="outline-floating-label">Prescription Template</span>
                                                        <select id="visitRxTemplateSelect" class="outline-select" data-search-placeholder="Search Template" onchange="applyVisitRxTemplate(this)">
                                                            <option value="">Select Template (Optional)</option>
                                                            <?php foreach ($allRxTemplates as $tplItem): ?>
                                                                <option value="<?php echo $tplItem['id']; ?>" data-rx="<?php echo htmlspecialchars($tplItem['prescriptions'] ?? '[]'); ?>">
                                                                    <?php echo htmlspecialchars($tplItem['name']); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="rx-section-scroll">
                                                <div class="rx-columns-header">
                                                    <span class="rx-col-drug-head">
                                                        <span>Drug</span>
                                                        <button type="button" class="tp-col-add-btn" onclick="addVisitRxRow()" title="Add Drug">[ + ]</button>
                                                    </span>
                                                    <span class="rx-col-dosage-head">Dosage</span>
                                                    <span class="rx-col-duration-head">Duration</span>
                                                </div>
                                                <div id="visitRxRowsContainer"></div>
                                            </div>

                                            <template id="visitRxCardTemplate">
                                                <div class="rx-entry-card">
                                                    <button type="button" class="rx-card-delete-btn" onclick="removeVisitRxRow(this)" title="Remove Prescription">
                                                        <i class="fa-solid fa-trash-can"></i>
                                                    </button>

                                                    <div class="rx-row-top">
                                                        <div class="tp-row-doc-wrap">
                                                            <input type="hidden" class="rx-row-doc-id" value="">
                                                            <button type="button" class="tp-row-doc-btn" onclick="event.stopPropagation(); toggleTpRowDocPopover(this)" title="Select Doctor">
                                                                <i class="fa-solid fa-user-doctor"></i>
                                                            </button>
                                                            <div class="tp-row-doc-popover d-none" onclick="event.stopPropagation()">
                                                                <select class="outline-select no-search-select rx-row-doc-select" onchange="onRxRowDocSelectChange(this)">
                                                                    <?php foreach ($allDoctorsList as $dIdx => $docItem): ?>
                                                                        <?php
                                                                        $docPrefix = !empty($docItem['title']) ? trim($docItem['title']) . ' ' : 'Dr. ';
                                                                        $docFullName = preg_replace('/\s+/', ' ', trim($docPrefix . $docItem['first_name'] . ' ' . ($docItem['middle_name'] ?? '') . ' ' . $docItem['surname']));
                                                                        ?>
                                                                        <option value="<?php echo $docItem['id']; ?>" <?php echo $dIdx === 0 ? 'selected' : ''; ?>>
                                                                            <?php echo htmlspecialchars($docFullName); ?>
                                                                        </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                        </div>

                                                        <div class="rx-drug-select-wrap">
                                                            <div class="outline-field-wrap mb-0">
                                                                <select class="outline-select rx-drug-select" data-search-placeholder="Search Drug" onchange="onRxDrugChange(this)">
                                                                    <option value="">Select Drug</option>
                                                                    <?php foreach ($allDrugsList as $drgOpt): ?>
                                                                        <?php
                                                                        $drgNm = trim($drgOpt['drug_name'] ?? '');
                                                                        $drgStr = trim($drgOpt['strength'] ?? '');
                                                                        $drgLabel = ($drgStr !== '' && stripos($drgNm, $drgStr) === false) ? ($drgNm . ' (' . $drgStr . ')') : $drgNm;
                                                                        ?>
                                                                        <option value="<?php echo intval($drgOpt['id']); ?>" data-name="<?php echo htmlspecialchars($drgLabel); ?>">
                                                                            <?php echo htmlspecialchars($drgLabel); ?>
                                                                        </option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </div>
                                                        </div>

                                                        <input type="radio" class="rx-mode-radio rx-mode-schedule" value="schedule" checked onchange="onRxModeChange(this)" title="Dosage Schedule">
                                                        <input type="text" class="outline-input rx-morning-input" placeholder="Morning Qty" oninput="recalcRxRowQty(this)">
                                                        <input type="text" class="outline-input rx-noon-input" placeholder="Noon Qty" oninput="recalcRxRowQty(this)">
                                                        <input type="text" class="outline-input rx-night-input" placeholder="Night Qty" oninput="recalcRxRowQty(this)">
                                                        <input type="number" min="0" step="1" class="outline-input rx-duration-input" placeholder="Duration" oninput="recalcRxRowQty(this)">
                                                        <select class="outline-select no-search-select rx-duration-unit-select" onchange="recalcRxRowQty(this)">
                                                            <option value="">Select Duration Unit</option>
                                                            <option value="Days">Days</option>
                                                            <option value="Weeks">Weeks</option>
                                                            <option value="Months">Months</option>
                                                            <option value="Years">Years</option>
                                                            <option value="Regular">Regular</option>
                                                        </select>
                                                        <input type="text" class="outline-input rx-total-qty-input" placeholder="Total Qty">
                                                        <span class="rx-drag-handle" title="Prescription Item"><i class="fa-solid fa-equals"></i></span>
                                                    </div>

                                                    <div class="rx-row-sos">
                                                        <label class="rx-sos-label">
                                                            <input type="radio" class="rx-mode-radio rx-mode-sos" value="sos" onchange="onRxModeChange(this)">
                                                            <span>SOS</span>
                                                        </label>
                                                    </div>

                                                    <div class="rx-row-bottom">
                                                        <select class="outline-select no-search-select rx-food-select">
                                                            <option value="">Select Food</option>
                                                            <option value="Before Food">Before Food</option>
                                                            <option value="After Food">After Food</option>
                                                            <option value="With Food">With Food</option>
                                                            <option value="None">None</option>
                                                        </select>
                                                        <select class="outline-select no-search-select rx-language-select">
                                                            <option value="English" selected>English</option>
                                                            <option value="Hindi">Hindi</option>
                                                            <option value="Gujarati">Gujarati</option>
                                                        </select>
                                                        <input type="text" class="outline-input rx-instruction-input" placeholder="Instruction">
                                                        <input type="text" class="outline-input rx-notes-input" placeholder="Notes">
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>

                                    <!-- 6. Instructions -->
                                    <div class="visit-accordion-item">
                                        <button type="button" class="visit-section-bar" onclick="toggleVisitSection('instructions')">
                                            <span>Instructions</span>
                                            <i class="fa-solid fa-plus visit-section-plus" id="visitIcon_instructions"></i>
                                        </button>
                                        <div class="visit-section-body d-none" id="visitBody_instructions">
                                            <input type="hidden" name="instruction_id" id="visitInstructionIdHidden" value="0">
                                            <input type="hidden" name="instruction_text" id="visitInstructionTextHidden" value="">
                                            <div id="visitInstructionsContainer"></div>

                                            <template id="visitInstructionCardTemplate">
                                                <div class="inst-entry-card">
                                                    <button type="button" class="rx-card-delete-btn" onclick="removeOrClearInstructionCard(this)" title="Remove / Clear Instruction">
                                                        <i class="fa-solid fa-trash-can"></i>
                                                    </button>

                                                    <div class="outline-field-wrap">
                                                        <span class="outline-floating-label">Select Search Instruction</span>
                                                        <select class="outline-select inst-template-select" data-search-placeholder="Search Instruction" onchange="onVisitInstructionSelectChange(this)">
                                                            <option value="">Select Search Instruction</option>
                                                            <?php foreach ($allInstructionsList as $instItem): ?>
                                                                <option value="<?php echo $instItem['id']; ?>"
                                                                    data-name="<?php echo htmlspecialchars($instItem['name']); ?>"
                                                                    data-text="<?php echo htmlspecialchars($instItem['instruction_text'] ?: $instItem['name']); ?>">
                                                                    <?php echo htmlspecialchars($instItem['name']); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>

                                                    <div class="instruction-editor-box">
                                                        <div class="instruction-editor-toolbar">
                                                            <button type="button" class="editor-btn" title="Bold" onmousedown="event.preventDefault(); formatVisitInstEditor(this, 'bold');"><b>B</b></button>
                                                            <button type="button" class="editor-btn" title="Italic" onmousedown="event.preventDefault(); formatVisitInstEditor(this, 'italic');"><i>I</i></button>
                                                            <span class="editor-divider"></span>
                                                            <button type="button" class="editor-btn" title="Bullet List" onmousedown="event.preventDefault(); formatVisitInstEditor(this, 'insertUnorderedList');"><i class="fa-solid fa-list-ul"></i></button>
                                                            <button type="button" class="editor-btn" title="Numbered List" onmousedown="event.preventDefault(); formatVisitInstEditor(this, 'insertOrderedList');"><i class="fa-solid fa-list-ol"></i></button>
                                                        </div>
                                                        <div class="instruction-editor-content inst-editor-content"
                                                            contenteditable="true"
                                                            data-placeholder="Instruction*"
                                                            onblur="onVisitInstructionEditorBlur(this)"></div>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>

                                <!-- Bottom Action Buttons -->
                                <div class="visit-form-actions">
                                    <button type="button" class="btn-form-cancel" onclick="resetVisitForm()">CANCEL</button>
                                    <button type="submit" class="btn-form-save" id="btnSavePatientVisit">SAVE</button>
                                </div>
                            </form>
                        </div>

                        <div id="lifetimeDataEmptyState" class="alert alert-light d-none" role="status">
                            No lifetime data is available yet.
                        </div>

                        <?php if (!empty($patientVisitsList)): ?>
                            <div class="visit-history-divider"></div>
                            <?php
                            $doctorLookupMap = [];
                            foreach ($allDoctorsList as $dLookup) {
                                $dPfx = !empty($dLookup['title']) ? trim($dLookup['title']) . ' ' : 'Dr. ';
                                $doctorLookupMap[$dLookup['id']] = preg_replace('/\s+/', ' ', trim($dPfx . $dLookup['first_name'] . ' ' . ($dLookup['middle_name'] ?? '') . ' ' . $dLookup['surname']));
                            }
                            $vitalDisplayLabels = [
                                'respiratory_rate' => ['Respiratory Rate', 'bpm'],
                                'heart_rate' => ['Heart Rate', 'bpm'],
                                'o2_oximetry' => ['O2 % BldC Oximetry', ''],
                                'body_temperature' => ['Body Temperature', ''],
                                'bp_systolic' => ['BP Systolic', 'mmHg'],
                                'bp_diastolic' => ['BP Diastolic', 'mmHg'],
                                'bs_fasting' => ['Blood Sugar Fasting', 'mg/dL'],
                                'bs_postprandial' => ['Blood Sugar Postprandial', 'mg/dL'],
                                'height' => ['Height', ''],
                                'height_lying' => ['Height (Lying)', ''],
                                'weight_measured' => ['Weight Measured', ''],
                                'head_circumference' => ['Head Circumference', '']
                            ];

                            $allClinicalNoteRows = [];
                            $allTreatmentPlanRows = [];
                            $allTreatmentDoneRows = [];
                            $allTreatmentPackageRows = [];
                            $allPrescriptionRows = [];
                            $allInstructionRows = [];

                            foreach ($patientVisitsList as $sv) {
                                $svId = intval($sv['id']);
                                $svDocPrefix = !empty($sv['doc_title']) ? trim($sv['doc_title']) . ' ' : 'Dr. ';
                                $svDocName = trim($svDocPrefix . ($sv['doc_first'] ?? '') . ' ' . ($sv['doc_last'] ?? ''));
                                $svDateFormatted = date('d M, Y', strtotime($sv['visit_date']));

                                $rawDetails = json_decode($sv['clinical_details'] ?? '[]', true);
                                if (!is_array($rawDetails)) {
                                    $rawDetails = [];
                                } elseif (!empty($rawDetails) && isset($rawDetails['teeth'])) {
                                    $rawDetails = [$rawDetails];
                                }

                                if (empty($rawDetails) && !empty($sv['clinical_note'])) {
                                    $rawDetails[] = [
                                        'doctor_id' => $sv['doctor_id'],
                                        'teeth' => '',
                                        'surface' => '',
                                        'pain_on_palpation' => '',
                                        'top' => '',
                                        'pulp_sensitivity' => '',
                                        'conclusion' => '',
                                        'vitals' => [],
                                        'chief_complaint' => $sv['clinical_note'],
                                        'findings' => '',
                                        'investigation' => '',
                                        'diagnosis' => '',
                                        'notes' => ''
                                    ];
                                }

                                foreach ($rawDetails as $entryIdx => $cnEntry) {
                                    $allClinicalNoteRows[] = [
                                        'visit_id' => $svId,
                                        'entry_index' => $entryIdx,
                                        'visit_date_raw' => $sv['visit_date'],
                                        'visit_date_formatted' => $svDateFormatted,
                                        'default_doc_id' => intval($sv['doctor_id']),
                                        'default_doc_name' => $svDocName,
                                        'entry' => $cnEntry
                                    ];
                                }

                                $svPlans = json_decode($sv['treatment_plan'] ?? '[]', true) ?: [];
                                if (is_array($svPlans) && !empty($svPlans)) {
                                    foreach ($svPlans as $pIdx => $planBlock) {
                                        if (isset($planBlock['items']) && is_array($planBlock['items'])) {
                                            $planName = trim($planBlock['plan_name'] ?? 'Treatment Plan');
                                            foreach ($planBlock['items'] as $itemIdx => $pItem) {
                                                $allTreatmentPlanRows[] = [
                                                    'visit_id' => $svId,
                                                    'plan_index' => $pIdx,
                                                    'item_index' => $itemIdx,
                                                    'visit_date_raw' => $sv['visit_date'],
                                                    'visit_date_formatted' => $svDateFormatted,
                                                    'default_doc_id' => intval($sv['doctor_id']),
                                                    'default_doc_name' => $svDocName,
                                                    'plan_name' => $planName,
                                                    'item' => $pItem
                                                ];
                                            }
                                        } elseif (!empty($planBlock['treatment_name'])) {
                                            $allTreatmentPlanRows[] = [
                                                'visit_id' => $svId,
                                                'plan_index' => -1,
                                                'item_index' => $pIdx,
                                                'visit_date_raw' => $sv['visit_date'],
                                                'visit_date_formatted' => $svDateFormatted,
                                                'default_doc_id' => intval($sv['doctor_id']),
                                                'default_doc_name' => $svDocName,
                                                'plan_name' => 'Treatment Plan',
                                                'item' => [
                                                    'doctor_id' => $sv['doctor_id'],
                                                    'tooth' => $planBlock['tooth'] ?? '',
                                                    'treatment_id' => $planBlock['treatment_id'] ?? '',
                                                    'treatment_name' => $planBlock['treatment_name'] ?? '',
                                                    'price' => $planBlock['charges'] ?? 0,
                                                    'units' => $planBlock['qty'] ?? 1,
                                                    'disc_pct' => 0,
                                                    'disc' => 0,
                                                    'net_amount' => $planBlock['charges'] ?? 0,
                                                    'total' => $planBlock['charges'] ?? 0,
                                                    'notes' => ''
                                                ]
                                            ];
                                        }
                                    }
                                }

                                $svDones = json_decode($sv['treatment_done'] ?? '[]', true) ?: [];
                                if (is_array($svDones) && !empty($svDones)) {
                                    foreach ($svDones as $dIdx => $dItem) {
                                        if (!empty($dItem['treatment_name'])) {
                                            $allTreatmentDoneRows[] = [
                                                'visit_id' => $svId,
                                                'item_index' => $dIdx,
                                                'visit_date_raw' => $sv['visit_date'],
                                                'visit_date_formatted' => $svDateFormatted,
                                                'default_doc_id' => intval($sv['doctor_id']),
                                                'default_doc_name' => $svDocName,
                                                'item' => [
                                                    'doctor_id' => $dItem['doctor_id'] ?? $sv['doctor_id'],
                                                    'tooth' => $dItem['tooth'] ?? '',
                                                    'treatment_id' => $dItem['treatment_id'] ?? '',
                                                    'treatment_name' => $dItem['treatment_name'] ?? '',
                                                    'price' => isset($dItem['price']) ? $dItem['price'] : ($dItem['charges'] ?? 0),
                                                    'units' => isset($dItem['units']) ? $dItem['units'] : ($dItem['qty'] ?? 1),
                                                    'disc_pct' => floatval($dItem['disc_pct'] ?? 0),
                                                    'disc' => $dItem['disc'] ?? 0,
                                                    'net_amount' => isset($dItem['net_amount']) ? $dItem['net_amount'] : ($dItem['charges'] ?? 0),
                                                    'total' => isset($dItem['total']) ? $dItem['total'] : ($dItem['charges'] ?? 0),
                                                    'notes' => $dItem['notes'] ?? '',
                                                    'files' => (!empty($dItem['files']) && is_array($dItem['files'])) ? $dItem['files'] : [],
                                                    'is_billed' => $dItem['is_billed'] ?? 0,
                                                    'invoice_id' => $dItem['invoice_id'] ?? 0,
                                                    'invoice_no' => $dItem['invoice_no'] ?? ''
                                                ]
                                            ];
                                        }
                                    }
                                }

                                $svPkgs = json_decode($sv['package_details'] ?? '[]', true);
                                if (is_array($svPkgs) && !empty($svPkgs)) {
                                    foreach ($svPkgs as $pkIdx => $pkBlock) {
                                        $pkItems = isset($pkBlock['items']) && is_array($pkBlock['items']) ? $pkBlock['items'] : [];
                                        $pkTotalPrice = isset($pkBlock['total_price']) ? floatval($pkBlock['total_price']) : 0.0;
                                        if ($pkTotalPrice <= 0 && !empty($pkItems)) {
                                            foreach ($pkItems as $pkIt) {
                                                $pkTotalPrice += floatval($pkIt['price'] ?? 0);
                                            }
                                        }
                                        $pkNetAmt = isset($pkBlock['net_amount']) ? floatval($pkBlock['net_amount']) : $pkTotalPrice;
                                        $pkDiscount = isset($pkBlock['discount']) ? floatval($pkBlock['discount']) : max(0.0, $pkTotalPrice - $pkNetAmt);
                                        $allTreatmentPackageRows[] = [
                                            'visit_id' => $svId,
                                            'pkg_index' => $pkIdx,
                                            'visit_date_raw' => $sv['visit_date'],
                                            'visit_date_formatted' => $svDateFormatted,
                                            'default_doc_id' => intval($sv['doctor_id']),
                                            'default_doc_name' => $svDocName,
                                            'package_id' => intval($pkBlock['package_id'] ?? 0),
                                            'package_name' => trim($pkBlock['package_name'] ?? 'Package'),
                                            'total_price' => $pkTotalPrice,
                                            'discount' => $pkDiscount,
                                            'net_amount' => $pkNetAmt,
                                            'items' => $pkItems,
                                            'is_legacy' => false
                                        ];
                                    }
                                } elseif (!empty($sv['package_name'])) {
                                    $legacyPkgCharge = floatval($sv['package_charges'] ?? 0);
                                    $allTreatmentPackageRows[] = [
                                        'visit_id' => $svId,
                                        'pkg_index' => -1,
                                        'visit_date_raw' => $sv['visit_date'],
                                        'visit_date_formatted' => $svDateFormatted,
                                        'default_doc_id' => intval($sv['doctor_id']),
                                        'default_doc_name' => $svDocName,
                                        'package_id' => intval($sv['package_id'] ?? 0),
                                        'package_name' => trim($sv['package_name']),
                                        'total_price' => $legacyPkgCharge,
                                        'discount' => 0.0,
                                        'net_amount' => $legacyPkgCharge,
                                        'items' => [],
                                        'is_legacy' => true
                                    ];
                                }

                                $svRxs = json_decode($sv['prescriptions'] ?? '[]', true) ?: [];
                                if (is_array($svRxs) && !empty($svRxs)) {
                                    foreach ($svRxs as $rxIdx => $rxItem) {
                                        if (!empty($rxItem['drug_name'])) {
                                            $allPrescriptionRows[] = [
                                                'visit_id' => $svId,
                                                'rx_index' => $rxIdx,
                                                'visit_date_raw' => $sv['visit_date'],
                                                'visit_date_formatted' => $svDateFormatted,
                                                'default_doc_id' => intval($sv['doctor_id']),
                                                'default_doc_name' => $svDocName,
                                                'item' => $rxItem
                                            ];
                                        }
                                    }
                                }

                                $rawInstText = trim($sv['instruction_text'] ?? '');
                                if ($rawInstText !== '') {
                                    $decodedInst = json_decode($rawInstText, true);
                                    if (is_array($decodedInst)) {
                                        foreach ($decodedInst as $instIdx => $instRowItem) {
                                            $itText = trim($instRowItem['instruction_text'] ?? '');
                                            $itName = trim($instRowItem['instruction_name'] ?? '');
                                            if ($itText !== '' || $itName !== '') {
                                                $allInstructionRows[] = [
                                                    'visit_id' => $svId,
                                                    'inst_index' => $instIdx,
                                                    'visit_date_formatted' => $svDateFormatted,
                                                    'default_doc_name' => $svDocName,
                                                    'instruction_name' => $itName,
                                                    'instruction_text' => $itText !== '' ? $itText : $itName
                                                ];
                                            }
                                        }
                                    } else {
                                        $allInstructionRows[] = [
                                            'visit_id' => $svId,
                                            'inst_index' => -1,
                                            'visit_date_formatted' => $svDateFormatted,
                                            'default_doc_name' => $svDocName,
                                            'instruction_name' => '',
                                            'instruction_text' => $rawInstText
                                        ];
                                    }
                                }
                            }
                            $resolveSavedDocName = function ($itemArr, $fallbackName) use ($doctorLookupMap) {
                                $docId = intval($itemArr['doctor_id'] ?? 0);
                                if ($docId > 0 && isset($doctorLookupMap[$docId])) {
                                    return $doctorLookupMap[$docId];
                                }
                                return $fallbackName ?: '-';
                            };
                            $renderRecordFileButton = function (string $sourceModule, int $visitId, int $pkgIndex, int $entryIndex, string $teethVal, string $sourceName = '', array $legacyFiles = []) use ($recordDocsCountMap, &$legacyRecordFilesMap) {
                                $rKey = $sourceModule . '_' . $visitId . '_' . $pkgIndex . '_' . $entryIndex;
                                if (!empty($legacyFiles)) {
                                    $legacyRecordFilesMap[$rKey] = $legacyFiles;
                                }
                                $totalCount = intval($recordDocsCountMap[$rKey] ?? 0) + count($legacyFiles);
                                $btnId = 'recFileBtn_' . $rKey;
                                $teethArg = htmlspecialchars(json_encode($teethVal, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
                                $srcNameArg = htmlspecialchars(json_encode($sourceName, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
                                $modArg = htmlspecialchars($sourceModule, ENT_QUOTES, 'UTF-8');
                                $innerHtml = $totalCount > 0
                                    ? '<span class="badge bg-primary rounded-pill td-file-count-badge">' . $totalCount . '</span>'
                                    : '<i class="fa-solid fa-upload"></i>';
                                $cls = $totalCount > 0 ? 'cn-saved-upload-btn cn-saved-file-count-btn' : 'cn-saved-upload-btn';
                                $title = $totalCount > 0 ? 'View / Upload X-Ray & Files' : 'Upload X-Ray / Files';
                                return '<button type="button" class="' . $cls . '" id="' . $btnId . '" onclick=\'openRecordDocsUploadModal("' . $modArg . '", ' . $visitId . ', ' . $pkgIndex . ', ' . $entryIndex . ', ' . $teethArg . ', ' . $srcNameArg . ')\' title="' . $title . '">' . $innerHtml . '</button>';
                            };
                            ?>

                            <?php if (!empty($allClinicalNoteRows)): ?>
                                <div class="cn-saved-visit-wrap" id="savedClinicalNotesSection">
                                    <div class="emr-sub-heading justify-content-between">
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" class="cn-saved-collapse-btn" onclick="toggleSavedVisitBody('clinical_all', this)" title="Toggle Clinical Notes">
                                                <i class="fa-solid fa-minus"></i>
                                            </button>
                                            <span class="emr-status-dot emr-dot-red"></span>
                                            <span>CLINICAL NOTE</span>
                                        </div>
                                        <button type="button" class="cn-saved-print-btn" onclick="printPatientSection('savedClinicalNotesSection', 'Clinical Notes')" title="Print Clinical Notes">
                                            <i class="fa-solid fa-print"></i>
                                        </button>
                                    </div>

                                    <div id="savedVisitBody_clinical_all" class="cn-saved-table-wrap table-responsive">
                                        <table class="cn-saved-table">
                                            <thead>
                                                <tr>
                                                    <th>Sr No</th>
                                                    <th>Date</th>
                                                    <th>Doctor</th>
                                                    <th>Details</th>
                                                    <th>Teeth</th>
                                                    <th>Surface</th>
                                                    <th>Pop</th>
                                                    <th>TOP</th>
                                                    <th>Pulp Sensibility</th>
                                                    <th>Conclusion</th>
                                                    <th>Files</th>
                                                    <th class="no-print"></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php $cnSrNo = 1; ?>
                                                <?php foreach ($allClinicalNoteRows as $rowItem): ?>
                                                    <?php
                                                    $cnEntry = $rowItem['entry'];
                                                    $rowVisitId = $rowItem['visit_id'];
                                                    $rowEntryIdx = $rowItem['entry_index'];
                                                    $entryDocName = $resolveSavedDocName($cnEntry, $rowItem['default_doc_name']);

                                                    $vitalParts = [];
                                                    if (!empty($cnEntry['vitals']) && is_array($cnEntry['vitals'])) {
                                                        foreach ($vitalDisplayLabels as $vKey => $vMeta) {
                                                            $vVal = trim($cnEntry['vitals'][$vKey] ?? '');
                                                            if ($vVal !== '') {
                                                                $unitTxt = $vMeta[1] !== '' ? ' ' . $vMeta[1] : '';
                                                                $vitalParts[] = $vMeta[0] . ' : ' . $vVal . $unitTxt;
                                                            }
                                                        }
                                                    }
                                                    $vitalsStr = implode(', ', $vitalParts);

                                                    $detailLines = [];
                                                    if ($vitalsStr !== '') $detailLines['Vitals'] = $vitalsStr;
                                                    if (!empty($cnEntry['chief_complaint'])) $detailLines['Chief Complaint'] = $cnEntry['chief_complaint'];
                                                    if (!empty($cnEntry['findings'])) $detailLines['Findings'] = $cnEntry['findings'];
                                                    if (!empty($cnEntry['investigation'])) $detailLines['Investigation'] = $cnEntry['investigation'];
                                                    if (!empty($cnEntry['diagnosis'])) $detailLines['Diagnosis'] = $cnEntry['diagnosis'];
                                                    if (!empty($cnEntry['notes'])) $detailLines['Notes'] = $cnEntry['notes'];
                                                    ?>
                                                    <tr class="cn-saved-entry-row">
                                                        <td class="fw-semibold text-navy"><?php echo $cnSrNo++; ?></td>
                                                        <td><span class="emr-date-chip"><?php echo htmlspecialchars($rowItem['visit_date_formatted']); ?></span></td>
                                                        <td class="text-nowrap"><?php echo htmlspecialchars($entryDocName); ?></td>
                                                        <td class="cn-saved-details-col">
                                                            <?php if (!empty($detailLines)): ?>
                                                                <div class="cn-saved-details-grid">
                                                                    <?php foreach ($detailLines as $dLbl => $dVal): ?>
                                                                        <div class="cn-saved-detail-line">
                                                                            <span class="cn-saved-detail-label"><?php echo htmlspecialchars($dLbl); ?></span>
                                                                            <span class="cn-saved-detail-val"><?php echo nl2br(htmlspecialchars($dVal)); ?></span>
                                                                        </div>
                                                                    <?php endforeach; ?>
                                                                </div>
                                                            <?php else: ?>
                                                                <span class="text-muted">-</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td><?php echo htmlspecialchars(!empty($cnEntry['teeth']) ? $cnEntry['teeth'] : '-'); ?></td>
                                                        <td><?php echo htmlspecialchars(!empty($cnEntry['surface']) ? $cnEntry['surface'] : '-'); ?></td>
                                                        <td><?php echo htmlspecialchars(!empty($cnEntry['pain_on_palpation']) ? $cnEntry['pain_on_palpation'] : '-'); ?></td>
                                                        <td><?php echo htmlspecialchars(!empty($cnEntry['top']) ? $cnEntry['top'] : '-'); ?></td>
                                                        <td><?php echo htmlspecialchars(!empty($cnEntry['pulp_sensitivity']) ? $cnEntry['pulp_sensitivity'] : '-'); ?></td>
                                                        <td><?php echo htmlspecialchars(!empty($cnEntry['conclusion']) ? $cnEntry['conclusion'] : '-'); ?></td>
                                                        <td>
                                                            <?php echo $renderRecordFileButton('clinical_note', intval($rowVisitId), -1, intval($rowEntryIdx), trim($cnEntry['teeth'] ?? ''), 'Clinical Note (' . $rowItem['visit_date_formatted'] . ')'); ?>
                                                        </td>
                                                        <td class="no-print text-end">
                                                            <div class="dropdown">
                                                                <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                                </span>
                                                                <ul class="dropdown-menu dropdown-menu-end shadow-sm border">
                                                                    <li>
                                                                        <a class="dropdown-item" href="javascript:void(0);" onclick='openEditClinicalNoteModal(<?php echo $rowVisitId; ?>, <?php echo $rowEntryIdx; ?>, <?php echo json_encode($cnEntry, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo json_encode($rowItem['visit_date_raw'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo intval($rowItem['default_doc_id']); ?>)'>
                                                                            <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                                                        </a>
                                                                    </li>
                                                                    <li>
                                                                        <a class="dropdown-item" href="javascript:void(0);" onclick="printClinicalNoteRow(this)">
                                                                            <i class="fa-solid fa-print me-2 text-secondary"></i> Print
                                                                        </a>
                                                                    </li>
                                                                    <li>
                                                                        <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteSavedVisit(<?php echo $rowVisitId; ?>, <?php echo $rowEntryIdx; ?>)">
                                                                            <i class="fa-regular fa-trash-can me-2"></i> Delete
                                                                        </a>
                                                                    </li>
                                                                </ul>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($allTreatmentPlanRows)): ?>
                                <div class="cn-saved-visit-wrap" id="savedTreatmentPlansSection">
                                    <div class="emr-sub-heading justify-content-between">
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" class="cn-saved-collapse-btn" onclick="toggleSavedVisitBody('treatment_plan_all', this)" title="Toggle Treatment Plans">
                                                <i class="fa-solid fa-minus"></i>
                                            </button>
                                            <span class="emr-status-dot emr-dot-green"></span>
                                            <span>TREATMENT PLAN</span>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" id="btnCopyToTreatmentDone" class="btn btn-sm btn-primary tp-copy-done-btn d-none no-print" onclick="copySelectedPlansToTreatmentDone()">
                                                <i class="fa-regular fa-copy me-1"></i> Copy to Treatment Done
                                            </button>
                                            <button type="button" class="cn-saved-print-btn" onclick="printPatientSection('savedTreatmentPlansSection', 'Treatment Plan')" title="Print Treatment Plans">
                                                <i class="fa-solid fa-print"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <?php $hasPendingTpRows = !empty(array_filter($allTreatmentPlanRows, fn($r) => empty($r['item']['is_completed']))); ?>
                                    <div id="savedVisitBody_treatment_plan_all" class="cn-saved-table-wrap table-responsive">
                                        <table class="cn-saved-table tp-saved-table">
                                            <thead>
                                                <tr>
                                                    <th>Sr No</th>
                                                    <th>Date</th>
                                                    <th>Doctor</th>
                                                    <th>Teeth</th>
                                                    <th>Plan</th>
                                                    <th>Treatment</th>
                                                    <th class="text-end">Price</th>
                                                    <th class="text-center">Units</th>
                                                    <th class="text-end">Disc</th>
                                                    <th class="text-end">Net Amount</th>
                                                    <th class="text-end">Total</th>
                                                    <th>Notes</th>
                                                    <th class="text-center no-print">
                                                        <?php if ($hasPendingTpRows): ?>
                                                            <input type="checkbox" class="form-check-input tp-saved-chk-all" onchange="toggleAllTpSavedCheckboxes(this)" title="Select All">
                                                        <?php endif; ?>
                                                    </th>
                                                    <th class="no-print"></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php
                                                $tpSrNo = 1;
                                                $tpTotalDisc = 0.0;
                                                $tpTotalNet = 0.0;
                                                $tpTotalGrand = 0.0;
                                                ?>
                                                <?php foreach ($allTreatmentPlanRows as $tpRow): ?>
                                                    <?php
                                                    $tpItem = $tpRow['item'];
                                                    $tpDocName = $resolveSavedDocName($tpItem, $tpRow['default_doc_name']);
                                                    $isTpCompleted = !empty($tpItem['is_completed']);
                                                    $tpRowDisc = floatval($tpItem['disc'] ?? 0);
                                                    $tpRowNet = floatval($tpItem['net_amount'] ?? 0);
                                                    $tpRowTotal = floatval($tpItem['total'] ?? 0);
                                                    $tpTotalDisc += $tpRowDisc;
                                                    $tpTotalNet += $tpRowNet;
                                                    $tpTotalGrand += $tpRowTotal;
                                                    ?>
                                                    <tr class="cn-saved-entry-row <?php echo $isTpCompleted ? 'tp-row-completed' : ''; ?>">
                                                        <td class="fw-semibold text-navy"><?php echo $tpSrNo++; ?></td>
                                                        <td><span class="emr-date-chip"><?php echo htmlspecialchars($tpRow['visit_date_formatted']); ?></span></td>
                                                        <td class="text-nowrap"><?php echo htmlspecialchars($tpDocName); ?></td>
                                                        <td><?php echo htmlspecialchars(!empty($tpItem['tooth']) ? $tpItem['tooth'] : '-'); ?></td>
                                                        <td><?php echo htmlspecialchars($tpRow['plan_name']); ?></td>
                                                        <td class="fw-medium text-dark"><?php echo htmlspecialchars($tpItem['treatment_name'] ?? '-'); ?></td>
                                                        <td class="text-end"><?php echo number_format(floatval($tpItem['price'] ?? 0), 2); ?></td>
                                                        <td class="text-center"><?php echo intval($tpItem['units'] ?? 1); ?></td>
                                                        <td class="text-end"><?php echo number_format($tpRowDisc, 2); ?></td>
                                                        <td class="text-end"><?php echo number_format($tpRowNet, 2); ?></td>
                                                        <td class="text-end fw-semibold"><?php echo number_format($tpRowTotal, 2); ?></td>
                                                        <td><?php echo htmlspecialchars(!empty($tpItem['notes']) ? $tpItem['notes'] : '-'); ?></td>
                                                        <td class="text-center no-print">
                                                            <?php if (!$isTpCompleted): ?>
                                                                <input type="checkbox"
                                                                    class="form-check-input tp-saved-row-chk"
                                                                    onchange="onTpSavedCheckboxChange()"
                                                                    data-visit-id="<?php echo intval($tpRow['visit_id']); ?>"
                                                                    data-plan-index="<?php echo intval($tpRow['plan_index']); ?>"
                                                                    data-item-index="<?php echo intval($tpRow['item_index']); ?>"
                                                                    data-doc-id="<?php echo intval(!empty($tpItem['doctor_id']) ? $tpItem['doctor_id'] : $tpRow['default_doc_id']); ?>"
                                                                    data-item='<?php echo htmlspecialchars(json_encode($tpItem, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>'>
                                                            <?php else: ?>
                                                                <span class="tp-done-badge" title="Moved to Treatment Done"><i class="fa-solid fa-check me-1"></i>Done</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="no-print text-end">
                                                            <?php if (!$isTpCompleted): ?>
                                                                <div class="dropdown">
                                                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                                                    </span>
                                                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border">
                                                                        <li>
                                                                            <a class="dropdown-item" href="javascript:void(0);" onclick='openEditVisitTreatmentModal("treatment_plan", <?php echo intval($tpRow["visit_id"]); ?>, <?php echo intval($tpRow["plan_index"]); ?>, <?php echo intval($tpRow["item_index"]); ?>, <?php echo json_encode($tpItem, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo json_encode($tpRow["visit_date_raw"], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo intval($tpRow["default_doc_id"]); ?>, <?php echo json_encode($tpRow["plan_name"], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                                                            </a>
                                                                        </li>
                                                                        <li>
                                                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteSavedTreatmentPlanItem(<?php echo intval($tpRow['visit_id']); ?>, <?php echo intval($tpRow['plan_index']); ?>, <?php echo intval($tpRow['item_index']); ?>)">
                                                                                <i class="fa-regular fa-trash-can me-2"></i> Delete
                                                                            </a>
                                                                        </li>
                                                                    </ul>
                                                                </div>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                            <tfoot>
                                                <tr class="tp-saved-total-row">
                                                    <td colspan="8" class="text-end">Total</td>
                                                    <td class="text-end"><?php echo number_format($tpTotalDisc, 2); ?></td>
                                                    <td class="text-end"><?php echo number_format($tpTotalNet, 2); ?></td>
                                                    <td class="text-end"><?php echo number_format($tpTotalGrand, 2); ?></td>
                                                    <td></td>
                                                    <td class="no-print"></td>
                                                    <td class="no-print"></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($allTreatmentDoneRows)): ?>
                                <?php $hasUnbilledTdRows = !empty(array_filter($allTreatmentDoneRows, fn($r) => empty($r['item']['is_billed']))); ?>
                                <div class="cn-saved-visit-wrap" id="savedTreatmentDoneSection">
                                    <div class="emr-sub-heading justify-content-between">
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" class="cn-saved-collapse-btn" onclick="toggleSavedVisitBody('treatment_done_all', this)" title="Toggle Treatment Done">
                                                <i class="fa-solid fa-minus"></i>
                                            </button>
                                            <span class="emr-status-dot emr-dot-blue"></span>
                                            <span>TREATMENT DONE</span>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" id="btnCreateBillTd" class="btn btn-sm btn-primary tp-copy-done-btn d-none no-print" onclick="openCreateBillModal()">
                                                <i class="fa-solid fa-file-invoice me-1"></i> Create Bill
                                            </button>
                                            <button type="button" class="cn-saved-print-btn" onclick="printPatientSection('savedTreatmentDoneSection', 'Treatment Done')" title="Print Treatment Done">
                                                <i class="fa-solid fa-print"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div id="savedVisitBody_treatment_done_all" class="cn-saved-table-wrap table-responsive">
                                        <table class="cn-saved-table tp-saved-table">
                                            <thead>
                                                <tr>
                                                    <th>Sr No</th>
                                                    <th>Date</th>
                                                    <th>Doctor</th>
                                                    <th>Teeth</th>
                                                    <th>Treatment</th>
                                                    <th class="text-end">Price</th>
                                                    <th class="text-center">Units</th>
                                                    <th class="text-end">Disc</th>
                                                    <th class="text-end">Net Amount</th>
                                                    <th class="text-end">Total</th>
                                                    <th>Notes</th>
                                                    <th>Files</th>
                                                    <th class="text-center no-print">
                                                        <?php if ($hasUnbilledTdRows): ?>
                                                            <input type="checkbox" class="form-check-input bill-td-chk-all" onchange="toggleAllBillTdCheckboxes(this)" title="Select All">
                                                        <?php endif; ?>
                                                    </th>
                                                    <th class="no-print"></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php
                                                $tdSrNo = 1;
                                                $tdTotalDisc = 0.0;
                                                $tdTotalNet = 0.0;
                                                $tdTotalGrand = 0.0;
                                                ?>
                                                <?php foreach ($allTreatmentDoneRows as $tdRow): ?>
                                                    <?php
                                                    $tdItem = $tdRow['item'];
                                                    $tdDocName = $resolveSavedDocName($tdItem, $tdRow['default_doc_name']);
                                                    $tdFilesList = !empty($tdItem['files']) && is_array($tdItem['files']) ? $tdItem['files'] : [];
                                                    $isTdBilled = !empty($tdItem['is_billed']);
                                                    $tdRowDisc = floatval($tdItem['disc'] ?? 0);
                                                    $tdRowNet = floatval($tdItem['net_amount'] ?? 0);
                                                    $tdRowTotal = floatval($tdItem['total'] ?? 0);
                                                    $tdTotalDisc += $tdRowDisc;
                                                    $tdTotalNet += $tdRowNet;
                                                    $tdTotalGrand += $tdRowTotal;
                                                    $tdBillPayload = [
                                                        'source' => 'treatment_done',
                                                        'visit_id' => intval($tdRow['visit_id']),
                                                        'pkg_index' => -1,
                                                        'item_index' => intval($tdRow['item_index']),
                                                        'doctor_id' => intval(!empty($tdItem['doctor_id']) ? $tdItem['doctor_id'] : $tdRow['default_doc_id']),
                                                        'doctor_name' => $tdDocName,
                                                        'tooth' => $tdItem['tooth'] ?? '',
                                                        'treatment_name' => $tdItem['treatment_name'] ?? '-',
                                                        'price' => floatval($tdItem['price'] ?? 0),
                                                        'units' => intval($tdItem['units'] ?? 1) ?: 1,
                                                        'disc' => $tdRowDisc,
                                                        'tax' => max(0.0, round($tdRowTotal - $tdRowNet, 2)),
                                                        'net_amount' => $tdRowNet,
                                                        'total' => $tdRowTotal
                                                    ];
                                                    ?>
                                                    <tr class="cn-saved-entry-row <?php echo $isTdBilled ? 'tp-row-completed' : ''; ?>">
                                                        <td class="fw-semibold text-navy"><?php echo $tdSrNo++; ?></td>
                                                        <td><span class="emr-date-chip"><?php echo htmlspecialchars($tdRow['visit_date_formatted']); ?></span></td>
                                                        <td class="text-nowrap"><?php echo htmlspecialchars($tdDocName); ?></td>
                                                        <td><?php echo htmlspecialchars(!empty($tdItem['tooth']) ? $tdItem['tooth'] : '-'); ?></td>
                                                        <td class="fw-medium text-dark"><?php echo htmlspecialchars($tdItem['treatment_name'] ?? '-'); ?></td>
                                                        <td class="text-end"><?php echo number_format(floatval($tdItem['price'] ?? 0), 2); ?></td>
                                                        <td class="text-center"><?php echo intval($tdItem['units'] ?? 1); ?></td>
                                                        <td class="text-end"><?php echo number_format($tdRowDisc, 2); ?></td>
                                                        <td class="text-end"><?php echo number_format($tdRowNet, 2); ?></td>
                                                        <td class="text-end fw-semibold"><?php echo number_format($tdRowTotal, 2); ?></td>
                                                        <td><?php echo htmlspecialchars(!empty($tdItem['notes']) ? $tdItem['notes'] : '-'); ?></td>
                                                        <td>
                                                            <?php echo $renderRecordFileButton('treatment_done', intval($tdRow['visit_id']), -1, intval($tdRow['item_index']), trim($tdItem['tooth'] ?? ''), 'Treatment Done - ' . trim($tdItem['treatment_name'] ?? 'Treatment') . ' (' . $tdRow['visit_date_formatted'] . ')', $tdFilesList); ?>
                                                        </td>
                                                        <td class="text-center no-print">
                                                            <?php if ($isTdBilled): ?>
                                                                <span class="badge bg-success-subtle text-success border border-success-subtle" title="<?php echo htmlspecialchars($tdItem['invoice_no'] ?? 'Billed'); ?>">Billed</span>
                                                            <?php else: ?>
                                                                <input type="checkbox"
                                                                    class="form-check-input bill-item-chk bill-td-row-chk"
                                                                    onchange="onBillItemCheckboxChange()"
                                                                    data-bill-item='<?php echo htmlspecialchars(json_encode($tdBillPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>'>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="no-print text-end">
                                                            <div class="dropdown">
                                                                <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                                </span>
                                                                <ul class="dropdown-menu dropdown-menu-end shadow-sm border">
                                                                    <li>
                                                                        <a class="dropdown-item" href="javascript:void(0);" onclick='openEditVisitTreatmentModal("treatment_done", <?php echo intval($tdRow["visit_id"]); ?>, -1, <?php echo intval($tdRow["item_index"]); ?>, <?php echo json_encode($tdItem, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo json_encode($tdRow["visit_date_raw"], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo intval($tdRow["default_doc_id"]); ?>, "")'>
                                                                            <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                                                        </a>
                                                                    </li>
                                                                    <li>
                                                                        <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteSavedTreatmentDoneItem(<?php echo intval($tdRow['visit_id']); ?>, <?php echo intval($tdRow['item_index']); ?>)">
                                                                            <i class="fa-regular fa-trash-can me-2"></i> Delete
                                                                        </a>
                                                                    </li>
                                                                </ul>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                            <tfoot>
                                                <tr class="tp-saved-total-row">
                                                    <td colspan="7" class="text-end">Total</td>
                                                    <td class="text-end"><?php echo number_format($tdTotalDisc, 2); ?></td>
                                                    <td class="text-end"><?php echo number_format($tdTotalNet, 2); ?></td>
                                                    <td class="text-end"><?php echo number_format($tdTotalGrand, 2); ?></td>
                                                    <td></td>
                                                    <td></td>
                                                    <td class="no-print"></td>
                                                    <td class="no-print"></td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($allTreatmentPackageRows)): ?>
                                <div class="cn-saved-visit-wrap" id="savedTreatmentPackagesSection">
                                    <div class="emr-sub-heading justify-content-between">
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" class="cn-saved-collapse-btn" onclick="toggleSavedVisitBody('treatment_package_all', this)" title="Toggle Treatment Package">
                                                <i class="fa-solid fa-minus"></i>
                                            </button>
                                            <span class="emr-status-dot emr-dot-orange"></span>
                                            <span>TREATMENT PACKAGE</span>
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" id="btnCreateBillPkg" class="btn btn-sm btn-primary tp-copy-done-btn d-none no-print" onclick="openCreateBillModal()">
                                                <i class="fa-solid fa-file-invoice me-1"></i> Create Bill
                                            </button>
                                            <button type="button" class="cn-saved-print-btn" onclick="printPatientSection('savedTreatmentPackagesSection', 'Treatment Package')" title="Print Treatment Package">
                                                <i class="fa-solid fa-print"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div id="savedVisitBody_treatment_package_all" class="cn-saved-table-wrap">
                                        <?php foreach ($allTreatmentPackageRows as $pkgRow): ?>
                                            <?php
                                            $pkgVisitId = intval($pkgRow['visit_id']);
                                            $pkgIndex = intval($pkgRow['pkg_index']);
                                            $pkgDocName = $pkgRow['default_doc_name'] ?: '-';
                                            ?>
                                            <div class="pkg-saved-block">
                                                <div class="pkg-saved-meta-bar">
                                                    <div class="pkg-saved-meta-left">
                                                        <span class="emr-date-chip"><?php echo htmlspecialchars($pkgRow['visit_date_formatted']); ?></span>
                                                        <span class="pkg-saved-meta-sep">•</span>
                                                        <span class="pkg-saved-meta-doc"><?php echo htmlspecialchars($pkgDocName); ?></span>
                                                        <span class="pkg-saved-meta-sep">•</span>
                                                        <span class="pkg-saved-meta-name"><?php echo htmlspecialchars($pkgRow['package_name']); ?></span>
                                                    </div>
                                                    <div class="no-print">
                                                        <button type="button"
                                                            class="pkg-saved-trash-btn"
                                                            onclick="deleteSavedTreatmentPackage(<?php echo $pkgVisitId; ?>, <?php echo $pkgIndex; ?>)"
                                                            title="Delete Package">
                                                            <i class="fa-solid fa-trash-can"></i>
                                                        </button>
                                                    </div>
                                                </div>

                                                <?php $hasUnbilledPkgItems = !empty(array_filter($pkgRow['items'] ?? [], fn($it) => empty($it['is_billed']))); ?>
                                                <div class="table-responsive">
                                                    <table class="cn-saved-table tp-saved-table">
                                                        <thead>
                                                            <tr>
                                                                <th>Treatment</th>
                                                                <th class="text-end">Price</th>
                                                                <th class="text-end">Total</th>
                                                                <th class="text-center">Files</th>
                                                                <th class="text-center no-print">
                                                                    <?php if ($hasUnbilledPkgItems && $pkgIndex >= 0): ?>
                                                                        <input type="checkbox" class="form-check-input bill-pkg-chk-all" onchange="toggleAllBillPkgBlockCheckboxes(this)" title="Select All">
                                                                    <?php endif; ?>
                                                                </th>
                                                                <th class="no-print"></th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach ($pkgRow['items'] as $pItemIdx => $pItem): ?>
                                                                <?php
                                                                $pItemPrice = floatval($pItem['price'] ?? 0);
                                                                $pItemFiles = !empty($pItem['files']) && is_array($pItem['files']) ? $pItem['files'] : [];
                                                                $pItemSittingNotes = !empty($pItem['sitting_notes']) && is_array($pItem['sitting_notes']) ? $pItem['sitting_notes'] : [];
                                                                $isPkgInProgress = (($pItem['status'] ?? 'completed') === 'in_progress');
                                                                $isPkgItemBilled = !empty($pItem['is_billed']);
                                                                $pStatusVal = $isPkgInProgress ? 'in_progress' : 'completed';
                                                                $pStatusLabel = $isPkgInProgress ? 'In Progress' : 'Complete Treatment';
                                                                $pItemToothStr = trim($pItem['tooth'] ?? '');
                                                                $pkgBillItem = [
                                                                    'source' => 'treatment_package',
                                                                    'visit_id' => $pkgVisitId,
                                                                    'pkg_index' => $pkgIndex,
                                                                    'item_index' => intval($pItemIdx),
                                                                    'doctor_id' => intval($pkgRow['default_doc_id']),
                                                                    'doctor_name' => $pkgDocName,
                                                                    'tooth' => $pItemToothStr,
                                                                    'treatment_name' => $pItem['treatment_name'] ?? '-',
                                                                    'price' => $pItemPrice,
                                                                    'units' => intval($pItem['units'] ?? 1) ?: 1,
                                                                    'disc' => floatval($pItem['disc'] ?? 0),
                                                                    'tax' => floatval($pItem['tax'] ?? 0),
                                                                    'net_amount' => isset($pItem['net_amount']) ? floatval($pItem['net_amount']) : $pItemPrice,
                                                                    'total' => isset($pItem['total']) ? floatval($pItem['total']) : $pItemPrice
                                                                ];
                                                                ?>
                                                                <tr class="pkg-saved-item-row <?php echo $isPkgItemBilled ? 'tp-row-completed' : ''; ?>"
                                                                    id="pkgItemRow_<?php echo $pkgVisitId . '_' . $pkgIndex . '_' . intval($pItemIdx); ?>"
                                                                    data-tooth="<?php echo htmlspecialchars($pItemToothStr); ?>"
                                                                    data-sitting-notes='<?php echo htmlspecialchars(json_encode(array_values($pItemSittingNotes), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>'>
                                                                    <td>
                                                                        <div class="pkg-saved-title-cell">
                                                                            <button type="button"
                                                                                class="pkg-status-btn <?php echo $isPkgInProgress ? 'is-in-progress' : 'is-completed'; ?>"
                                                                                data-status="<?php echo $pStatusVal; ?>"
                                                                                data-tooltip="<?php echo $pStatusLabel; ?>"
                                                                                onclick="togglePkgItemStatus(this, <?php echo $pkgVisitId; ?>, <?php echo $pkgIndex; ?>, <?php echo intval($pItemIdx); ?>)"
                                                                                aria-label="<?php echo $pStatusLabel; ?>">
                                                                                <i class="fa-solid <?php echo $isPkgInProgress ? 'fa-ellipsis' : 'fa-check'; ?>"></i>
                                                                            </button>
                                                                            <div class="pkg-saved-item-text">
                                                                                <div class="pkg-saved-item-name"><?php echo htmlspecialchars($pItem['treatment_name'] ?? '-'); ?></div>
                                                                                <div class="pkg-saved-tooth-sub <?php echo $pItemToothStr === '' ? 'd-none' : ''; ?>">
                                                                                    <i class="fa-solid fa-tooth me-1"></i> <span class="pkg-tooth-label">[<?php echo htmlspecialchars($pItemToothStr); ?>]</span>
                                                                                </div>
                                                                                <div class="pkg-sitting-notes-list <?php echo empty($pItemSittingNotes) ? 'd-none' : ''; ?>">
                                                                                    <?php foreach (array_values($pItemSittingNotes) as $snIdx => $snItem): ?>
                                                                                        <?php
                                                                                        $snDateRaw = $snItem['date'] ?? '';
                                                                                        $snDateFmt = $snDateRaw ? date('j M, Y', strtotime($snDateRaw)) : '-';
                                                                                        $snDocNm = trim($snItem['doctor_name'] ?? '');
                                                                                        ?>
                                                                                        <div class="pkg-sitting-note-line" <?php echo $snDocNm !== '' ? 'title="' . htmlspecialchars($snDocNm) . '"' : ''; ?>>
                                                                                            <span class="pkg-sitting-note-date"><?php echo htmlspecialchars($snDateFmt); ?></span>
                                                                                            <span class="pkg-sitting-note-text"><?php echo nl2br(htmlspecialchars($snItem['note'] ?? '')); ?></span>
                                                                                            <span class="pkg-sitting-note-actions no-print">
                                                                                                <button type="button"
                                                                                                    class="pkg-sitting-note-btn edit-btn"
                                                                                                    onclick="openPkgSittingNoteEditModal(<?php echo $pkgVisitId; ?>, <?php echo $pkgIndex; ?>, <?php echo intval($pItemIdx); ?>, <?php echo intval($snIdx); ?>, <?php echo intval($pkgRow['default_doc_id']); ?>)"
                                                                                                    title="Edit Sitting Note">
                                                                                                    <i class="fa-regular fa-pen-to-square"></i>
                                                                                                </button>
                                                                                                <button type="button"
                                                                                                    class="pkg-sitting-note-btn delete-btn"
                                                                                                    onclick="deletePkgSittingNote(<?php echo $pkgVisitId; ?>, <?php echo $pkgIndex; ?>, <?php echo intval($pItemIdx); ?>, <?php echo intval($snIdx); ?>)"
                                                                                                    title="Delete Sitting Note">
                                                                                                    <i class="fa-regular fa-trash-can"></i>
                                                                                                </button>
                                                                                            </span>
                                                                                        </div>
                                                                                    <?php endforeach; ?>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                    </td>
                                                                    <td class="text-end"><?php echo number_format($pItemPrice, 2); ?></td>
                                                                    <td class="text-end"><?php echo number_format($pItemPrice, 2); ?></td>
                                                                    <td class="text-center">
                                                                        <?php echo $renderRecordFileButton('treatment_package', intval($pkgVisitId), intval($pkgIndex), intval($pItemIdx), trim($pItem['tooth'] ?? ''), 'Treatment Package - ' . trim($pkgRow['package_name'] ?? 'Package') . ' - ' . trim($pItem['treatment_name'] ?? 'Treatment') . ' (' . $pkgRow['visit_date_formatted'] . ')', $pItemFiles); ?>
                                                                    </td>
                                                                    <td class="text-center no-print">
                                                                        <?php if ($isPkgItemBilled): ?>
                                                                            <span class="badge bg-success-subtle text-success border border-success-subtle" title="<?php echo htmlspecialchars($pItem['invoice_no'] ?? 'Billed'); ?>">Billed</span>
                                                                        <?php elseif ($pkgIndex >= 0): ?>
                                                                            <input type="checkbox"
                                                                                class="form-check-input bill-item-chk bill-pkg-row-chk"
                                                                                onchange="onBillItemCheckboxChange()"
                                                                                data-bill-item='<?php echo htmlspecialchars(json_encode($pkgBillItem, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>'>
                                                                        <?php endif; ?>
                                                                    </td>
                                                                    <td class="no-print text-end">
                                                                        <div class="dropdown">
                                                                            <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                                                                <i class="fa-solid fa-ellipsis-vertical"></i>
                                                                            </span>
                                                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm border">
                                                                                <li>
                                                                                    <a class="dropdown-item" href="javascript:void(0);" onclick="openPkgSittingNoteModal(<?php echo $pkgVisitId; ?>, <?php echo $pkgIndex; ?>, <?php echo intval($pItemIdx); ?>, <?php echo intval($pkgRow['default_doc_id']); ?>)">
                                                                                        Add Sitting Notes
                                                                                    </a>
                                                                                </li>
                                                                                <li>
                                                                                    <a class="dropdown-item" href="javascript:void(0);" onclick="openPkgTeethModal(this, <?php echo $pkgVisitId; ?>, <?php echo $pkgIndex; ?>, <?php echo intval($pItemIdx); ?>)">
                                                                                        Update Teeth numbers
                                                                                    </a>
                                                                                </li>
                                                                            </ul>
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                            <tr class="pkg-saved-summary-row">
                                                                <td class="text-end">Total</td>
                                                                <td class="text-end"><?php echo number_format(floatval($pkgRow['total_price']), 2); ?></td>
                                                                <td class="text-end"><?php echo number_format(floatval($pkgRow['total_price']), 2); ?></td>
                                                                <td></td>
                                                                <td class="no-print"></td>
                                                                <td class="no-print"></td>
                                                            </tr>
                                                            <tr class="pkg-saved-summary-row">
                                                                <td class="text-end">Discount</td>
                                                                <td></td>
                                                                <td class="text-end"><?php echo number_format(floatval($pkgRow['discount']), 2); ?></td>
                                                                <td></td>
                                                                <td class="no-print"></td>
                                                                <td class="no-print"></td>
                                                            </tr>
                                                            <tr class="pkg-saved-summary-row pkg-saved-summary-last">
                                                                <td class="text-end">Net Amount</td>
                                                                <td></td>
                                                                <td class="text-end"><?php echo number_format(floatval($pkgRow['net_amount']), 2); ?></td>
                                                                <td></td>
                                                                <td class="no-print"></td>
                                                                <td class="no-print"></td>
                                                            </tr>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($allPrescriptionRows)): ?>
                                <div class="cn-saved-visit-wrap" id="savedPrescriptionsSection">
                                    <div class="emr-sub-heading justify-content-between">
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" class="cn-saved-collapse-btn" onclick="toggleSavedVisitBody('prescriptions_all', this)" title="Toggle Prescriptions">
                                                <i class="fa-solid fa-minus"></i>
                                            </button>
                                            <span class="emr-status-dot emr-dot-purple"></span>
                                            <span>PRESCRIPTIONS</span>
                                        </div>
                                        <button type="button" class="cn-saved-print-btn" onclick="printPatientSection('savedPrescriptionsSection', 'Prescriptions')" title="Print Prescriptions">
                                            <i class="fa-solid fa-print"></i>
                                        </button>
                                    </div>

                                    <div id="savedVisitBody_prescriptions_all" class="cn-saved-table-wrap table-responsive">
                                        <table class="cn-saved-table tp-saved-table">
                                            <thead>
                                                <tr>
                                                    <th>Sr No</th>
                                                    <th>Date</th>
                                                    <th>Doctor</th>
                                                    <th>Drug</th>
                                                    <th>Dosage</th>
                                                    <th>Duration</th>
                                                    <th class="text-center">Total Qty</th>
                                                    <th>Instructions / Notes</th>
                                                    <th class="no-print"></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php $rxSrNo = 1; ?>
                                                <?php foreach ($allPrescriptionRows as $rxRow): ?>
                                                    <?php
                                                    $rxItem = $rxRow['item'];
                                                    $rxDocName = $resolveSavedDocName($rxItem, $rxRow['default_doc_name']);
                                                    $isRxSos = !empty($rxItem['is_sos']);
                                                    $dosageLabel = $rxItem['dosage'] ?? '';
                                                    if (!$dosageLabel && !$isRxSos) {
                                                        $mQ = $rxItem['morning_qty'] ?? '';
                                                        $nQ = $rxItem['noon_qty'] ?? '';
                                                        $niQ = $rxItem['night_qty'] ?? '';
                                                        if ($mQ !== '' || $nQ !== '' || $niQ !== '') {
                                                            $dosageLabel = ($mQ !== '' ? $mQ : '0') . '-' . ($nQ !== '' ? $nQ : '0') . '-' . ($niQ !== '' ? $niQ : '0');
                                                        }
                                                    }
                                                    $durLabel = $rxItem['duration'] ?? '';
                                                    if (!$durLabel && !empty($rxItem['duration_unit'])) {
                                                        $durLabel = trim(($rxItem['duration_val'] ?? '') . ' ' . $rxItem['duration_unit']);
                                                    }
                                                    $infoParts = [];
                                                    if (!empty($rxItem['food']) && $rxItem['food'] !== 'None') {
                                                        $infoParts[] = $rxItem['food'];
                                                    }
                                                    if (!empty($rxItem['language'])) {
                                                        $infoParts[] = $rxItem['language'];
                                                    }
                                                    if (!empty($rxItem['instruction'])) {
                                                        $infoParts[] = $rxItem['instruction'];
                                                    }
                                                    if (!empty($rxItem['note'])) {
                                                        $infoParts[] = $rxItem['note'];
                                                    }
                                                    ?>
                                                    <tr class="cn-saved-entry-row rx-saved-row"
                                                        data-rx='<?php echo htmlspecialchars(json_encode($rxItem, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8'); ?>'>
                                                        <td class="fw-semibold text-navy"><?php echo $rxSrNo++; ?></td>
                                                        <td><span class="emr-date-chip"><?php echo htmlspecialchars($rxRow['visit_date_formatted']); ?></span></td>
                                                        <td class="text-nowrap"><?php echo htmlspecialchars($rxDocName); ?></td>
                                                        <td class="fw-medium text-dark"><?php echo htmlspecialchars($rxItem['drug_name'] ?? '-'); ?></td>
                                                        <td>
                                                            <?php if ($isRxSos): ?>
                                                                <span class="badge bg-danger-subtle text-danger">SOS</span>
                                                            <?php else: ?>
                                                                <?php echo htmlspecialchars($dosageLabel !== '' ? $dosageLabel : '-'); ?>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td><?php echo htmlspecialchars($durLabel !== '' ? $durLabel : ($isRxSos ? 'SOS' : '-')); ?></td>
                                                        <td class="text-center"><?php echo htmlspecialchars(($rxItem['total_qty'] ?? '') !== '' ? $rxItem['total_qty'] : '-'); ?></td>
                                                        <td><?php echo !empty($infoParts) ? htmlspecialchars(implode(' • ', $infoParts)) : '-'; ?></td>
                                                        <td class="no-print text-end">
                                                            <div class="dropdown">
                                                                <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                                                    <i class="fa-solid fa-ellipsis-vertical"></i>
                                                                </span>
                                                                <ul class="dropdown-menu dropdown-menu-end shadow-sm border">
                                                                    <li>
                                                                        <a class="dropdown-item" href="javascript:void(0);" onclick='openEditSavedRxModal(this, <?php echo intval($rxRow["visit_id"]); ?>, <?php echo intval($rxRow["rx_index"]); ?>, <?php echo json_encode($rxRow["visit_date_raw"], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo intval($rxRow["default_doc_id"]); ?>)'>
                                                                            Edit
                                                                        </a>
                                                                    </li>
                                                                    <li>
                                                                        <a class="dropdown-item" href="javascript:void(0);" onclick="copySavedPrescriptionToForm(this)">
                                                                            Copy Prescription
                                                                        </a>
                                                                    </li>
                                                                    <li>
                                                                        <a class="dropdown-item" href="javascript:void(0);" onclick="copyAllSavedPrescriptionsToForm()">
                                                                            Copy All Prescription
                                                                        </a>
                                                                    </li>
                                                                    <li>
                                                                        <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteSavedPrescriptionItem(<?php echo intval($rxRow['visit_id']); ?>, <?php echo intval($rxRow['rx_index']); ?>)">
                                                                            Delete
                                                                        </a>
                                                                    </li>
                                                                </ul>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($allInstructionRows)): ?>
                                <div class="cn-saved-visit-wrap" id="savedInstructionsSection">
                                    <div class="emr-sub-heading justify-content-between">
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" class="cn-saved-collapse-btn" onclick="toggleSavedVisitBody('instructions_all', this)" title="Toggle Instructions">
                                                <i class="fa-solid fa-minus"></i>
                                            </button>
                                            <span class="emr-status-dot emr-dot-teal"></span>
                                            <span>INSTRUCTIONS</span>
                                        </div>
                                        <button type="button" class="cn-saved-print-btn" onclick="printPatientSection('savedInstructionsSection', 'Instructions')" title="Print Instructions">
                                            <i class="fa-solid fa-print"></i>
                                        </button>
                                    </div>

                                    <div id="savedVisitBody_instructions_all" class="cn-saved-table-wrap table-responsive">
                                        <table class="cn-saved-table tp-saved-table">
                                            <thead>
                                                <tr>
                                                    <th>Sr No</th>
                                                    <th>Date</th>
                                                    <th>Doctor</th>
                                                    <th>Title</th>
                                                    <th>Instruction</th>
                                                    <th class="no-print"></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php $instSrNo = 1; ?>
                                                <?php foreach ($allInstructionRows as $iRow): ?>
                                                    <tr class="cn-saved-entry-row">
                                                        <td class="fw-semibold text-navy"><?php echo $instSrNo++; ?></td>
                                                        <td><span class="emr-date-chip"><?php echo htmlspecialchars($iRow['visit_date_formatted']); ?></span></td>
                                                        <td class="text-nowrap"><?php echo htmlspecialchars($iRow['default_doc_name'] ?: '-'); ?></td>
                                                        <td class="fw-medium text-dark"><?php echo htmlspecialchars($iRow['instruction_name'] !== '' ? $iRow['instruction_name'] : '-'); ?></td>
                                                        <td>
                                                            <?php
                                                            $rawInstVal = $iRow['instruction_text'];
                                                            if (strpos($rawInstVal, '<') === false && strpos($rawInstVal, '&lt;') !== false) {
                                                                $rawInstVal = html_entity_decode($rawInstVal, ENT_QUOTES, 'UTF-8');
                                                            }
                                                            $safeInstHtml = strip_tags($rawInstVal, '<b><strong><i><em><u><p><br><ul><ol><li><div><span><h1><h2><h3><h4>');
                                                            $safeInstHtml = preg_replace('/\s(?:on[a-z]+|style|class)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $safeInstHtml);
                                                            ?>
                                                            <div class="inst-saved-rich-html"><?php echo $safeInstHtml; ?></div>
                                                        </td>
                                                        <td class="no-print text-end">
                                                            <button type="button"
                                                                class="pkg-saved-trash-btn"
                                                                onclick="deleteSavedInstructionItem(<?php echo intval($iRow['visit_id']); ?>, <?php echo intval($iRow['inst_index']); ?>)"
                                                                title="Delete Instruction">
                                                                <i class="fa-regular fa-trash-can"></i>
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if (!empty($invoicesList)): ?>
                            <div class="visit-history-divider"></div>
                            <!-- Visit Date Heading -->
                            <div class="emr-visit-bar">
                                <button type="button" class="cn-saved-collapse-btn" onclick="toggleSavedVisitBody('receipts_all', this)" title="Toggle Receipts">
                                    <i class="fa-solid fa-minus"></i>
                                </button>
                                <span class="emr-date-chip"><?php echo $regDateFormatted; ?></span>
                            </div>

                            <div id="savedVisitBody_receipts_all">
                            <!-- Section: RECEIPTS, REFUNDS, CREDIT NOTES -->
                            <div class="emr-sub-heading">
                                <span class="emr-status-dot"></span>
                                <span>RECEIPTS</span>
                            </div>

                            <!-- Receipts Table -->
                            <div class="table-responsive">
                                <table class="emr-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 140px;">Voucher #</th>
                                            <th style="width: 150px;">Mode</th>
                                            <th style="width: 160px;">Amount</th>
                                            <th>Particulars</th>
                                            <th style="width: 220px;">Doctor</th>
                                            <th style="width: 100px;" class="right"></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <!-- Receipts Group Header -->
                                        <tr class="receipts-header">
                                            <td colspan="6">Receipts</td>
                                        </tr>

                                        <?php if (!empty($invoicesList)): ?>
                                            <?php foreach ($invoicesList as $idx => $inv): ?>
                                                <?php
                                                $docName = !empty($inv['first_name']) ? ('Dr. ' . $inv['first_name'] . ' ' . $inv['surname']) : 'Ankit I sirodaria';
                                                $voucherNum = count($invoicesList) - $idx;
                                                $modeDisp = $inv['payment_method'] ?: 'Cash';
                                                if (!empty($inv['payment_account'])) {
                                                    $modeDisp .= ' (' . $inv['payment_account'] . ')';
                                                }
                                                $invRefunded = floatval($invoiceRefundTotals[intval($inv['id'])] ?? 0);
                                                $invNetPaid = floatval($inv['paid_amount'] ?? 0);
                                                $receiptAmount = ($invNetPaid + $invRefunded) > 0 ? ($invNetPaid + $invRefunded) : floatval($inv['total_amount']);
                                                $receiptDate = !empty($inv['invoice_date']) ? date('d M, Y', strtotime($inv['invoice_date'])) : '';
                                                $receiptPhone = preg_replace('/[^0-9]/', '', $patient['phone'] ?? '');
                                                if (strlen($receiptPhone) === 10) {
                                                    $receiptPhone = '91' . $receiptPhone;
                                                }
                                                $receiptMessage = "Hello " . ($patient['name'] ?? 'Patient') . ",\n\n";
                                                $receiptMessage .= "Receipt details from " . $clinicTitle . ":\n";
                                                $receiptMessage .= "Receipt/Invoice No: " . ($inv['invoice_no'] ?? $inv['id']) . "\n";
                                                if ($receiptDate !== '') {
                                                    $receiptMessage .= "Date: " . $receiptDate . "\n";
                                                }
                                                $receiptMessage .= "Payment mode: " . $modeDisp . "\n";
                                                $receiptMessage .= "Amount: " . ($clinicSetting['currency_symbol'] ?? '₹') . number_format($receiptAmount, 2) . "\n\n";
                                                $receiptMessage .= "Thank you for choosing " . $clinicTitle . ".";
                                                $receiptShareParams = ['text' => $receiptMessage];
                                                if ($receiptPhone !== '') {
                                                    $receiptShareParams['phone'] = $receiptPhone;
                                                }
                                                $receiptShareUrl = 'https://api.whatsapp.com/send?' . http_build_query($receiptShareParams);
                                                ?>
                                                <tr>
                                                    <td><?php echo $voucherNum; ?></td>
                                                    <td><?php echo htmlspecialchars($modeDisp); ?></td>
                                                    <td>
                                                        <?php echo number_format($receiptAmount, 2); ?>
                                                        <?php if ($invRefunded > 0): ?>
                                                            <div class="small text-danger">Refunded <?php echo number_format($invRefunded, 2); ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($inv['notes'] ?: ''); ?></td>
                                                    <td><?php echo htmlspecialchars($docName); ?></td>
                                                    <td class="right">
                                                        <div class="emr-row-actions">
                                                            <?php if ($invNetPaid > 0): ?>
                                                                <a href="#" onclick="openRefundModal(<?php echo intval($inv['id']); ?>, <?php echo htmlspecialchars(json_encode($inv['invoice_no'] ?: strval($inv['id'])), ENT_QUOTES, 'UTF-8'); ?>, <?php echo $invNetPaid; ?>); return false;" class="text-danger" aria-label="Refund" title="Refund"><i class="fa-solid fa-rotate-left"></i></a>
                                                            <?php endif; ?>
                                                            <a href="<?php echo htmlspecialchars($receiptShareUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" aria-label="Share receipt on WhatsApp" title="Share receipt on WhatsApp"><i class="fa-solid fa-share-nodes"></i></a>
                                                            <a href="<?php echo BASE_URL; ?>/billing/print?id=<?php echo $inv['id']; ?>" onclick="printReceiptInvoice(<?php echo intval($inv['id']); ?>); return false;" class="text-secondary"><i class="fa-solid fa-print" title="Print"></i></a>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>

                                        <?php if (!empty($refundsList)): ?>
                                            <tr class="receipts-header">
                                                <td colspan="6">Refunds</td>
                                            </tr>
                                            <?php foreach (array_reverse($refundsList) as $refRow): ?>
                                                <tr>
                                                    <td>Refund #<?php echo intval($refRow['id']); ?></td>
                                                    <td><?php echo htmlspecialchars($refRow['refund_method'] ?: 'Cash'); ?></td>
                                                    <td class="text-danger">-<?php echo number_format(floatval($refRow['amount']), 2); ?></td>
                                                    <td>
                                                        <?php echo htmlspecialchars('Invoice #' . $refRow['invoice_no'] . ' - ' . $refRow['date_formatted']); ?>
                                                        <?php if (trim($refRow['reason'] ?? '') !== ''): ?>
                                                            <div class="small text-muted"><?php echo htmlspecialchars($refRow['reason']); ?></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td></td>
                                                    <td class="right"></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            </div>
                        <?php endif; ?>

                        <!-- Expand latest visit only text -->
                        <div class="mt-3">
                            <span class="text-muted font-size-80">Expand latest visit only</span>
                        </div>

                        <!-- Footer Actions: Get Lifetime Data & Add New Visit -->
                        <div class="emr-visit-actions-footer">
                            <button type="button" class="btn-lifetime-data" onclick="showLifetimeData()">Get Lifetime Data</button>
                            <button type="button" class="btn-add-visit" onclick="focusNewVisitForm()">Add New Visit</button>
                        </div>
                    </div>

                    <!-- TAB CONTENT: DOCS & IMAGES -->
                    <div id="tab_docs" class="d-none">
                        <div class="docs-topbar">
                            <div class="docs-folder-tabs" id="docsFolderTabsContainer">
                                <?php
                                $defaultDocFolders = ['All'];
                                foreach ($defaultDocFolders as $dfIdx => $dfName):
                                ?>
                                    <button type="button"
                                        class="docs-folder-tab-btn <?php echo $dfIdx === 0 ? 'active' : ''; ?>"
                                        data-folder="<?php echo htmlspecialchars($dfName); ?>"
                                        onclick="switchDocsFolderTab(this.dataset.folder)">
                                        <?php echo htmlspecialchars($dfName); ?>
                                    </button>
                                <?php endforeach; ?>
                                <?php foreach ($patientDocFolders as $cf): ?>
                                    <button type="button"
                                        class="docs-folder-tab-btn"
                                        data-folder="<?php echo htmlspecialchars($cf['folder_name']); ?>"
                                        onclick="switchDocsFolderTab(this.dataset.folder)">
                                        <?php echo htmlspecialchars($cf['folder_name']); ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                            <div class="docs-topbar-actions">
                                <button type="button" class="btn-docs-create-folder" onclick="openCreateDocsFolderModal()">
                                    Create Folder
                                </button>
                            </div>
                        </div>

                        <div class="docs-folder-content">
                            <div class="docs-upload-toolbar">
                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="openDocsUploadModal()">
                                    <i class="fa-solid fa-upload me-1"></i> Upload File
                                </button>
                            </div>
                            <div id="docsFilesContainer"></div>
                        </div>
                    </div>

                    <!-- TAB CONTENT: MEMBERSHIP -->
                    <div id="tab_membership" class="p-4 d-none">
                        <h6 class="fw-bold mb-3 text-navy">Patient Membership & Plans</h6>
                        <div class="p-5 text-center text-muted border rounded bg-light">
                            <i class="fa-solid fa-id-card fs-1 text-secondary mb-2"></i>
                            <div>No active membership plan attached.</div>
                        </div>
                    </div>

                    <!-- TAB CONTENT: PAYMENT -->
                    <div id="tab_payment" class="p-4 d-none">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h6 class="fw-bold mb-0 text-navy">Bills/Receipts</h6>
                            <button type="button" class="cn-saved-print-btn" onclick="printPaymentTab()" title="Print Bills/Receipts">
                                <i class="fa-solid fa-print"></i>
                            </button>
                        </div>
                        <div class="bills-ledger-table-wrap" id="paymentTabTableWrap">
                            <table class="bills-ledger-table">
                                <thead>
                                    <tr>
                                        <th style="width: 115px;">Date</th>
                                        <th style="width: 165px;">Voucher</th>
                                        <th>Particulars</th>
                                        <th class="text-end" style="width: 115px;">Total</th>
                                        <th class="text-end" style="width: 115px;">Paid Amount</th>
                                        <th class="text-end" style="width: 125px;">Pending Amount</th>
                                    </tr>
                                </thead>
                                <tbody id="paymentTabTbody"></tbody>
                                <tfoot>
                                    <tr>
                                        <td colspan="3" class="text-center">Total</td>
                                        <td class="text-end" id="paymentTabTotal">INR 0.00</td>
                                        <td class="text-end" id="paymentTabPaid">INR 0.00</td>
                                        <td class="text-end" id="paymentTabPending">INR 0.00</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- TAB CONTENT: CHARTING -->
                    <div id="tab_charting" class="p-4 d-none">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h6 class="fw-bold mb-0 text-navy">Dental Charting & Procedures</h6>
                            <a href="<?php echo BASE_URL; ?>/treatments/chart?patient_id=<?php echo $id; ?>" class="btn-add-visit text-decoration-none">
                                <i class="fa-solid fa-tooth me-1"></i> Open Dental Chart
                            </a>
                        </div>
                        <div>
                            <table class="emr-table">
                                <thead>
                                    <tr>
                                        <th>Procedure Name</th>
                                        <th>Doctor</th>
                                        <th>Tooth #</th>
                                        <th>Cost</th>
                                        <th>Notes</th>
                                        <th>Date</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($chartingRows)): ?>
                                        <?php foreach ($chartingRows as $cr): ?>
                                            <?php $crItem = $cr['item']; ?>
                                            <tr>
                                                <td class="fw-semibold text-dark">
                                                    <?php echo htmlspecialchars($crItem['treatment_name']); ?>
                                                    <div class="small text-muted fw-normal"><?php echo htmlspecialchars($cr['plan_name']); ?></div>
                                                </td>
                                                <td><?php echo htmlspecialchars($cr['doctor_name']); ?></td>
                                                <td><?php echo htmlspecialchars(!empty($crItem['tooth']) ? $crItem['tooth'] : 'Full Mouth'); ?></td>
                                                <td>₹<?php echo number_format(floatval($crItem['total'] ?? ($crItem['net_amount'] ?? 0)), 2); ?></td>
                                                <td class="small text-muted"><?php echo htmlspecialchars(!empty($crItem['notes']) ? $crItem['notes'] : '-'); ?></td>
                                                <td><?php echo date('d M Y', strtotime($cr['visit_date'])); ?></td>
                                                <td class="text-end">
                                                    <?php if (!$cr['is_completed']): ?>
                                                        <div class="dropdown">
                                                            <span class="operatory-row-actions" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                                                <i class="fa-solid fa-ellipsis-vertical"></i>
                                                            </span>
                                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm border">
                                                                <li>
                                                                    <a class="dropdown-item" href="javascript:void(0);" onclick='openEditVisitTreatmentModal("treatment_plan", <?php echo intval($cr["visit_id"]); ?>, <?php echo intval($cr["plan_index"]); ?>, <?php echo intval($cr["item_index"]); ?>, <?php echo json_encode($crItem, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo json_encode($cr["visit_date"], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?php echo intval($cr["default_doc_id"]); ?>, <?php echo json_encode($cr["plan_name"], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                                        <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                                                    </a>
                                                                </li>
                                                                <li>
                                                                    <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteSavedTreatmentPlanItem(<?php echo intval($cr['visit_id']); ?>, <?php echo intval($cr['plan_index']); ?>, <?php echo intval($cr['item_index']); ?>)">
                                                                        <i class="fa-regular fa-trash-can me-2"></i> Delete
                                                                    </a>
                                                                </li>
                                                            </ul>
                                                        </div>
                                                    <?php else: ?>
                                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Done</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center py-4 text-muted">No charting treatments added yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>
</div>

<!-- ================= MEDICAL HISTORY, HABITS, ALLERGIES POPUP MODAL ================= -->
<div id="medicalInfoModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog med-modal-dialog">
        <!-- Modal Header -->
        <div class="med-modal-header">
            <h5 class="med-modal-title">Medical History, Habits, Allergies</h5>
            <button type="button" class="med-modal-close" onclick="closeMedicalModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <!-- Sub Tabs: MEDICAL HISTORY, HABITS, ALLERGIES -->
        <div class="med-modal-nav-tabs">
            <div class="med-modal-tab-item active" onclick="switchMedModalTab('history')">MEDICAL HISTORY</div>
            <div class="med-modal-tab-item" onclick="switchMedModalTab('habits')">HABITS</div>
            <div class="med-modal-tab-item" onclick="switchMedModalTab('allergies')">ALLERGIES</div>
        </div>

        <form id="medicalInfoModalForm" onsubmit="saveMedicalInfoModal(event)">
            <input type="hidden" name="action" value="update_medical_info">

            <div class="med-modal-body">
                <!-- TAB 1: MEDICAL HISTORY -->
                <div id="med_tab_history">
                    <div class="med-modal-form-row">
                        <div class="med-modal-label">Medical Condition</div>
                        <div>
                            <input type="text" id="modal_med_conditions_input" name="medical_conditions" class="outline-input mb-2" value="<?php echo htmlspecialchars($patient['medical_history'] ?? ''); ?>" placeholder="Type or select conditions..." onchange="handleMedicalConditionsInputChange(this, 'modal_medical_pill_box', true)" onblur="handleMedicalConditionsInputChange(this, 'modal_medical_pill_box', true)">
                            <div class="pill-condition-box" id="modal_medical_pill_box">
                                <?php if (!empty($allMedicalConditions)): ?>
                                    <?php foreach ($allMedicalConditions as $mc): ?>
                                        <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')"><?php echo htmlspecialchars($mc['name']); ?></span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')">Diabetes</span>
                                    <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')">Blood Pressure</span>
                                    <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')">Thyroid</span>
                                    <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')">Epilepsy</span>
                                    <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')">Heart Disease</span>
                                    <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')">Asthma</span>
                                    <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')">Dental History</span>
                                    <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')">Acidity</span>
                                    <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')">Cholesterol</span>
                                    <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')">Kidney Disease</span>
                                    <span class="condition-pill" onclick="toggleModalCondition(this, 'modal_med_conditions_input')">Pregnant/Breast Feeding</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="med-modal-form-row">
                        <div class="med-modal-label">Dental Conditions</div>
                        <div>
                            <div class="position-relative">
                                <!-- Selected Tags Box -->
                                <div class="attach-tags-container" id="modalDentalConditionsTagsBox" onclick="toggleModalDentalConditionDropdown(event)">
                                    <div id="modalDentalConditionsTagsList" class="d-flex flex-wrap gap-2">
                                        <span class="text-muted font-size-85">Select Dental Conditions</span>
                                    </div>
                                </div>

                                <!-- Dropdown Panel with Search & Checkboxes -->
                                <div class="attach-dropdown-panel d-none" id="modalDentalConditionsDropdownPanel">
                                    <div class="attach-search-wrap">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                        <input type="text" id="modalDentalConditionSearchInput" class="attach-search-input" placeholder="Search or add dental condition..." autocomplete="off" oninput="filterModalDentalConditions(this.value)">
                                    </div>
                                    <ul class="attach-treatment-list" id="modalDentalConditionList"></ul>
                                    <div class="attach-dropdown-footer">
                                        <button type="button" class="btn-attach-cancel-text" onclick="closeModalDentalConditionDropdown()">Cancel</button>
                                        <button type="button" class="btn-attach-done-text" onclick="applyModalDentalConditionSelection()">Done</button>
                                    </div>
                                </div>

                                <!-- Hidden input to store comma-separated dental condition names -->
                                <input type="hidden" name="dental_conditions" id="modal_dental_conditions_input" value="<?php echo htmlspecialchars($patient['dental_conditions'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>

                    <div class="med-modal-form-row">
                        <div class="med-modal-label">Current Medications</div>
                        <div>
                            <!-- Multi-Select Medications Dropdown -->
                            <div class="position-relative">
                                <!-- Selected Tags Box -->
                                <div class="attach-tags-container" id="modalMedicationTagsBox" onclick="toggleModalMedicationDropdown(event)">
                                    <div id="modalMedicationTagsList" class="d-flex flex-wrap gap-2">
                                        <span class="text-muted font-size-85">Select Current Medications</span>
                                    </div>
                                </div>

                                <!-- Dropdown Panel with Search & Checkboxes -->
                                <div class="attach-dropdown-panel d-none" id="modalMedicationDropdownPanel">
                                    <div class="attach-search-wrap">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                        <input type="text" id="modalMedicationSearchInput" class="attach-search-input" placeholder="Search or add medication..." autocomplete="off" oninput="filterModalMedications(this.value)">
                                    </div>
                                    <ul class="attach-treatment-list" id="modalMedicationList"></ul>
                                    <div class="attach-dropdown-footer">
                                        <button type="button" class="btn-attach-cancel-text" onclick="closeModalMedicationDropdown()">Cancel</button>
                                        <button type="button" class="btn-attach-done-text" onclick="applyModalMedicationSelection()">Done</button>
                                    </div>
                                </div>

                                <!-- Hidden input to store comma-separated medication names -->
                                <input type="hidden" name="current_medications" id="modal_current_medications_input" value="<?php echo htmlspecialchars($patient['current_medications'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: HABITS -->
                <div id="med_tab_habits" class="d-none">
                    <div class="d-flex align-items-center gap-4 mb-3">
                        <span class="text-muted small">Select habits<span class="required-star text-danger">*</span></span>
                        <div class="custom-radio-group m-0 p-0">
                            <label class="custom-radio-item">
                                <input type="radio" name="modal_habit_general" value="Unknown" onchange="toggleModalHabitsMatrix(this)"> Unknown
                            </label>
                            <label class="custom-radio-item">
                                <input type="radio" name="modal_habit_general" value="No Habits" onchange="toggleModalHabitsMatrix(this)"> No Habits
                            </label>
                            <label class="custom-radio-item">
                                <input type="radio" name="modal_habit_general" value="Have Habits" checked onchange="toggleModalHabitsMatrix(this)"> Have Habits
                            </label>
                        </div>
                    </div>

                    <div id="modal_habits_matrix_container">
                        <?php
                        // Parse patient habits in PHP for server-side pre-selection
                        $savedHabitsMap = [];
                        if (!empty($patient['habits'])) {
                            $rawParts = explode(';', $patient['habits']);
                            foreach ($rawParts as $rp) {
                                $rp = trim($rp);
                                if (empty($rp)) continue;
                                $cPos = strpos($rp, ':');
                                if ($cPos !== false) {
                                    $hName = strtolower(trim(substr($rp, 0, $cPos)));
                                    $hSlugKey = preg_replace('/[^a-z0-9]/', '_', $hName);
                                    $hRest = trim(substr($rp, $cPos + 1));
                                    $hStat = $hRest;
                                    $hLvl = '';
                                    if (strpos($hRest, '(') !== false && strpos($hRest, ')') !== false) {
                                        $hStat = trim(substr($hRest, 0, strpos($hRest, '(')));
                                        $hLvl = trim(substr($hRest, strpos($hRest, '(') + 1, strpos($hRest, ')') - strpos($hRest, '(') - 1));
                                    }
                                    $savedHabitsMap[$hSlugKey] = [
                                        'status' => $hStat,
                                        'level' => $hLvl
                                    ];
                                }
                            }
                        }

                        $habitItems = [
                            'Aerated Drinks',
                            'Alcohol',
                            'Coffee',
                            'Drugs',
                            'Shisha / Hookah',
                            'Smoking',
                            'Tea',
                            'Paan / Betel Nuts',
                            'Tobacco'
                        ];
                        foreach ($habitItems as $habit):
                            $hSlug = strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $habit));
                            $currSaved = $savedHabitsMap[$hSlug] ?? null;
                            $currStatus = $currSaved['status'] ?? '';
                            $currLevel = $currSaved['level'] ?? '';
                            $isEnabled = !empty($currStatus);
                        ?>
                            <div class="habit-matrix-row">
                                <span class="habit-name-label"><?php echo $habit; ?></span>
                                <div class="outline-field-wrap mb-0" style="width: 140px;">
                                    <span class="outline-floating-label">Status</span>
                                    <select name="modal_habit_status_<?php echo $hSlug; ?>" class="outline-select font-size-80" onchange="handleModalHabitStatusChange(this, '<?php echo $hSlug; ?>')">
                                        <option value="">Select Status</option>
                                        <option value="Active" <?php echo (strcasecmp($currStatus, 'Active') === 0) ? 'selected' : ''; ?>>Active</option>
                                        <option value="Inactive" <?php echo (strcasecmp($currStatus, 'Inactive') === 0) ? 'selected' : ''; ?>>Inactive</option>
                                        <option value="To Be Confirmed" <?php echo (strcasecmp($currStatus, 'To Be Confirmed') === 0) ? 'selected' : ''; ?>>To Be Confirmed</option>
                                    </select>
                                </div>
                                <div class="habit-level-group <?php echo $isEnabled ? '' : 'disabled'; ?>" id="modal_habit_levels_<?php echo $hSlug; ?>">
                                    <?php
                                    $levelsList = ['Never', 'Rare', 'Occasional', 'Low', 'Medium', 'High', 'Other', 'Unknown'];
                                    foreach ($levelsList as $lvlOption):
                                        $isBtnActive = false;
                                        if ($isEnabled) {
                                            if (!empty($currLevel) && strcasecmp($currLevel, $lvlOption) === 0) {
                                                $isBtnActive = true;
                                            } elseif (empty($currLevel) && $lvlOption === 'Unknown') {
                                                $isBtnActive = true;
                                            }
                                        }
                                    ?>
                                        <button type="button" class="habit-level-btn <?php echo $isBtnActive ? 'active' : ''; ?>" data-level="<?php echo $lvlOption; ?>" onclick="selectModalHabitLevel(this, '<?php echo $hSlug; ?>', '<?php echo $lvlOption; ?>')"><?php echo $lvlOption; ?></button>
                                    <?php endforeach; ?>
                                </div>
                                <input type="hidden" name="modal_habit_level_<?php echo $hSlug; ?>" id="modal_habit_level_<?php echo $hSlug; ?>" value="<?php echo htmlspecialchars($currLevel); ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- TAB 3: ALLERGIES -->
                <div id="med_tab_allergies" class="d-none">
                    <div class="med-modal-form-row">
                        <div class="med-modal-label">Allergies</div>
                        <div>
                            <!-- Multi-Select Drug Allergies Dropdown -->
                            <div class="position-relative mb-3">
                                <span class="text-muted small d-block mb-1 font-size-80">Allergic to Drugs</span>
                                <!-- Selected Tags Box -->
                                <div class="attach-tags-container" id="modalDrugTagsBox" onclick="toggleModalDrugDropdown(event)">
                                    <div id="modalDrugTagsList" class="d-flex flex-wrap gap-2">
                                        <span class="text-muted font-size-85">Click to select drugs...</span>
                                    </div>
                                </div>

                                <!-- Dropdown Panel -->
                                <div class="attach-dropdown-panel d-none" id="modalDrugDropdownPanel">
                                    <div class="attach-search-wrap">
                                        <i class="fa-solid fa-magnifying-glass"></i>
                                        <input type="text" id="modalDrugSearchInput" class="attach-search-input" placeholder="Search or add allergic drugs..." autocomplete="off" oninput="filterModalDrugs(this.value)">
                                    </div>
                                    <ul class="attach-treatment-list" id="modalDrugList"></ul>
                                    <div class="attach-dropdown-footer">
                                        <button type="button" class="btn-attach-cancel-text" onclick="closeModalDrugDropdown()">Cancel</button>
                                        <button type="button" class="btn-attach-done-text" onclick="applyModalDrugSelection()">Done</button>
                                    </div>
                                </div>

                                <input type="hidden" name="drug_allergies" id="modal_drug_allergies_input" value="">
                            </div>

                            <!-- Detailed Structured Allergies Container (Since, Type, Allergen, Reaction, Severity, Notes) -->
                            <div id="detailedAllergiesContainer" class="d-flex flex-column"></div>

                            <!-- Floating Plus Action Button to Add Detailed Allergy Row -->
                            <div class="text-center mt-3">
                                <button type="button" class="med-floating-plus-btn" title="Add Allergy Details" onclick="addNewAllergyRow()">
                                    <i class="fa-solid fa-plus"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer matching screenshots: CANCEL, SAVE -->
            <div class="med-modal-footer justify-content-end">
                <div class="d-flex align-items-center gap-3">
                    <button type="button" class="btn-form-cancel" onclick="closeMedicalModal()">CANCEL</button>
                    <button type="submit" class="btn-form-save" id="btnSaveMedModal">SAVE</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ================= CONTACT STEP FORM POPUP MODAL ================= -->
<div id="contactInfoModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog med-modal-dialog" style="max-width: 860px;">
        <!-- Modal Header -->
        <div class="med-modal-header">
            <h5 class="med-modal-title">Contact Information</h5>
            <button type="button" class="med-modal-close" onclick="closeContactModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <!-- Step Tabs bar matching image 1: BASIC INFO, CONTACT (active), MORE, MEDICAL -->
        <div class="med-modal-nav-tabs">
            <div class="med-modal-tab-item text-muted">BASIC INFO</div>
            <div class="med-modal-tab-item active">CONTACT</div>
            <div class="med-modal-tab-item text-muted">MORE</div>
            <div class="med-modal-tab-item text-muted">MEDICAL</div>
        </div>

        <form id="contactInfoModalForm" onsubmit="saveContactInfoModal(event)">
            <input type="hidden" name="action" value="update_contact_info">

            <div class="med-modal-body">
                <!-- Row 1: Address -->
                <div class="med-modal-form-row mb-4">
                    <div class="med-modal-label">Address</div>
                    <div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <input type="text" name="address_line1" class="outline-input" placeholder="Address line 1" value="<?php echo htmlspecialchars($patient['address'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <input type="text" name="address_line2" class="outline-input" placeholder="Address line 2" value="<?php echo htmlspecialchars($patient['address_line2'] ?? ''); ?>">
                            </div>
                            <div class="col-md-4">
                                <input type="text" name="locality" class="outline-input" placeholder="Locality" value="<?php echo htmlspecialchars($patient['locality'] ?? ''); ?>">
                            </div>
                            <div class="col-md-4">
                                <input type="text" name="city" class="outline-input" placeholder="City" value="<?php echo htmlspecialchars($patient['city'] ?: 'Rajkot'); ?>">
                            </div>
                            <div class="col-md-4">
                                <input type="text" name="pincode" class="outline-input" placeholder="Pin code" value="<?php echo htmlspecialchars($patient['pincode'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <div class="outline-field-wrap">
                                    <span class="outline-floating-label">State</span>
                                    <select name="state" class="outline-select">
                                        <option value="Gujarat" <?php echo (($patient['state'] ?? 'Gujarat') === 'Gujarat') ? 'selected' : ''; ?>>Gujarat</option>
                                        <option value="Maharashtra" <?php echo (($patient['state'] ?? '') === 'Maharashtra') ? 'selected' : ''; ?>>Maharashtra</option>
                                        <option value="Rajasthan" <?php echo (($patient['state'] ?? '') === 'Rajasthan') ? 'selected' : ''; ?>>Rajasthan</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="outline-field-wrap">
                                    <span class="outline-floating-label">Country</span>
                                    <select name="country" class="outline-select">
                                        <option value="India" <?php echo (($patient['country'] ?? 'India') === 'India') ? 'selected' : ''; ?>>India</option>
                                        <option value="USA" <?php echo (($patient['country'] ?? '') === 'USA') ? 'selected' : ''; ?>>USA</option>
                                        <option value="UK" <?php echo (($patient['country'] ?? '') === 'UK') ? 'selected' : ''; ?>>UK</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <input type="text" name="area_code" class="outline-input" placeholder="Area Code" value="<?php echo htmlspecialchars($patient['area_code'] ?? ''); ?>">
                            </div>
                            <div class="col-md-8">
                                <input type="text" name="landline_number" class="outline-input" placeholder="Landline number" value="<?php echo htmlspecialchars($patient['landline_number'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Row 2: Other Contacts -->
                <div class="med-modal-form-row">
                    <div class="med-modal-label">Other Contacts</div>
                    <div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <input type="text" name="emergency_contact_name" class="outline-input" placeholder="Emergency contact name">
                            </div>
                            <div class="col-md-6">
                                <input type="text" name="emergency_contact" class="outline-input" placeholder="Emergency contact number" value="<?php echo htmlspecialchars($patient['emergency_contact'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <input type="text" name="spouse_name" class="outline-input" placeholder="Spouse Name" value="<?php echo htmlspecialchars($patient['spouse_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-6">
                                <input type="text" name="spouse_phone" class="outline-input" placeholder="Spouse Contact Number" value="<?php echo htmlspecialchars($patient['spouse_phone'] ?? ''); ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer: CANCEL, SAVE -->
            <div class="med-modal-footer justify-content-end">
                <div class="d-flex align-items-center gap-3">
                    <button type="button" class="btn-form-cancel" onclick="closeContactModal()">CANCEL</button>
                    <button type="submit" class="btn-form-save" id="btnSaveContactModal">SAVE</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: ADD APPOINTMENT POPUP (FROM VISITS TAB) ================= -->
<div id="visitAddAptModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog">
        <div class="med-modal-header">
            <span class="med-modal-title"><i class="fa-regular fa-calendar-plus me-2"></i>Add Appointment</span>
            <button type="button" class="med-modal-close" onclick="closeVisitAptModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="visitAddAptForm" onsubmit="saveVisitAddAptModal(event)">
            <input type="hidden" name="action" value="quick_book_appointment">
            <div class="med-modal-body">
                <!-- Patient & Operatory -->
                <div class="med-modal-form-row">
                    <div class="med-modal-label">Patient &amp; Where</div>
                    <div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Patient</span>
                                    <input type="text" class="outline-input bg-light" value="<?php echo htmlspecialchars($patient['name'] . (!empty($patient['patient_code']) ? ' (' . $patient['patient_code'] . ')' : '')); ?>" readonly>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Operatory</span>
                                    <select name="operatory" id="visitAptOperatory" class="outline-select" data-search-placeholder="Search Operatory">
                                        <?php if (!empty($allAptOperatories)): ?>
                                            <?php foreach ($allAptOperatories as $opIdx => $opRow): ?>
                                                <option value="<?php echo htmlspecialchars($opRow['name']); ?>" <?php echo $opIdx === 0 ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($opRow['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <option value="Chair 1 (Operatory A)" selected>Chair 1 (Operatory A)</option>
                                            <option value="Chair 2 (Operatory B)">Chair 2 (Operatory B)</option>
                                        <?php endif; ?>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Doctor -->
                <div class="med-modal-form-row">
                    <div class="med-modal-label">Doctor<span class="required-star">*</span></div>
                    <div>
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Doctor<span class="required-star">*</span></span>
                            <select name="doctor_id" id="visitAptDoctor" class="outline-select" data-search-placeholder="Search Doctor" required>
                                <option value="">Select Doctor</option>
                                <?php foreach ($allAptDoctorsList as $adIdx => $adRow): ?>
                                    <option value="<?php echo $adRow['id']; ?>" <?php echo $adIdx === 0 ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($adRow['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Purpose -->
                <div class="med-modal-form-row">
                    <div class="med-modal-label">Purpose</div>
                    <div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Treatment Category</span>
                                    <select name="treatment_cat" id="visitAptCategory" class="outline-select" data-search-placeholder="Search Category">
                                        <option value="Not Specified" selected>Not Specified</option>
                                        <?php foreach ($allAptCategories as $acRow): ?>
                                            <option value="<?php echo htmlspecialchars($acRow['name']); ?>"><?php echo htmlspecialchars($acRow['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Treatment</span>
                                    <select name="treatment" id="visitAptTreatment" class="outline-select" data-search-placeholder="Search Treatment" onchange="onVisitAptTreatmentChange(this)">
                                        <option value="">Select Treatment</option>
                                        <?php foreach ($allAptTreatments as $atRow): ?>
                                            <option value="<?php echo htmlspecialchars($atRow['name']); ?>" data-duration="<?php echo intval($atRow['duration_min'] ?? 30); ?>">
                                                <?php echo htmlspecialchars($atRow['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-12 mt-2">
                                <textarea name="notes" id="visitAptNotes" class="outline-textarea" placeholder="Appointment Notes"></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- When -->
                <div class="med-modal-form-row">
                    <div class="med-modal-label">When<span class="required-star">*</span></div>
                    <div>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Date<span class="required-star">*</span></span>
                                    <input type="date" name="appointment_date" id="visitAptDate" class="outline-input" value="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Start Time<span class="required-star">*</span></span>
                                    <input type="time" name="start_time" id="visitAptTime" class="outline-input" value="<?php echo date('H:i'); ?>" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Duration</span>
                                    <select name="duration_min" id="visitAptDuration" class="outline-select no-search-select">
                                        <option value="15">15 min</option>
                                        <option value="30" selected>30 min</option>
                                        <option value="45">45 min</option>
                                        <option value="60">60 min (1 hr)</option>
                                        <option value="90">90 min</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="med-modal-footer justify-content-end">
                <div class="d-flex align-items-center gap-3">
                    <button type="button" class="btn-form-cancel" onclick="closeVisitAptModal()">CANCEL</button>
                    <button type="submit" class="btn-form-save" id="btnSaveVisitAptModal">SAVE</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: UPDATE CLINICAL NOTE POPUP ================= -->
<div id="editClinicalNoteModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog cn-edit-modal-dialog">
        <div class="cn-edit-modal-header">
            <span class="cn-edit-modal-title">Update Clinical Note</span>
            <button type="button" class="cn-edit-modal-close" onclick="closeEditClinicalNoteModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="editClinicalNoteForm" onsubmit="saveEditClinicalNoteModal(event)">
            <input type="hidden" id="editCnVisitId" value="">
            <input type="hidden" id="editCnEntryIndex" value="">

            <div class="med-modal-body">
                <div class="cn-entry-card cn-edit-modal-card" id="editCnModalCard">
                    <div class="cn-split-grid">
                        <!-- Left Form Pane -->
                        <div class="cn-left-pane">
                            <!-- Doctor* -->
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Doctor<span class="required-star">*</span></span>
                                <select class="outline-select cn-doctor-select" data-search-placeholder="Search Doctor" required>
                                    <option value="">Select Doctor</option>
                                    <?php foreach ($allDoctorsList as $dIdx => $docItem): ?>
                                        <?php
                                        $docPrefix = !empty($docItem['title']) ? trim($docItem['title']) . ' ' : 'Dr. ';
                                        $docFullName = preg_replace('/\s+/', ' ', trim($docPrefix . $docItem['first_name'] . ' ' . ($docItem['middle_name'] ?? '') . ' ' . $docItem['surname']));
                                        ?>
                                        <option value="<?php echo $docItem['id']; ?>"><?php echo htmlspecialchars($docFullName); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Date*, Teeth, Surface -->
                            <div class="cn-three-col-grid">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Date<span class="required-star">*</span></span>
                                    <div class="visit-date-input-wrap">
                                        <i class="fa-regular fa-calendar visit-date-cal-icon" onclick="const el = document.getElementById('editCnDateInput'); if(el && el.showPicker){ el.showPicker(); } else if(el){ el.focus(); }"></i>
                                        <input type="date" id="editCnDateInput" class="outline-input visit-date-field" required>
                                        <button type="button" class="visit-date-clear-btn" onclick="document.getElementById('editCnDateInput').value=''; document.getElementById('editCnDateInput').focus();" title="Clear Date"><i class="fa-solid fa-xmark"></i></button>
                                    </div>
                                </div>

                                <div class="outline-field-wrap mb-0 cn-teeth-picker-wrap">
                                    <span class="outline-floating-label">Teeth</span>
                                    <input type="text" class="outline-input cn-teeth-input" placeholder="Teeth" autocomplete="off" onfocus="openCnTeethDropdownForCard(this)" onclick="event.stopPropagation(); openCnTeethDropdownForCard(this);" oninput="syncCnTeethButtonsForCard(this.closest('.cn-entry-card'))">

                                    <div class="cn-teeth-dropdown d-none" onclick="event.stopPropagation()">
                                        <div class="cn-teeth-quad-grid">
                                            <div class="cn-teeth-quad-cell cn-teeth-quad-ur">
                                                <div class="cn-teeth-subrow">
                                                    <button type="button" class="cn-quad-btn" data-quad="UR" onclick="toggleCnQuadrantInCard(this, 'UR')">UR</button>
                                                    <div class="cn-teeth-deciduous-right">
                                                        <?php foreach ([55, 54, 53, 52, 51] as $tNum): ?>
                                                            <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                                <div class="cn-teeth-subrow cn-teeth-subrow-right">
                                                    <?php foreach ([18, 17, 16, 15, 14, 13, 12, 11] as $tNum): ?>
                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                            <div class="cn-teeth-quad-cell cn-teeth-quad-ul">
                                                <div class="cn-teeth-subrow">
                                                    <?php foreach ([61, 62, 63, 64, 65] as $tNum): ?>
                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                    <?php endforeach; ?>
                                                    <button type="button" class="cn-quad-btn cn-quad-btn-right" data-quad="UL" onclick="toggleCnQuadrantInCard(this, 'UL')">UL</button>
                                                </div>
                                                <div class="cn-teeth-subrow">
                                                    <?php foreach ([21, 22, 23, 24, 25, 26, 27, 28] as $tNum): ?>
                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                            <div class="cn-teeth-quad-cell cn-teeth-quad-lr">
                                                <div class="cn-teeth-subrow cn-teeth-subrow-right">
                                                    <?php foreach ([48, 47, 46, 45, 44, 43, 42, 41] as $tNum): ?>
                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                    <?php endforeach; ?>
                                                </div>
                                                <div class="cn-teeth-subrow">
                                                    <button type="button" class="cn-quad-btn" data-quad="LR" onclick="toggleCnQuadrantInCard(this, 'LR')">LR</button>
                                                    <div class="cn-teeth-deciduous-right">
                                                        <?php foreach ([85, 84, 83, 82, 81] as $tNum): ?>
                                                            <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="cn-teeth-quad-cell cn-teeth-quad-ll">
                                                <div class="cn-teeth-subrow">
                                                    <?php foreach ([31, 32, 33, 34, 35, 36, 37, 38] as $tNum): ?>
                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                    <?php endforeach; ?>
                                                </div>
                                                <div class="cn-teeth-subrow">
                                                    <?php foreach ([71, 72, 73, 74, 75] as $tNum): ?>
                                                        <button type="button" class="cn-tooth-btn" data-tooth="<?php echo $tNum; ?>" onclick="toggleCnToothInCard(this, '<?php echo $tNum; ?>')"><?php echo $tNum; ?></button>
                                                    <?php endforeach; ?>
                                                    <button type="button" class="cn-quad-btn cn-quad-btn-right" data-quad="LL" onclick="toggleCnQuadrantInCard(this, 'LL')">LL</button>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="cn-teeth-footer">
                                            <button type="button" class="cn-full-mouth-btn" onclick="toggleCnFullMouthInCard(this)">Full Mouth</button>
                                        </div>
                                    </div>
                                </div>

                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Surface</span>
                                    <select class="outline-select cn-surface-select" data-search-placeholder="Search Surface" data-creatable-table="surfaces">
                                        <option value="">Select Surface</option>
                                        <?php foreach ($allSurfacesList as $surfRow): ?>
                                            <option value="<?php echo htmlspecialchars($surfRow['name']); ?>"><?php echo htmlspecialchars($surfRow['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- Pain On Palpation & TOP -->
                            <div class="cn-two-col-grid">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Pain On Palpation</span>
                                    <select class="outline-select cn-pain-palpation-select" data-search-placeholder="Search...">
                                        <option value="">Select Pain On Palpation</option>
                                        <option value="Yes">Yes</option>
                                        <option value="No">No</option>
                                    </select>
                                </div>
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">TOP</span>
                                    <select class="outline-select cn-top-select" data-search-placeholder="Search...">
                                        <option value="">Select TOP</option>
                                        <option value="Yes">Yes</option>
                                        <option value="No">No</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Pulp Sensitivity & Conclusion -->
                            <div class="cn-two-col-grid">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Pulp Sensitivity</span>
                                    <select class="outline-select cn-pulp-sensitivity-select" data-search-placeholder="Search Pulp Sensitivity" data-creatable-table="pulp_sensitivities">
                                        <option value="">Select Pulp Sensitivity</option>
                                        <?php foreach ($allPulpSensitivitiesList as $psRow): ?>
                                            <option value="<?php echo htmlspecialchars($psRow['name']); ?>"><?php echo htmlspecialchars($psRow['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Conclusion</span>
                                    <select class="outline-select cn-conclusion-select" data-search-placeholder="Search Conclusion" data-creatable-table="clinical_conclusions">
                                        <option value="">Select Conclusion</option>
                                        <?php foreach ($allConclusionsList as $concRow): ?>
                                            <option value="<?php echo htmlspecialchars($concRow['name']); ?>"><?php echo htmlspecialchars($concRow['name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- Vitals Collapsible Box -->
                            <div class="cn-vitals-box">
                                <div class="cn-vitals-header" onclick="toggleCnVitalsInCard(this)">
                                    <span>Vitals</span>
                                    <i class="fa-solid fa-chevron-down text-primary cn-vitals-chevron"></i>
                                </div>
                                <div class="cn-vitals-grid d-none">
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-resp-rate" placeholder="Respiratory Rate">
                                        <span class="cn-vital-unit-suffix">bpm</span>
                                    </div>
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-heart-rate" placeholder="Heart Rate">
                                        <span class="cn-vital-unit-suffix">bpm</span>
                                    </div>
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-plain cn-vital-o2" placeholder="O2 % BldC Oximetry">
                                    </div>
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-plain cn-vital-temp" placeholder="Body Temperature">
                                    </div>
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-bp-sys" placeholder="BP Systolic">
                                        <span class="cn-vital-unit-suffix">mmHg</span>
                                    </div>
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-bp-dia" placeholder="BP Diastolic">
                                        <span class="cn-vital-unit-suffix">mmHg</span>
                                    </div>
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-bs-fasting" placeholder="Blood Sugar Fasting">
                                        <span class="cn-vital-unit-suffix">mg/dL</span>
                                    </div>
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-bs-pp" placeholder="Blood Sugar Postprandial">
                                        <span class="cn-vital-unit-suffix">mg/dL</span>
                                    </div>
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-plain cn-vital-height" placeholder="Height">
                                    </div>
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-plain cn-vital-height-lying" placeholder="Height (Lying)">
                                    </div>
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-plain cn-vital-weight" placeholder="Weight Measured">
                                    </div>
                                    <div class="cn-vital-unit-wrap">
                                        <input type="text" class="outline-input cn-vital-plain cn-vital-head-circ" placeholder="Head Circumference">
                                    </div>
                                </div>
                            </div>

                            <!-- Chief Complaint -->
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Chief Complaint</span>
                                <input type="text" class="outline-input cn-chief-complaint" placeholder="Chief Complaint" onfocus="focusCnField(this, 'Complaints')">
                            </div>

                            <!-- Findings -->
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Findings</span>
                                <input type="text" class="outline-input cn-findings" placeholder="Findings" onfocus="focusCnField(this, 'Findings')">
                            </div>

                            <!-- Investigation -->
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Investigation</span>
                                <input type="text" class="outline-input cn-investigation" placeholder="Investigation" onfocus="focusCnField(this, 'Investigations')">
                            </div>

                            <!-- Diagnosis -->
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Diagnosis</span>
                                <input type="text" class="outline-input cn-diagnosis" placeholder="Diagnosis" onfocus="focusCnField(this, 'Diagnoses')">
                            </div>

                            <!-- Notes -->
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Notes</span>
                                <textarea class="outline-textarea cn-notes" placeholder="Notes" onfocus="focusCnField(this, 'Notes')"></textarea>
                            </div>
                        </div>

                        <!-- Right Options Panel -->
                        <div class="cn-right-pane">
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Options</span>
                                <select class="outline-select cn-options-type-select" data-search-placeholder="Search Options" onchange="renderCnOptionsListForCard(this.closest('.cn-entry-card'))">
                                    <option value="Complaints" selected>Chief Complaint</option>
                                    <option value="Findings">Findings</option>
                                    <option value="Investigations">Investigation</option>
                                    <option value="Diagnoses">Diagnosis</option>
                                    <option value="Notes">Notes</option>
                                </select>
                            </div>

                            <div class="cn-options-search-wrap">
                                <i class="fa-solid fa-magnifying-glass cn-options-search-icon"></i>
                                <input type="text" class="cn-options-search-input" placeholder="Search" oninput="renderCnOptionsListForCard(this.closest('.cn-entry-card'))">
                                <button type="button" class="cn-options-search-clear" onclick="clearCnCardSearch(this)" title="Clear Search">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>

                            <ul class="cn-options-list"></ul>
                        </div>
                    </div>
                </div>
            </div>

            <div class="med-modal-footer justify-content-center">
                <div class="d-flex align-items-center gap-3">
                    <button type="button" class="btn-form-cancel" onclick="closeEditClinicalNoteModal()">CANCEL</button>
                    <button type="submit" class="btn-form-save" id="btnSaveEditCnModal">SAVE</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: UPDATE TREATMENT PLAN / TREATMENT DONE ================= -->
<div id="editVisitTreatmentModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog tp-edit-modal-dialog">
        <div class="cn-edit-modal-header">
            <span class="cn-edit-modal-title" id="editVisitTreatmentModalTitle">Update Treatment Plan</span>
            <button type="button" class="cn-edit-modal-close" onclick="closeEditVisitTreatmentModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="editVisitTreatmentForm" onsubmit="saveEditVisitTreatmentModal(event)">
            <input type="hidden" id="editTpEntryType" value="treatment_plan">
            <input type="hidden" id="editTpVisitId" value="">
            <input type="hidden" id="editTpPlanIndex" value="-1">
            <input type="hidden" id="editTpEntryIndex" value="">

            <div class="tp-edit-modal-body" id="editTpModalBody">
                <!-- Row 1: Doctor* -->
                <div class="tp-edit-row">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Doctor<span class="required-star">*</span></span>
                        <select id="editTpDoctorSelect" class="outline-select" data-search-placeholder="Search Doctor" required>
                            <option value="">Select Doctor</option>
                            <?php foreach ($allDoctorsList as $docItem): ?>
                                <?php
                                $docPrefix = !empty($docItem['title']) ? trim($docItem['title']) . ' ' : 'Dr. ';
                                $docFullName = preg_replace('/\s+/', ' ', trim($docPrefix . $docItem['first_name'] . ' ' . ($docItem['middle_name'] ?? '') . ' ' . $docItem['surname']));
                                ?>
                                <option value="<?php echo $docItem['id']; ?>"><?php echo htmlspecialchars($docFullName); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Row 2: Date* -->
                <div class="tp-edit-half-row">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Date<span class="required-star">*</span></span>
                        <div class="visit-date-input-wrap">
                            <i class="fa-regular fa-calendar visit-date-cal-icon" onclick="const el = document.getElementById('editTpDateInput'); if(el && el.showPicker){ el.showPicker(); } else if(el){ el.focus(); }"></i>
                            <input type="date" id="editTpDateInput" class="outline-input visit-date-field" required>
                            <button type="button" class="visit-date-clear-btn" onclick="document.getElementById('editTpDateInput').value=''; document.getElementById('editTpDateInput').focus();" title="Clear Date"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                    </div>
                    <div></div>
                </div>

                <!-- Row 3: Plan Name* & Teeth -->
                <div class="tp-edit-two-col" id="editTpPlanTeethRow">
                    <div class="outline-field-wrap mb-0" id="editTpPlanNameWrap">
                        <span class="outline-floating-label">Plan Name<span class="required-star">*</span></span>
                        <input type="text" id="editTpPlanNameInput" class="outline-input" placeholder="Plan Name">
                    </div>
                    <div class="outline-field-wrap mb-0 tp-tooth-picker-wrap tp-edit-tooth-wrap" id="editTpToothWrap">
                        <span class="outline-floating-label">Teeth</span>
                        <input type="text" id="editTpToothInput" class="outline-input tp-tooth-input text-start" placeholder="Teeth" autocomplete="off" onfocus="openTpTeethDropdownForRow(this)" onclick="event.stopPropagation(); openTpTeethDropdownForRow(this);" oninput="onEditTpToothInput(this)">
                    </div>
                </div>

                <!-- Row 4: Select Treatment* -->
                <div class="tp-edit-row">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Select Treatment<span class="required-star">*</span></span>
                        <select id="editTpTreatmentSelect" class="outline-select" data-search-placeholder="Search Treatment" onchange="onEditTpTreatmentChange(this)" required>
                            <option value="">Select Treatment</option>
                            <?php foreach ($treatmentsByCategory as $catName => $catItems): ?>
                                <optgroup label="<?php echo htmlspecialchars($catName); ?>">
                                    <?php foreach ($catItems as $trOpt): ?>
                                        <option value="<?php echo $trOpt['id']; ?>"
                                            data-name="<?php echo htmlspecialchars($trOpt['name']); ?>"
                                            data-charges="<?php echo htmlspecialchars($trOpt['default_charges'] ?? 0); ?>"
                                            data-per-unit="<?php echo intval($trOpt['is_per_unit'] ?? 1); ?>">
                                            <?php echo htmlspecialchars($trOpt['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Row 5: Price*, Units*, Discount %*, Discount* -->
                <div class="tp-edit-four-col">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Price<span class="required-star">*</span></span>
                        <input type="number" step="0.01" min="0" id="editTpPriceInput" class="outline-input" value="0.00" oninput="recalcEditTpModal('price')" required>
                    </div>
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Units<span class="required-star">*</span></span>
                        <input type="number" step="1" min="1" id="editTpUnitsInput" class="outline-input" value="1" oninput="recalcEditTpModal('units')" required>
                    </div>
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Discount %<span class="required-star">*</span></span>
                        <input type="number" step="0.01" min="0" max="100" id="editTpDiscPctInput" class="outline-input" value="0.00" oninput="recalcEditTpModal('disc_pct')" required>
                    </div>
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Discount<span class="required-star">*</span></span>
                        <input type="number" step="0.01" min="0" id="editTpDiscAmtInput" class="outline-input" value="0.00" oninput="recalcEditTpModal('disc_amt')" required>
                    </div>
                </div>

                <!-- Row 6: Net Amount*, Total -->
                <div class="tp-edit-two-col">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Net Amount<span class="required-star">*</span></span>
                        <input type="number" step="0.01" min="0" id="editTpNetInput" class="outline-input" value="0.00" oninput="recalcEditTpModal('net')" required>
                    </div>
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Total</span>
                        <input type="text" id="editTpTotalInput" class="outline-input tp-readonly-input" value="0.00" readonly>
                    </div>
                </div>

                <!-- Row 7: Plan Notes / Notes -->
                <div class="tp-edit-row mb-2">
                    <textarea id="editTpNotesInput" class="outline-textarea" placeholder="Plan Notes"></textarea>
                </div>
            </div>

            <div class="med-modal-footer justify-content-center">
                <div class="d-flex align-items-center gap-3">
                    <button type="button" class="btn-form-cancel" onclick="closeEditVisitTreatmentModal()">CANCEL</button>
                    <button type="submit" class="btn-form-save" id="btnSaveEditTpModal">SAVE</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: TREATMENT DONE FILES UPLOAD / VIEW ================= -->
<div id="tdFilesModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog td-files-modal-dialog">
        <div class="cn-edit-modal-header">
            <span class="cn-edit-modal-title" id="tdFilesModalTitle">Treatment Files</span>
            <button type="button" class="cn-edit-modal-close" onclick="closeTdFilesModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="tdFilesUploadForm" onsubmit="uploadTdFiles(event)">
            <input type="hidden" id="tdFilesMode" value="treatment_done">
            <input type="hidden" id="tdFilesPkgIndex" value="-1">
            <input type="hidden" id="tdFilesVisitId" value="">
            <input type="hidden" id="tdFilesEntryIndex" value="">

            <div class="td-files-modal-body">
                <div class="td-files-upload-bar">
                    <input type="file" id="tdFilesInput" class="form-control form-control-sm" multiple accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt" required>
                    <button type="submit" class="btn btn-sm btn-primary text-nowrap" id="btnUploadTdFiles">
                        <i class="fa-solid fa-upload me-1"></i> Upload
                    </button>
                </div>
                <div id="tdFilesListContainer" class="td-files-list"></div>
            </div>

            <div class="med-modal-footer justify-content-center">
                <button type="button" class="btn-form-cancel" onclick="closeTdFilesModal()">CLOSE</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: PACKAGE ADD SITTING NOTE (Add Treatment Note) ================= -->
<div id="pkgSittingNoteModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog pkg-sitting-modal-dialog">
        <div class="pkg-sitting-modal-header">
            <button type="button" class="pkg-sitting-back-btn" onclick="closePkgSittingNoteModal()" title="Back">
                <i class="fa-solid fa-arrow-left"></i>
            </button>
            <span class="cn-edit-modal-title" id="pkgSittingModalTitle">Add Treatment Note</span>
            <button type="button" class="pkg-sitting-close-btn" onclick="closePkgSittingNoteModal()" title="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="pkgSittingNoteForm" onsubmit="savePkgSittingNote(event)">
            <input type="hidden" id="pkgSnVisitId" value="">
            <input type="hidden" id="pkgSnPkgIndex" value="-1">
            <input type="hidden" id="pkgSnEntryIndex" value="-1">
            <input type="hidden" id="pkgSnEditIndex" value="-1">

            <div class="pkg-sitting-modal-body">
                <div class="pkg-sitting-form-row">
                    <div class="pkg-sitting-row-label">Details</div>
                    <div class="pkg-sitting-details-grid">
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Doctor<span class="required-star">*</span></span>
                            <select id="pkgSnDoctorSelect" class="outline-select no-search-select" required>
                                <option value="">Select Doctor</option>
                                <?php foreach ($allDoctorsList as $docItem): ?>
                                    <?php
                                    $docPrefix = !empty($docItem['title']) ? trim($docItem['title']) . ' ' : 'Dr. ';
                                    $docFullName = preg_replace('/\s+/', ' ', trim($docPrefix . $docItem['first_name'] . ' ' . ($docItem['middle_name'] ?? '') . ' ' . $docItem['surname']));
                                    ?>
                                    <option value="<?php echo $docItem['id']; ?>"><?php echo htmlspecialchars($docFullName); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Date<span class="required-star">*</span></span>
                            <div class="visit-date-input-wrap">
                                <i class="fa-regular fa-calendar visit-date-cal-icon" onclick="const el = document.getElementById('pkgSnDateInput'); if(el && el.showPicker){ el.showPicker(); } else if(el){ el.focus(); }"></i>
                                <input type="date" id="pkgSnDateInput" class="outline-input visit-date-field" required>
                                <button type="button" class="visit-date-clear-btn" onclick="document.getElementById('pkgSnDateInput').value=''; document.getElementById('pkgSnDateInput').focus();" title="Clear Date">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pkg-sitting-form-row mb-0">
                    <div class="pkg-sitting-row-label">Notes</div>
                    <div>
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Note</span>
                            <textarea id="pkgSnNoteTextarea" class="outline-textarea pkg-sitting-note-textarea" required></textarea>
                        </div>
                        <label class="pkg-sitting-template-check">
                            <input type="checkbox" id="pkgSnSaveTemplateChk" class="form-check-input mt-0">
                            <span>Save this Note as template for future use</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="pkg-sitting-modal-footer">
                <button type="button" class="btn-form-cancel" onclick="closePkgSittingNoteModal()">CANCEL</button>
                <button type="submit" class="btn-form-save" id="btnSavePkgSittingNote">SAVE</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: PACKAGE UPDATE TEETH NUMBERS ================= -->
<div id="pkgUpdateTeethModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog pkg-teeth-modal-dialog">
        <form id="pkgUpdateTeethForm" onsubmit="savePkgTeethNumbers(event)">
            <input type="hidden" id="pkgTeethVisitId" value="">
            <input type="hidden" id="pkgTeethPkgIndex" value="-1">
            <input type="hidden" id="pkgTeethEntryIndex" value="-1">

            <h6 class="pkg-teeth-modal-title">Update Teeth numbers</h6>

            <div class="outline-field-wrap tp-tooth-picker-wrap pkg-teeth-input-wrap" id="pkgTeethToothWrap">
                <span class="outline-floating-label">Teeth #</span>
                <input type="text" id="pkgTeethNumberInput" class="outline-input tp-tooth-input text-start" autocomplete="off" onfocus="openTpTeethDropdownForRow(this)" onclick="event.stopPropagation(); openTpTeethDropdownForRow(this);" oninput="onTpToothTextInput(this)">
            </div>

            <div class="pkg-teeth-modal-actions">
                <button type="button" class="pkg-teeth-cancel-btn" onclick="closePkgTeethModal()">Cancel</button>
                <button type="submit" class="pkg-teeth-save-btn" id="btnSavePkgTeeth">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: DOCS & IMAGES ADD FOLDER ================= -->
<div id="docsAddFolderModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog docs-folder-modal-dialog">
        <div class="docs-folder-modal-header">
            <span class="docs-folder-modal-title">Add Folder</span>
            <button type="button" class="pkg-sitting-close-btn docs-folder-close-btn" onclick="closeCreateDocsFolderModal()" title="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="docsAddFolderForm" onsubmit="saveDocsFolder(event)">
            <div class="outline-field-wrap docs-folder-input-wrap">
                <span class="outline-floating-label">Folder Name<span class="required-star">*</span></span>
                <input type="text" id="docsFolderNameInput" class="outline-input" placeholder="Folder Name*" required autocomplete="off">
            </div>

            <div class="docs-folder-modal-actions">
                <button type="button" class="btn-form-cancel" onclick="closeCreateDocsFolderModal()">CANCEL</button>
                <button type="submit" class="btn-form-save" id="btnSaveDocsFolder">SAVE</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: DOCS & IMAGES UPLOAD FILES ================= -->
<div id="docsUploadFilesModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog docs-upload-modal-dialog">
        <div class="docs-upload-modal-header">
            <button type="button" class="pkg-sitting-close-btn" onclick="closeDocsUploadModal()" title="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="docsUploadFilesForm" onsubmit="saveDocsUploadFiles(event)">
            <div class="docs-upload-modal-grid">
                <div class="docs-upload-left-title">Upload Files</div>
                <div class="docs-upload-fields-stack">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Folder<span class="required-star">*</span></span>
                        <select id="docsUploadFolderSelect" class="outline-select no-search-select" required>
                            <?php if (empty($patientDocFolders)): ?>
                                <option value="">Select Folder</option>
                            <?php endif; ?>
                            <?php foreach ($patientDocFolders as $cfOpt): ?>
                                <option value="<?php echo htmlspecialchars($cfOpt['folder_name']); ?>"><?php echo htmlspecialchars($cfOpt['folder_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="outline-field-wrap tp-tooth-picker-wrap mb-0" id="docsUploadTeethWrap">
                        <input type="text"
                            id="docsUploadTeethInput"
                            class="outline-input tp-tooth-input text-start"
                            placeholder="Teeth"
                            autocomplete="off"
                            onfocus="openTpTeethDropdownForRow(this)"
                            onclick="event.stopPropagation(); openTpTeethDropdownForRow(this);"
                            oninput="onTpToothTextInput(this)">
                    </div>

                    <div class="outline-field-wrap mb-0">
                        <textarea id="docsUploadNoteInput" class="outline-textarea docs-upload-note-textarea" placeholder="Note"></textarea>
                    </div>

                    <div class="docs-upload-dropzone">
                        <input type="file" id="docsTabFileInput" class="d-none" multiple accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt" onchange="onDocsUploadFilesSelected(this)">
                        <button type="button" class="docs-upload-pick-btn" onclick="document.getElementById('docsTabFileInput').click()">
                            <i class="fa-solid fa-arrow-up-from-bracket"></i>
                            <span>Upload your Files</span>
                            <i class="fa-solid fa-chevron-down docs-pick-caret"></i>
                        </button>
                        <div id="docsUploadSelectedList" class="docs-upload-selected-list d-none"></div>
                    </div>

                    <div id="docsUploadExistingWrap" class="docs-upload-existing-wrap d-none">
                        <div class="docs-upload-existing-title">Uploaded Files (<span id="docsUploadExistingCount">0</span>)</div>
                        <div id="docsUploadExistingList" class="docs-upload-existing-list"></div>
                    </div>

                    <div class="docs-folder-modal-actions mt-1">
                        <button type="button" class="btn-form-cancel" onclick="closeDocsUploadModal()">CANCEL</button>
                        <button type="submit" class="btn-form-save" id="btnSaveDocsUpload">SAVE</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: CREATE BILL / INVOICE ================= -->
<?php
$invPatientCodeStr = !empty($patient['patient_uid']) ? $patient['patient_uid'] : (!empty($patient['patient_code']) ? $patient['patient_code'] : '');
$invModalPatientHeading = trim($patient['name']) . ($invPatientCodeStr !== '' ? ' (#' . $invPatientCodeStr . ')' : '');
?>
<div id="createBillInvoiceModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog bill-invoice-modal-dialog">
        <div class="bill-invoice-header">
            <span class="bill-invoice-title">Invoice</span>
            <button type="button" class="pkg-sitting-close-btn" onclick="closeCreateBillModal()" title="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="createBillInvoiceForm" onsubmit="saveCreateBillInvoice(event)">
            <div class="bill-modal-grid">
                <div class="bill-modal-left-lbl">Invoice</div>
                <div class="min-w-0">
                    <div class="bill-modal-patient-name  mb-3"><?php echo htmlspecialchars($invModalPatientHeading); ?></div>

                    <div class="bill-top-fields-row">
                        <div class="outline-field-wrap bill-date-input-wrap mb-0">
                            <span class="outline-floating-label">Invoice Date<span class="required-star">*</span></span>
                            <input type="date" id="billInvoiceDateInput" class="outline-input" value="<?php echo date('Y-m-d'); ?>" required>
                            <button type="button" class="bill-date-clear-btn" onclick="clearBillInvoiceDate()" title="Clear Date">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    </div>

                    <div class="bill-items-table-wrap table-responsive">
                        <table class="bill-items-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Treatment</th>
                                    <th>Charges</th>
                                    <th>Units</th>
                                    <th>Net Amount</th>
                                </tr>
                            </thead>
                            <tbody id="billInvoiceItemsTbody"></tbody>
                        </table>
                    </div>

                    <div class="outline-field-wrap mb-0">
                        <textarea id="billInvoiceNotes" class="outline-textarea bill-notes-textarea" placeholder="Notes" maxlength="250" oninput="updateBillNotesCounter()"></textarea>
                    </div>
                    <div class="bill-notes-counter"><span id="billInvoiceNotesCount">0</span>/250</div>

                    <div class="bill-totals-summary">
                        <div class="bill-totals-grid">
                            <span class="bill-totals-label">Subtotal</span>
                            <span id="billSumSubtotal">0.00</span>
                        </div>
                        <div class="bill-totals-grid bill-discount-percent-row">
                            <div class="bill-discount-label-control">
                                <label class="bill-totals-label" for="billDiscountPercentInput">Discount (%)</label>
                                <small class="bill-discount-source-info">
                                    Group: <?php echo number_format($patientGroupDiscountPercent, 2); ?>%
                                    | Rate Card: <?php echo number_format($patientRatecardDiscountPercent, 2); ?>%
                                </small>
                            </div>
                            <input type="number" id="billDiscountPercentInput" class="outline-input bill-discount-percent-input"
                                min="0" max="100" step="0.01"
                                value="<?php echo number_format($billDefaultDiscountPercent, 2, '.', ''); ?>"
                                oninput="recalculateCreateBillTotal()">
                        </div>
                        <div class="bill-totals-grid">
                            <span class="bill-totals-label">Discount Amount</span>
                            <span id="billSumPatientDiscount">0.00</span>
                        </div>
                        <div class="bill-totals-grid bill-final-amount-row">
                            <span class="bill-totals-label">Final Amount</span>
                            <span id="billFinalAmount">0.00</span>
                        </div>
                        <div class="bill-totals-grid d-none" id="billPreviousDueRow">
                            <span class="bill-totals-label">Previous Due</span>
                            <span id="billPreviousDue">0.00</span>
                        </div>
                        <div class="bill-totals-grid d-none" id="billAdvanceRow">
                            <span class="bill-totals-label">Advance</span>
                            <span id="billAdvance">0.00</span>
                        </div>
                        <div class="bill-totals-grid bill-final-amount-row d-none" id="billTotalPayableRow">
                            <span class="bill-totals-label">Total Payable</span>
                            <span id="billTotalPayable">0.00</span>
                        </div>
                    </div>

                </div>
            </div>

            <div id="billPaymentFieldsRows" class="bill-payment-section-rows">
                <div class="bill-modal-left-lbl">Doctor</div>
                <div class="bill-payment-doctor-name" id="billPaymentDoctorName">-</div>
                <input type="hidden" id="billPaymentDoctorSelect" value="">

                <div class="bill-modal-left-lbl">Payment</div>
                <div>
                    <div class="bill-payment-amount-wrap">
                        <input type="number" step="0.01" min="0" id="billPaymentAmountInput" class="outline-input" placeholder="Amount*">
                    </div>
                    <div class="bill-payment-modes-box">
                        <span class="outline-floating-label">Payment Mode</span>
                        <?php foreach (['Bank', 'Cash', 'Wallet'] as $pmOpt): ?>
                            <label class="bill-payment-mode-radio">
                                <input type="radio" name="bill_payment_mode" value="<?php echo htmlspecialchars($pmOpt); ?>" <?php echo $pmOpt === 'Cash' ? 'checked' : ''; ?> onchange="onBillPaymentModeChange()">
                                <span><?php echo htmlspecialchars($pmOpt); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="bill-payment-sub-row">
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label" id="billPaymentSubAccountLabel">Cash<span class="required-star">*</span></span>
                            <select id="billPaymentSubAccountSelect" class="outline-select no-search-select"></select>
                        </div>
                        <div class="outline-field-wrap mb-0">
                            <input type="text" id="billPaymentAdditionalInfo" class="outline-input" placeholder="Additional Info">
                        </div>
                    </div>
                </div>

                <div class="bill-modal-left-lbl">Notes</div>
                <div class="outline-field-wrap mb-0">
                    <textarea id="billPaymentNotes" class="outline-textarea bill-notes-textarea" placeholder="Note"></textarea>
                </div>
            </div>

            <div class="bill-modal-actions">
                <button type="button" class="btn-form-cancel" onclick="closeCreateBillModal()">CANCEL</button>
                <button type="submit" class="btn-form-save" id="btnSaveBillInvoice">SAVE</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: BILLS / RECEIPTS LEDGER ================= -->
<div id="billsReceiptsModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog bills-ledger-modal-dialog">
        <div class="bills-ledger-header">
            <button type="button" class="bills-ledger-back-btn" onclick="closeBillsReceiptsModal()" title="Back">
                <i class="fa-solid fa-arrow-left"></i>
            </button>
            <span class="bills-ledger-title">Bills/Receipts</span>
            <button type="button" class="pkg-sitting-close-btn" onclick="closeBillsReceiptsModal()" title="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="bills-ledger-filter-bar">
            <label class="bills-filter-radio">
                <input type="radio" name="bills_filter_mode" id="billsFilterAllRadio" value="all" checked onchange="onBillsFilterModeChange()">
                <span>All</span>
            </label>
            <label class="bills-filter-radio">
                <input type="radio" name="bills_filter_mode" id="billsFilterRangeRadio" value="range" onchange="onBillsFilterModeChange()">
                <span>Date Range</span>
            </label>
            <div id="billsRangeInputs" class="bills-range-inputs d-none">
                <input type="date" id="billsFromDate" class="outline-input bills-range-date">
                <input type="date" id="billsToDate" class="outline-input bills-range-date">
            </div>
            <button type="button" class="bills-filter-reset-btn" onclick="resetBillsLedgerFilter()">Reset</button>
            <button type="button" class="bills-filter-view-btn" onclick="applyBillsLedgerFilter()">View</button>
        </div>

        <div class="bills-ledger-table-wrap">
            <table class="bills-ledger-table">
                <thead>
                    <tr>
                        <th style="width: 36px;">
                            <input type="checkbox" class="form-check-input bills-ledger-chk" id="billsLedgerSelectAll" checked onchange="toggleAllBillsLedgerRows(this)" title="Select All">
                        </th>
                        <th style="width: 115px;">Date</th>
                        <th style="width: 165px;">Voucher</th>
                        <th>Particulars</th>
                        <th class="text-end" style="width: 115px;">Total</th>
                        <th class="text-end" style="width: 115px;">Paid Amount</th>
                        <th class="text-end" style="width: 125px;">Pending Amount</th>
                    </tr>
                </thead>
                <tbody id="billsLedgerTbody"></tbody>
                <tfoot>
                    <tr>
                        <td colspan="4" class="text-center">Total</td>
                        <td class="text-end" id="billsTotalAmount">INR 0.00</td>
                        <td class="text-end" id="billsTotalPaid">INR 0.00</td>
                        <td class="text-end" id="billsTotalPending">INR 0.00</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="bills-ledger-footer-actions">
            <button type="button" class="bills-filter-reset-btn" onclick="closeBillsReceiptsModal()">Cancel</button>
            <button type="button" class="bills-filter-view-btn" onclick="printBillsReceiptsLedger()">Print</button>
        </div>
    </div>
</div>
<div id="billsLedgerPrintArea" class="d-none"></div>

<!-- ================= MODAL: COLLECT PAYMENT (PAYMENT TAB) ================= -->
<div id="collectPaymentModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog" style="max-width: 460px;">
        <div class="bills-ledger-header">
            <span class="bills-ledger-title">Receive Payment</span>
            <button type="button" class="pkg-sitting-close-btn" onclick="closeCollectPaymentModal()" title="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form id="collectPaymentForm" onsubmit="saveCollectPayment(event)" class="p-3">
            <input type="hidden" id="collectPayInvoiceId">
            <div class="d-flex justify-content-between small mb-3">
                <span class="fw-semibold" id="collectPayVoucher"></span>
                <span>Pending: <strong class="text-danger" id="collectPayPendingText">0.00</strong></span>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold text-muted">Amount</label>
                <input type="number" step="0.01" min="0.01" id="collectPayAmount" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold text-muted">Payment Date</label>
                <input type="date" id="collectPayDate" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold text-muted">Payment Mode</label>
                <select id="collectPayMethod" class="form-select">
                    <option value="Cash">Cash</option>
                    <option value="Bank">Bank</option>
                    <option value="Wallet">Wallet</option>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label small fw-semibold text-muted">Notes</label>
                <textarea id="collectPayNotes" class="form-control" rows="2"></textarea>
            </div>
            <div class="bills-ledger-footer-actions">
                <button type="button" class="bills-filter-reset-btn" onclick="closeCollectPaymentModal()">Cancel</button>
                <button type="submit" class="bills-filter-view-btn" id="btnSaveCollectPayment">Pay</button>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: PATIENT LEDGER ================= -->
<div id="patientLedgerModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog patient-ledger-modal-dialog">
        <div class="ledger-modal-header">
            <span class="ledger-modal-title">Ledger</span>
            <button type="button" class="pkg-sitting-close-btn" onclick="closePatientLedgerModal()" title="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="ledger-filter-row">
            <div class="ledger-filter-left">
                <span class="ledger-from-to-lbl">From</span>
                <input type="date" id="ledgerFromDate" class="outline-input ledger-date-input" value="">
                <span class="ledger-from-to-lbl">to</span>
                <input type="date" id="ledgerToDate" class="outline-input ledger-date-input" value="">

                <div class="outline-field-wrap ledger-select-wrap mb-0">
                    <span class="outline-floating-label">Date</span>
                    <select id="ledgerDatePresetSelect" class="outline-select no-search-select" onchange="onLedgerDatePresetChange()">
                        <option value="all" selected>All</option>
                        <option value="today">Today</option>
                        <option value="yesterday">Yesterday</option>
                        <option value="this_week">This Week</option>
                        <option value="this_month">This Month</option>
                        <option value="last_month">Last Month</option>
                    </select>
                </div>

                <div class="outline-field-wrap ledger-type-wrap mb-0">
                    <span class="outline-floating-label">Type</span>
                    <select id="ledgerTypeSelect" class="outline-select no-search-select" onchange="renderPatientLedgerTable()">
                        <option value="All" selected>All</option>
                        <option value="Invoice">Invoice</option>
                        <option value="Receipt">Receipt</option>
                        <option value="Refund">Refund</option>
                    </select>
                </div>

                <button type="button" class="bills-filter-view-btn" onclick="renderPatientLedgerTable()">View</button>
                <button type="button" class="bills-filter-reset-btn" onclick="resetPatientLedgerFilters()">Reset</button>
            </div>
        </div>

        <div class="ledger-table-box ledger-table-print-box">
            <table class="ledger-report-table">
                <thead>
                    <tr>
                        <th>DATE</th>
                        <th>VOUCHER TYPE</th>
                        <th>VOUCHER NO</th>
                        <th>PARTICULAR</th>
                        <th class="text-end">DEBIT AMOUNT</th>
                        <th class="text-end">CREDIT AMOUNT</th>
                    </tr>
                </thead>
                <tbody id="patientLedgerTbody"></tbody>
                <tfoot>
                    <tr class="ledger-total-row">
                        <td colspan="4">Total</td>
                        <td class="text-end" id="ledgerTotalDebit">0.00</td>
                        <td class="text-end" id="ledgerTotalCredit">0.00</td>
                    </tr>
                    <tr class="ledger-closing-row">
                        <td colspan="5">Closing Balance</td>
                        <td class="text-end" id="ledgerClosingBalance">0.00</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<!-- ================= MODAL: EDIT RECEIPT / INVOICE ================= -->
<div id="editReceiptInvoiceModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog docs-upload-modal-dialog">
        <div class="cn-edit-modal-header">
            <span class="cn-edit-modal-title">Edit Receipt</span>
            <button type="button" class="cn-edit-modal-close" onclick="closeEditReceiptInvoiceModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="editReceiptInvoiceForm" onsubmit="saveEditReceiptInvoiceModal(event)">
            <input type="hidden" id="editInvId" value="">
            <div class="p-3 d-flex flex-column gap-3">
                <div class="bill-payment-sub-row mt-0">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Doctor</span>
                        <select id="editInvDoctorSelect" class="outline-select no-search-select">
                            <?php foreach ($allDoctorsList as $docItem): ?>
                                <?php
                                $docPrefix = !empty($docItem['title']) ? trim($docItem['title']) . ' ' : 'Dr. ';
                                $docFullName = preg_replace('/\s+/', ' ', trim($docPrefix . $docItem['first_name'] . ' ' . ($docItem['middle_name'] ?? '') . ' ' . $docItem['surname']));
                                ?>
                                <option value="<?php echo intval($docItem['id']); ?>"><?php echo htmlspecialchars($docFullName); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Date<span class="required-star">*</span></span>
                        <input type="date" id="editInvDateInput" class="outline-input" required>
                    </div>
                </div>

                <div class="outline-field-wrap mb-0">
                    <span class="outline-floating-label">Amount<span class="required-star">*</span></span>
                    <input type="number" step="0.01" min="0" id="editInvPaidAmountInput" class="outline-input" required>
                </div>

                <div class="bill-payment-modes-box">
                    <span class="outline-floating-label">Payment Mode</span>
                    <?php foreach (['Bank', 'Cash', 'Wallet'] as $pmOpt): ?>
                        <label class="bill-payment-mode-radio">
                            <input type="radio" name="edit_inv_payment_mode" value="<?php echo htmlspecialchars($pmOpt); ?>" onchange="onEditInvPaymentModeChange()">
                            <span><?php echo htmlspecialchars($pmOpt); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="bill-payment-sub-row mt-0">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label" id="editInvSubAccountLabel">Cash<span class="required-star">*</span></span>
                        <select id="editInvSubAccountSelect" class="outline-select no-search-select"></select>
                    </div>
                    <div class="outline-field-wrap mb-0">
                        <input type="text" id="editInvAdditionalInfo" class="outline-input" placeholder="Additional Info">
                    </div>
                </div>

                <div class="outline-field-wrap mb-0">
                    <textarea id="editInvNotesInput" class="outline-textarea bill-notes-textarea" placeholder="Particulars / Notes"></textarea>
                </div>

                <div class="bill-modal-actions mt-1">
                    <button type="button" class="btn-form-cancel" onclick="closeEditReceiptInvoiceModal()">CANCEL</button>
                    <button type="submit" class="btn-form-save" id="btnSaveEditReceiptInv">SAVE</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- ================= MODAL: UPDATE PRESCRIPTION ================= -->
<div id="editVisitRxModal" class="custom-modal-backdrop d-none">
    <div class="med-modal-dialog rx-edit-modal-dialog">
        <div class="cn-edit-modal-header">
            <span class="cn-edit-modal-title">Update Prescription</span>
            <button type="button" class="cn-edit-modal-close" onclick="closeEditSavedRxModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="editVisitRxForm" onsubmit="saveEditSavedRxModal(event)">
            <input type="hidden" id="editRxVisitId" value="">
            <input type="hidden" id="editRxEntryIndex" value="-1">

            <div class="rx-edit-modal-body">
                <div class="tp-edit-half-row">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Doctor<span class="required-star">*</span></span>
                        <select id="editRxDoctorSelect" class="outline-select no-search-select" required>
                            <option value="">Select Doctor</option>
                            <?php foreach ($allDoctorsList as $docItem): ?>
                                <?php
                                $docPrefix = !empty($docItem['title']) ? trim($docItem['title']) . ' ' : 'Dr. ';
                                $docFullName = preg_replace('/\s+/', ' ', trim($docPrefix . $docItem['first_name'] . ' ' . ($docItem['middle_name'] ?? '') . ' ' . $docItem['surname']));
                                ?>
                                <option value="<?php echo $docItem['id']; ?>"><?php echo htmlspecialchars($docFullName); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Date<span class="required-star">*</span></span>
                        <div class="visit-date-input-wrap">
                            <i class="fa-regular fa-calendar visit-date-cal-icon" onclick="const el = document.getElementById('editRxDateInput'); if(el && el.showPicker){ el.showPicker(); } else if(el){ el.focus(); }"></i>
                            <input type="date" id="editRxDateInput" class="outline-input visit-date-field" required>
                            <button type="button" class="visit-date-clear-btn" onclick="document.getElementById('editRxDateInput').value=''; document.getElementById('editRxDateInput').focus();" title="Clear Date"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                    </div>
                </div>

                <div class="rx-entry-card" id="editRxCardWrap">
                    <div class="rx-row-top">
                        <span></span>
                        <div class="rx-drug-select-wrap">
                            <div class="outline-field-wrap mb-0">
                                <select id="editRxDrugSelect" class="outline-select rx-drug-select" data-search-placeholder="Search Drug" onchange="onRxDrugChange(this)" required>
                                    <option value="">Select Drug</option>
                                    <?php foreach ($allDrugsList as $drgOpt): ?>
                                        <?php
                                        $drgNm = trim($drgOpt['drug_name'] ?? '');
                                        $drgStr = trim($drgOpt['strength'] ?? '');
                                        $drgLabel = ($drgStr !== '' && stripos($drgNm, $drgStr) === false) ? ($drgNm . ' (' . $drgStr . ')') : $drgNm;
                                        ?>
                                        <option value="<?php echo intval($drgOpt['id']); ?>" data-name="<?php echo htmlspecialchars($drgLabel); ?>">
                                            <?php echo htmlspecialchars($drgLabel); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <input type="radio" name="edit_rx_mode" id="editRxModeSchedule" class="rx-mode-radio rx-mode-schedule" value="schedule" checked onchange="onRxModeChange(this)" title="Dosage Schedule">
                        <input type="text" id="editRxMorningInput" class="outline-input rx-morning-input" placeholder="Morning Qty" oninput="recalcRxRowQty(this)">
                        <input type="text" id="editRxNoonInput" class="outline-input rx-noon-input" placeholder="Noon Qty" oninput="recalcRxRowQty(this)">
                        <input type="text" id="editRxNightInput" class="outline-input rx-night-input" placeholder="Night Qty" oninput="recalcRxRowQty(this)">
                        <input type="number" min="0" step="1" id="editRxDurationInput" class="outline-input rx-duration-input" placeholder="Duration" oninput="recalcRxRowQty(this)">
                        <select id="editRxDurationUnitSelect" class="outline-select no-search-select rx-duration-unit-select" onchange="recalcRxRowQty(this)">
                            <option value="">Select Duration Unit</option>
                            <option value="Days">Days</option>
                            <option value="Weeks">Weeks</option>
                            <option value="Months">Months</option>
                            <option value="Years">Years</option>
                            <option value="Regular">Regular</option>
                        </select>
                        <input type="text" id="editRxTotalQtyInput" class="outline-input rx-total-qty-input" placeholder="Total Qty">
                        <span></span>
                    </div>

                    <div class="rx-row-sos">
                        <label class="rx-sos-label">
                            <input type="radio" name="edit_rx_mode" id="editRxModeSos" class="rx-mode-radio rx-mode-sos" value="sos" onchange="onRxModeChange(this)">
                            <span>SOS</span>
                        </label>
                    </div>

                    <div class="rx-row-bottom">
                        <select id="editRxFoodSelect" class="outline-select no-search-select rx-food-select">
                            <option value="">Select Food</option>
                            <option value="Before Food">Before Food</option>
                            <option value="After Food">After Food</option>
                            <option value="With Food">With Food</option>
                            <option value="None">None</option>
                        </select>
                        <select id="editRxLanguageSelect" class="outline-select no-search-select rx-language-select">
                            <option value="English">English</option>
                            <option value="Hindi">Hindi</option>
                            <option value="Gujarati">Gujarati</option>
                        </select>
                        <input type="text" id="editRxInstructionInput" class="outline-input rx-instruction-input" placeholder="Instruction">
                        <input type="text" id="editRxNotesInput" class="outline-input rx-notes-input" placeholder="Notes">
                    </div>
                </div>
            </div>

            <div class="med-modal-footer justify-content-center">
                <div class="d-flex align-items-center gap-3">
                    <button type="button" class="btn-form-cancel" onclick="closeEditSavedRxModal()">CANCEL</button>
                    <button type="submit" class="btn-form-save" id="btnSaveEditSavedRx">SAVE</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    const APP_BASE_URL = <?php echo json_encode(BASE_URL); ?>;

    // Initial patient medical data for pre-selection
    const patientInitialMedical = {
        history: <?php echo json_encode($patient['medical_history'] ?? ''); ?>,
        dental: <?php echo json_encode($patient['dental_conditions'] ?? ''); ?>,
        current_medications: <?php echo json_encode($patient['current_medications'] ?? ''); ?>,
        allergies: <?php echo json_encode($patient['allergies'] ?? ''); ?>,
        drug_allergies: <?php echo json_encode($patient['drug_allergies'] ?? ''); ?>,
        habits: <?php echo json_encode($patient['habits'] ?? ''); ?>
    };

    function initModalSelections() {
        // 1. Pre-highlight Medical Conditions Pills
        const medVal = patientInitialMedical.history || '';
        const medArr = medVal.split(',').map(s => s.trim().toLowerCase()).filter(Boolean);
        document.querySelectorAll('#med_tab_history .pill-condition-box:first-of-type .condition-pill').forEach(pill => {
            if (medArr.includes(pill.innerText.trim().toLowerCase())) {
                pill.classList.add('active');
            } else {
                pill.classList.remove('active');
            }
        });

        // 2. Pre-populate Dental Conditions Tags
        const dentalVal = patientInitialMedical.dental || '';
        modalSelectedDentalConditions.clear();
        modalTempDentalConditions.clear();
        if (dentalVal) {
            dentalVal.split(',').map(s => s.trim()).filter(Boolean).forEach(d => {
                modalSelectedDentalConditions.add(d);
            });
        }
        renderModalDentalConditionTags();

        // 3. Pre-populate Habits Matrix
        const habitsStr = patientInitialMedical.habits || '';
        if (habitsStr.trim() === 'No Habits') {
            const r = document.querySelector('input[name="modal_habit_general"][value="No Habits"]');
            if (r) {
                r.checked = true;
                toggleModalHabitsMatrix(r);
            }
        } else if (habitsStr.trim() === 'Unknown') {
            const r = document.querySelector('input[name="modal_habit_general"][value="Unknown"]');
            if (r) {
                r.checked = true;
                toggleModalHabitsMatrix(r);
            }
        } else {
            const r = document.querySelector('input[name="modal_habit_general"][value="Have Habits"]');
            if (r) {
                r.checked = true;
                toggleModalHabitsMatrix(r);
            }

            // Parse individual habits format: "aerated drinks: Active (High); alcohol: Inactive"
            const parts = habitsStr.split(';').map(s => s.trim()).filter(Boolean);
            parts.forEach(part => {
                // e.g. "aerated drinks: Active (High)"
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

                    const statusSelect = document.querySelector(`select[name="modal_habit_status_${slug}"]`);
                    const levelGroup = document.getElementById(`modal_habit_levels_${slug}`);
                    const hiddenInput = document.getElementById(`modal_habit_level_${slug}`);

                    if (statusSelect && status) {
                        // Match status option case-insensitively
                        for (let opt of statusSelect.options) {
                            if (opt.value.toLowerCase() === status.toLowerCase()) {
                                statusSelect.value = opt.value;
                                break;
                            }
                        }

                        if (levelGroup && statusSelect.value !== '') {
                            levelGroup.classList.remove('disabled');
                            levelGroup.querySelectorAll('.habit-level-btn').forEach(btn => {
                                if (btn.getAttribute('data-level').toLowerCase() === (level || 'unknown').toLowerCase()) {
                                    btn.classList.add('active');
                                } else {
                                    btn.classList.remove('active');
                                }
                            });
                            if (hiddenInput) {
                                hiddenInput.value = level || 'Unknown';
                            }
                        }
                    }
                }
            });
        }

        // 4. Pre-populate Drug Allergies Tags (Strictly from patient's saved drug_allergies)
        const drugAllgStr = patientInitialMedical.drug_allergies || '';
        modalSelectedDrugs.clear();
        modalTempDrugs.clear();

        if (drugAllgStr) {
            const savedDrugParts = drugAllgStr.split(',').map(s => s.trim().toLowerCase()).filter(Boolean);
            if (typeof modalAvailableDrugs !== 'undefined') {
                modalAvailableDrugs.forEach(drug => {
                    if (savedDrugParts.includes(drug.name.toLowerCase())) {
                        modalSelectedDrugs.add(drug.name);
                    }
                });
            }
        }
        renderModalDrugTags();

        // 5. Pre-populate Current Medications Tags
        const medStr = patientInitialMedical.current_medications || '';
        modalSelectedMedications.clear();
        modalTempMedications.clear();

        if (medStr) {
            medStr.split(',').map(s => s.trim()).filter(Boolean).forEach(m => {
                // If exists in modalAvailableMedications, use exact name from master
                const matched = modalAvailableMedications.find(avail => avail.name.toLowerCase() === m.toLowerCase());
                const finalName = matched ? matched.name : m;
                modalSelectedMedications.add(finalName);
            });
        }
        renderModalMedicationTags();
    }

    function openMedicalModal() {
        document.getElementById('medicalInfoModal').classList.remove('d-none');
        initModalSelections();
        renderInitialAllergies();
        switchMedModalTab('history');
    }

    function closeMedicalModal() {
        document.getElementById('medicalInfoModal').classList.add('d-none');
    }

    function switchMedModalTab(tabKey) {
        document.querySelectorAll('.med-modal-tab-item').forEach(el => el.classList.remove('active'));
        if (window.event && window.event.currentTarget) {
            window.event.currentTarget.classList.add('active');
        }

        ['history', 'habits', 'allergies'].forEach(key => {
            const el = document.getElementById('med_tab_' + key);
            if (el) el.classList.add('d-none');
        });

        const target = document.getElementById('med_tab_' + tabKey);
        if (target) target.classList.remove('d-none');
    }

    function toggleModalCondition(pill, inputId) {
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

    function handleMedicalConditionsInputChange(inputEl, boxId = 'modal_medical_pill_box', isModal = true) {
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
                    if (isModal) {
                        toggleModalCondition(this, inputEl.id);
                    } else {
                        toggleCondition(this, inputEl.id);
                    }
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

    function toggleModalHabitsMatrix(radio) {
        const container = document.getElementById('modal_habits_matrix_container');
        if (container) {
            if (radio.value === 'Have Habits') {
                container.classList.remove('d-none');
            } else {
                container.classList.add('d-none');
            }
        }
    }

    function handleModalHabitStatusChange(selectEl, slug) {
        const levelGroup = document.getElementById('modal_habit_levels_' + slug);
        const hiddenInput = document.getElementById('modal_habit_level_' + slug);
        if (!levelGroup) return;

        if (selectEl.value !== '') {
            levelGroup.classList.remove('disabled');
            const currentActiveBtn = levelGroup.querySelector('.habit-level-btn.active');
            if (!currentActiveBtn) {
                const unknownBtn = levelGroup.querySelector('.habit-level-btn[data-level="Unknown"]');
                if (unknownBtn) unknownBtn.classList.add('active');
                if (hiddenInput) hiddenInput.value = 'Unknown';
            }
        } else {
            levelGroup.classList.add('disabled');
            levelGroup.querySelectorAll('.habit-level-btn').forEach(b => b.classList.remove('active'));
            if (hiddenInput) hiddenInput.value = '';
        }
    }

    function selectModalHabitLevel(btn, slug, level) {
        if (btn.parentElement && btn.parentElement.classList.contains('disabled')) return;
        const parent = btn.parentElement;
        parent.querySelectorAll('.habit-level-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        const hiddenInput = document.getElementById('modal_habit_level_' + slug);
        if (hiddenInput) hiddenInput.value = level;
    }

    // Modal Drug Multi-Select
    const modalAvailableDrugs = <?php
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
    const modalSelectedDrugs = new Set();
    let modalTempDrugs = new Set();

    function toggleModalDrugDropdown(e) {
        if (e) e.stopPropagation();
        const panel = document.getElementById('modalDrugDropdownPanel');
        if (!panel) return;
        panel.classList.toggle('d-none');
        if (!panel.classList.contains('d-none')) {
            modalTempDrugs = new Set(modalSelectedDrugs);
            renderModalDrugList('');
            setTimeout(() => {
                const s = document.getElementById('modalDrugSearchInput');
                if (s) s.focus();
            }, 50);
        }
    }

    function closeModalDrugDropdown() {
        const panel = document.getElementById('modalDrugDropdownPanel');
        if (panel) panel.classList.add('d-none');
        modalTempDrugs = new Set(modalSelectedDrugs);
    }

    function applyModalDrugSelection() {
        modalSelectedDrugs.clear();
        modalTempDrugs.forEach(n => modalSelectedDrugs.add(n));
        renderModalDrugTags();
        closeModalDrugDropdown();
    }

    function filterModalDrugs(keyword) {
        renderModalDrugList(keyword);
    }

    function toggleModalDrugSelection(e, name) {
        if (e) e.stopPropagation();
        if (modalTempDrugs.has(name)) {
            modalTempDrugs.delete(name);
        } else {
            modalTempDrugs.add(name);
        }
        renderModalDrugList(document.getElementById('modalDrugSearchInput') ? document.getElementById('modalDrugSearchInput').value : '');
    }

    function removeModalDrugTag(e, name) {
        if (e) e.stopPropagation();
        modalSelectedDrugs.delete(name);
        modalTempDrugs.delete(name);
        renderModalDrugTags();
    }

    function renderModalDrugTags() {
        const box = document.getElementById('modalDrugTagsList');
        const input = document.getElementById('modal_drug_allergies_input');
        if (!box) return;
        box.innerHTML = '';

        if (modalSelectedDrugs.size === 0) {
            box.innerHTML = '<span class="text-muted font-size-85">Click to select drugs...</span>';
            if (input) input.value = '';
            return;
        }

        const arr = Array.from(modalSelectedDrugs);
        if (input) input.value = arr.join(', ');

        arr.forEach(name => {
            const span = document.createElement('span');
            span.className = 'attach-tag-item';
            span.innerHTML = `<span>${escapeHtml(name)}</span><i class="fa-solid fa-xmark attach-tag-close"></i>`;
            span.querySelector('.attach-tag-close').onclick = (e) => removeModalDrugTag(e, name);
            box.appendChild(span);
        });
    }

    function renderModalDrugList(keyword = '') {
        const list = document.getElementById('modalDrugList');
        if (!list) return;
        list.innerHTML = '';
        const search = (keyword || '').toLowerCase().trim();

        const filtered = modalAvailableDrugs.filter(d => d.name.toLowerCase().includes(search));

        filtered.forEach(d => {
            const isSelected = modalTempDrugs.has(d.name);
            const li = document.createElement('li');
            li.className = 'attach-treatment-item' + (isSelected ? ' selected' : '');
            li.onclick = (e) => toggleModalDrugSelection(e, d.name);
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
            const exactExists = modalAvailableDrugs.some(d => d.name.toLowerCase() === search);
            if (!exactExists) {
                const addLi = document.createElement('li');
                addLi.className = 'attach-treatment-item text-primary';
                addLi.onclick = (e) => addNewModalDrugFromSearch(e, keyword.trim());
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

    function addNewModalDrugFromSearch(e, newName) {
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
                    if (!modalAvailableDrugs.some(d => d.name.toLowerCase() === newName.toLowerCase())) {
                        modalAvailableDrugs.push({
                            id: Date.now(),
                            name: newName
                        });
                    }
                    modalTempDrugs.add(newName);
                    modalSelectedDrugs.add(newName);
                    renderModalDrugTags();
                    const sInput = document.getElementById('modalDrugSearchInput');
                    if (sInput) sInput.value = '';
                    renderModalDrugList('');
                } else {
                    if (!modalAvailableDrugs.some(d => d.name.toLowerCase() === newName.toLowerCase())) {
                        modalAvailableDrugs.push({
                            id: Date.now(),
                            name: newName
                        });
                    }
                    modalTempDrugs.add(newName);
                    modalSelectedDrugs.add(newName);
                    renderModalDrugTags();
                    const sInput = document.getElementById('modalDrugSearchInput');
                    if (sInput) sInput.value = '';
                    renderModalDrugList('');
                }
            })
            .catch(err => {
                console.error('Error adding drug:', err);
                if (!modalAvailableDrugs.some(d => d.name.toLowerCase() === newName.toLowerCase())) {
                    modalAvailableDrugs.push({
                        id: Date.now(),
                        name: newName
                    });
                }
                modalTempDrugs.add(newName);
                modalSelectedDrugs.add(newName);
                renderModalDrugTags();
                renderModalDrugList('');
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

    // Detailed Structured Allergies Management
    const allAllergenMasters = <?php echo json_encode($allAllergenMasters); ?>;
    const existingPatientAllergies = <?php echo json_encode($existingPatientAllergies); ?>;
    let allergyRowCounter = 0;

    // ==========================================
    // Multi-Select Modal Dental Conditions with Search & Quick-Add
    // ==========================================
    const modalAvailableDentalConditions = <?php
                                            $dcArr = [];
                                            foreach ($allDentalConditions as $dc) {
                                                $dcArr[] = ['id' => $dc['id'], 'name' => $dc['name']];
                                            }
                                            echo json_encode($dcArr);
                                            ?>;
    const modalSelectedDentalConditions = new Set();
    let modalTempDentalConditions = new Set();

    function toggleModalDentalConditionDropdown(e) {
        if (e) e.stopPropagation();
        const panel = document.getElementById('modalDentalConditionsDropdownPanel');
        if (!panel) return;

        if (panel.classList.contains('d-none')) {
            openModalDentalConditionDropdown();
        } else {
            closeModalDentalConditionDropdown();
        }
    }

    function openModalDentalConditionDropdown() {
        const panel = document.getElementById('modalDentalConditionsDropdownPanel');
        if (!panel) return;
        modalTempDentalConditions = new Set(modalSelectedDentalConditions);
        panel.classList.remove('d-none');
        renderModalDentalConditionList(document.getElementById('modalDentalConditionSearchInput') ? document.getElementById('modalDentalConditionSearchInput').value : '');
        setTimeout(() => {
            const sInput = document.getElementById('modalDentalConditionSearchInput');
            if (sInput) sInput.focus();
        }, 50);
    }

    function closeModalDentalConditionDropdown() {
        const panel = document.getElementById('modalDentalConditionsDropdownPanel');
        if (panel) panel.classList.add('d-none');
        modalTempDentalConditions = new Set(modalSelectedDentalConditions);
    }

    function applyModalDentalConditionSelection() {
        modalSelectedDentalConditions.clear();
        modalTempDentalConditions.forEach(name => modalSelectedDentalConditions.add(name));
        renderModalDentalConditionTags();
        closeModalDentalConditionDropdown();
    }

    function filterModalDentalConditions(keyword) {
        renderModalDentalConditionList(keyword);
    }

    function toggleModalDentalConditionSelection(e, name) {
        if (e) e.stopPropagation();
        if (modalTempDentalConditions.has(name)) {
            modalTempDentalConditions.delete(name);
        } else {
            modalTempDentalConditions.add(name);
        }
        renderModalDentalConditionList(document.getElementById('modalDentalConditionSearchInput') ? document.getElementById('modalDentalConditionSearchInput').value : '');
    }

    function removeModalDentalConditionTag(e, name) {
        if (e) e.stopPropagation();
        modalSelectedDentalConditions.delete(name);
        modalTempDentalConditions.delete(name);
        renderModalDentalConditionTags();
        renderModalDentalConditionList(document.getElementById('modalDentalConditionSearchInput') ? document.getElementById('modalDentalConditionSearchInput').value : '');
    }

    function renderModalDentalConditionTags() {
        const tagsContainer = document.getElementById('modalDentalConditionsTagsList');
        const hiddenInput = document.getElementById('modal_dental_conditions_input');
        if (!tagsContainer) return;
        tagsContainer.innerHTML = '';

        if (modalSelectedDentalConditions.size === 0) {
            tagsContainer.innerHTML = '<span class="text-muted font-size-85">Select Dental Conditions</span>';
            if (hiddenInput) hiddenInput.value = '';
            return;
        }

        const namesList = Array.from(modalSelectedDentalConditions);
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
            tag.querySelector('.attach-tag-close').onclick = (e) => removeModalDentalConditionTag(e, name);
            tagsContainer.appendChild(tag);
        });
    }

    function renderModalDentalConditionList(keyword = '') {
        const list = document.getElementById('modalDentalConditionList');
        if (!list) return;
        list.innerHTML = '';
        const search = (keyword || '').toLowerCase().trim();

        const filtered = modalAvailableDentalConditions.filter(d => d.name.toLowerCase().includes(search));

        filtered.forEach(d => {
            const isSelected = modalTempDentalConditions.has(d.name);
            const li = document.createElement('li');
            li.className = 'attach-treatment-item' + (isSelected ? ' selected' : '');
            li.onclick = (e) => toggleModalDentalConditionSelection(e, d.name);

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
            const exactExists = modalAvailableDentalConditions.some(d => d.name.toLowerCase() === search);
            if (!exactExists) {
                const addLi = document.createElement('li');
                addLi.className = 'attach-treatment-item text-primary';
                addLi.onclick = (e) => addNewModalDentalConditionFromSearch(e, keyword.trim());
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

    function addNewModalDentalConditionFromSearch(e, newName) {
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
                    if (!modalAvailableDentalConditions.some(d => d.name.toLowerCase() === newName.toLowerCase())) {
                        modalAvailableDentalConditions.push({
                            id: Date.now(),
                            name: newName
                        });
                    }
                    modalTempDentalConditions.add(newName);
                    modalSelectedDentalConditions.add(newName);
                    renderModalDentalConditionTags();
                    const sInput = document.getElementById('modalDentalConditionSearchInput');
                    if (sInput) sInput.value = '';
                    renderModalDentalConditionList('');
                } else {
                    alert(data.message || 'Error adding dental condition.');
                }
            })
            .catch(err => {
                console.error('Error adding dental condition:', err);
                modalTempDentalConditions.add(newName);
                modalSelectedDentalConditions.add(newName);
                renderModalDentalConditionTags();
                renderModalDentalConditionList('');
            });
    }

    // ==========================================
    // Multi-Select Modal Medications with Search & Quick-Add
    // ==========================================
    const modalAvailableMedications = <?php
                                        $medArr = [];
                                        foreach ($allMedicationsList as $m) {
                                            $medArr[] = ['id' => $m['id'], 'name' => $m['name']];
                                        }
                                        echo json_encode($medArr);
                                        ?>;
    const modalSelectedMedications = new Set();
    let modalTempMedications = new Set();

    function toggleModalMedicationDropdown(e) {
        if (e) e.stopPropagation();
        const panel = document.getElementById('modalMedicationDropdownPanel');
        if (!panel) return;

        if (panel.classList.contains('d-none')) {
            openModalMedicationDropdown();
        } else {
            closeModalMedicationDropdown();
        }
    }

    function openModalMedicationDropdown() {
        const panel = document.getElementById('modalMedicationDropdownPanel');
        if (!panel) return;
        modalTempMedications = new Set(modalSelectedMedications);
        panel.classList.remove('d-none');
        renderModalMedicationList(document.getElementById('modalMedicationSearchInput') ? document.getElementById('modalMedicationSearchInput').value : '');
        setTimeout(() => {
            const sInput = document.getElementById('modalMedicationSearchInput');
            if (sInput) sInput.focus();
        }, 50);
    }

    function closeModalMedicationDropdown() {
        const panel = document.getElementById('modalMedicationDropdownPanel');
        if (panel) panel.classList.add('d-none');
        modalTempMedications = new Set(modalSelectedMedications);
    }

    function applyModalMedicationSelection() {
        modalSelectedMedications.clear();
        modalTempMedications.forEach(name => modalSelectedMedications.add(name));
        renderModalMedicationTags();
        closeModalMedicationDropdown();
    }

    function filterModalMedications(keyword) {
        renderModalMedicationList(keyword);
    }

    function toggleModalMedicationSelection(e, name) {
        if (e) e.stopPropagation();
        // Check if name or case-insensitive variant exists
        let existingMatch = null;
        for (let item of modalTempMedications) {
            if (item.toLowerCase() === name.toLowerCase()) {
                existingMatch = item;
                break;
            }
        }

        if (existingMatch) {
            modalTempMedications.delete(existingMatch);
        } else {
            modalTempMedications.add(name);
        }
        renderModalMedicationList(document.getElementById('modalMedicationSearchInput') ? document.getElementById('modalMedicationSearchInput').value : '');
    }

    function removeModalMedicationTag(e, name) {
        if (e) e.stopPropagation();
        for (let item of modalSelectedMedications) {
            if (item.toLowerCase() === name.toLowerCase()) {
                modalSelectedMedications.delete(item);
                break;
            }
        }
        for (let item of modalTempMedications) {
            if (item.toLowerCase() === name.toLowerCase()) {
                modalTempMedications.delete(item);
                break;
            }
        }
        renderModalMedicationTags();
        renderModalMedicationList(document.getElementById('modalMedicationSearchInput') ? document.getElementById('modalMedicationSearchInput').value : '');
    }

    function renderModalMedicationTags() {
        const tagsContainer = document.getElementById('modalMedicationTagsList');
        const hiddenInput = document.getElementById('modal_current_medications_input');
        if (!tagsContainer) return;
        tagsContainer.innerHTML = '';

        if (modalSelectedMedications.size === 0) {
            tagsContainer.innerHTML = '<span class="text-muted font-size-85">Select Current Medications</span>';
            if (hiddenInput) hiddenInput.value = '';
            return;
        }

        const namesList = Array.from(modalSelectedMedications);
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
            tag.querySelector('.attach-tag-close').onclick = (e) => removeModalMedicationTag(e, name);
            tagsContainer.appendChild(tag);
        });
    }

    function renderModalMedicationList(keyword = '') {
        const list = document.getElementById('modalMedicationList');
        if (!list) return;
        list.innerHTML = '';
        const search = (keyword || '').toLowerCase().trim();

        const filtered = modalAvailableMedications.filter(m => m.name.toLowerCase().includes(search));

        filtered.forEach(m => {
            let isSelected = false;
            for (let item of modalTempMedications) {
                if (item.toLowerCase() === m.name.toLowerCase()) {
                    isSelected = true;
                    break;
                }
            }
            const li = document.createElement('li');
            li.className = 'attach-treatment-item' + (isSelected ? ' selected' : '');
            li.onclick = (e) => toggleModalMedicationSelection(e, m.name);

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
            const exactExists = modalAvailableMedications.some(m => m.name.toLowerCase() === search);
            if (!exactExists) {
                const addLi = document.createElement('li');
                addLi.className = 'attach-treatment-item text-primary';
                addLi.onclick = (e) => addNewModalMedicationFromSearch(e, keyword.trim());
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

    function addNewModalMedicationFromSearch(e, newName) {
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
                    if (!modalAvailableMedications.some(m => m.name.toLowerCase() === newName.toLowerCase())) {
                        modalAvailableMedications.push({
                            id: Date.now(),
                            name: newName
                        });
                    }
                    modalTempMedications.add(newName);
                    modalSelectedMedications.add(newName);
                    renderModalMedicationTags();
                    const sInput = document.getElementById('modalMedicationSearchInput');
                    if (sInput) sInput.value = '';
                    renderModalMedicationList('');
                } else {
                    alert(data.message || 'Error adding medication.');
                }
            })
            .catch(err => {
                console.error('Error adding medication:', err);
                modalTempMedications.add(newName);
                modalSelectedMedications.add(newName);
                renderModalMedicationTags();
                renderModalMedicationList('');
            });
    }

    function renderInitialAllergies() {
        const container = document.getElementById('detailedAllergiesContainer');
        if (!container) return;
        container.innerHTML = '';
        if (existingPatientAllergies && existingPatientAllergies.length > 0) {
            existingPatientAllergies.forEach(allergy => {
                addNewAllergyRow(allergy);
            });
        }
    }

    function addNewAllergyRow(data = null) {
        const container = document.getElementById('detailedAllergiesContainer');
        if (!container) return;
        const rowIndex = allergyRowCounter++;

        const sinceVal = data ? (data.since_date || '') : '';
        const typeVal = data ? (data.allergy_type || 'Environmental Allergy') : 'Environmental Allergy';
        const allergenVal = data ? (data.allergen || '') : '';
        const reactionVal = data ? (data.reaction || '') : '';
        const severityVal = data ? (data.severity || '') : '';
        const notesVal = data ? (data.notes || '') : '';

        const card = document.createElement('div');
        card.className = 'allergy-item-card';
        card.id = `allergyRow_${rowIndex}`;

        card.innerHTML = `
            <div class="allergy-fields-row">
                <!-- Since Date -->
                <div class="allergy-field-since">
                    <div class="outline-field-wrap position-relative">
                        <span class="outline-floating-label">Since <span class="text-danger">*</span></span>
                        <input type="date" name="detailed_allergies[${rowIndex}][since_date]" class="outline-input font-size-85" value="${escapeHtml(sinceVal)}" required style="height: 34px;">
                    </div>
                </div>

                <!-- Allergy Type -->
                <div class="allergy-field-type">
                    <div class="outline-field-wrap">
                        <span class="outline-floating-label">Type</span>
                        <select name="detailed_allergies[${rowIndex}][allergy_type]" class="outline-select font-size-85" style="height: 34px;" onchange="updateAllergenOptions(${rowIndex}, this.value)">
                            <option value="Environmental Allergy" ${typeVal === 'Environmental Allergy' ? 'selected' : ''}>Environmental Allergy</option>
                            <option value="Drug Allergy" ${typeVal === 'Drug Allergy' ? 'selected' : ''}>Drug Allergy</option>
                            <option value="Food Allergy" ${typeVal === 'Food Allergy' ? 'selected' : ''}>Food Allergy</option>
                            <option value="Dental Material" ${typeVal === 'Dental Material' ? 'selected' : ''}>Dental Material</option>
                            <option value="Other" ${typeVal === 'Other' ? 'selected' : ''}>Other</option>
                        </select>
                    </div>
                </div>

                <!-- Allergen with Search Dropdown -->
                <div class="allergy-field-allergen">
                    <div class="outline-field-wrap position-relative">
                        <span class="outline-floating-label">Allergen <span class="text-danger">*</span></span>
                        <input type="text" name="detailed_allergies[${rowIndex}][allergen]" id="allergenInput_${rowIndex}" class="outline-input font-size-85" value="${escapeHtml(allergenVal)}" required placeholder="Select or type..." autocomplete="off" style="height: 34px;" onfocus="openAllergenDropdown(${rowIndex})" oninput="filterAllergenDropdown(${rowIndex}, this.value)">
                        <div class="allergen-search-dropdown d-none" id="allergenDropdown_${rowIndex}">
                            <div class="allergen-search-box">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" class="allergen-search-input" placeholder="Search Allergen..." oninput="filterAllergenDropdown(${rowIndex}, this.value)">
                            </div>
                            <ul class="allergen-options-list" id="allergenOptionsList_${rowIndex}"></ul>
                        </div>
                    </div>
                </div>

                <!-- Reaction -->
                <div class="allergy-field-reaction">
                    <div class="outline-field-wrap">
                        <span class="outline-floating-label">Reaction</span>
                        <select name="detailed_allergies[${rowIndex}][reaction]" class="outline-select font-size-85" style="height: 34px;">
                            <option value="">Select</option>
                            <option value="Rash" ${reactionVal === 'Rash' ? 'selected' : ''}>Rash</option>
                            <option value="Swelling" ${reactionVal === 'Swelling' ? 'selected' : ''}>Swelling</option>
                            <option value="Itching" ${reactionVal === 'Itching' ? 'selected' : ''}>Itching</option>
                            <option value="Breathing Difficulty" ${reactionVal === 'Breathing Difficulty' ? 'selected' : ''}>Breathing</option>
                            <option value="Anaphylaxis" ${reactionVal === 'Anaphylaxis' ? 'selected' : ''}>Anaphylaxis</option>
                            <option value="Other" ${reactionVal === 'Other' ? 'selected' : ''}>Other</option>
                        </select>
                    </div>
                </div>

                <!-- Severity -->
                <div class="allergy-field-severity">
                    <div class="outline-field-wrap">
                        <span class="outline-floating-label">Severity</span>
                        <select name="detailed_allergies[${rowIndex}][severity]" class="outline-select font-size-85" style="height: 34px;">
                            <option value="">Select</option>
                            <option value="Mild" ${severityVal === 'Mild' ? 'selected' : ''}>Mild</option>
                            <option value="Moderate" ${severityVal === 'Moderate' ? 'selected' : ''}>Moderate</option>
                            <option value="Severe" ${severityVal === 'Severe' ? 'selected' : ''}>Severe</option>
                        </select>
                    </div>
                </div>

                <!-- Delete Trash Button -->
                <div class="allergy-field-delete" onclick="deleteAllergyRow(${rowIndex})" title="Remove Allergy">
                    <i class="fa-regular fa-trash-can"></i>
                </div>
            </div>

            <!-- Notes line below -->
            <div class="mt-2">
                <input type="text" name="detailed_allergies[${rowIndex}][notes]" class="outline-input font-size-85 py-1" value="${escapeHtml(notesVal)}" placeholder="Notes">
            </div>
        `;

        container.appendChild(card);
        populateAllergenOptions(rowIndex, typeVal);
    }

    function deleteAllergyRow(rowIndex) {
        const card = document.getElementById(`allergyRow_${rowIndex}`);
        if (card) card.remove();
    }

    function populateAllergenOptions(rowIndex, currentType) {
        const list = document.getElementById(`allergenOptionsList_${rowIndex}`);
        if (!list) return;
        list.innerHTML = '';

        const filtered = allAllergenMasters.filter(m => !currentType || m.allergy_type.toLowerCase() === currentType.toLowerCase() || currentType === 'Other');
        const displayList = filtered.length > 0 ? filtered : allAllergenMasters;

        displayList.forEach(item => {
            const li = document.createElement('li');
            li.className = 'allergen-option-item';
            li.textContent = item.allergen_name;
            li.onclick = () => selectAllergenOption(rowIndex, item.allergen_name);
            list.appendChild(li);
        });
    }

    function openAllergenDropdown(rowIndex) {
        closeAllAllergenDropdowns();
        const drop = document.getElementById(`allergenDropdown_${rowIndex}`);
        if (drop) drop.classList.remove('d-none');
    }

    function closeAllAllergenDropdowns() {
        document.querySelectorAll('.allergen-search-dropdown').forEach(d => d.classList.add('d-none'));
    }

    function selectAllergenOption(rowIndex, name) {
        const input = document.getElementById(`allergenInput_${rowIndex}`);
        if (input) input.value = name;
        closeAllAllergenDropdowns();
    }

    function filterAllergenDropdown(rowIndex, keyword) {
        const list = document.getElementById(`allergenOptionsList_${rowIndex}`);
        if (!list) return;
        const search = (keyword || '').toLowerCase().trim();
        const items = list.querySelectorAll('.allergen-option-item');
        items.forEach(it => {
            if (it.textContent.toLowerCase().includes(search)) {
                it.classList.remove('d-none');
            } else {
                it.classList.add('d-none');
            }
        });
    }

    function updateAllergenOptions(rowIndex, typeValue) {
        populateAllergenOptions(rowIndex, typeValue);
    }

    // Close allergen dropdowns on click outside
    document.addEventListener('click', function(e) {
        if (!e.target.closest('.allergy-field-allergen')) {
            closeAllAllergenDropdowns();
        }

        const drugPanel = document.getElementById('modalDrugDropdownPanel');
        const drugBox = document.getElementById('modalDrugTagsBox');
        if (drugPanel && !drugPanel.classList.contains('d-none')) {
            if (!drugPanel.contains(e.target) && !drugBox.contains(e.target)) {
                closeModalDrugDropdown();
            }
        }

        const dentalPanel = document.getElementById('modalDentalConditionsDropdownPanel');
        const dentalBox = document.getElementById('modalDentalConditionsTagsBox');
        if (dentalPanel && !dentalPanel.classList.contains('d-none')) {
            if (!dentalPanel.contains(e.target) && !dentalBox.contains(e.target)) {
                closeModalDentalConditionDropdown();
            }
        }

        const medPanel = document.getElementById('modalMedicationDropdownPanel');
        const medBox = document.getElementById('modalMedicationTagsBox');
        if (medPanel && !medPanel.classList.contains('d-none')) {
            if (!medPanel.contains(e.target) && !medBox.contains(e.target)) {
                closeModalMedicationDropdown();
            }
        }
    });

    // Save Modal via AJAX
    function saveMedicalInfoModal(e) {
        e.preventDefault();
        const btn = document.getElementById('btnSaveMedModal');
        const orig = btn.innerText;
        btn.innerText = 'SAVING...';
        btn.disabled = true;

        const formData = new FormData(document.getElementById('medicalInfoModalForm'));

        // Check which General Habits radio is chosen
        const habitRadio = document.querySelector('input[name="modal_habit_general"]:checked');
        const habitType = habitRadio ? habitRadio.value : 'Unknown';

        let finalHabitsVal = habitType;
        if (habitType === 'Have Habits') {
            let habitsArr = [];
            document.querySelectorAll('[name^="modal_habit_status_"]').forEach(sel => {
                const val = sel.value;
                const slug = sel.name.replace('modal_habit_status_', '');
                const lvlInput = document.getElementById('modal_habit_level_' + slug);
                const lvl = lvlInput ? lvlInput.value : '';
                if (val) {
                    habitsArr.push(slug.replace(/_/g, ' ') + ': ' + val + (lvl ? ' (' + lvl + ')' : ''));
                }
            });
            finalHabitsVal = habitsArr.length > 0 ? habitsArr.join('; ') : 'No Habits';
        }
        formData.set('habits', finalHabitsVal);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                btn.innerText = orig;
                btn.disabled = false;
                if (data.status === 'success') {
                    closeMedicalModal();
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 600);
                } else {
                    showToast(data.message || 'Failed to update!', 'error');
                }
            })
            .catch(err => {
                btn.innerText = orig;
                btn.disabled = false;
                showToast('Server error while saving medical info.', 'error');
            });
    }

    function openContactModal() {
        document.getElementById('contactInfoModal').classList.remove('d-none');
    }

    function closeContactModal() {
        document.getElementById('contactInfoModal').classList.add('d-none');
    }

    function saveContactInfoModal(e) {
        e.preventDefault();
        const btn = document.getElementById('btnSaveContactModal');
        const orig = btn.innerText;
        btn.innerText = 'SAVING...';
        btn.disabled = true;

        const formData = new FormData(document.getElementById('contactInfoModalForm'));

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                btn.innerText = orig;
                btn.disabled = false;
                if (data.status === 'success') {
                    closeContactModal();
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 600);
                } else {
                    showToast(data.message || 'Failed to update contact info!', 'error');
                }
            })
            .catch(err => {
                btn.innerText = orig;
                btn.disabled = false;
                showToast('Server error while saving contact info.', 'error');
            });
    }

    function switchEmrTab(tabName) {
        // Update nav tab active state
        document.querySelectorAll('.emr-nav-item').forEach(el => el.classList.remove('active'));
        if (window.event && window.event.currentTarget) {
            window.event.currentTarget.classList.add('active');
        }

        // Hide all tabs
        ['visits', 'docs', 'membership', 'charting', 'payment'].forEach(name => {
            const el = document.getElementById('tab_' + name);
            if (el) el.classList.add('d-none');
        });

        // Show target tab
        const activeTab = document.getElementById('tab_' + tabName);
        if (activeTab) {
            activeTab.classList.remove('d-none');
        }
        try {
            sessionStorage.setItem('emrActiveTab_<?php echo $id; ?>', tabName);
        } catch (e) {}
    }

    document.addEventListener('DOMContentLoaded', function() {
        let savedEmrTab = new URLSearchParams(window.location.search).get('tab');
        if (!savedEmrTab) {
            try {
                savedEmrTab = sessionStorage.getItem('emrActiveTab_<?php echo $id; ?>');
            } catch (e) {}
        }
        if (savedEmrTab && savedEmrTab !== 'visits') {
            const navEl = Array.from(document.querySelectorAll('.emr-nav-item')).find(el => (el.getAttribute('onclick') || '').indexOf("'" + savedEmrTab + "'") !== -1);
            if (navEl) navEl.click();
        }
    });

    // =====================================================
    // PATIENT VISIT TAB FORM LOGIC
    // =====================================================
    const visitTreatmentsMaster = <?php echo json_encode($allTreatmentsList); ?>;
    const visitPackageItemsMaster = <?php echo json_encode($packageItemsMap); ?>;
    const clinicTaxPercent = <?php echo json_encode($clinicTaxPercent); ?>;
    const visitDrugsMaster = <?php echo json_encode($allDrugsList); ?>;
    const visitClinicalNotesMaster = <?php
                                        $combinedCnMaster = [];
                                        foreach ($allChiefComplaintsList as $r) {
                                            $combinedCnMaster[] = ['type_name' => 'Complaints', 'note' => $r['name']];
                                        }
                                        foreach ($allFindingsMasterList as $r) {
                                            $combinedCnMaster[] = ['type_name' => 'Findings', 'note' => $r['name']];
                                        }
                                        foreach ($allInvestigationsMasterList as $r) {
                                            $combinedCnMaster[] = ['type_name' => 'Investigations', 'note' => $r['name']];
                                        }
                                        foreach ($allDiagnosesMasterList as $r) {
                                            $combinedCnMaster[] = ['type_name' => 'Diagnoses', 'note' => $r['name']];
                                        }
                                        foreach ($allClinicalNotesList as $r) {
                                            if (strcasecmp($r['type_name'] ?? '', 'Notes') === 0) {
                                                $combinedCnMaster[] = ['type_name' => 'Notes', 'note' => $r['note']];
                                            }
                                        }
                                        echo json_encode($combinedCnMaster);
                                        ?>;

    function clearVisitDate() {
        const input = document.getElementById('visitDateInput');
        if (input) {
            input.value = '';
            input.focus();
        }
    }

    function handleVisitAppointmentChange(selectEl) {
        if (selectEl && selectEl.value === 'add_new') {
            selectEl.value = '';
            openVisitAptModal();
        }
    }

    function openVisitAptModal() {
        const modal = document.getElementById('visitAddAptModal');
        if (!modal) return;
        const visitDateEl = document.getElementById('visitDateInput');
        const aptDateEl = document.getElementById('visitAptDate');
        if (aptDateEl) {
            aptDateEl.value = (visitDateEl && visitDateEl.value) ? visitDateEl.value : '<?php echo date('Y-m-d'); ?>';
        }
        modal.classList.remove('d-none');
    }

    function closeVisitAptModal() {
        const modal = document.getElementById('visitAddAptModal');
        if (modal) modal.classList.add('d-none');
    }

    function onVisitAptTreatmentChange(selectEl) {
        if (!selectEl) return;
        const opt = selectEl.options[selectEl.selectedIndex];
        const dur = opt ? parseInt(opt.getAttribute('data-duration') || '30', 10) : 30;
        const durSelect = document.getElementById('visitAptDuration');
        if (durSelect && [15, 30, 45, 60, 90].includes(dur)) {
            durSelect.value = String(dur);
        }
    }

    function saveVisitAddAptModal(e) {
        e.preventDefault();
        const form = document.getElementById('visitAddAptForm');
        const btn = document.getElementById('btnSaveVisitAptModal');
        if (!form || !btn) return;

        const orig = btn.innerText;
        btn.innerText = 'SAVING...';
        btn.disabled = true;

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: new FormData(form)
            })
            .then(res => res.json())
            .then(data => {
                btn.innerText = orig;
                btn.disabled = false;
                if (data.status === 'success' && data.appointment) {
                    const aptSel = document.getElementById('visitAppointmentSelect');
                    if (aptSel) {
                        const newOpt = document.createElement('option');
                        newOpt.value = data.appointment.id;
                        newOpt.text = data.appointment.label;
                        aptSel.appendChild(newOpt);
                        aptSel.value = String(data.appointment.id);
                        aptSel.dispatchEvent(new Event('change'));
                    }
                    closeVisitAptModal();
                    form.reset();
                    form.querySelectorAll('.outline-select').forEach(s => s.dispatchEvent(new Event('change')));
                    showToast(data.message || 'Appointment booked successfully!', 'success');
                } else {
                    showToast(data.message || 'Failed to book appointment.', 'error');
                }
            })
            .catch(() => {
                btn.innerText = orig;
                btn.disabled = false;
                showToast('Server error while booking appointment.', 'error');
            });
    }

    function toggleVisitSection(secKey) {
        const body = document.getElementById('visitBody_' + secKey);
        const icon = document.getElementById('visitIcon_' + secKey);
        if (!body) return;

        const isHidden = body.classList.contains('d-none');
        body.classList.toggle('d-none', !isHidden);

        if (icon) {
            if (isHidden) {
                icon.classList.remove('fa-plus', 'd-none');
                icon.classList.add('fa-minus');
            } else {
                icon.classList.remove('fa-minus');
                icon.classList.add('fa-plus');
            }
        }

        if (isHidden) {
            if (secKey === 'clinical') {
                const container = document.getElementById('cnEntriesContainer');
                if (container && container.children.length === 0) {
                    addClinicalNoteEntry();
                } else {
                    document.querySelectorAll('.cn-entry-card').forEach(c => renderCnOptionsListForCard(c));
                }
            }
            if (secKey === 'treatment_plan' && document.getElementById('visitPlansContainer').children.length === 0) {
                addTreatmentPlanCard();
            }
            if (secKey === 'treatment_done' && document.getElementById('visitDoneRowsContainer').children.length === 0) {
                addTreatmentDoneRow();
            }
            if (secKey === 'package' && document.getElementById('visitPackageCardsContainer').children.length === 0) {
                addVisitPackageCard();
            }
            if (secKey === 'prescriptions' && document.getElementById('visitRxRowsContainer').children.length === 0) {
                addVisitRxRow();
            }
            if (secKey === 'instructions' && document.getElementById('visitInstructionsContainer').children.length === 0) {
                addVisitInstructionCard();
            }
        }
    }

    let activeCnCard = null;
    const cnQuadrantMap = {
        UR: ['18', '17', '16', '15', '14', '13', '12', '11'],
        UL: ['21', '22', '23', '24', '25', '26', '27', '28'],
        LR: ['48', '47', '46', '45', '44', '43', '42', '41'],
        LL: ['31', '32', '33', '34', '35', '36', '37', '38']
    };

    function setActiveCnCard(cardEl) {
        if (!cardEl) return;
        document.querySelectorAll('#cnEntriesContainer .cn-entry-card').forEach(c => c.classList.remove('active-cn-card'));
        cardEl.classList.add('active-cn-card');
        activeCnCard = cardEl;
    }

    function addClinicalNoteEntry() {
        const container = document.getElementById('cnEntriesContainer');
        const tpl = document.getElementById('cnEntryTemplate');
        if (!container || !tpl) return;

        const frag = tpl.content.cloneNode(true);
        const card = frag.querySelector('.cn-entry-card');
        container.appendChild(frag);

        const newCard = container.lastElementChild;
        if (newCard) {
            const teethWrap = newCard.querySelector('.cn-teeth-picker-wrap');
            if (teethWrap) {
                let hoverTimer = null;
                teethWrap.addEventListener('mouseenter', () => {
                    if (hoverTimer) {
                        clearTimeout(hoverTimer);
                        hoverTimer = null;
                    }
                    openCnTeethDropdownForCard(teethWrap);
                });
                teethWrap.addEventListener('mouseleave', () => {
                    if (hoverTimer) clearTimeout(hoverTimer);
                    hoverTimer = setTimeout(() => {
                        const dd = teethWrap.querySelector('.cn-teeth-dropdown');
                        if (dd) dd.classList.add('d-none');
                    }, 120);
                });
            }
            setActiveCnCard(newCard);
            renderCnOptionsListForCard(newCard);
            if (typeof initSearchableSelects === 'function') {
                initSearchableSelects();
            }
        }
    }

    function removeOrClearCnCard(btnEl) {
        const card = btnEl.closest('.cn-entry-card');
        const container = document.getElementById('cnEntriesContainer');
        if (!card || !container) return;

        if (container.querySelectorAll('.cn-entry-card').length > 1) {
            const wasActive = (activeCnCard === card);
            card.remove();
            if (wasActive) {
                const firstRemaining = container.querySelector('.cn-entry-card');
                if (firstRemaining) setActiveCnCard(firstRemaining);
            }
        } else {
            clearSingleCnCardFields(card);
        }
    }

    function clearSingleCnCardFields(card) {
        if (!card) return;
        card.querySelectorAll('input[type="text"], textarea').forEach(el => {
            el.value = '';
        });
        card.querySelectorAll('select:not(.cn-doctor-select)').forEach(sel => {
            sel.value = '';
        });
        syncCnTeethButtonsForCard(card);
        const dd = card.querySelector('.cn-teeth-dropdown');
        if (dd) dd.classList.add('d-none');
    }

    function toggleCnVitalsInCard(headerEl) {
        const card = headerEl.closest('.cn-entry-card');
        if (!card) return;
        const grid = card.querySelector('.cn-vitals-grid');
        const chev = card.querySelector('.cn-vitals-chevron');
        if (!grid) return;
        const hidden = grid.classList.toggle('d-none');
        if (chev) {
            chev.classList.toggle('fa-chevron-up', !hidden);
            chev.classList.toggle('fa-chevron-down', hidden);
        }
    }

    function focusCnField(inputEl, catName) {
        const card = inputEl.closest('.cn-entry-card');
        if (!card) return;
        setActiveCnCard(card);
        const sel = card.querySelector('.cn-options-type-select');
        if (!sel) return;
        const matchOpt = Array.from(sel.options).find(o => o.value.toLowerCase() === catName.toLowerCase());
        if (matchOpt && sel.value !== matchOpt.value) {
            sel.value = matchOpt.value;
            renderCnOptionsListForCard(card);
        }
    }

    function clearCnCardSearch(btnEl) {
        const card = btnEl.closest('.cn-entry-card');
        if (!card) return;
        const searchEl = card.querySelector('.cn-options-search-input');
        if (searchEl) searchEl.value = '';
        renderCnOptionsListForCard(card);
    }

    const cnDynamicCategoryTableMap = {
        complaints: {
            table: 'chief_complaints',
            type_name: 'Complaints'
        },
        findings: {
            table: 'clinical_findings',
            type_name: 'Findings'
        },
        investigations: {
            table: 'clinical_investigations',
            type_name: 'Investigations'
        },
        diagnoses: {
            table: 'clinical_diagnoses',
            type_name: 'Diagnoses'
        }
    };

    function renderCnOptionsListForCard(card) {
        if (!card) return;
        const listEl = card.querySelector('.cn-options-list');
        const typeSel = card.querySelector('.cn-options-type-select');
        const searchEl = card.querySelector('.cn-options-search-input');
        if (!listEl || !typeSel) return;

        const selectedCat = (typeSel.value || '').trim().toLowerCase();
        const rawSearch = (searchEl ? searchEl.value : '').trim();
        const searchTerm = rawSearch.toLowerCase();
        let hasExactMatch = false;

        const filtered = visitClinicalNotesMaster.filter(item => {
            const tName = (item.type_name || '').trim().toLowerCase();
            const nText = (item.note || '').trim().toLowerCase();
            const catMatch = !selectedCat || tName === selectedCat;
            if (catMatch && searchTerm !== '' && nText === searchTerm) {
                hasExactMatch = true;
            }
            const searchMatch = !searchTerm || nText.includes(searchTerm);
            return catMatch && searchMatch;
        });

        listEl.innerHTML = '';
        filtered.forEach(item => {
            const li = document.createElement('li');
            li.className = 'cn-options-item';
            li.innerText = item.note || '';
            li.addEventListener('click', (e) => {
                e.stopPropagation();
                appendCnOptionItemInCard(card, item.note || '');
            });
            listEl.appendChild(li);
        });

        const catConfig = cnDynamicCategoryTableMap[selectedCat];
        if (catConfig && rawSearch !== '' && !hasExactMatch) {
            const addLi = document.createElement('li');
            addLi.className = 'cn-options-add-item';
            addLi.innerHTML = `<i class="fa-solid fa-plus me-1"></i> Add "<strong>${escapeHtml(rawSearch)}</strong>"`;
            addLi.addEventListener('click', (e) => {
                e.stopPropagation();
                quickAddCnListOption(card, catConfig, rawSearch);
            });
            listEl.appendChild(addLi);
        } else if (filtered.length === 0) {
            listEl.innerHTML = '<li class="cn-options-empty">No options found</li>';
        }
    }

    function quickAddCnListOption(card, catConfig, rawName) {
        const fd = new FormData();
        fd.append('table', catConfig.table);
        fd.append('name', rawName);

        fetch(<?php echo json_encode(BASE_URL . '/api/quick-add-master'); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success' && data.name) {
                    const exists = visitClinicalNotesMaster.some(item =>
                        (item.type_name || '').toLowerCase() === catConfig.type_name.toLowerCase() &&
                        (item.note || '').trim().toLowerCase() === data.name.toLowerCase()
                    );
                    if (!exists) {
                        visitClinicalNotesMaster.push({
                            type_name: catConfig.type_name,
                            note: data.name
                        });
                    }
                    const searchEl = card.querySelector('.cn-options-search-input');
                    if (searchEl) searchEl.value = '';
                    document.querySelectorAll('.cn-entry-card').forEach(c => renderCnOptionsListForCard(c));
                    appendCnOptionItemInCard(card, data.name);
                    showToast(data.already_exists ? `"${data.name}" selected!` : `"${data.name}" added successfully!`, 'success');
                } else {
                    showToast(data.message || 'Failed to add option.', 'error');
                }
            })
            .catch(() => showToast('Server error while adding option.', 'error'));
    }

    function appendCnOptionItemInCard(card, noteText) {
        const val = (noteText || '').trim();
        if (!val || !card) return;
        const typeSel = card.querySelector('.cn-options-type-select');
        const cat = (typeSel ? typeSel.value : 'Complaints').trim().toLowerCase();

        const targetClassMap = {
            complaints: '.cn-chief-complaint',
            findings: '.cn-findings',
            investigations: '.cn-investigation',
            diagnoses: '.cn-diagnosis',
            notes: '.cn-notes'
        };
        const targetSel = targetClassMap[cat] || '.cn-chief-complaint';
        const targetEl = card.querySelector(targetSel);
        if (!targetEl) return;

        const existing = targetEl.value.trim();
        if (!existing) {
            targetEl.value = val;
        } else {
            const parts = existing.split(',').map(p => p.trim()).filter(Boolean);
            if (!parts.some(p => p.toLowerCase() === val.toLowerCase())) {
                targetEl.value = existing + ', ' + val;
            }
        }
        targetEl.focus();
    }

    function getCnToothScope(el) {
        if (!el) return null;
        const tpWrap = el.classList && el.classList.contains('tp-tooth-picker-wrap') ? el : el.closest('.tp-tooth-picker-wrap');
        if (tpWrap) return {
            wrap: tpWrap,
            input: tpWrap.querySelector('.tp-tooth-input'),
            isTp: true
        };
        const card = el.classList && el.classList.contains('cn-entry-card') ? el : el.closest('.cn-entry-card');
        if (card) return {
            wrap: card,
            input: card.querySelector('.cn-teeth-input'),
            isTp: false
        };
        return null;
    }

    function openCnTeethDropdownForCard(elInsideCard) {
        const scope = getCnToothScope(elInsideCard);
        if (!scope) return;
        document.querySelectorAll('.cn-teeth-dropdown').forEach(dd => {
            if (!scope.wrap.contains(dd)) dd.classList.add('d-none');
        });
        syncCnTeethButtonsForCard(scope.wrap);
        const dd = scope.wrap.querySelector('.cn-teeth-dropdown');
        if (dd) dd.classList.remove('d-none');
    }

    function getCnSelectedTeethArrayForCard(elOrWrap) {
        const scope = getCnToothScope(elOrWrap);
        const input = scope ? scope.input : null;
        if (!input) return [];
        const raw = input.value.trim();
        if (!raw || raw.toLowerCase() === 'full mouth') return [];
        return raw.split(',').map(s => s.trim()).filter(Boolean);
    }

    function setCnTeethListForCard(elOrWrap, listArr) {
        const scope = getCnToothScope(elOrWrap);
        if (!scope || !scope.input) return;
        scope.input.value = listArr.join(', ');
        syncCnTeethButtonsForCard(scope.wrap);
        if (scope.isTp) onTpToothTextInput(scope.input);
    }

    function toggleCnToothInCard(btnEl, toothNum) {
        const scope = getCnToothScope(btnEl);
        if (!scope) return;
        let current = getCnSelectedTeethArrayForCard(scope.wrap);
        const idx = current.indexOf(String(toothNum));
        if (idx >= 0) {
            current.splice(idx, 1);
        } else {
            current.push(String(toothNum));
        }
        setCnTeethListForCard(scope.wrap, current);
    }

    function toggleCnQuadrantInCard(btnEl, quadKey) {
        const scope = getCnToothScope(btnEl);
        const quadTeeth = cnQuadrantMap[quadKey] || [];
        if (!scope || quadTeeth.length === 0) return;
        let current = getCnSelectedTeethArrayForCard(scope.wrap);
        const allSelected = quadTeeth.every(t => current.includes(t));
        if (allSelected) {
            current = current.filter(t => !quadTeeth.includes(t));
        } else {
            quadTeeth.forEach(t => {
                if (!current.includes(t)) current.push(t);
            });
        }
        setCnTeethListForCard(scope.wrap, current);
    }

    function toggleCnFullMouthInCard(btnEl) {
        const scope = getCnToothScope(btnEl);
        if (!scope || !scope.input) return;
        scope.input.value = (scope.input.value.trim().toLowerCase() === 'full mouth') ? '' : 'Full Mouth';
        syncCnTeethButtonsForCard(scope.wrap);
        if (scope.isTp) onTpToothTextInput(scope.input);
    }

    function syncCnTeethButtonsForCard(elOrWrap) {
        const scope = getCnToothScope(elOrWrap);
        if (!scope) return;
        const input = scope.input;
        const raw = (input ? input.value : '').trim();
        const isFull = raw.toLowerCase() === 'full mouth';
        const selected = isFull ? [] : raw.split(',').map(s => s.trim()).filter(Boolean);

        scope.wrap.querySelectorAll('.cn-tooth-btn').forEach(btn => {
            btn.classList.toggle('active', selected.includes(btn.getAttribute('data-tooth')));
        });

        Object.keys(cnQuadrantMap).forEach(qKey => {
            const qBtn = scope.wrap.querySelector(`.cn-quad-btn[data-quad="${qKey}"]`);
            if (qBtn) {
                const qTeeth = cnQuadrantMap[qKey];
                qBtn.classList.toggle('active', !isFull && qTeeth.every(t => selected.includes(t)));
            }
        });

        const fmBtn = scope.wrap.querySelector('.cn-full-mouth-btn');
        if (fmBtn) fmBtn.classList.toggle('active', isFull);
    }

    document.addEventListener('click', function(e) {
        document.querySelectorAll('.cn-teeth-picker-wrap').forEach(wrap => {
            if (!wrap.contains(e.target)) {
                const dd = wrap.querySelector('.cn-teeth-dropdown');
                if (dd) dd.classList.add('d-none');
            }
        });
    });

    function openEditClinicalNoteModal(visitId, entryIndex, entryObj, visitDateRaw, defaultDocId) {
        const modal = document.getElementById('editClinicalNoteModal');
        const card = document.getElementById('editCnModalCard');
        if (!modal || !card) return;

        document.getElementById('editCnVisitId').value = visitId;
        document.getElementById('editCnEntryIndex').value = entryIndex;
        document.getElementById('editCnDateInput').value = visitDateRaw || '';

        const setFieldVal = (sel, val) => {
            const el = card.querySelector(sel);
            if (!el) return;
            const strVal = val || '';
            if (el.tagName === 'SELECT' && strVal !== '' && !Array.from(el.options).some(o => o.value === strVal)) {
                const extraOpt = document.createElement('option');
                extraOpt.value = strVal;
                extraOpt.text = strVal;
                el.appendChild(extraOpt);
            }
            el.value = strVal;
            if (el.tagName === 'SELECT') {
                el.dispatchEvent(new Event('change'));
            }
        };

        const entry = entryObj || {};
        const docVal = entry.doctor_id || defaultDocId || '';
        setFieldVal('.cn-doctor-select', docVal ? String(docVal) : '');
        setFieldVal('.cn-teeth-input', entry.teeth || '');
        setFieldVal('.cn-surface-select', entry.surface || '');
        setFieldVal('.cn-pain-palpation-select', entry.pain_on_palpation || '');
        setFieldVal('.cn-top-select', entry.top || '');
        setFieldVal('.cn-pulp-sensitivity-select', entry.pulp_sensitivity || '');
        setFieldVal('.cn-conclusion-select', entry.conclusion || '');

        const vitals = entry.vitals || {};
        setFieldVal('.cn-vital-resp-rate', vitals.respiratory_rate || '');
        setFieldVal('.cn-vital-heart-rate', vitals.heart_rate || '');
        setFieldVal('.cn-vital-o2', vitals.o2_oximetry || '');
        setFieldVal('.cn-vital-temp', vitals.body_temperature || '');
        setFieldVal('.cn-vital-bp-sys', vitals.bp_systolic || '');
        setFieldVal('.cn-vital-bp-dia', vitals.bp_diastolic || '');
        setFieldVal('.cn-vital-bs-fasting', vitals.bs_fasting || '');
        setFieldVal('.cn-vital-bs-pp', vitals.bs_postprandial || '');
        setFieldVal('.cn-vital-height', vitals.height || '');
        setFieldVal('.cn-vital-height-lying', vitals.height_lying || '');
        setFieldVal('.cn-vital-weight', vitals.weight_measured || '');
        setFieldVal('.cn-vital-head-circ', vitals.head_circumference || '');

        setFieldVal('.cn-chief-complaint', entry.chief_complaint || '');
        setFieldVal('.cn-findings', entry.findings || '');
        setFieldVal('.cn-investigation', entry.investigation || '');
        setFieldVal('.cn-diagnosis', entry.diagnosis || '');
        setFieldVal('.cn-notes', entry.notes || '');

        syncCnTeethButtonsForCard(card);
        const vitalsGrid = card.querySelector('.cn-vitals-grid');
        const vitalsChev = card.querySelector('.cn-vitals-chevron');
        if (vitalsGrid) vitalsGrid.classList.add('d-none');
        if (vitalsChev) {
            vitalsChev.classList.remove('fa-chevron-up');
            vitalsChev.classList.add('fa-chevron-down');
        }

        const optSel = card.querySelector('.cn-options-type-select');
        const optSearch = card.querySelector('.cn-options-search-input');
        if (optSel) {
            optSel.value = 'Complaints';
            optSel.dispatchEvent(new Event('change'));
        }
        if (optSearch) optSearch.value = '';
        renderCnOptionsListForCard(card);

        modal.classList.remove('d-none');
    }

    function closeEditClinicalNoteModal() {
        const modal = document.getElementById('editClinicalNoteModal');
        if (modal) modal.classList.add('d-none');
    }

    function saveEditClinicalNoteModal(e) {
        e.preventDefault();
        const card = document.getElementById('editCnModalCard');
        const visitId = document.getElementById('editCnVisitId').value;
        const entryIndex = document.getElementById('editCnEntryIndex').value;
        const visitDate = document.getElementById('editCnDateInput').value;
        if (!card || !visitDate) {
            showToast('Please select Date.', 'error');
            return;
        }

        const getVal = sel => (card.querySelector(sel)?.value || '').trim();
        const updatedEntry = {
            doctor_id: getVal('.cn-doctor-select'),
            teeth: getVal('.cn-teeth-input'),
            surface: getVal('.cn-surface-select'),
            pain_on_palpation: getVal('.cn-pain-palpation-select'),
            top: getVal('.cn-top-select'),
            pulp_sensitivity: getVal('.cn-pulp-sensitivity-select'),
            conclusion: getVal('.cn-conclusion-select'),
            vitals: {
                respiratory_rate: getVal('.cn-vital-resp-rate'),
                heart_rate: getVal('.cn-vital-heart-rate'),
                o2_oximetry: getVal('.cn-vital-o2'),
                body_temperature: getVal('.cn-vital-temp'),
                bp_systolic: getVal('.cn-vital-bp-sys'),
                bp_diastolic: getVal('.cn-vital-bp-dia'),
                bs_fasting: getVal('.cn-vital-bs-fasting'),
                bs_postprandial: getVal('.cn-vital-bs-pp'),
                height: getVal('.cn-vital-height'),
                height_lying: getVal('.cn-vital-height-lying'),
                weight_measured: getVal('.cn-vital-weight'),
                head_circumference: getVal('.cn-vital-head-circ')
            },
            chief_complaint: getVal('.cn-chief-complaint'),
            findings: getVal('.cn-findings'),
            investigation: getVal('.cn-investigation'),
            diagnosis: getVal('.cn-diagnosis'),
            notes: getVal('.cn-notes')
        };

        const btn = document.getElementById('btnSaveEditCnModal');
        const orig = btn.innerText;
        btn.innerText = 'SAVING...';
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', 'update_patient_clinical_note');
        fd.append('visit_id', visitId);
        fd.append('entry_index', entryIndex);
        fd.append('visit_date', visitDate);
        fd.append('entry_json', JSON.stringify(updatedEntry));

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                btn.innerText = orig;
                btn.disabled = false;
                if (data.status === 'success') {
                    closeEditClinicalNoteModal();
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    showToast(data.message || 'Failed to update clinical note.', 'error');
                }
            })
            .catch(() => {
                btn.innerText = orig;
                btn.disabled = false;
                showToast('Server error while updating clinical note.', 'error');
            });
    }

    function openEditVisitTreatmentModal(entryType, visitId, planIndex, entryIndex, itemObj, visitDateRaw, defaultDocId, planName) {
        const modal = document.getElementById('editVisitTreatmentModal');
        const titleEl = document.getElementById('editVisitTreatmentModalTitle');
        const planTeethRow = document.getElementById('editTpPlanTeethRow');
        const planNameWrap = document.getElementById('editTpPlanNameWrap');
        const planNameIn = document.getElementById('editTpPlanNameInput');
        const notesIn = document.getElementById('editTpNotesInput');
        if (!modal) return;

        const isPlan = entryType === 'treatment_plan';
        document.getElementById('editTpEntryType').value = entryType;
        document.getElementById('editTpVisitId').value = visitId;
        document.getElementById('editTpPlanIndex').value = planIndex;
        document.getElementById('editTpEntryIndex').value = entryIndex;
        document.getElementById('editTpDateInput').value = visitDateRaw || '';

        if (titleEl) titleEl.innerText = isPlan ? 'Update Treatment Plan' : 'Update Treatment Done';
        if (planNameWrap) planNameWrap.classList.toggle('d-none', !isPlan);
        if (planTeethRow) planTeethRow.classList.toggle('tp-edit-done-mode', !isPlan);
        if (planNameIn) {
            planNameIn.required = isPlan;
            planNameIn.value = isPlan ? (planName || 'Treatment Plan A') : '';
        }
        if (notesIn) notesIn.placeholder = isPlan ? 'Plan Notes' : 'Notes';

        const item = itemObj || {};
        const docSel = document.getElementById('editTpDoctorSelect');
        const docId = item.doctor_id || defaultDocId || '';
        if (docSel) {
            docSel.value = docId ? String(docId) : '';
            docSel.dispatchEvent(new Event('change'));
        }

        document.getElementById('editTpToothInput').value = item.tooth || '';
        const toothWrap = document.getElementById('editTpToothWrap');
        if (toothWrap && toothWrap.querySelector('.cn-teeth-dropdown')) {
            syncCnTeethButtonsForCard(toothWrap);
        }

        const trSel = document.getElementById('editTpTreatmentSelect');
        if (trSel) {
            let targetTrVal = item.treatment_id ? String(item.treatment_id) : '';
            if (!targetTrVal && item.treatment_name) {
                const matchOpt = Array.from(trSel.options).find(o => (o.getAttribute('data-name') || o.text).trim().toLowerCase() === String(item.treatment_name).trim().toLowerCase());
                if (matchOpt) targetTrVal = matchOpt.value;
            }
            trSel.value = targetTrVal;
            trSel.dataset.skipRecalcPrice = '1';
            trSel.dispatchEvent(new Event('change'));
        }

        const price = parseFloat(item.price || 0) || 0;
        const units = Math.max(1, parseFloat(item.units || 1) || 1);
        const gross = price * units;
        const discAmt = parseFloat(item.disc || 0) || 0;
        let discPct = parseFloat(item.disc_pct);
        if (isNaN(discPct) || (discPct === 0 && discAmt > 0 && gross > 0)) {
            discPct = (discAmt / gross) * 100;
        }
        const netAmt = item.net_amount !== undefined ? (parseFloat(item.net_amount) || 0) : Math.max(0, gross - discAmt);
        const totalAmt = item.total !== undefined ? (parseFloat(item.total) || 0) : netAmt;

        document.getElementById('editTpPriceInput').value = price.toFixed(2);
        document.getElementById('editTpUnitsInput').value = units;
        document.getElementById('editTpDiscPctInput').value = (discPct || 0).toFixed(2);
        document.getElementById('editTpDiscAmtInput').value = discAmt.toFixed(2);
        document.getElementById('editTpNetInput').value = netAmt.toFixed(2);
        document.getElementById('editTpTotalInput').value = totalAmt.toFixed(2);
        if (notesIn) notesIn.value = item.notes || '';

        modal.classList.remove('d-none');
    }

    function closeEditVisitTreatmentModal() {
        const modal = document.getElementById('editVisitTreatmentModal');
        if (modal) modal.classList.add('d-none');
    }

    function onEditTpToothInput(inputEl) {
        const trSel = document.getElementById('editTpTreatmentSelect');
        const opt = trSel && trSel.selectedIndex >= 0 ? trSel.options[trSel.selectedIndex] : null;
        const isPerUnit = opt ? opt.getAttribute('data-per-unit') !== '0' : true;
        if (isPerUnit && inputEl) {
            const raw = inputEl.value.trim();
            const teethCount = (raw && raw.toLowerCase() !== 'full mouth') ?
                raw.split(',').map(s => s.trim()).filter(Boolean).length :
                0;
            const unitsEl = document.getElementById('editTpUnitsInput');
            if (unitsEl && teethCount > 0) {
                unitsEl.value = teethCount;
                recalcEditTpModal('units');
            }
        }
    }

    function onEditTpTreatmentChange(selectEl) {
        if (selectEl && selectEl.dataset.skipRecalcPrice === '1') {
            delete selectEl.dataset.skipRecalcPrice;
            return;
        }
        const opt = selectEl && selectEl.selectedIndex >= 0 ? selectEl.options[selectEl.selectedIndex] : null;
        const basePrice = parseFloat(opt ? (opt.getAttribute('data-charges') || 0) : 0) || 0;
        const isPerUnit = opt ? opt.getAttribute('data-per-unit') !== '0' : true;
        const priceEl = document.getElementById('editTpPriceInput');
        const unitsEl = document.getElementById('editTpUnitsInput');
        const toothEl = document.getElementById('editTpToothInput');
        if (priceEl) priceEl.value = basePrice.toFixed(2);
        if (isPerUnit && toothEl && unitsEl) {
            const raw = toothEl.value.trim();
            const teethCount = (raw && raw.toLowerCase() !== 'full mouth') ?
                raw.split(',').map(s => s.trim()).filter(Boolean).length :
                0;
            if (teethCount > 0) unitsEl.value = teethCount;
        }
        recalcEditTpModal('price');
    }

    function recalcEditTpModal(source) {
        const priceEl = document.getElementById('editTpPriceInput');
        const unitsEl = document.getElementById('editTpUnitsInput');
        const discPctEl = document.getElementById('editTpDiscPctInput');
        const discAmtEl = document.getElementById('editTpDiscAmtInput');
        const netEl = document.getElementById('editTpNetInput');
        const totalEl = document.getElementById('editTpTotalInput');

        const res = computeTpLineAmounts(
            priceEl?.value,
            unitsEl?.value,
            discPctEl?.value,
            discAmtEl?.value,
            netEl?.value,
            source
        );
        if (source !== 'disc_pct' && discPctEl) discPctEl.value = res.discPct.toFixed(2);
        if (source !== 'disc_amt' && discAmtEl) discAmtEl.value = res.discAmt.toFixed(2);
        if (source !== 'net' && netEl) netEl.value = res.netAmt.toFixed(2);
        if (totalEl) totalEl.value = res.netAmt.toFixed(2);
    }

    function saveEditVisitTreatmentModal(e) {
        e.preventDefault();
        const entryType = document.getElementById('editTpEntryType').value;
        const visitId = document.getElementById('editTpVisitId').value;
        const planIndex = document.getElementById('editTpPlanIndex').value;
        const entryIndex = document.getElementById('editTpEntryIndex').value;
        const docId = document.getElementById('editTpDoctorSelect').value;
        const visitDate = document.getElementById('editTpDateInput').value;
        const planName = (document.getElementById('editTpPlanNameInput').value || '').trim();
        const trSel = document.getElementById('editTpTreatmentSelect');
        const trOpt = trSel && trSel.selectedIndex >= 0 ? trSel.options[trSel.selectedIndex] : null;

        if (!docId || !visitDate || !trSel || !trSel.value) {
            showToast('Doctor, Date and Treatment are required.', 'error');
            return;
        }
        if (entryType === 'treatment_plan' && !planName) {
            showToast('Plan Name is required.', 'error');
            return;
        }

        const price = Math.max(0, parseFloat(document.getElementById('editTpPriceInput').value || 0) || 0);
        const units = Math.max(1, parseFloat(document.getElementById('editTpUnitsInput').value || 1) || 1);
        const discPct = Math.min(100, Math.max(0, parseFloat(document.getElementById('editTpDiscPctInput').value || 0) || 0));
        const discAmt = Math.max(0, parseFloat(document.getElementById('editTpDiscAmtInput').value || 0) || 0);
        const netAmt = Math.max(0, parseFloat(document.getElementById('editTpNetInput').value || 0) || 0);
        const totalAmt = Math.max(0, parseFloat(document.getElementById('editTpTotalInput').value || 0) || 0);

        const updatedItem = {
            doctor_id: docId,
            tooth: (document.getElementById('editTpToothInput').value || '').trim(),
            treatment_id: trSel.value,
            treatment_name: trOpt ? (trOpt.getAttribute('data-name') || trOpt.text.trim()) : '',
            price: Number(price.toFixed(2)),
            units: units,
            disc_pct: Number(discPct.toFixed(2)),
            disc: Number(discAmt.toFixed(2)),
            net_amount: Number(netAmt.toFixed(2)),
            total: Number(totalAmt.toFixed(2)),
            notes: (document.getElementById('editTpNotesInput').value || '').trim()
        };

        const btn = document.getElementById('btnSaveEditTpModal');
        const orig = btn.innerText;
        btn.innerText = 'SAVING...';
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', 'update_patient_visit_treatment');
        fd.append('entry_type', entryType);
        fd.append('visit_id', visitId);
        fd.append('plan_index', planIndex);
        fd.append('entry_index', entryIndex);
        fd.append('visit_date', visitDate);
        fd.append('plan_name', planName);
        fd.append('item_json', JSON.stringify(updatedItem));

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                btn.innerText = orig;
                btn.disabled = false;
                if (data.status === 'success') {
                    closeEditVisitTreatmentModal();
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    showToast(data.message || 'Failed to update treatment.', 'error');
                }
            })
            .catch(() => {
                btn.innerText = orig;
                btn.disabled = false;
                showToast('Server error while updating treatment.', 'error');
            });
    }

    function collectClinicalDetails() {
        const entries = [];
        const allSummaries = [];
        document.querySelectorAll('#cnEntriesContainer .cn-entry-card').forEach(card => {
            const getCardVal = sel => (card.querySelector(sel)?.value || '').trim();
            const entry = {
                doctor_id: getCardVal('.cn-doctor-select'),
                teeth: getCardVal('.cn-teeth-input'),
                surface: getCardVal('.cn-surface-select'),
                pain_on_palpation: getCardVal('.cn-pain-palpation-select'),
                top: getCardVal('.cn-top-select'),
                pulp_sensitivity: getCardVal('.cn-pulp-sensitivity-select'),
                conclusion: getCardVal('.cn-conclusion-select'),
                vitals: {
                    respiratory_rate: getCardVal('.cn-vital-resp-rate'),
                    heart_rate: getCardVal('.cn-vital-heart-rate'),
                    o2_oximetry: getCardVal('.cn-vital-o2'),
                    body_temperature: getCardVal('.cn-vital-temp'),
                    bp_systolic: getCardVal('.cn-vital-bp-sys'),
                    bp_diastolic: getCardVal('.cn-vital-bp-dia'),
                    bs_fasting: getCardVal('.cn-vital-bs-fasting'),
                    bs_postprandial: getCardVal('.cn-vital-bs-pp'),
                    height: getCardVal('.cn-vital-height'),
                    height_lying: getCardVal('.cn-vital-height-lying'),
                    weight_measured: getCardVal('.cn-vital-weight'),
                    head_circumference: getCardVal('.cn-vital-head-circ')
                },
                chief_complaint: getCardVal('.cn-chief-complaint'),
                findings: getCardVal('.cn-findings'),
                investigation: getCardVal('.cn-investigation'),
                diagnosis: getCardVal('.cn-diagnosis'),
                notes: getCardVal('.cn-notes')
            };

            const parts = [];
            if (entry.teeth) parts.push('Teeth: ' + entry.teeth);
            if (entry.surface) parts.push('Surface: ' + entry.surface);
            if (entry.chief_complaint) parts.push('Chief Complaint: ' + entry.chief_complaint);
            if (entry.findings) parts.push('Findings: ' + entry.findings);
            if (entry.investigation) parts.push('Investigation: ' + entry.investigation);
            if (entry.diagnosis) parts.push('Diagnosis: ' + entry.diagnosis);
            if (entry.notes) parts.push('Notes: ' + entry.notes);

            if (parts.length > 0 || entry.conclusion || entry.pulp_sensitivity || entry.pain_on_palpation || entry.top) {
                entries.push(entry);
                if (parts.length > 0) allSummaries.push(parts.join(' | '));
            }
        });

        const typeHid = document.getElementById('visitClinicalNoteTypeHidden');
        const sumHid = document.getElementById('visitClinicalNoteSummaryHidden');
        const detHid = document.getElementById('visitClinicalDetailsJson');
        if (typeHid) typeHid.value = entries.length > 0 ? 'Clinical Note' : '';
        if (sumHid) sumHid.value = allSummaries.join('\n');
        if (detHid) detHid.value = JSON.stringify(entries);
    }

    document.addEventListener('DOMContentLoaded', function() {
        const container = document.getElementById('cnEntriesContainer');
        if (container && container.children.length === 0) {
            addClinicalNoteEntry();
        }
        const attachHoverTeeth = (wrapEl, openFn) => {
            if (!wrapEl) return;
            let hTimer = null;
            wrapEl.addEventListener('mouseenter', () => {
                if (hTimer) {
                    clearTimeout(hTimer);
                    hTimer = null;
                }
                openFn(wrapEl);
            });
            wrapEl.addEventListener('mouseleave', () => {
                if (hTimer) clearTimeout(hTimer);
                hTimer = setTimeout(() => {
                    const dd = wrapEl.querySelector('.cn-teeth-dropdown');
                    if (dd) dd.classList.add('d-none');
                }, 120);
            });
        };
        attachHoverTeeth(document.querySelector('#editCnModalCard .cn-teeth-picker-wrap'), openCnTeethDropdownForCard);
        attachHoverTeeth(document.getElementById('editTpToothWrap'), openTpTeethDropdownForRow);
    });

    // =====================================================
    // TREATMENT PLAN BUILDER (GROUPED PLANS A, B, ...)
    // =====================================================
    let activeTpCard = null;

    function setActiveTpCard(cardEl) {
        if (!cardEl) return;
        document.querySelectorAll('#visitPlansContainer .tp-plan-card').forEach(c => c.classList.remove('active-tp-card'));
        cardEl.classList.add('active-tp-card');
        activeTpCard = cardEl;
    }

    function getNextTpPlanLabel() {
        const count = document.querySelectorAll('#visitPlansContainer .tp-plan-card').length;
        const letter = String.fromCharCode(65 + (count % 26));
        const suffix = count >= 26 ? ' ' + (Math.floor(count / 26) + 1) : '';
        return 'Treatment Plan ' + letter + suffix;
    }

    function ensureTpTeethDropdownAttached(wrap) {
        if (!wrap || wrap.querySelector('.cn-teeth-dropdown')) return;
        const cnTpl = document.getElementById('cnEntryTemplate');
        const sourceDd = cnTpl ? cnTpl.content.querySelector('.cn-teeth-dropdown') : null;
        if (!sourceDd) return;
        wrap.appendChild(sourceDd.cloneNode(true));
    }

    function openTpTeethDropdownForRow(elInsideWrap) {
        const wrap = elInsideWrap ? (elInsideWrap.classList.contains('tp-tooth-picker-wrap') ? elInsideWrap : elInsideWrap.closest('.tp-tooth-picker-wrap')) : null;
        if (!wrap) return;
        ensureTpTeethDropdownAttached(wrap);
        openCnTeethDropdownForCard(wrap);
    }

    function onTpToothTextInput(inputEl) {
        if (inputEl && (inputEl.id === 'editTpToothInput' || inputEl.id === 'pkgTeethNumberInput' || inputEl.id === 'docsUploadTeethInput')) {
            const editWrap = inputEl.closest('.tp-tooth-picker-wrap');
            if (editWrap && editWrap.querySelector('.cn-teeth-dropdown')) {
                syncCnTeethButtonsForCard(editWrap);
            }
            if (inputEl.id === 'editTpToothInput') {
                onEditTpToothInput(inputEl);
            }
            return;
        }
        const row = inputEl ? inputEl.closest('.tp-treatment-row') : null;
        if (!row) return;
        const wrap = inputEl.closest('.tp-tooth-picker-wrap');
        if (wrap && wrap.querySelector('.cn-teeth-dropdown')) {
            syncCnTeethButtonsForCard(wrap);
        }
        const trSel = row.querySelector('.tp-treatment-select');
        const opt = trSel && trSel.selectedIndex >= 0 ? trSel.options[trSel.selectedIndex] : null;
        const isPerUnit = opt ? opt.getAttribute('data-per-unit') !== '0' : true;
        if (isPerUnit) {
            const raw = inputEl.value.trim();
            const teethCount = (raw && raw.toLowerCase() !== 'full mouth') ?
                raw.split(',').map(s => s.trim()).filter(Boolean).length :
                0;
            const unitsEl = row.querySelector('.tp-units-input');
            if (unitsEl && teethCount > 0) {
                unitsEl.value = teethCount;
                recalcTpRow(unitsEl, 'units');
            }
        }
    }

    function toggleTpRowDocPopover(btnEl) {
        const wrap = btnEl.closest('.tp-row-doc-wrap');
        if (!wrap) return;
        const pop = wrap.querySelector('.tp-row-doc-popover');
        if (!pop) return;
        const wasHidden = pop.classList.contains('d-none');
        document.querySelectorAll('.tp-row-doc-popover').forEach(p => p.classList.add('d-none'));
        if (wasHidden) pop.classList.remove('d-none');
    }

    function onTpRowDocSelectChange(selEl) {
        const wrap = selEl.closest('.tp-row-doc-wrap');
        if (!wrap) return;
        const hid = wrap.querySelector('.tp-row-doc-id');
        const btn = wrap.querySelector('.tp-row-doc-btn');
        const opt = selEl.options[selEl.selectedIndex];
        if (hid) hid.value = selEl.value;
        if (btn && opt) btn.title = opt.text.trim();
        const pop = wrap.querySelector('.tp-row-doc-popover');
        if (pop) pop.classList.add('d-none');
    }

    function addTreatmentPlanCard(presetPlanName) {
        const container = document.getElementById('visitPlansContainer');
        const tpl = document.getElementById('tpPlanCardTemplate');
        if (!container || !tpl) return null;

        const defaultName = presetPlanName || getNextTpPlanLabel();
        const frag = tpl.content.cloneNode(true);
        container.appendChild(frag);
        const card = container.lastElementChild;
        if (card) {
            const nameInput = card.querySelector('.tp-plan-name-input');
            if (nameInput) nameInput.value = defaultName;
            setActiveTpCard(card);
            addTpRowToPlan(card);
        }
        return card;
    }

    function removeOrClearTpPlan(btnEl) {
        const card = btnEl.closest('.tp-plan-card');
        const container = document.getElementById('visitPlansContainer');
        if (!card || !container) return;

        if (container.querySelectorAll('.tp-plan-card').length > 1) {
            const wasActive = (activeTpCard === card);
            card.remove();
            if (wasActive) {
                const firstRemaining = container.querySelector('.tp-plan-card');
                if (firstRemaining) setActiveTpCard(firstRemaining);
            }
        } else {
            const ov = card.querySelector('.tp-overall-disc-input');
            if (ov) ov.value = '';
            const rowsWrap = card.querySelector('.tp-rows-container');
            if (rowsWrap) rowsWrap.innerHTML = '';
            addTpRowToPlan(card);
            recalcTpPlanTotals(card);
        }
    }

    function addTpRowToActivePlan() {
        const container = document.getElementById('visitPlansContainer');
        if (!container) return;
        let targetCard = activeTpCard && container.contains(activeTpCard) ?
            activeTpCard :
            container.lastElementChild;
        if (!targetCard) {
            targetCard = addTreatmentPlanCard();
            return;
        }
        addTpRowToPlan(targetCard);
    }

    function addTpRowToPlan(planCard) {
        return createVisitTreatmentEntryRow(planCard, {
            isDoneMode: false
        });
    }

    function addTreatmentDoneRow(preset, insertAfterRow) {
        const doneCard = document.getElementById('visitDoneCard');
        return createVisitTreatmentEntryRow(doneCard, {
            isDoneMode: true,
            preset: preset || null,
            insertAfterRow: insertAfterRow || null
        });
    }

    function createVisitTreatmentEntryRow(cardEl, opts) {
        if (!cardEl) return null;
        const isDoneMode = !!(opts && opts.isDoneMode);
        const preset = opts ? opts.preset : null;
        const insertAfterRow = opts ? opts.insertAfterRow : null;
        const rowsContainer = cardEl.querySelector('.tp-rows-container');
        const tpl = document.getElementById('tpRowTemplate');
        if (!rowsContainer || !tpl) return null;

        const frag = tpl.content.cloneNode(true);
        const newRow = frag.querySelector('.tp-treatment-row');
        if (!newRow) return null;

        if (insertAfterRow && insertAfterRow.parentNode === rowsContainer) {
            insertAfterRow.after(newRow);
        } else {
            rowsContainer.appendChild(newRow);
        }

        // Doctor defaults (or from preset)
        const mainDocSel = document.getElementById('visitDoctorSelect');
        const rowDocSel = newRow.querySelector('.tp-row-doc-select');
        const rowDocHid = newRow.querySelector('.tp-row-doc-id');
        const rowDocBtn = newRow.querySelector('.tp-row-doc-btn');
        if (rowDocSel) {
            if (preset && preset.doctor_id) {
                rowDocSel.value = preset.doctor_id;
            } else if (mainDocSel && mainDocSel.value) {
                rowDocSel.value = mainDocSel.value;
            }
            if (rowDocHid) rowDocHid.value = rowDocSel.value;
            const opt = rowDocSel.options[rowDocSel.selectedIndex];
            if (rowDocBtn && opt) rowDocBtn.title = opt.text.trim();
        }

        // Done mode enables copy button and allows per-row editing of numeric fields
        if (isDoneMode) {
            const copyBtn = newRow.querySelector('.tp-row-copy-btn');
            if (copyBtn) copyBtn.classList.remove('d-none');

            const notesEl = newRow.querySelector('.tp-notes-input');
            if (notesEl) notesEl.placeholder = 'Notes';
        } else {
            const ovDiscEl = cardEl.querySelector('.tp-overall-disc-input');
            const ovDiscVal = parseFloat(ovDiscEl ? ovDiscEl.value : '');
            const discPctInput = newRow.querySelector('.tp-disc-pct-input');
            if (discPctInput && !isNaN(ovDiscVal) && ovDiscVal >= 0) {
                discPctInput.value = ovDiscVal.toFixed(2);
            }
        }

        // Populate preset values when duplicating or copying a row
        if (preset) {
            if (preset.source_tp_visit_id) {
                newRow.dataset.sourceTpVisitId = String(preset.source_tp_visit_id);
                newRow.dataset.sourceTpPlanIndex = String(preset.source_tp_plan_index !== undefined ? preset.source_tp_plan_index : -1);
                newRow.dataset.sourceTpItemIndex = String(preset.source_tp_item_index !== undefined ? preset.source_tp_item_index : -1);
            }
            const toothEl = newRow.querySelector('.tp-tooth-input');
            const trSel = newRow.querySelector('.tp-treatment-select');
            const priceEl = newRow.querySelector('.tp-price-input');
            const unitsEl = newRow.querySelector('.tp-units-input');
            const discPctEl = newRow.querySelector('.tp-disc-pct-input');
            const notesEl = newRow.querySelector('.tp-notes-input');

            if (toothEl) toothEl.value = preset.tooth || '';
            if (trSel) {
                let targetTrVal = preset.treatment_id ? String(preset.treatment_id) : '';
                if (!targetTrVal && preset.treatment_name) {
                    const matchOpt = Array.from(trSel.options).find(o => (o.getAttribute('data-name') || o.text).trim().toLowerCase() === String(preset.treatment_name).trim().toLowerCase());
                    if (matchOpt) targetTrVal = matchOpt.value;
                }
                trSel.value = targetTrVal;
            }
            if (priceEl && preset.price !== undefined) priceEl.value = Number(preset.price || 0).toFixed(2);
            if (unitsEl && preset.units !== undefined) unitsEl.value = preset.units || 1;
            if (discPctEl && preset.disc_pct !== undefined) discPctEl.value = Number(preset.disc_pct || 0).toFixed(2);
            if (notesEl) notesEl.value = preset.notes || '';
        }

        // Attach hover FDI tooth picker
        const toothWrap = newRow.querySelector('.tp-tooth-picker-wrap');
        if (toothWrap) {
            let hoverTimer = null;
            toothWrap.addEventListener('mouseenter', () => {
                if (hoverTimer) {
                    clearTimeout(hoverTimer);
                    hoverTimer = null;
                }
                openTpTeethDropdownForRow(toothWrap);
            });
            toothWrap.addEventListener('mouseleave', () => {
                if (hoverTimer) clearTimeout(hoverTimer);
                hoverTimer = setTimeout(() => {
                    const dd = toothWrap.querySelector('.cn-teeth-dropdown');
                    if (dd) dd.classList.add('d-none');
                }, 120);
            });
        }

        if (typeof initSearchableSelects === 'function') {
            initSearchableSelects();
        }
        if (preset) {
            const trSel = newRow.querySelector('.tp-treatment-select');
            if (trSel) {
                trSel.dataset.skipRecalcPrice = '1';
                trSel.dispatchEvent(new Event('change'));
            }
            recalcTpRow(newRow.querySelector('.tp-price-input'), 'price');
        } else {
            recalcTpPlanTotals(cardEl);
        }
        return newRow;
    }

    function duplicateTdRow(btnEl) {
        const row = btnEl ? btnEl.closest('.tp-treatment-row') : null;
        if (!row) return;
        const data = serializeTpRowData(row, true);
        addTreatmentDoneRow(data, row);
    }

    function removeTpRow(btnEl) {
        const row = btnEl.closest('.tp-treatment-row');
        const card = btnEl.closest('.tp-plan-card, .td-done-card');
        if (!row || !card) return;
        const rowsContainer = card.querySelector('.tp-rows-container');
        if (rowsContainer && rowsContainer.querySelectorAll('.tp-treatment-row').length > 1) {
            row.remove();
            recalcTpPlanTotals(card);
        } else {
            // Clear single remaining row
            const toothIn = row.querySelector('.tp-tooth-input');
            const trSel = row.querySelector('.tp-treatment-select');
            const notesIn = row.querySelector('.tp-notes-input');
            if (toothIn) toothIn.value = '';
            if (notesIn) notesIn.value = '';
            if (trSel) {
                trSel.value = '';
                trSel.dispatchEvent(new Event('change'));
            }
            const ddWrap = row.querySelector('.tp-tooth-picker-wrap');
            if (ddWrap) syncCnTeethButtonsForCard(ddWrap);
            row.querySelector('.tp-price-input').value = '0.00';
            row.querySelector('.tp-units-input').value = '1';
            row.querySelector('.tp-disc-pct-input').value = '0.00';
            row.querySelector('.tp-disc-amt-input').value = '0.00';
            row.querySelector('.tp-net-input').value = '0.00';
            row.querySelector('.tp-total-input').value = '0.00';
            recalcTpPlanTotals(card);
        }
    }

    function onTpTreatmentChange(selectEl) {
        if (selectEl && selectEl.dataset.skipRecalcPrice === '1') {
            delete selectEl.dataset.skipRecalcPrice;
            return;
        }
        const row = selectEl.closest('.tp-treatment-row');
        if (!row) return;
        const opt = selectEl.options[selectEl.selectedIndex];
        const basePrice = parseFloat(opt ? (opt.getAttribute('data-charges') || 0) : 0) || 0;
        const isPerUnit = opt ? opt.getAttribute('data-per-unit') !== '0' : true;
        const priceEl = row.querySelector('.tp-price-input');
        const unitsEl = row.querySelector('.tp-units-input');
        const toothEl = row.querySelector('.tp-tooth-input');

        if (priceEl) priceEl.value = basePrice.toFixed(2);
        if (isPerUnit && toothEl && unitsEl) {
            const rawTeeth = toothEl.value.trim();
            const teethCount = (rawTeeth && rawTeeth.toLowerCase() !== 'full mouth') ?
                rawTeeth.split(',').map(s => s.trim()).filter(Boolean).length :
                0;
            if (teethCount > 0) unitsEl.value = teethCount;
        }
        recalcTpRow(priceEl || selectEl, 'price');
    }

    function computeTpLineAmounts(rawPrice, rawUnits, rawDiscPct, rawDiscAmt, rawNetAmt, source) {
        const price = Math.max(0, parseFloat(rawPrice || 0) || 0);
        const units = Math.max(1, parseFloat(rawUnits || 1) || 1);
        const gross = price * units;

        let discPct = Math.min(100, Math.max(0, parseFloat(rawDiscPct || 0) || 0));
        let discAmt = Math.max(0, parseFloat(rawDiscAmt || 0) || 0);
        let netAmt = gross;

        if (source === 'disc_amt') {
            discAmt = Math.min(gross, discAmt);
            discPct = gross > 0 ? (discAmt / gross) * 100 : 0;
            netAmt = gross - discAmt;
        } else if (source === 'net') {
            netAmt = Math.min(gross, Math.max(0, parseFloat(rawNetAmt || 0) || 0));
            discAmt = Math.max(0, gross - netAmt);
            discPct = gross > 0 ? (discAmt / gross) * 100 : 0;
        } else {
            discAmt = gross * (discPct / 100);
            netAmt = Math.max(0, gross - discAmt);
        }

        return {
            discPct,
            discAmt,
            netAmt
        };
    }

    function recalcTpRow(changedEl, source) {
        const row = changedEl ? changedEl.closest('.tp-treatment-row') : null;
        const card = row ? row.closest('.tp-plan-card, .td-done-card') : null;
        if (!row) return;

        const priceEl = row.querySelector('.tp-price-input');
        const unitsEl = row.querySelector('.tp-units-input');
        const discPctEl = row.querySelector('.tp-disc-pct-input');
        const discAmtEl = row.querySelector('.tp-disc-amt-input');
        const netEl = row.querySelector('.tp-net-input');
        const totalEl = row.querySelector('.tp-total-input');

        const res = computeTpLineAmounts(
            priceEl?.value,
            unitsEl?.value,
            discPctEl?.value,
            discAmtEl?.value,
            netEl?.value,
            source
        );

        if (source === 'disc_amt') {
            if (discPctEl) discPctEl.value = res.discPct.toFixed(2);
            if (netEl) netEl.value = res.netAmt.toFixed(2);
        } else if (source === 'net') {
            if (discPctEl) discPctEl.value = res.discPct.toFixed(2);
            if (discAmtEl) discAmtEl.value = res.discAmt.toFixed(2);
        } else {
            if (discAmtEl) discAmtEl.value = res.discAmt.toFixed(2);
            if (netEl) netEl.value = res.netAmt.toFixed(2);
        }

        if (totalEl) totalEl.value = res.netAmt.toFixed(2);

        if (card) recalcTpPlanTotals(card);
    }

    function applyTpOverallDiscount(overallInput) {
        const card = overallInput ? overallInput.closest('.tp-plan-card') : null;
        if (!card) return;
        const pct = Math.min(100, Math.max(0, parseFloat(overallInput.value || 0) || 0));
        card.querySelectorAll('.tp-treatment-row').forEach(row => {
            const pctEl = row.querySelector('.tp-disc-pct-input');
            if (pctEl) {
                pctEl.value = pct.toFixed(2);
                recalcTpRow(pctEl, 'disc_pct');
            }
        });
    }

    function recalcTpPlanTotals(card) {
        if (!card) return;
        let tDisc = 0,
            tNet = 0,
            tGrand = 0;
        card.querySelectorAll('.tp-treatment-row').forEach(row => {
            tDisc += parseFloat(row.querySelector('.tp-disc-amt-input')?.value || 0) || 0;
            tNet += parseFloat(row.querySelector('.tp-net-input')?.value || 0) || 0;
            tGrand += parseFloat(row.querySelector('.tp-total-input')?.value || 0) || 0;
        });
        const dEl = card.querySelector('.tp-plan-total-disc');
        const nEl = card.querySelector('.tp-plan-total-net');
        const grEl = card.querySelector('.tp-plan-total-grand');
        if (dEl) dEl.innerText = tDisc.toFixed(2);
        if (nEl) nEl.innerText = tNet.toFixed(2);
        if (grEl) grEl.innerText = tGrand.toFixed(2);
    }

    function serializeTpRowData(row, includeEmpty) {
        const trSel = row.querySelector('.tp-treatment-select');
        if (!includeEmpty && (!trSel || !trSel.value)) return null;
        const opt = trSel && trSel.selectedIndex >= 0 ? trSel.options[trSel.selectedIndex] : null;
        const price = parseFloat(row.querySelector('.tp-price-input')?.value || 0) || 0;
        const units = Math.max(1, parseFloat(row.querySelector('.tp-units-input')?.value || 1) || 1);
        const discPct = parseFloat(row.querySelector('.tp-disc-pct-input')?.value || 0) || 0;
        const disc = parseFloat(row.querySelector('.tp-disc-amt-input')?.value || 0) || 0;
        const netAmount = parseFloat(row.querySelector('.tp-net-input')?.value || 0) || 0;
        const total = parseFloat(row.querySelector('.tp-total-input')?.value || 0) || 0;

        const outObj = {
            doctor_id: row.querySelector('.tp-row-doc-id')?.value || '',
            tooth: (row.querySelector('.tp-tooth-input')?.value || '').trim(),
            treatment_id: trSel ? trSel.value : '',
            treatment_name: opt && trSel.value ? (opt.getAttribute('data-name') || opt.text.trim()) : '',
            price: Number(price.toFixed(2)),
            units: units,
            disc_pct: Number(discPct.toFixed(2)),
            disc: Number(disc.toFixed(2)),
            net_amount: Number(netAmount.toFixed(2)),
            total: Number(total.toFixed(2)),
            notes: (row.querySelector('.tp-notes-input')?.value || '').trim()
        };
        if (row.dataset.sourceTpVisitId) {
            outObj.source_tp_visit_id = parseInt(row.dataset.sourceTpVisitId, 10) || 0;
            outObj.source_tp_plan_index = parseInt(row.dataset.sourceTpPlanIndex ?? '-1', 10);
            outObj.source_tp_item_index = parseInt(row.dataset.sourceTpItemIndex ?? '-1', 10);
        }
        return outObj;
    }

    function collectTreatmentPlans() {
        const plans = [];
        document.querySelectorAll('#visitPlansContainer .tp-plan-card').forEach(card => {
            const planName = (card.querySelector('.tp-plan-name-input')?.value || '').trim() || 'Treatment Plan';
            const overallDisc = parseFloat(card.querySelector('.tp-overall-disc-input')?.value || 0) || 0;
            const items = [];
            let sumDisc = 0,
                sumNet = 0,
                sumTotal = 0;

            card.querySelectorAll('.tp-treatment-row').forEach(row => {
                const item = serializeTpRowData(row, false);
                if (!item) return;
                sumDisc += item.disc;
                sumNet += item.net_amount;
                sumTotal += item.total;
                items.push(item);
            });

            if (items.length > 0) {
                plans.push({
                    plan_name: planName,
                    overall_disc_pct: Number(overallDisc.toFixed(2)),
                    totals: {
                        disc: Number(sumDisc.toFixed(2)),
                        net: Number(sumNet.toFixed(2)),
                        total: Number(sumTotal.toFixed(2))
                    },
                    items: items
                });
            }
        });
        return plans;
    }

    function collectTreatmentDoneRows() {
        const items = [];
        document.querySelectorAll('#visitDoneRowsContainer .tp-treatment-row').forEach(row => {
            const item = serializeTpRowData(row, false);
            if (item) items.push(item);
        });
        return items;
    }

    function deleteVisitEntryAjax(entryType, visitId, entryIndex, planIndex, confirmMsg) {
        if (!confirm(confirmMsg)) return;
        const fd = new FormData();
        fd.append('action', 'delete_patient_visit');
        fd.append('entry_type', entryType);
        fd.append('visit_id', visitId);
        if (planIndex !== null && planIndex !== undefined) fd.append('plan_index', planIndex);
        fd.append('entry_index', entryIndex);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    showToast(data.message || 'Failed to delete item.', 'error');
                }
            })
            .catch(() => showToast('Server error while deleting item.', 'error'));
    }

    function toggleAllTpSavedCheckboxes(masterChk) {
        const checked = !!(masterChk && masterChk.checked);
        document.querySelectorAll('#savedTreatmentPlansSection .tp-saved-row-chk').forEach(chk => {
            chk.checked = checked;
        });
        onTpSavedCheckboxChange();
    }

    function onTpSavedCheckboxChange() {
        const allChks = Array.from(document.querySelectorAll('#savedTreatmentPlansSection .tp-saved-row-chk'));
        const checkedChks = allChks.filter(c => c.checked);
        const btn = document.getElementById('btnCopyToTreatmentDone');
        const masterChk = document.querySelector('#savedTreatmentPlansSection .tp-saved-chk-all');
        if (btn) btn.classList.toggle('d-none', checkedChks.length === 0);
        if (masterChk) masterChk.checked = allChks.length > 0 && checkedChks.length === allChks.length;
    }

    function copySelectedPlansToTreatmentDone() {
        const checkedChks = Array.from(document.querySelectorAll('#savedTreatmentPlansSection .tp-saved-row-chk:checked'));
        if (checkedChks.length === 0) return;

        const doneBody = document.getElementById('visitBody_treatment_done');
        if (doneBody && doneBody.classList.contains('d-none')) {
            toggleVisitSection('treatment_done');
        }

        const doneContainer = document.getElementById('visitDoneRowsContainer');
        if (doneContainer) {
            const existingRows = Array.from(doneContainer.querySelectorAll('.tp-treatment-row'));
            if (existingRows.length === 1) {
                const onlyRow = existingRows[0];
                const hasTr = !!onlyRow.querySelector('.tp-treatment-select')?.value;
                const hasTooth = !!(onlyRow.querySelector('.tp-tooth-input')?.value || '').trim();
                const hasNotes = !!(onlyRow.querySelector('.tp-notes-input')?.value || '').trim();
                if (!hasTr && !hasTooth && !hasNotes) {
                    doneContainer.innerHTML = '';
                }
            }
        }

        checkedChks.forEach(chk => {
            let itemData = {};
            try {
                itemData = JSON.parse(chk.getAttribute('data-item') || '{}');
            } catch (err) {
                itemData = {};
            }
            const priceVal = parseFloat(itemData.price || 0) || 0;
            const unitsVal = Math.max(1, parseFloat(itemData.units || 1) || 1);
            const gross = priceVal * unitsVal;
            const discAmt = parseFloat(itemData.disc || 0) || 0;
            let discPctVal = parseFloat(itemData.disc_pct);
            if (isNaN(discPctVal) || (discPctVal === 0 && discAmt > 0 && gross > 0)) {
                discPctVal = (discAmt / gross) * 100;
            }

            addTreatmentDoneRow({
                doctor_id: itemData.doctor_id || chk.getAttribute('data-doc-id') || '',
                tooth: itemData.tooth || '',
                treatment_id: itemData.treatment_id || '',
                treatment_name: itemData.treatment_name || '',
                price: priceVal,
                units: unitsVal,
                disc_pct: discPctVal || 0,
                notes: itemData.notes || '',
                source_tp_visit_id: parseInt(chk.getAttribute('data-visit-id') || '0', 10),
                source_tp_plan_index: parseInt(chk.getAttribute('data-plan-index') || '-1', 10),
                source_tp_item_index: parseInt(chk.getAttribute('data-item-index') || '-1', 10)
            });
            chk.checked = false;
        });

        onTpSavedCheckboxChange();
        if (doneBody) {
            doneBody.scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });
        }
        showToast('Treatment copied to Treatment Done. Click SAVE to confirm.', 'success');
    }

    function deleteSavedTreatmentPlanItem(visitId, planIndex, itemIndex) {
        deleteVisitEntryAjax('treatment_plan', visitId, itemIndex, planIndex, 'Are you sure you want to delete this treatment plan item?');
    }

    function deleteSavedTreatmentDoneItem(visitId, itemIndex) {
        deleteVisitEntryAjax('treatment_done', visitId, itemIndex, null, 'Are you sure you want to delete this treatment done item?');
    }

    function deleteSavedTreatmentPackage(visitId, pkgIndex) {
        deleteVisitEntryAjax('treatment_package', visitId, pkgIndex, null, 'Are you sure you want to delete this package?');
    }

    function deleteSavedTreatmentPackageItem(visitId, pkgIndex, itemIndex) {
        deleteVisitEntryAjax('treatment_package_item', visitId, itemIndex, pkgIndex, 'Are you sure you want to delete this package treatment item?');
    }

    function togglePkgItemStatus(btnEl, visitId, pkgIndex, entryIndex) {
        if (!btnEl || btnEl.disabled) return;
        const currentStatus = btnEl.dataset.status || 'completed';
        const nextStatus = currentStatus === 'in_progress' ? 'completed' : 'in_progress';
        btnEl.disabled = true;

        const fd = new FormData();
        fd.append('action', 'toggle_treatment_package_status');
        fd.append('visit_id', visitId);
        fd.append('pkg_index', pkgIndex);
        fd.append('entry_index', entryIndex);
        fd.append('status', nextStatus);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                btnEl.disabled = false;
                if (data.status === 'success') {
                    const updatedStatus = data.item_status === 'in_progress' ? 'in_progress' : 'completed';
                    const isProg = updatedStatus === 'in_progress';
                    const label = isProg ? 'In Progress' : 'Complete Treatment';
                    btnEl.dataset.status = updatedStatus;
                    btnEl.dataset.tooltip = label;
                    btnEl.setAttribute('aria-label', label);
                    btnEl.classList.toggle('is-in-progress', isProg);
                    btnEl.classList.toggle('is-completed', !isProg);
                    const iconEl = btnEl.querySelector('i');
                    if (iconEl) {
                        iconEl.className = 'fa-solid ' + (isProg ? 'fa-ellipsis' : 'fa-check');
                    }
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Failed to update status.', 'error');
                }
            })
            .catch(() => {
                btnEl.disabled = false;
                showToast('Server error while updating status.', 'error');
            });
    }

    function renderPkgSittingNotesList(visitId, pkgIndex, entryIndex, notesArr, defaultDocId) {
        const rowEl = document.getElementById(`pkgItemRow_${visitId}_${pkgIndex}_${entryIndex}`);
        if (!rowEl) return;
        const notes = Array.isArray(notesArr) ? notesArr : [];
        rowEl.dataset.sittingNotes = JSON.stringify(notes);
        const notesBox = rowEl.querySelector('.pkg-sitting-notes-list');
        if (!notesBox) return;
        notesBox.innerHTML = '';

        notes.forEach((sn, snIdx) => {
            const line = document.createElement('div');
            line.className = 'pkg-sitting-note-line';
            if (sn.doctor_name) line.title = sn.doctor_name;
            const dFmt = sn.date_formatted || sn.date || '-';
            const docFallback = parseInt(sn.doctor_id || defaultDocId || 0, 10) || 0;
            line.innerHTML = `
                <span class="pkg-sitting-note-date">${escapeHtml(dFmt)}</span>
                <span class="pkg-sitting-note-text">${escapeHtml(sn.note || '').replace(/\n/g, '<br>')}</span>
                <span class="pkg-sitting-note-actions no-print">
                    <button type="button" class="pkg-sitting-note-btn edit-btn" onclick="openPkgSittingNoteEditModal(${visitId}, ${pkgIndex}, ${entryIndex}, ${snIdx}, ${docFallback})" title="Edit Sitting Note">
                        <i class="fa-regular fa-pen-to-square"></i>
                    </button>
                    <button type="button" class="pkg-sitting-note-btn delete-btn" onclick="deletePkgSittingNote(${visitId}, ${pkgIndex}, ${entryIndex}, ${snIdx})" title="Delete Sitting Note">
                        <i class="fa-regular fa-trash-can"></i>
                    </button>
                </span>
            `;
            notesBox.appendChild(line);
        });
        notesBox.classList.toggle('d-none', notes.length === 0);
    }

    function openPkgSittingNoteModal(visitId, pkgIndex, entryIndex, defaultDocId) {
        const modal = document.getElementById('pkgSittingNoteModal');
        if (!modal) return;
        document.getElementById('pkgSittingModalTitle').innerText = 'Add Treatment Note';
        document.getElementById('pkgSnVisitId').value = visitId;
        document.getElementById('pkgSnPkgIndex').value = pkgIndex;
        document.getElementById('pkgSnEntryIndex').value = entryIndex;
        document.getElementById('pkgSnEditIndex').value = -1;

        const docSel = document.getElementById('pkgSnDoctorSelect');
        if (docSel) {
            if (defaultDocId && docSel.querySelector(`option[value="${defaultDocId}"]`)) {
                docSel.value = String(defaultDocId);
            } else if (docSel.options.length > 1) {
                docSel.selectedIndex = 1;
            }
        }
        const dateIn = document.getElementById('pkgSnDateInput');
        if (dateIn) dateIn.value = new Date().toISOString().slice(0, 10);

        const noteTa = document.getElementById('pkgSnNoteTextarea');
        if (noteTa) noteTa.value = '';
        const tplChk = document.getElementById('pkgSnSaveTemplateChk');
        if (tplChk) tplChk.checked = false;

        modal.classList.remove('d-none');
        if (noteTa) setTimeout(() => noteTa.focus(), 40);
    }

    function openPkgSittingNoteEditModal(visitId, pkgIndex, entryIndex, noteIndex, defaultDocId) {
        const rowEl = document.getElementById(`pkgItemRow_${visitId}_${pkgIndex}_${entryIndex}`);
        let notes = [];
        try {
            notes = rowEl && rowEl.dataset.sittingNotes ? JSON.parse(rowEl.dataset.sittingNotes) : [];
        } catch (e) {
            notes = [];
        }
        const item = Array.isArray(notes) ? notes[noteIndex] : null;
        if (!item) return;

        const modal = document.getElementById('pkgSittingNoteModal');
        if (!modal) return;
        document.getElementById('pkgSittingModalTitle').innerText = 'Update Treatment Note';
        document.getElementById('pkgSnVisitId').value = visitId;
        document.getElementById('pkgSnPkgIndex').value = pkgIndex;
        document.getElementById('pkgSnEntryIndex').value = entryIndex;
        document.getElementById('pkgSnEditIndex').value = noteIndex;

        const docSel = document.getElementById('pkgSnDoctorSelect');
        const targetDocId = item.doctor_id || defaultDocId;
        if (docSel) {
            if (targetDocId && docSel.querySelector(`option[value="${targetDocId}"]`)) {
                docSel.value = String(targetDocId);
            } else if (docSel.options.length > 1) {
                docSel.selectedIndex = 1;
            }
        }
        const dateIn = document.getElementById('pkgSnDateInput');
        if (dateIn) dateIn.value = item.date || new Date().toISOString().slice(0, 10);

        const noteTa = document.getElementById('pkgSnNoteTextarea');
        if (noteTa) noteTa.value = item.note || '';
        const tplChk = document.getElementById('pkgSnSaveTemplateChk');
        if (tplChk) tplChk.checked = false;

        modal.classList.remove('d-none');
        if (noteTa) setTimeout(() => noteTa.focus(), 40);
    }

    function closePkgSittingNoteModal() {
        const modal = document.getElementById('pkgSittingNoteModal');
        if (modal) modal.classList.add('d-none');
    }

    function savePkgSittingNote(e) {
        e.preventDefault();
        const visitId = document.getElementById('pkgSnVisitId').value;
        const pkgIndex = document.getElementById('pkgSnPkgIndex').value;
        const entryIndex = document.getElementById('pkgSnEntryIndex').value;
        const noteIndex = parseInt(document.getElementById('pkgSnEditIndex')?.value ?? -1, 10);
        const docId = document.getElementById('pkgSnDoctorSelect')?.value || '';
        const noteDate = document.getElementById('pkgSnDateInput')?.value || '';
        const noteText = (document.getElementById('pkgSnNoteTextarea')?.value || '').trim();
        const saveTpl = document.getElementById('pkgSnSaveTemplateChk')?.checked ? '1' : '0';

        if (!docId || !noteDate || !noteText) {
            showToast('Please select Doctor, Date, and enter a Note.', 'error');
            return;
        }

        const btn = document.getElementById('btnSavePkgSittingNote');
        const origText = btn ? btn.innerText : 'SAVE';
        if (btn) {
            btn.innerText = 'SAVING...';
            btn.disabled = true;
        }

        const isEdit = !isNaN(noteIndex) && noteIndex >= 0;
        const fd = new FormData();
        fd.append('action', isEdit ? 'update_treatment_package_sitting_note' : 'add_treatment_package_sitting_note');
        fd.append('visit_id', visitId);
        fd.append('pkg_index', pkgIndex);
        fd.append('entry_index', entryIndex);
        if (isEdit) fd.append('note_index', noteIndex);
        fd.append('doctor_id', docId);
        fd.append('note_date', noteDate);
        fd.append('note_text', noteText);
        fd.append('save_as_template', saveTpl);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (btn) {
                    btn.innerText = origText;
                    btn.disabled = false;
                }
                if (data.status === 'success') {
                    renderPkgSittingNotesList(visitId, pkgIndex, entryIndex, data.sitting_notes || [], docId);
                    closePkgSittingNoteModal();
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Failed to save sitting note.', 'error');
                }
            })
            .catch(() => {
                if (btn) {
                    btn.innerText = origText;
                    btn.disabled = false;
                }
                showToast('Server error while saving sitting note.', 'error');
            });
    }

    function deletePkgSittingNote(visitId, pkgIndex, entryIndex, noteIndex) {
        if (!confirm('Are you sure you want to delete this sitting note?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_treatment_package_sitting_note');
        fd.append('visit_id', visitId);
        fd.append('pkg_index', pkgIndex);
        fd.append('entry_index', entryIndex);
        fd.append('note_index', noteIndex);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    renderPkgSittingNotesList(visitId, pkgIndex, entryIndex, data.sitting_notes || [], 0);
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Failed to delete sitting note.', 'error');
                }
            })
            .catch(() => showToast('Server error while deleting sitting note.', 'error'));
    }

    function openPkgTeethModal(triggerEl, visitId, pkgIndex, entryIndex) {
        const modal = document.getElementById('pkgUpdateTeethModal');
        if (!modal) return;
        const rowEl = triggerEl ? triggerEl.closest('tr') : document.getElementById(`pkgItemRow_${visitId}_${pkgIndex}_${entryIndex}`);
        const curTooth = rowEl ? (rowEl.dataset.tooth || '') : '';

        document.getElementById('pkgTeethVisitId').value = visitId;
        document.getElementById('pkgTeethPkgIndex').value = pkgIndex;
        document.getElementById('pkgTeethEntryIndex').value = entryIndex;

        const teethIn = document.getElementById('pkgTeethNumberInput');
        if (teethIn) {
            teethIn.value = curTooth;
            setTimeout(() => {
                openTpTeethDropdownForRow(teethIn);
                teethIn.focus();
            }, 40);
        }
        modal.classList.remove('d-none');
    }

    function closePkgTeethModal() {
        const modal = document.getElementById('pkgUpdateTeethModal');
        if (modal) {
            modal.querySelectorAll('.cn-teeth-dropdown').forEach(dd => dd.classList.add('d-none'));
            modal.classList.add('d-none');
        }
    }

    function savePkgTeethNumbers(e) {
        e.preventDefault();
        const visitId = document.getElementById('pkgTeethVisitId').value;
        const pkgIndex = document.getElementById('pkgTeethPkgIndex').value;
        const entryIndex = document.getElementById('pkgTeethEntryIndex').value;
        const teethVal = (document.getElementById('pkgTeethNumberInput')?.value || '').trim();

        const btn = document.getElementById('btnSavePkgTeeth');
        const origText = btn ? btn.innerText : 'Save';
        if (btn) {
            btn.innerText = 'Saving...';
            btn.disabled = true;
        }

        const fd = new FormData();
        fd.append('action', 'update_treatment_package_teeth');
        fd.append('visit_id', visitId);
        fd.append('pkg_index', pkgIndex);
        fd.append('entry_index', entryIndex);
        fd.append('teeth', teethVal);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (btn) {
                    btn.innerText = origText;
                    btn.disabled = false;
                }
                if (data.status === 'success') {
                    const updatedTooth = data.tooth || '';
                    const rowEl = document.getElementById(`pkgItemRow_${visitId}_${pkgIndex}_${entryIndex}`);
                    if (rowEl) {
                        rowEl.dataset.tooth = updatedTooth;
                        const subEl = rowEl.querySelector('.pkg-saved-tooth-sub');
                        const lblEl = rowEl.querySelector('.pkg-tooth-label');
                        if (lblEl) lblEl.innerText = `[${updatedTooth}]`;
                        if (subEl) subEl.classList.toggle('d-none', updatedTooth === '');
                    }
                    closePkgTeethModal();
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Failed to update teeth numbers.', 'error');
                }
            })
            .catch(() => {
                if (btn) {
                    btn.innerText = origText;
                    btn.disabled = false;
                }
                showToast('Server error while updating teeth numbers.', 'error');
            });
    }

    let currentTdFilesTitle = 'Treatment Files';

    function openTdFilesModalWithMode(mode, visitId, pkgIndex, entryIndex, treatmentName, filesList) {
        const modal = document.getElementById('tdFilesModal');
        if (!modal) return;
        currentTdFilesTitle = (treatmentName || 'Treatment') + ' - Files';
        document.getElementById('tdFilesModalTitle').innerText = currentTdFilesTitle;
        document.getElementById('tdFilesMode').value = mode || 'treatment_done';
        document.getElementById('tdFilesPkgIndex').value = (pkgIndex !== undefined && pkgIndex !== null) ? pkgIndex : -1;
        document.getElementById('tdFilesVisitId').value = visitId;
        document.getElementById('tdFilesEntryIndex').value = entryIndex;
        const inp = document.getElementById('tdFilesInput');
        if (inp) inp.value = '';
        renderTdFilesList(Array.isArray(filesList) ? filesList : []);
        modal.classList.remove('d-none');
    }

    function openTdFilesModal(visitId, entryIndex, treatmentName, filesList) {
        openTdFilesModalWithMode('treatment_done', visitId, -1, entryIndex, treatmentName, filesList);
    }

    function openPkgItemFilesModal(visitId, pkgIndex, entryIndex, treatmentName, filesList) {
        openTdFilesModalWithMode('treatment_package', visitId, pkgIndex, entryIndex, treatmentName, filesList);
    }

    function closeTdFilesModal() {
        const modal = document.getElementById('tdFilesModal');
        if (modal) modal.classList.add('d-none');
    }

    function syncTdFileBadgeCount(visitId, entryIndex, filesList, mode, pkgIndex) {
        const btnId = (mode === 'treatment_package') ?
            ('pkgFileBtn_' + visitId + '_' + pkgIndex + '_' + entryIndex) :
            ('tdFileBtn_' + visitId + '_' + entryIndex);
        const btn = document.getElementById(btnId);
        if (!btn) return;
        const list = Array.isArray(filesList) ? filesList : [];
        let badge = btn.querySelector('.td-file-count-badge');
        if (list.length > 0) {
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'badge bg-primary rounded-pill td-file-count-badge';
                btn.appendChild(badge);
            }
            badge.innerText = list.length;
        } else if (badge) {
            badge.remove();
        }
        const cleanTitle = currentTdFilesTitle.replace(/\s*-\s*Files$/, '');
        if (mode === 'treatment_package') {
            btn.onclick = () => openPkgItemFilesModal(visitId, pkgIndex, entryIndex, cleanTitle, list);
        } else {
            btn.onclick = () => openTdFilesModal(visitId, entryIndex, cleanTitle, list);
        }
    }

    function renderTdFilesList(filesList) {
        const box = document.getElementById('tdFilesListContainer');
        if (!box) return;
        if (!filesList || filesList.length === 0) {
            box.innerHTML = '<div class="text-center text-muted py-3 font-size-80">No files uploaded yet.</div>';
            return;
        }
        box.innerHTML = '';
        filesList.forEach((f, idx) => {
            const sizeKb = f.size ? (Math.max(1, Math.round(f.size / 1024)) + ' KB') : '';
            const metaText = [sizeKb, f.uploaded_at || ''].filter(Boolean).join(' • ');
            const row = document.createElement('div');
            row.className = 'td-file-row';
            row.innerHTML = `
                <div class="d-flex flex-column min-w-0">
                    <a href="${APP_BASE_URL}/${escapeHtml(f.path || '')}" target="_blank" class="td-file-link">
                        <i class="fa-regular fa-file me-1"></i> ${escapeHtml(f.name || 'File')}
                    </a>
                    ${metaText ? `<span class="td-file-meta">${escapeHtml(metaText)}</span>` : ''}
                </div>
                <button type="button" class="tp-row-remove-btn" onclick="deleteTdFile(${idx})" title="Delete File">
                    <i class="fa-regular fa-trash-can"></i>
                </button>
            `;
            box.appendChild(row);
        });
    }

    function uploadTdFiles(e) {
        e.preventDefault();
        const mode = document.getElementById('tdFilesMode')?.value || 'treatment_done';
        const pkgIndex = document.getElementById('tdFilesPkgIndex')?.value || -1;
        const visitId = document.getElementById('tdFilesVisitId').value;
        const entryIndex = document.getElementById('tdFilesEntryIndex').value;
        const inp = document.getElementById('tdFilesInput');
        if (!inp || !inp.files || inp.files.length === 0) {
            showToast('Please select file(s) to upload.', 'error');
            return;
        }

        const btn = document.getElementById('btnUploadTdFiles');
        const orig = btn.innerHTML;
        btn.innerHTML = 'Uploading...';
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', mode === 'treatment_package' ? 'upload_treatment_package_files' : 'upload_treatment_done_files');
        if (mode === 'treatment_package') {
            fd.append('pkg_index', pkgIndex);
        }
        fd.append('visit_id', visitId);
        fd.append('entry_index', entryIndex);
        Array.from(inp.files).forEach(file => fd.append('files[]', file));

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                btn.innerHTML = orig;
                btn.disabled = false;
                if (data.status === 'success') {
                    inp.value = '';
                    const updated = data.files || [];
                    renderTdFilesList(updated);
                    syncTdFileBadgeCount(visitId, entryIndex, updated, mode, pkgIndex);
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Upload failed.', 'error');
                }
            })
            .catch(() => {
                btn.innerHTML = orig;
                btn.disabled = false;
                showToast('Server error while uploading files.', 'error');
            });
    }

    function deleteTdFile(fileIndex) {
        if (!confirm('Are you sure you want to delete this file?')) return;
        const mode = document.getElementById('tdFilesMode')?.value || 'treatment_done';
        const pkgIndex = document.getElementById('tdFilesPkgIndex')?.value || -1;
        const visitId = document.getElementById('tdFilesVisitId').value;
        const entryIndex = document.getElementById('tdFilesEntryIndex').value;
        const fd = new FormData();
        fd.append('action', mode === 'treatment_package' ? 'delete_treatment_package_file' : 'delete_treatment_done_file');
        if (mode === 'treatment_package') {
            fd.append('pkg_index', pkgIndex);
        }
        fd.append('visit_id', visitId);
        fd.append('entry_index', entryIndex);
        fd.append('file_index', fileIndex);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    const updated = data.files || [];
                    renderTdFilesList(updated);
                    syncTdFileBadgeCount(visitId, entryIndex, updated, mode, pkgIndex);
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Failed to delete file.', 'error');
                }
            })
            .catch(() => showToast('Server error while deleting file.', 'error'));
    }

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.tp-row-doc-wrap')) {
            document.querySelectorAll('.tp-row-doc-popover').forEach(p => p.classList.add('d-none'));
        }
        if (!e.target.closest('.tp-tooth-picker-wrap') && !e.target.closest('.cn-teeth-picker-wrap')) {
            document.querySelectorAll('.cn-teeth-dropdown').forEach(dd => dd.classList.add('d-none'));
        }
    });

    function getSelectedPackageIds(excludeSelectEl) {
        const container = document.getElementById('visitPackageCardsContainer');
        const used = new Set();
        if (!container) return used;
        container.querySelectorAll('.pkg-select').forEach(sel => {
            if (excludeSelectEl && sel === excludeSelectEl) return;
            if (sel.value) used.add(sel.value);
        });
        return used;
    }

    function hasUnselectedPackageOptions() {
        const container = document.getElementById('visitPackageCardsContainer');
        if (!container) return false;
        const firstSel = container.querySelector('.pkg-select');
        if (!firstSel) return false;
        const used = getSelectedPackageIds(null);
        return Array.from(firstSel.options).some(opt => opt.value && !used.has(opt.value));
    }

    function refreshPackageDropdownAvailability() {
        const container = document.getElementById('visitPackageCardsContainer');
        if (!container) return;
        container.querySelectorAll('.pkg-select').forEach(sel => {
            const usedElsewhere = getSelectedPackageIds(sel);
            Array.from(sel.options).forEach(opt => {
                if (!opt.value) {
                    opt.disabled = false;
                    opt.style.display = '';
                    return;
                }
                const isTaken = usedElsewhere.has(opt.value);
                opt.disabled = isTaken;
                opt.style.display = isTaken ? 'none' : '';
            });
        });
    }

    function addVisitPackageCard() {
        const container = document.getElementById('visitPackageCardsContainer');
        const tpl = document.getElementById('pkgEntryCardTemplate');
        if (!container || !tpl) return null;
        const frag = tpl.content.cloneNode(true);
        container.appendChild(frag);
        const card = container.lastElementChild;
        if (typeof initSearchableSelects === 'function') {
            initSearchableSelects();
        }
        refreshPackageDropdownAvailability();
        return card;
    }

    function removeOrClearPackageCard(btnEl) {
        const card = btnEl ? btnEl.closest('.pkg-entry-card') : null;
        const container = document.getElementById('visitPackageCardsContainer');
        if (!card || !container) return;

        const cards = Array.from(container.querySelectorAll('.pkg-entry-card'));
        if (cards.length > 1) {
            card.remove();
            refreshPackageDropdownAvailability();
            const remaining = Array.from(container.querySelectorAll('.pkg-entry-card'));
            const lastCard = remaining[remaining.length - 1];
            const lastSel = lastCard ? lastCard.querySelector('.pkg-select') : null;
            if (lastSel && lastSel.value && hasUnselectedPackageOptions()) {
                addVisitPackageCard();
            }
        } else {
            const sel = card.querySelector('.pkg-select');
            if (sel) {
                sel.value = '';
                sel.dispatchEvent(new Event('change'));
            }
            refreshPackageDropdownAvailability();
        }
    }

    function onVisitPackageSelectChange(selectEl) {
        const card = selectEl ? selectEl.closest('.pkg-entry-card') : null;
        const container = document.getElementById('visitPackageCardsContainer');
        if (!card || !container) return;

        const opt = selectEl && selectEl.selectedIndex >= 0 ? selectEl.options[selectEl.selectedIndex] : null;
        const pkgId = selectEl ? selectEl.value : '';
        const pkgNetCharges = opt && pkgId ? (parseFloat(opt.getAttribute('data-charges') || 0) || 0) : 0;

        const detailsBox = card.querySelector('.pkg-details-box');
        const itemsContainer = card.querySelector('.pkg-items-container');
        if (!detailsBox || !itemsContainer) return;

        if (!pkgId) {
            itemsContainer.innerHTML = '';
            detailsBox.classList.add('d-none');
            refreshPackageDropdownAvailability();
            return;
        }

        const pkgItems = Array.isArray(visitPackageItemsMaster[pkgId]) ? visitPackageItemsMaster[pkgId] : [];
        itemsContainer.innerHTML = '';
        let sumPrice = 0;

        pkgItems.forEach(item => {
            const itemPrice = parseFloat(item.price || 0) || 0;
            sumPrice += itemPrice;

            const row = document.createElement('div');
            row.className = 'pkg-item-row';
            row.dataset.treatmentId = item.treatment_id || '';
            row.dataset.treatmentName = item.treatment_name || '';
            row.dataset.price = itemPrice.toFixed(2);
            row.innerHTML = `
                <div class="tp-tooth-picker-wrap">
                    <input type="text" class="outline-input tp-tooth-input" placeholder="Teeth" autocomplete="off" onfocus="openTpTeethDropdownForRow(this)" onclick="event.stopPropagation(); openTpTeethDropdownForRow(this);" oninput="onTpToothTextInput(this)">
                </div>
                <div class="pkg-item-name">${escapeHtml(item.treatment_name || '-')}</div>
                <div class="pkg-item-num">${itemPrice.toFixed(2)}</div>
                <div class="pkg-item-num">${itemPrice.toFixed(2)}</div>
            `;

            const toothWrap = row.querySelector('.tp-tooth-picker-wrap');
            if (toothWrap) {
                let hoverTimer = null;
                toothWrap.addEventListener('mouseenter', () => {
                    if (hoverTimer) {
                        clearTimeout(hoverTimer);
                        hoverTimer = null;
                    }
                    openTpTeethDropdownForRow(toothWrap);
                });
                toothWrap.addEventListener('mouseleave', () => {
                    if (hoverTimer) clearTimeout(hoverTimer);
                    hoverTimer = setTimeout(() => {
                        const dd = toothWrap.querySelector('.cn-teeth-dropdown');
                        if (dd) dd.classList.add('d-none');
                    }, 120);
                });
            }

            itemsContainer.appendChild(row);
        });

        const netAmount = pkgNetCharges > 0 ? pkgNetCharges : sumPrice;
        const discountAmt = sumPrice > netAmount ? (sumPrice - netAmount) : 0;

        const sumPriceEl = card.querySelector('.pkg-sum-price');
        const sumTotalEl = card.querySelector('.pkg-sum-total');
        const sumDiscEl = card.querySelector('.pkg-sum-discount');
        const sumNetEl = card.querySelector('.pkg-sum-net');

        if (sumPriceEl) sumPriceEl.innerText = sumPrice.toFixed(2);
        if (sumTotalEl) sumTotalEl.innerText = sumPrice.toFixed(2);
        if (sumDiscEl) sumDiscEl.innerText = discountAmt.toFixed(2);
        if (sumNetEl) sumNetEl.innerText = netAmount.toFixed(2);

        detailsBox.classList.remove('d-none');
        refreshPackageDropdownAvailability();

        // Auto-append another empty Select Package card below if selecting on the last card and unselected packages remain
        const allCards = Array.from(container.querySelectorAll('.pkg-entry-card'));
        if (allCards[allCards.length - 1] === card && hasUnselectedPackageOptions()) {
            addVisitPackageCard();
        }
    }

    function collectVisitPackages() {
        const packages = [];
        const names = [];
        let firstPkgId = 0;
        let grandNetTotal = 0;

        document.querySelectorAll('#visitPackageCardsContainer .pkg-entry-card').forEach(card => {
            const sel = card.querySelector('.pkg-select');
            if (!sel || !sel.value) return;
            const opt = sel.options[sel.selectedIndex];
            const pkgId = parseInt(sel.value, 10) || 0;
            const pkgName = opt ? (opt.getAttribute('data-name') || opt.text.trim()) : '';
            const totalPrice = parseFloat(card.querySelector('.pkg-sum-total')?.innerText || 0) || 0;
            const discount = parseFloat(card.querySelector('.pkg-sum-discount')?.innerText || 0) || 0;
            const netAmount = parseFloat(card.querySelector('.pkg-sum-net')?.innerText || 0) || 0;

            const items = [];
            card.querySelectorAll('.pkg-item-row').forEach(r => {
                items.push({
                    tooth: (r.querySelector('.tp-tooth-input')?.value || '').trim(),
                    treatment_id: r.dataset.treatmentId || '',
                    treatment_name: r.dataset.treatmentName || '',
                    price: parseFloat(r.dataset.price || 0) || 0
                });
            });

            if (firstPkgId === 0) firstPkgId = pkgId;
            if (pkgName) names.push(pkgName);
            grandNetTotal += netAmount;

            packages.push({
                package_id: pkgId,
                package_name: pkgName,
                total_price: Number(totalPrice.toFixed(2)),
                discount: Number(discount.toFixed(2)),
                net_amount: Number(netAmount.toFixed(2)),
                items: items
            });
        });

        const hidId = document.getElementById('visitPackageIdHidden');
        const hidName = document.getElementById('visitPackageNameHidden');
        const hidChg = document.getElementById('visitPackageChargesHidden');
        const hidDet = document.getElementById('visitPackageDetailsJson');
        if (hidId) hidId.value = firstPkgId;
        if (hidName) hidName.value = names.join(', ');
        if (hidChg) hidChg.value = grandNetTotal.toFixed(2);
        if (hidDet) hidDet.value = JSON.stringify(packages);
        return packages;
    }

    let rxRadioCounter = 0;

    function addVisitRxRow(preset) {
        const container = document.getElementById('visitRxRowsContainer');
        const tpl = document.getElementById('visitRxCardTemplate');
        if (!container || !tpl) return null;

        const frag = tpl.content.cloneNode(true);
        container.appendChild(frag);
        const card = container.lastElementChild;
        if (!card) return null;

        rxRadioCounter++;
        const radioName = 'rx_mode_' + rxRadioCounter;
        const schedRadio = card.querySelector('.rx-mode-schedule');
        const sosRadio = card.querySelector('.rx-mode-sos');
        if (schedRadio) schedRadio.name = radioName;
        if (sosRadio) sosRadio.name = radioName;

        // Default row doctor to active Visit Doctor
        const visitDocId = document.getElementById('visitDoctorSelect')?.value || '';
        const docHid = card.querySelector('.rx-row-doc-id');
        const docSel = card.querySelector('.rx-row-doc-select');
        const docBtn = card.querySelector('.tp-row-doc-btn');
        const targetDocId = (preset && preset.doctor_id) ? String(preset.doctor_id) : String(visitDocId);
        if (docSel && targetDocId && docSel.querySelector(`option[value="${targetDocId}"]`)) {
            docSel.value = targetDocId;
        }
        if (docHid && docSel) docHid.value = docSel.value;
        if (docBtn && docSel && docSel.selectedIndex >= 0) {
            docBtn.title = docSel.options[docSel.selectedIndex].text.trim();
        }

        if (typeof initSearchableSelects === 'function') {
            initSearchableSelects();
        }

        if (preset) {
            const drugSel = card.querySelector('.rx-drug-select');
            if (drugSel) {
                let matchedVal = '';
                if (preset.drug_id && drugSel.querySelector(`option[value="${preset.drug_id}"]`)) {
                    matchedVal = String(preset.drug_id);
                } else if (preset.drug_name) {
                    const targetNm = String(preset.drug_name).trim().toLowerCase();
                    const foundOpt = Array.from(drugSel.options).find(o => {
                        const oNm = (o.getAttribute('data-name') || o.text || '').trim().toLowerCase();
                        return oNm === targetNm || oNm.startsWith(targetNm + ' (');
                    });
                    if (foundOpt) matchedVal = foundOpt.value;
                }
                if (matchedVal) {
                    drugSel.value = matchedVal;
                    drugSel.dispatchEvent(new Event('change'));
                }
            }

            if (preset.morning_qty !== undefined) card.querySelector('.rx-morning-input').value = preset.morning_qty || '';
            if (preset.noon_qty !== undefined) card.querySelector('.rx-noon-input').value = preset.noon_qty || '';
            if (preset.night_qty !== undefined) card.querySelector('.rx-night-input').value = preset.night_qty || '';
            if (preset.duration_val !== undefined) card.querySelector('.rx-duration-input').value = preset.duration_val || '';
            if (preset.duration_unit !== undefined && card.querySelector(`.rx-duration-unit-select option[value="${preset.duration_unit}"]`)) {
                card.querySelector('.rx-duration-unit-select').value = preset.duration_unit;
            }
            if (preset.food !== undefined && card.querySelector(`.rx-food-select option[value="${preset.food}"]`)) {
                card.querySelector('.rx-food-select').value = preset.food;
            }
            if (preset.language !== undefined && card.querySelector(`.rx-language-select option[value="${preset.language}"]`)) {
                card.querySelector('.rx-language-select').value = preset.language;
            }
            if (preset.instruction !== undefined) card.querySelector('.rx-instruction-input').value = preset.instruction || '';
            if (preset.note !== undefined) card.querySelector('.rx-notes-input').value = preset.note || '';

            const isSos = !!(preset.is_sos || (preset.duration_unit && String(preset.duration_unit).toUpperCase() === 'SOS') || (preset.dosage && String(preset.dosage).trim().toUpperCase() === 'SOS'));
            if (isSos && sosRadio) {
                sosRadio.checked = true;
                onRxModeChange(sosRadio);
            } else if (schedRadio) {
                schedRadio.checked = true;
                onRxModeChange(schedRadio);
            }
            if (preset.total_qty !== undefined && preset.total_qty !== '') {
                card.querySelector('.rx-total-qty-input').value = preset.total_qty;
            }
        }
        return card;
    }

    function removeVisitRxRow(btnEl) {
        const container = document.getElementById('visitRxRowsContainer');
        const card = btnEl ? btnEl.closest('.rx-entry-card') : null;
        if (!container || !card) return;

        if (container.querySelectorAll('.rx-entry-card').length > 1) {
            card.remove();
            return;
        }

        const drugSel = card.querySelector('.rx-drug-select');
        if (drugSel) {
            drugSel.value = '';
            drugSel.dispatchEvent(new Event('change'));
        }
        ['.rx-morning-input', '.rx-noon-input', '.rx-night-input', '.rx-duration-input', '.rx-total-qty-input', '.rx-instruction-input', '.rx-notes-input'].forEach(sel => {
            const el = card.querySelector(sel);
            if (el) el.value = '';
        });
        const unitSel = card.querySelector('.rx-duration-unit-select');
        if (unitSel) unitSel.value = '';
        const foodSel = card.querySelector('.rx-food-select');
        if (foodSel) foodSel.value = '';
        const langSel = card.querySelector('.rx-language-select');
        if (langSel) langSel.value = 'English';
        const schedRadio = card.querySelector('.rx-mode-schedule');
        if (schedRadio) {
            schedRadio.checked = true;
            onRxModeChange(schedRadio);
        }
    }

    function onRxRowDocSelectChange(selEl) {
        const wrap = selEl ? selEl.closest('.tp-row-doc-wrap') : null;
        if (!wrap) return;
        const hid = wrap.querySelector('.rx-row-doc-id');
        const btn = wrap.querySelector('.tp-row-doc-btn');
        const opt = selEl.options[selEl.selectedIndex];
        if (hid) hid.value = selEl.value;
        if (btn && opt) btn.title = opt.text.trim();
        const pop = wrap.querySelector('.tp-row-doc-popover');
        if (pop) pop.classList.add('d-none');
    }

    function onRxDrugChange(selectEl) {
        const card = selectEl ? selectEl.closest('.rx-entry-card') : null;
        if (!card) return;
        const drugId = selectEl.value;
        if (!drugId) return;

        const drug = visitDrugsMaster.find(d => String(d.id) === String(drugId));
        if (!drug) return;

        card.querySelector('.rx-morning-input').value = drug.morning_qty || '';
        card.querySelector('.rx-noon-input').value = drug.noon_qty || '';
        card.querySelector('.rx-night-input').value = drug.night_qty || '';
        card.querySelector('.rx-duration-input').value = drug.duration_val || '';

        const unitSel = card.querySelector('.rx-duration-unit-select');
        const isSos = String(drug.duration_unit || '').trim().toUpperCase() === 'SOS';
        if (unitSel) {
            unitSel.value = (!isSos && drug.duration_unit && unitSel.querySelector(`option[value="${drug.duration_unit}"]`)) ?
                drug.duration_unit :
                '';
        }

        const foodSel = card.querySelector('.rx-food-select');
        if (foodSel) {
            foodSel.value = (drug.food && foodSel.querySelector(`option[value="${drug.food}"]`)) ? drug.food : '';
        }

        const langSel = card.querySelector('.rx-language-select');
        if (langSel) {
            langSel.value = (drug.language && langSel.querySelector(`option[value="${drug.language}"]`)) ? drug.language : 'English';
        }

        card.querySelector('.rx-instruction-input').value = drug.instruction || '';
        card.querySelector('.rx-notes-input').value = drug.notes || '';

        const sosRadio = card.querySelector('.rx-mode-sos');
        const schedRadio = card.querySelector('.rx-mode-schedule');
        if (isSos && sosRadio) {
            sosRadio.checked = true;
            onRxModeChange(sosRadio);
            card.querySelector('.rx-total-qty-input').value = drug.total_qty || '';
        } else if (schedRadio) {
            schedRadio.checked = true;
            onRxModeChange(schedRadio);
            if (drug.total_qty) {
                card.querySelector('.rx-total-qty-input').value = drug.total_qty;
            } else {
                recalcRxRowQty(schedRadio);
            }
        }
    }

    function onRxModeChange(radioEl) {
        const card = radioEl ? radioEl.closest('.rx-entry-card') : null;
        if (!card) return;
        const isSos = !!(card.querySelector('.rx-mode-sos')?.checked);
        const disableSelectors = ['.rx-morning-input', '.rx-noon-input', '.rx-night-input', '.rx-duration-input', '.rx-duration-unit-select'];
        disableSelectors.forEach(sel => {
            const el = card.querySelector(sel);
            if (!el) return;
            el.disabled = isSos;
            el.classList.toggle('rx-field-disabled', isSos);
            if (isSos) {
                el.value = '';
            }
        });
        const totalEl = card.querySelector('.rx-total-qty-input');
        if (isSos && totalEl) {
            totalEl.value = '';
        }
        if (!isSos) {
            recalcRxRowQty(radioEl);
        }
    }

    function recalcRxRowQty(elInsideCard) {
        const card = elInsideCard ? elInsideCard.closest('.rx-entry-card') : null;
        if (!card) return;
        if (card.querySelector('.rx-mode-sos')?.checked) return;

        const m = parseFloat(card.querySelector('.rx-morning-input')?.value || 0) || 0;
        const n = parseFloat(card.querySelector('.rx-noon-input')?.value || 0) || 0;
        const ni = parseFloat(card.querySelector('.rx-night-input')?.value || 0) || 0;
        const dailyDose = m + n + ni;

        const dVal = parseFloat(card.querySelector('.rx-duration-input')?.value || 0) || 0;
        const dUnit = card.querySelector('.rx-duration-unit-select')?.value || '';

        let multiplier = 0;
        if (dUnit === 'Days') multiplier = dVal;
        else if (dUnit === 'Weeks') multiplier = dVal * 7;
        else if (dUnit === 'Months') multiplier = dVal * 30;
        else if (dUnit === 'Years') multiplier = dVal * 365;

        const totalEl = card.querySelector('.rx-total-qty-input');
        if (totalEl && dailyDose > 0 && multiplier > 0) {
            const calc = dailyDose * multiplier;
            totalEl.value = Number.isInteger(calc) ? calc : calc.toFixed(2);
        }
    }

    function applyVisitRxTemplate(selectEl) {
        const opt = selectEl.options[selectEl.selectedIndex];
        if (!opt || !selectEl.value) return;
        const rawAttr = (opt.getAttribute('data-rx') || '').trim();
        let items = [];
        try {
            const parsed = JSON.parse(rawAttr || '[]');
            items = Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            items = rawAttr.split(',').map(s => s.trim()).filter(Boolean).map(name => ({
                drug_name: name
            }));
        }
        const container = document.getElementById('visitRxRowsContainer');
        if (!container) return;
        if (items.length > 0) {
            container.innerHTML = '';
            items.forEach(item => {
                if (typeof item === 'string') {
                    addVisitRxRow({
                        drug_name: item
                    });
                } else {
                    addVisitRxRow({
                        drug_id: item.drug_id || '',
                        drug_name: item.drug_name || item.medicine || '',
                        morning_qty: item.morning_qty,
                        noon_qty: item.noon_qty,
                        night_qty: item.night_qty,
                        duration_val: item.duration_val,
                        duration_unit: item.duration_unit,
                        total_qty: item.total_qty,
                        food: item.food,
                        language: item.language,
                        instruction: item.instruction || item.instructions,
                        note: item.notes || item.note
                    });
                }
            });
        }
    }

    function formatVisitInstEditor(btnEl, command) {
        const box = btnEl ? btnEl.closest('.instruction-editor-box') : null;
        const editor = box ? box.querySelector('.inst-editor-content') : null;
        if (!editor) return;
        editor.focus();
        document.execCommand(command, false, null);
    }

    function addVisitInstructionCard() {
        const container = document.getElementById('visitInstructionsContainer');
        const tpl = document.getElementById('visitInstructionCardTemplate');
        if (!container || !tpl) return null;
        const frag = tpl.content.cloneNode(true);
        container.appendChild(frag);
        const card = container.lastElementChild;
        if (typeof initSearchableSelects === 'function') {
            initSearchableSelects();
        }
        return card;
    }

    function removeOrClearInstructionCard(btnEl) {
        const container = document.getElementById('visitInstructionsContainer');
        const card = btnEl ? btnEl.closest('.inst-entry-card') : null;
        if (!container || !card) return;

        const cards = Array.from(container.querySelectorAll('.inst-entry-card'));
        if (cards.length > 1) {
            card.remove();
            const remaining = Array.from(container.querySelectorAll('.inst-entry-card'));
            const lastCard = remaining[remaining.length - 1];
            const lastSel = lastCard ? lastCard.querySelector('.inst-template-select') : null;
            const lastTxt = lastCard ? (lastCard.querySelector('.inst-editor-content')?.innerText || '').trim() : '';
            if ((lastSel && lastSel.value) || lastTxt !== '') {
                addVisitInstructionCard();
            }
            return;
        }

        const sel = card.querySelector('.inst-template-select');
        const editor = card.querySelector('.inst-editor-content');
        if (editor) editor.innerHTML = '';
        if (sel) {
            sel.value = '';
            sel.dispatchEvent(new Event('change'));
        }
    }

    function onVisitInstructionSelectChange(selectEl) {
        const card = selectEl ? selectEl.closest('.inst-entry-card') : null;
        const container = document.getElementById('visitInstructionsContainer');
        if (!card || !container) return;

        const opt = selectEl.selectedIndex >= 0 ? selectEl.options[selectEl.selectedIndex] : null;
        const editor = card.querySelector('.inst-editor-content');
        if (!selectEl.value) {
            if (editor) editor.innerHTML = '';
            return;
        }

        const textVal = opt ? (opt.getAttribute('data-text') || '') : '';
        if (editor && textVal) {
            editor.innerHTML = textVal;
        }

        const allCards = Array.from(container.querySelectorAll('.inst-entry-card'));
        if (allCards[allCards.length - 1] === card) {
            addVisitInstructionCard();
        }
    }

    function onVisitInstructionEditorBlur(editorEl) {
        const card = editorEl ? editorEl.closest('.inst-entry-card') : null;
        const container = document.getElementById('visitInstructionsContainer');
        if (!card || !container) return;
        const val = (editorEl.innerText || '').trim();
        if (!val) return;

        const allCards = Array.from(container.querySelectorAll('.inst-entry-card'));
        if (allCards[allCards.length - 1] === card) {
            addVisitInstructionCard();
        }
    }

    function collectVisitInstructions() {
        const items = [];
        document.querySelectorAll('#visitInstructionsContainer .inst-entry-card').forEach(card => {
            const sel = card.querySelector('.inst-template-select');
            const opt = sel && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
            const instId = sel && sel.value ? (parseInt(sel.value, 10) || 0) : 0;
            const instName = (opt && instId > 0) ? (opt.getAttribute('data-name') || opt.text.trim()) : '';
            const editor = card.querySelector('.inst-editor-content');
            const plainText = editor ? (editor.innerText || '').trim() : '';
            const rawHtml = editor ? editor.innerHTML.trim() : '';
            const instText = plainText !== '' ? rawHtml : '';
            if (instId > 0 || instText !== '') {
                items.push({
                    instruction_id: instId,
                    instruction_name: instName,
                    instruction_text: instText !== '' ? instText : instName
                });
            }
        });

        const hidId = document.getElementById('visitInstructionIdHidden');
        const hidText = document.getElementById('visitInstructionTextHidden');
        if (hidId) hidId.value = items.length > 0 ? items[0].instruction_id : 0;
        if (hidText) hidText.value = items.length > 0 ? JSON.stringify(items) : '';
        return items;
    }

    function deleteSavedInstructionItem(visitId, instIndex) {
        deleteVisitEntryAjax('instruction', visitId, instIndex, null, 'Are you sure you want to delete this instruction?');
    }

    function collectVisitRxRows() {
        const rows = [];
        const fallbackDocId = document.getElementById('visitDoctorSelect')?.value || '';
        document.querySelectorAll('#visitRxRowsContainer .rx-entry-card').forEach(card => {
            const sel = card.querySelector('.rx-drug-select');
            if (!sel || !sel.value) return;
            const opt = sel.options[sel.selectedIndex];
            const isSos = !!(card.querySelector('.rx-mode-sos')?.checked);
            const mQ = card.querySelector('.rx-morning-input')?.value.trim() || '';
            const nQ = card.querySelector('.rx-noon-input')?.value.trim() || '';
            const niQ = card.querySelector('.rx-night-input')?.value.trim() || '';
            const dVal = card.querySelector('.rx-duration-input')?.value.trim() || '';
            const dUnit = card.querySelector('.rx-duration-unit-select')?.value || '';
            const totalQty = card.querySelector('.rx-total-qty-input')?.value.trim() || '';
            const food = card.querySelector('.rx-food-select')?.value || '';
            const language = card.querySelector('.rx-language-select')?.value || 'English';
            const instruction = card.querySelector('.rx-instruction-input')?.value.trim() || '';
            const note = card.querySelector('.rx-notes-input')?.value.trim() || '';
            const docId = card.querySelector('.rx-row-doc-id')?.value || fallbackDocId;

            let dosageStr = '';
            if (isSos) {
                dosageStr = 'SOS';
            } else if (mQ !== '' || nQ !== '' || niQ !== '') {
                dosageStr = `${mQ || '0'}-${nQ || '0'}-${niQ || '0'}`;
            }

            let durationStr = '';
            if (isSos) {
                durationStr = 'SOS';
            } else if (dUnit) {
                durationStr = dVal ? `${dVal} ${dUnit}` : dUnit;
            } else if (dVal) {
                durationStr = dVal;
            }

            rows.push({
                doctor_id: docId,
                drug_id: sel.value,
                drug_name: opt ? (opt.getAttribute('data-name') || opt.text.trim()) : '',
                is_sos: isSos ? 1 : 0,
                morning_qty: isSos ? '' : mQ,
                noon_qty: isSos ? '' : nQ,
                night_qty: isSos ? '' : niQ,
                duration_val: isSos ? '' : dVal,
                duration_unit: isSos ? 'SOS' : dUnit,
                dosage: dosageStr,
                duration: durationStr,
                total_qty: totalQty,
                food: food,
                language: language,
                instruction: instruction,
                note: note
            });
        });
        return rows;
    }

    function deleteSavedPrescriptionItem(visitId, rxIndex) {
        deleteVisitEntryAjax('prescription', visitId, rxIndex, null, 'Are you sure you want to delete this prescription item?');
    }

    function openEditSavedRxModal(triggerEl, visitId, rxIndex, visitDateRaw, defaultDocId) {
        const rowEl = triggerEl ? triggerEl.closest('tr') : null;
        let rxItem = null;
        try {
            rxItem = rowEl && rowEl.dataset.rx ? JSON.parse(rowEl.dataset.rx) : null;
        } catch (e) {
            rxItem = null;
        }
        if (!rxItem) return;

        const modal = document.getElementById('editVisitRxModal');
        if (!modal) return;

        document.getElementById('editRxVisitId').value = visitId;
        document.getElementById('editRxEntryIndex').value = rxIndex;

        const docSel = document.getElementById('editRxDoctorSelect');
        const targetDocId = rxItem.doctor_id || defaultDocId || '';
        if (docSel) {
            docSel.value = targetDocId ? String(targetDocId) : '';
        }
        document.getElementById('editRxDateInput').value = visitDateRaw || '';

        const drugSel = document.getElementById('editRxDrugSelect');
        if (drugSel) {
            let matchedVal = '';
            if (rxItem.drug_id && drugSel.querySelector(`option[value="${rxItem.drug_id}"]`)) {
                matchedVal = String(rxItem.drug_id);
            } else if (rxItem.drug_name) {
                const targetNm = String(rxItem.drug_name).trim().toLowerCase();
                const foundOpt = Array.from(drugSel.options).find(o => {
                    const oNm = (o.getAttribute('data-name') || o.text || '').trim().toLowerCase();
                    return oNm === targetNm || oNm.startsWith(targetNm + ' (');
                });
                if (foundOpt) matchedVal = foundOpt.value;
            }
            drugSel.value = matchedVal;
            drugSel.dispatchEvent(new Event('change'));
        }

        document.getElementById('editRxMorningInput').value = rxItem.morning_qty || '';
        document.getElementById('editRxNoonInput').value = rxItem.noon_qty || '';
        document.getElementById('editRxNightInput').value = rxItem.night_qty || '';
        document.getElementById('editRxDurationInput').value = rxItem.duration_val || '';

        const unitSel = document.getElementById('editRxDurationUnitSelect');
        if (unitSel) {
            unitSel.value = (rxItem.duration_unit && unitSel.querySelector(`option[value="${rxItem.duration_unit}"]`)) ? rxItem.duration_unit : '';
        }
        document.getElementById('editRxFoodSelect').value = rxItem.food || '';
        document.getElementById('editRxLanguageSelect').value = rxItem.language || 'English';
        document.getElementById('editRxInstructionInput').value = rxItem.instruction || '';
        document.getElementById('editRxNotesInput').value = rxItem.note || '';

        const schedRadio = document.getElementById('editRxModeSchedule');
        const sosRadio = document.getElementById('editRxModeSos');
        const isSos = !!(rxItem.is_sos || (rxItem.duration_unit && String(rxItem.duration_unit).toUpperCase() === 'SOS'));
        if (isSos && sosRadio) {
            sosRadio.checked = true;
            onRxModeChange(sosRadio);
        } else if (schedRadio) {
            schedRadio.checked = true;
            onRxModeChange(schedRadio);
        }
        document.getElementById('editRxTotalQtyInput').value = rxItem.total_qty || '';

        modal.classList.remove('d-none');
    }

    function closeEditSavedRxModal() {
        const modal = document.getElementById('editVisitRxModal');
        if (modal) modal.classList.add('d-none');
    }

    function saveEditSavedRxModal(e) {
        e.preventDefault();
        const visitId = document.getElementById('editRxVisitId').value;
        const rxIndex = document.getElementById('editRxEntryIndex').value;
        const docId = document.getElementById('editRxDoctorSelect').value;
        const visitDate = document.getElementById('editRxDateInput').value;
        const drugSel = document.getElementById('editRxDrugSelect');
        if (!docId || !visitDate || !drugSel || !drugSel.value) {
            showToast('Please select Doctor, Date, and Drug.', 'error');
            return;
        }

        const opt = drugSel.options[drugSel.selectedIndex];
        const isSos = !!(document.getElementById('editRxModeSos')?.checked);
        const mQ = document.getElementById('editRxMorningInput').value.trim();
        const nQ = document.getElementById('editRxNoonInput').value.trim();
        const niQ = document.getElementById('editRxNightInput').value.trim();
        const dVal = document.getElementById('editRxDurationInput').value.trim();
        const dUnit = document.getElementById('editRxDurationUnitSelect').value;

        let dosageStr = isSos ? 'SOS' : ((mQ !== '' || nQ !== '' || niQ !== '') ? `${mQ || '0'}-${nQ || '0'}-${niQ || '0'}` : '');
        let durationStr = isSos ? 'SOS' : (dUnit ? (dVal ? `${dVal} ${dUnit}` : dUnit) : dVal);

        const updatedItem = {
            doctor_id: docId,
            drug_id: drugSel.value,
            drug_name: opt ? (opt.getAttribute('data-name') || opt.text.trim()) : '',
            is_sos: isSos ? 1 : 0,
            morning_qty: isSos ? '' : mQ,
            noon_qty: isSos ? '' : nQ,
            night_qty: isSos ? '' : niQ,
            duration_val: isSos ? '' : dVal,
            duration_unit: isSos ? 'SOS' : dUnit,
            dosage: dosageStr,
            duration: durationStr,
            total_qty: document.getElementById('editRxTotalQtyInput').value.trim(),
            food: document.getElementById('editRxFoodSelect').value,
            language: document.getElementById('editRxLanguageSelect').value || 'English',
            instruction: document.getElementById('editRxInstructionInput').value.trim(),
            note: document.getElementById('editRxNotesInput').value.trim()
        };

        const btn = document.getElementById('btnSaveEditSavedRx');
        const orig = btn.innerText;
        btn.innerText = 'SAVING...';
        btn.disabled = true;

        const fd = new FormData();
        fd.append('action', 'update_patient_prescription');
        fd.append('visit_id', visitId);
        fd.append('rx_index', rxIndex);
        fd.append('visit_date', visitDate);
        fd.append('item_json', JSON.stringify(updatedItem));

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                btn.innerText = orig;
                btn.disabled = false;
                if (data.status === 'success') {
                    closeEditSavedRxModal();
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    showToast(data.message || 'Failed to update prescription.', 'error');
                }
            })
            .catch(() => {
                btn.innerText = orig;
                btn.disabled = false;
                showToast('Server error while updating prescription.', 'error');
            });
    }

    function appendPresetsToVisitRxForm(presetsList, toastMsg) {
        if (!Array.isArray(presetsList) || presetsList.length === 0) return;
        const rxBody = document.getElementById('visitBody_prescriptions');
        if (rxBody && rxBody.classList.contains('d-none')) {
            toggleVisitSection('prescriptions');
        }
        const container = document.getElementById('visitRxRowsContainer');
        if (container) {
            const existingCards = Array.from(container.querySelectorAll('.rx-entry-card'));
            if (existingCards.length === 1) {
                const firstSel = existingCards[0].querySelector('.rx-drug-select');
                if (firstSel && !firstSel.value) {
                    container.innerHTML = '';
                }
            }
            presetsList.forEach(item => addVisitRxRow(item));
        }
        if (rxBody) {
            rxBody.scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });
        }
        showToast(toastMsg, 'success');
    }

    function copySavedPrescriptionToForm(triggerEl) {
        const rowEl = triggerEl ? triggerEl.closest('tr') : null;
        let rxItem = null;
        try {
            rxItem = rowEl && rowEl.dataset.rx ? JSON.parse(rowEl.dataset.rx) : null;
        } catch (e) {
            rxItem = null;
        }
        if (!rxItem) return;
        appendPresetsToVisitRxForm([rxItem], 'Prescription copied to form.');
    }

    function copyAllSavedPrescriptionsToForm() {
        const items = [];
        document.querySelectorAll('#savedPrescriptionsSection .rx-saved-row').forEach(rowEl => {
            try {
                const parsed = rowEl.dataset.rx ? JSON.parse(rowEl.dataset.rx) : null;
                if (parsed) items.push(parsed);
            } catch (e) {
                // ignore malformed row
            }
        });
        if (items.length === 0) return;
        appendPresetsToVisitRxForm(items, 'All prescriptions copied to form.');
    }

    function resetVisitForm() {
        const form = document.getElementById('patientVisitEntryForm');
        if (form) form.reset();
        const dateInput = document.getElementById('visitDateInput');
        if (dateInput) dateInput.value = '<?php echo date('Y-m-d'); ?>';

        ['visitPlansContainer', 'visitDoneRowsContainer', 'visitPackageCardsContainer', 'visitRxRowsContainer', 'visitInstructionsContainer'].forEach(cid => {
            const el = document.getElementById(cid);
            if (el) el.innerHTML = '';
        });

        ['clinical', 'treatment_plan', 'treatment_done', 'package', 'prescriptions', 'instructions'].forEach(k => {
            const body = document.getElementById('visitBody_' + k);
            const icon = document.getElementById('visitIcon_' + k);
            if (body) body.classList.add('d-none');
            if (icon) {
                icon.classList.remove('fa-minus');
                icon.classList.add('fa-plus');
            }
        });

        const cnContainer = document.getElementById('cnEntriesContainer');
        if (cnContainer) {
            cnContainer.innerHTML = '';
            addClinicalNoteEntry();
        }
        if (document.getElementById('visitPackageIdHidden')) document.getElementById('visitPackageIdHidden').value = '0';
        if (document.getElementById('visitPackageNameHidden')) document.getElementById('visitPackageNameHidden').value = '';
        if (document.getElementById('visitPackageChargesHidden')) document.getElementById('visitPackageChargesHidden').value = '0';
        if (document.getElementById('visitPackageDetailsJson')) document.getElementById('visitPackageDetailsJson').value = '[]';
        if (document.getElementById('visitInstructionIdHidden')) document.getElementById('visitInstructionIdHidden').value = '0';
        if (document.getElementById('visitInstructionTextHidden')) document.getElementById('visitInstructionTextHidden').value = '';
        document.querySelectorAll('#visitEntryCard .outline-select').forEach(sel => {
            sel.dispatchEvent(new Event('change'));
        });
    }

    function focusNewVisitForm() {
        resetVisitForm();
        const card = document.getElementById('visitEntryCard');
        if (card) {
            card.classList.remove('d-none');
            const emptyState = document.getElementById('lifetimeDataEmptyState');
            if (emptyState) emptyState.classList.add('d-none');
            card.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }
    }

    function toggleSavedVisitBody(visitId, btnEl) {
        const body = document.getElementById('savedVisitBody_' + visitId);
        if (!body) return;
        const hidden = body.classList.toggle('d-none');
        const icon = btnEl ? btnEl.querySelector('i') : null;
        if (icon) {
            icon.classList.toggle('fa-minus', !hidden);
            icon.classList.toggle('fa-plus', hidden);
        }
    }

    function showLifetimeData() {
        const visitForm = document.getElementById('visitEntryCard');
        if (visitForm) visitForm.classList.add('d-none');

        let firstSection = null;
        const savedBodies = document.querySelectorAll('[id^="savedVisitBody_"]');
        savedBodies.forEach(body => {
            body.classList.remove('d-none');
            const section = body.closest('.cn-saved-visit-wrap');
            if (!firstSection && section) firstSection = section;
            const icon = section ? section.querySelector('.cn-saved-collapse-btn i') : null;
            if (icon) {
                icon.classList.remove('fa-plus');
                icon.classList.add('fa-minus');
            }
        });
        const receiptSection = document.querySelector('.emr-visit-bar');
        const emptyState = document.getElementById('lifetimeDataEmptyState');
        const hasLifetimeData = savedBodies.length > 0 || !!receiptSection;
        if (emptyState) emptyState.classList.toggle('d-none', hasLifetimeData);

        const lifetimeContent = firstSection || receiptSection || emptyState;
        if (lifetimeContent) {
            lifetimeContent.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }
    }

    function deleteSavedVisit(visitId, entryIndex) {
        if (!confirm('Are you sure you want to delete this clinical note?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_patient_visit');
        fd.append('visit_id', visitId);
        if (typeof entryIndex !== 'undefined' && entryIndex !== null) {
            fd.append('entry_index', entryIndex);
        }

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    showToast(data.message || 'Failed to delete visit.', 'error');
                }
            })
            .catch(() => showToast('Server error while deleting visit.', 'error'));
    }

    function savePatientVisit(e) {
        e.preventDefault();
        const dateInput = document.getElementById('visitDateInput');
        const doctorSelect = document.getElementById('visitDoctorSelect');
        if (!dateInput || !dateInput.value) {
            showToast('Please select Visit Date.', 'error');
            return;
        }
        if (!doctorSelect || !doctorSelect.value) {
            showToast('Please select Doctor.', 'error');
            return;
        }

        collectClinicalDetails();
        collectVisitPackages();
        collectVisitInstructions();
        document.getElementById('visitTreatmentPlanJson').value = JSON.stringify(collectTreatmentPlans());
        document.getElementById('visitTreatmentDoneJson').value = JSON.stringify(collectTreatmentDoneRows());
        document.getElementById('visitPrescriptionsJson').value = JSON.stringify(collectVisitRxRows());

        const btn = document.getElementById('btnSavePatientVisit');
        const origText = btn.innerText;
        btn.innerText = 'SAVING...';
        btn.disabled = true;

        const formData = new FormData(document.getElementById('patientVisitEntryForm'));
        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                btn.innerText = origText;
                btn.disabled = false;
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 600);
                } else {
                    showToast(data.message || 'Failed to save visit.', 'error');
                }
            })
            .catch(() => {
                btn.innerText = origText;
                btn.disabled = false;
                showToast('Server error while saving visit.', 'error');
            });
    }

    // =====================================================
    // DOCS & IMAGES FOLDER TABS & FILE MANAGEMENT
    // =====================================================
    let activeDocsFolderTab = 'All';
    const docsFilesMaster = <?php echo json_encode($patientDocumentsList); ?>;
    const legacyRecordFilesMap = <?php echo json_encode($legacyRecordFilesMap); ?>;
    let currentDocsUploadContext = null;

    function getRecordDocsKey(sourceModule, visitId, pkgIndex, entryIndex) {
        const pIdx = (pkgIndex !== null && pkgIndex !== undefined && pkgIndex !== '') ? parseInt(pkgIndex, 10) : -1;
        return `${sourceModule}_${parseInt(visitId, 10)}_${isNaN(pIdx) ? -1 : pIdx}_${parseInt(entryIndex, 10)}`;
    }

    function getRecordUploadedDocs(sourceModule, visitId, pkgIndex, entryIndex) {
        const pIdx = (pkgIndex !== null && pkgIndex !== undefined && pkgIndex !== '') ? parseInt(pkgIndex, 10) : -1;
        const targetPkg = isNaN(pIdx) ? -1 : pIdx;
        return docsFilesMaster.filter(d => {
            if ((d.source_module || '') !== sourceModule) return false;
            if (parseInt(d.visit_id, 10) !== parseInt(visitId, 10)) return false;
            const dPkg = (d.pkg_index !== null && d.pkg_index !== undefined && d.pkg_index !== '') ? parseInt(d.pkg_index, 10) : -1;
            return dPkg === targetPkg && parseInt(d.entry_index, 10) === parseInt(entryIndex, 10);
        });
    }

    function syncRecordDocsButton(sourceModule, visitId, pkgIndex, entryIndex) {
        if (!sourceModule) return;
        const rKey = getRecordDocsKey(sourceModule, visitId, pkgIndex, entryIndex);
        const btn = document.getElementById('recFileBtn_' + rKey);
        if (!btn) return;
        const docsCount = getRecordUploadedDocs(sourceModule, visitId, pkgIndex, entryIndex).length;
        const legacyCount = Array.isArray(legacyRecordFilesMap[rKey]) ? legacyRecordFilesMap[rKey].length : 0;
        const total = docsCount + legacyCount;
        if (total > 0) {
            btn.className = 'cn-saved-upload-btn cn-saved-file-count-btn';
            btn.title = 'View / Upload X-Ray & Files';
            btn.innerHTML = `<span class="badge bg-primary rounded-pill td-file-count-badge">${total}</span>`;
        } else {
            btn.className = 'cn-saved-upload-btn';
            btn.title = 'Upload X-Ray / Files';
            btn.innerHTML = '<i class="fa-solid fa-upload"></i>';
        }
    }

    function renderDocsUploadExistingList() {
        const wrap = document.getElementById('docsUploadExistingWrap');
        const listEl = document.getElementById('docsUploadExistingList');
        const cntEl = document.getElementById('docsUploadExistingCount');
        if (!wrap || !listEl || !cntEl) return;
        if (!currentDocsUploadContext) {
            wrap.classList.add('d-none');
            listEl.innerHTML = '';
            return;
        }
        const ctx = currentDocsUploadContext;
        const rKey = getRecordDocsKey(ctx.sourceModule, ctx.visitId, ctx.pkgIndex, ctx.entryIndex);
        const docs = getRecordUploadedDocs(ctx.sourceModule, ctx.visitId, ctx.pkgIndex, ctx.entryIndex);
        const legacy = Array.isArray(legacyRecordFilesMap[rKey]) ? legacyRecordFilesMap[rKey] : [];
        const total = docs.length + legacy.length;
        cntEl.innerText = total;
        if (total === 0) {
            wrap.classList.add('d-none');
            listEl.innerHTML = '';
            return;
        }
        listEl.innerHTML = '';
        docs.forEach(doc => {
            const meta = [doc.folder_name, doc.source_name || '', doc.teeth ? `[${doc.teeth}]` : '', doc.created_at_formatted].filter(Boolean).join(' • ');
            const row = document.createElement('div');
            row.className = 'td-file-row';
            row.innerHTML = `
                <div class="d-flex flex-column min-w-0">
                    <a href="${APP_BASE_URL}/${escapeHtml(doc.file_path || '')}" target="_blank" class="td-file-link">
                        <i class="fa-regular fa-file me-1"></i> ${escapeHtml(doc.file_name || 'File')}
                    </a>
                    ${meta ? `<span class="td-file-meta">${escapeHtml(meta)}</span>` : ''}
                </div>
                <button type="button" class="tp-row-remove-btn" onclick="deleteDocsTabFile(${parseInt(doc.id, 10) || 0})" title="Delete File">
                    <i class="fa-regular fa-trash-can"></i>
                </button>
            `;
            listEl.appendChild(row);
        });
        legacy.forEach((f, idx) => {
            const row = document.createElement('div');
            row.className = 'td-file-row';
            row.innerHTML = `
                <div class="d-flex flex-column min-w-0">
                    <a href="${APP_BASE_URL}/${escapeHtml(f.path || '')}" target="_blank" class="td-file-link">
                        <i class="fa-regular fa-file me-1"></i> ${escapeHtml(f.name || 'File')}
                    </a>
                    ${f.uploaded_at ? `<span class="td-file-meta">${escapeHtml(f.uploaded_at)}</span>` : ''}
                </div>
                <button type="button" class="tp-row-remove-btn" onclick="deleteRecordLegacyFile('${escapeHtml(rKey)}', ${idx})" title="Delete File">
                    <i class="fa-regular fa-trash-can"></i>
                </button>
            `;
            listEl.appendChild(row);
        });
        wrap.classList.remove('d-none');
    }

    function openCreateDocsFolderModal() {
        const modal = document.getElementById('docsAddFolderModal');
        const inp = document.getElementById('docsFolderNameInput');
        if (!modal) return;
        if (inp) inp.value = '';
        modal.classList.remove('d-none');
        if (inp) setTimeout(() => inp.focus(), 40);
    }

    function closeCreateDocsFolderModal() {
        const modal = document.getElementById('docsAddFolderModal');
        if (modal) modal.classList.add('d-none');
    }

    function switchDocsFolderTab(folderName) {
        const reqFolder = folderName || 'All';
        const hasTab = Array.from(document.querySelectorAll('#docsFolderTabsContainer .docs-folder-tab-btn')).some(b => (b.dataset.folder || '') === reqFolder);
        activeDocsFolderTab = hasTab ? reqFolder : 'All';
        document.querySelectorAll('#docsFolderTabsContainer .docs-folder-tab-btn').forEach(btn => {
            btn.classList.toggle('active', (btn.dataset.folder || '') === activeDocsFolderTab);
        });
        renderDocsFolderFiles();
    }

    function renderDocsFolderFiles() {
        const box = document.getElementById('docsFilesContainer');
        if (!box) return;
        const filtered = activeDocsFolderTab === 'All' ?
            docsFilesMaster :
            docsFilesMaster.filter(f => (f.folder_name || '').toLowerCase() === activeDocsFolderTab.toLowerCase());

        if (filtered.length === 0) {
            box.innerHTML = '<div class="docs-empty-state">No files</div>';
            return;
        }

        const grid = document.createElement('div');
        grid.className = 'docs-files-grid';
        filtered.forEach(doc => {
            const sizeKb = doc.file_size ? (Math.max(1, Math.round(doc.file_size / 1024)) + ' KB') : '';
            const metaLine = [doc.folder_name, sizeKb, doc.created_at_formatted].filter(Boolean).join(' • ');
            const sourceBadge = doc.source_name ? `<span class="docs-file-folder-tag"><i class="fa-solid fa-stethoscope me-1"></i>${escapeHtml(doc.source_name)}</span>` : '';
            const teethBadge = doc.teeth ? `<span class="docs-file-folder-tag"><i class="fa-solid fa-tooth me-1"></i>[${escapeHtml(doc.teeth)}]</span>` : '';
            const notesLine = doc.notes ? `<span class="docs-file-folder-tag">${escapeHtml(doc.notes)}</span>` : '';
            const card = document.createElement('div');
            card.className = 'docs-file-card';
            card.innerHTML = `
                <div class="docs-file-info">
                    <a href="${APP_BASE_URL}/${escapeHtml(doc.file_path || '')}" target="_blank" class="td-file-link">
                        <i class="fa-regular fa-file me-1"></i> ${escapeHtml(doc.file_name || 'File')}
                    </a>
                    ${metaLine ? `<span class="docs-file-folder-tag">${escapeHtml(metaLine)}</span>` : ''}
                    ${sourceBadge}
                    ${teethBadge}
                    ${notesLine}
                </div>
                <button type="button" class="pkg-sitting-note-btn delete-btn" onclick="deleteDocsTabFile(${parseInt(doc.id, 10) || 0})" title="Delete File">
                    <i class="fa-regular fa-trash-can"></i>
                </button>
            `;
            grid.appendChild(card);
        });
        box.innerHTML = '';
        box.appendChild(grid);
    }

    function saveDocsFolder(e) {
        e.preventDefault();
        const inp = document.getElementById('docsFolderNameInput');
        const folderName = (inp ? inp.value : '').trim();
        if (!folderName) {
            showToast('Please enter Folder Name.', 'error');
            return;
        }

        const btn = document.getElementById('btnSaveDocsFolder');
        const origText = btn ? btn.innerText : 'SAVE';
        if (btn) {
            btn.innerText = 'SAVING...';
            btn.disabled = true;
        }

        const fd = new FormData();
        fd.append('action', 'create_patient_doc_folder');
        fd.append('folder_name', folderName);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (btn) {
                    btn.innerText = origText;
                    btn.disabled = false;
                }
                if (data.status === 'success' && data.folder) {
                    const tabsBox = document.getElementById('docsFolderTabsContainer');
                    if (tabsBox) {
                        const tabBtn = document.createElement('button');
                        tabBtn.type = 'button';
                        tabBtn.className = 'docs-folder-tab-btn';
                        tabBtn.dataset.folder = data.folder.folder_name;
                        tabBtn.innerText = data.folder.folder_name;
                        tabBtn.onclick = function() {
                            switchDocsFolderTab(this.dataset.folder);
                        };
                        tabsBox.appendChild(tabBtn);
                    }
                    const folderSel = document.getElementById('docsUploadFolderSelect');
                    if (folderSel) {
                        const emptyOpt = folderSel.querySelector('option[value=""]');
                        if (emptyOpt) emptyOpt.remove();
                        if (!Array.from(folderSel.options).some(o => o.value.toLowerCase() === data.folder.folder_name.toLowerCase())) {
                            const opt = document.createElement('option');
                            opt.value = data.folder.folder_name;
                            opt.text = data.folder.folder_name;
                            folderSel.appendChild(opt);
                        }
                    }
                    closeCreateDocsFolderModal();
                    switchDocsFolderTab(data.folder.folder_name);
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Failed to create folder.', 'error');
                }
            })
            .catch(() => {
                if (btn) {
                    btn.innerText = origText;
                    btn.disabled = false;
                }
                showToast('Server error while creating folder.', 'error');
            });
    }

    function openRecordDocsUploadModal(sourceModule, visitId, pkgIndex, entryIndex, defaultTeeth, sourceName) {
        openDocsUploadModal({
            sourceModule: sourceModule,
            sourceName: sourceName || '',
            visitId: visitId,
            pkgIndex: pkgIndex,
            entryIndex: entryIndex,
            folderName: 'X-Rays',
            teeth: defaultTeeth || ''
        });
    }

    function openDocsUploadModal(options) {
        const modal = document.getElementById('docsUploadFilesModal');
        if (!modal) return;
        const opts = (options && typeof options === 'object') ? options : null;
        currentDocsUploadContext = (opts && opts.sourceModule) ? {
                sourceModule: opts.sourceModule,
                sourceName: opts.sourceName || '',
                visitId: parseInt(opts.visitId, 10) || 0,
                pkgIndex: (opts.pkgIndex !== undefined && opts.pkgIndex !== null) ? parseInt(opts.pkgIndex, 10) : -1,
                entryIndex: parseInt(opts.entryIndex, 10) || 0
            } :
            null;

        const folderSel = document.getElementById('docsUploadFolderSelect');
        if (folderSel) {
            const preferred = (opts && opts.folderName) ?
                opts.folderName :
                ((activeDocsFolderTab && activeDocsFolderTab !== 'All') ? activeDocsFolderTab : '');
            const foundOpt = preferred ? Array.from(folderSel.options).find(o => o.value && o.value.toLowerCase() === preferred.toLowerCase()) : null;
            if (foundOpt) {
                folderSel.value = foundOpt.value;
            } else if (folderSel.options.length > 0) {
                folderSel.selectedIndex = 0;
            }
        }
        const teethIn = document.getElementById('docsUploadTeethInput');
        if (teethIn) teethIn.value = (opts && opts.teeth) ? opts.teeth : '';
        const noteIn = document.getElementById('docsUploadNoteInput');
        if (noteIn) noteIn.value = '';
        const fileIn = document.getElementById('docsTabFileInput');
        if (fileIn) fileIn.value = '';
        const listBox = document.getElementById('docsUploadSelectedList');
        if (listBox) {
            listBox.innerHTML = '';
            listBox.classList.add('d-none');
        }
        renderDocsUploadExistingList();
        modal.classList.remove('d-none');
    }

    function closeDocsUploadModal() {
        const modal = document.getElementById('docsUploadFilesModal');
        if (modal) {
            modal.querySelectorAll('.cn-teeth-dropdown').forEach(dd => dd.classList.add('d-none'));
            modal.classList.add('d-none');
        }
    }

    function onDocsUploadFilesSelected(inputEl) {
        const listBox = document.getElementById('docsUploadSelectedList');
        if (!listBox) return;
        const files = inputEl && inputEl.files ? Array.from(inputEl.files) : [];
        if (files.length === 0) {
            listBox.innerHTML = '';
            listBox.classList.add('d-none');
            return;
        }
        listBox.innerHTML = '';
        files.forEach(f => {
            const pill = document.createElement('span');
            pill.className = 'docs-upload-file-pill';
            pill.innerHTML = `<i class="fa-regular fa-file"></i> ${escapeHtml(f.name)}`;
            listBox.appendChild(pill);
        });
        listBox.classList.remove('d-none');
    }

    function saveDocsUploadFiles(e) {
        e.preventDefault();
        const fileIn = document.getElementById('docsTabFileInput');
        if (!fileIn || !fileIn.files || fileIn.files.length === 0) {
            showToast('Please choose at least one file to upload.', 'error');
            return;
        }
        const folderName = (document.getElementById('docsUploadFolderSelect')?.value || '').trim();
        if (!folderName) {
            showToast('Please create and select a folder first.', 'error');
            return;
        }
        const teethVal = (document.getElementById('docsUploadTeethInput')?.value || '').trim();
        const noteVal = (document.getElementById('docsUploadNoteInput')?.value || '').trim();

        const btn = document.getElementById('btnSaveDocsUpload');
        const orig = btn ? btn.innerText : 'SAVE';
        if (btn) {
            btn.innerText = 'SAVING...';
            btn.disabled = true;
        }

        const fd = new FormData();
        fd.append('action', 'upload_patient_doc_file');
        fd.append('folder_name', folderName);
        fd.append('teeth', teethVal);
        fd.append('notes', noteVal);
        const ctxSnapshot = currentDocsUploadContext ? {
            ...currentDocsUploadContext
        } : null;
        if (ctxSnapshot) {
            fd.append('source_module', ctxSnapshot.sourceModule);
            fd.append('source_name', ctxSnapshot.sourceName || '');
            fd.append('visit_id', ctxSnapshot.visitId);
            fd.append('pkg_index', ctxSnapshot.pkgIndex);
            fd.append('entry_index', ctxSnapshot.entryIndex);
        }
        Array.from(fileIn.files).forEach(file => fd.append('files[]', file));

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (btn) {
                    btn.innerText = orig;
                    btn.disabled = false;
                }
                if (data.status === 'success' && Array.isArray(data.uploaded)) {
                    data.uploaded.forEach(doc => docsFilesMaster.unshift(doc));
                    closeDocsUploadModal();
                    if (ctxSnapshot) {
                        syncRecordDocsButton(ctxSnapshot.sourceModule, ctxSnapshot.visitId, ctxSnapshot.pkgIndex, ctxSnapshot.entryIndex);
                        renderDocsFolderFiles();
                    } else {
                        switchDocsFolderTab(folderName);
                    }
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Upload failed.', 'error');
                }
            })
            .catch(() => {
                if (btn) {
                    btn.innerText = orig;
                    btn.disabled = false;
                }
                showToast('Server error while uploading files.', 'error');
            });
    }

    function deleteRecordLegacyFile(rKey, fileIndex) {
        if (!confirm('Are you sure you want to delete this file?')) return;
        const ctx = currentDocsUploadContext;
        if (!ctx) return;
        const fd = new FormData();
        fd.append('action', ctx.sourceModule === 'treatment_package' ? 'delete_treatment_package_file' : 'delete_treatment_done_file');
        if (ctx.sourceModule === 'treatment_package') {
            fd.append('pkg_index', ctx.pkgIndex);
        }
        fd.append('visit_id', ctx.visitId);
        fd.append('entry_index', ctx.entryIndex);
        fd.append('file_index', fileIndex);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    legacyRecordFilesMap[rKey] = Array.isArray(data.files) ? data.files : [];
                    renderDocsUploadExistingList();
                    syncRecordDocsButton(ctx.sourceModule, ctx.visitId, ctx.pkgIndex, ctx.entryIndex);
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Failed to delete file.', 'error');
                }
            })
            .catch(() => showToast('Server error while deleting file.', 'error'));
    }

    function deleteDocsTabFile(docId) {
        if (!confirm('Are you sure you want to delete this file?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_patient_doc_file');
        fd.append('doc_id', docId);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    const idx = docsFilesMaster.findIndex(d => parseInt(d.id, 10) === parseInt(docId, 10));
                    const removed = idx >= 0 ? docsFilesMaster[idx] : null;
                    if (idx >= 0) docsFilesMaster.splice(idx, 1);
                    if (removed && removed.source_module) {
                        syncRecordDocsButton(removed.source_module, removed.visit_id, removed.pkg_index, removed.entry_index);
                    }
                    renderDocsUploadExistingList();
                    renderDocsFolderFiles();
                    showToast(data.message, 'success');
                } else {
                    showToast(data.message || 'Failed to delete file.', 'error');
                }
            })
            .catch(() => showToast('Server error while deleting file.', 'error'));
    }

    let currentBillSelectedItems = [];
    let currentBillFinalTotal = 0;
    const billDefaultDiscountPercent = <?php echo json_encode($billDefaultDiscountPercent); ?>;
    const roundBillAmount = value => Math.round((Number(value) + Number.EPSILON) * 100) / 100;

    function toggleAllBillTdCheckboxes(masterChk) {
        const checked = !!(masterChk && masterChk.checked);
        document.querySelectorAll('#savedTreatmentDoneSection .bill-td-row-chk').forEach(chk => {
            chk.checked = checked;
        });
        onBillItemCheckboxChange();
    }

    function toggleAllBillPkgBlockCheckboxes(masterChk) {
        const table = masterChk ? masterChk.closest('table') : null;
        if (!table) return;
        const checked = !!masterChk.checked;
        table.querySelectorAll('.bill-pkg-row-chk').forEach(chk => {
            chk.checked = checked;
        });
        onBillItemCheckboxChange();
    }

    function onBillItemCheckboxChange() {
        const tdAll = Array.from(document.querySelectorAll('#savedTreatmentDoneSection .bill-td-row-chk'));
        const tdChecked = tdAll.filter(c => c.checked);
        const btnTd = document.getElementById('btnCreateBillTd');
        const tdMaster = document.querySelector('#savedTreatmentDoneSection .bill-td-chk-all');
        if (btnTd) btnTd.classList.toggle('d-none', tdChecked.length === 0);
        if (tdMaster) tdMaster.checked = tdAll.length > 0 && tdChecked.length === tdAll.length;

        const pkgAll = Array.from(document.querySelectorAll('#savedTreatmentPackagesSection .bill-pkg-row-chk'));
        const pkgChecked = pkgAll.filter(c => c.checked);
        const btnPkg = document.getElementById('btnCreateBillPkg');
        if (btnPkg) btnPkg.classList.toggle('d-none', pkgChecked.length === 0);

        document.querySelectorAll('#savedTreatmentPackagesSection .bill-pkg-chk-all').forEach(mChk => {
            const tbl = mChk.closest('table');
            const rows = tbl ? Array.from(tbl.querySelectorAll('.bill-pkg-row-chk')) : [];
            const rowsChecked = rows.filter(c => c.checked);
            mChk.checked = rows.length > 0 && rowsChecked.length === rows.length;
        });
    }

    function clearBillInvoiceDate() {
        const inp = document.getElementById('billInvoiceDateInput');
        if (inp) {
            inp.value = '';
            inp.focus();
        }
    }

    function updateBillNotesCounter() {
        const ta = document.getElementById('billInvoiceNotes');
        const cnt = document.getElementById('billInvoiceNotesCount');
        if (ta && cnt) cnt.innerText = ta.value.length;
    }

    const billPaymentAccountsMap = <?php echo json_encode($paymentModeAccountsMap); ?>;

    function populatePaymentSubAccountsSelect(mode, lblEl, selEl, preferredVal) {
        if (lblEl) lblEl.innerHTML = `${escapeHtml(mode)}<span class="required-star">*</span>`;
        if (!selEl) return;

        const items = Array.isArray(billPaymentAccountsMap[mode]) ? billPaymentAccountsMap[mode] : [];
        selEl.innerHTML = '';
        if (items.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.text = `Select ${mode}`;
            selEl.appendChild(opt);
            return;
        }
        let selectedIdx = preferredVal ? items.findIndex(it => it.label === preferredVal) : -1;
        if (selectedIdx < 0) selectedIdx = items.findIndex(it => parseInt(it.is_default, 10) === 1);
        if (selectedIdx < 0) selectedIdx = 0;
        items.forEach((it, idx) => {
            const opt = document.createElement('option');
            opt.value = it.label;
            opt.text = it.label;
            if (idx === selectedIdx) opt.selected = true;
            selEl.appendChild(opt);
        });
    }

    function onBillPaymentModeChange() {
        const checked = document.querySelector('input[name="bill_payment_mode"]:checked');
        const mode = checked ? checked.value : 'Cash';
        populatePaymentSubAccountsSelect(
            mode,
            document.getElementById('billPaymentSubAccountLabel'),
            document.getElementById('billPaymentSubAccountSelect'),
            ''
        );
    }

    function onEditInvPaymentModeChange(preferredAccount) {
        const checked = document.querySelector('input[name="edit_inv_payment_mode"]:checked');
        const mode = checked ? checked.value : 'Cash';
        populatePaymentSubAccountsSelect(
            mode,
            document.getElementById('editInvSubAccountLabel'),
            document.getElementById('editInvSubAccountSelect'),
            preferredAccount || ''
        );
    }

    function openEditReceiptInvoiceModal(item) {
        if (!item || !item.id) return;
        const modal = document.getElementById('editReceiptInvoiceModal');
        if (!modal) return;
        document.getElementById('editInvId').value = item.id;
        const docSel = document.getElementById('editInvDoctorSelect');
        if (docSel && item.doctor_id && docSel.querySelector(`option[value="${item.doctor_id}"]`)) {
            docSel.value = String(item.doctor_id);
        }
        document.getElementById('editInvDateInput').value = item.invoice_date || '<?php echo date('Y-m-d'); ?>';
        document.getElementById('editInvPaidAmountInput').value = Number(item.paid_amount || 0).toFixed(2);
        document.getElementById('editInvAdditionalInfo').value = item.payment_additional_info || '';
        document.getElementById('editInvNotesInput').value = item.notes || '';

        const modeVal = ['Bank', 'Cash', 'Wallet'].includes(item.payment_method) ? item.payment_method : 'Cash';
        const radio = document.querySelector(`input[name="edit_inv_payment_mode"][value="${modeVal}"]`);
        if (radio) radio.checked = true;
        onEditInvPaymentModeChange(item.payment_account || '');

        modal.classList.remove('d-none');
    }

    function closeEditReceiptInvoiceModal() {
        const modal = document.getElementById('editReceiptInvoiceModal');
        if (modal) modal.classList.add('d-none');
    }

    function saveEditReceiptInvoiceModal(e) {
        e.preventDefault();
        const invId = document.getElementById('editInvId').value;
        const invDate = document.getElementById('editInvDateInput').value;
        const amtVal = parseFloat(document.getElementById('editInvPaidAmountInput').value || 0) || 0;
        if (!invId || !invDate || amtVal < 0) {
            showToast('Please enter valid Date and Amount.', 'error');
            return;
        }
        const modeEl = document.querySelector('input[name="edit_inv_payment_mode"]:checked');
        const btn = document.getElementById('btnSaveEditReceiptInv');
        const orig = btn ? btn.innerText : 'SAVE';
        if (btn) {
            btn.innerText = 'SAVING...';
            btn.disabled = true;
        }

        const fd = new FormData();
        fd.append('action', 'update_patient_invoice_receipt');
        fd.append('invoice_id', invId);
        fd.append('doctor_id', document.getElementById('editInvDoctorSelect')?.value || '');
        fd.append('invoice_date', invDate);
        fd.append('paid_amount', amtVal.toFixed(2));
        fd.append('payment_method', modeEl ? modeEl.value : 'Cash');
        fd.append('payment_account', document.getElementById('editInvSubAccountSelect')?.value || '');
        fd.append('payment_additional_info', (document.getElementById('editInvAdditionalInfo')?.value || '').trim());
        fd.append('notes', (document.getElementById('editInvNotesInput')?.value || '').trim());

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (btn) {
                    btn.innerText = orig;
                    btn.disabled = false;
                }
                if (data.status === 'success') {
                    closeEditReceiptInvoiceModal();
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    showToast(data.message || 'Failed to update receipt.', 'error');
                }
            })
            .catch(() => {
                if (btn) {
                    btn.innerText = orig;
                    btn.disabled = false;
                }
                showToast('Server error while updating receipt.', 'error');
            });
    }

    function deleteSavedInvoiceRecord(invoiceId) {
        if (!confirm('Are you sure you want to delete this receipt/invoice?')) return;
        const fd = new FormData();
        fd.append('action', 'delete_patient_invoice_receipt');
        fd.append('invoice_id', invoiceId);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    showToast(data.message || 'Failed to delete receipt/invoice.', 'error');
                }
            })
            .catch(() => showToast('Server error while deleting record.', 'error'));
    }

    function recalculateCreateBillTotal() {
        const previousFinalTotal = currentBillFinalTotal;
        const discountInput = document.getElementById('billDiscountPercentInput');
        const enteredDiscount = parseFloat(discountInput ? discountInput.value : 0);
        const discountPercent = Math.min(100, Math.max(0, Number.isFinite(enteredDiscount) ? enteredDiscount : 0));
        const tbody = document.getElementById('billInvoiceItemsTbody');
        if (tbody) tbody.innerHTML = '';
        let subtotal = 0;
        let patientDiscount = 0;
        let finalTotal = 0;

        currentBillSelectedItems.forEach(item => {
            const charges = Math.max(0, parseFloat(item.price || 0) || 0);
            const units = Math.max(1, parseInt(item.units || 1, 10) || 1);
            const gross = roundBillAmount(charges * units);
            const itemDiscount = Math.min(gross, roundBillAmount(Math.max(0, parseFloat(item.disc || 0) || 0)));
            const discountableAmount = roundBillAmount(Math.max(0, gross - itemDiscount));
            const patientItemDiscount = roundBillAmount(discountableAmount * discountPercent / 100);
            const netBeforeTax = roundBillAmount(Math.max(0, discountableAmount - patientItemDiscount));
            const tax = Math.max(0, parseFloat(item.tax || 0) || 0);
            const rowTotal = roundBillAmount(netBeforeTax + tax);

            item.disc = itemDiscount;
            item.patient_discount = patientItemDiscount;
            item.discount_percent = discountPercent;
            item.net_amount = netBeforeTax;
            item.total = rowTotal;

            subtotal += gross;
            patientDiscount += patientItemDiscount;
            finalTotal += rowTotal;

            if (tbody) {
                const formatAmount = value => Number(value || 0).toLocaleString('en-IN', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
                const row = document.createElement('tr');
                row.innerHTML = `
                    <td>${escapeHtml(item.tooth || '-')}</td>
                    <td>${escapeHtml(item.treatment_name || '-')}</td>
                    <td>${formatAmount(charges)}</td>
                    <td>${units}</td>
                    <td>${formatAmount(gross)}</td>
                `;
                tbody.appendChild(row);
            }
        });

        currentBillFinalTotal = roundBillAmount(finalTotal);
        const fmt = value => Number(value || 0).toLocaleString('en-IN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
        if (document.getElementById('billSumSubtotal')) document.getElementById('billSumSubtotal').innerText = fmt(subtotal);
        if (document.getElementById('billSumPatientDiscount')) document.getElementById('billSumPatientDiscount').innerText = fmt(patientDiscount);
        if (document.getElementById('billFinalAmount')) document.getElementById('billFinalAmount').innerText = fmt(currentBillFinalTotal);
        if (document.getElementById('billPreviousDue')) document.getElementById('billPreviousDue').innerText = fmt(billPreviousDueAmount);
        if (document.getElementById('billPreviousDueRow')) document.getElementById('billPreviousDueRow').classList.toggle('d-none', billPreviousDueAmount <= 0);
        if (document.getElementById('billAdvance')) document.getElementById('billAdvance').innerText = '- ' + fmt(billAdvanceAmount);
        if (document.getElementById('billAdvanceRow')) document.getElementById('billAdvanceRow').classList.toggle('d-none', billAdvanceAmount <= 0);
        const totalPayable = billTotalPayableFor(currentBillFinalTotal);
        const previousTotalPayable = billTotalPayableFor(previousFinalTotal);
        if (document.getElementById('billTotalPayable')) document.getElementById('billTotalPayable').innerText = fmt(totalPayable);
        if (document.getElementById('billTotalPayableRow')) document.getElementById('billTotalPayableRow').classList.toggle('d-none', billPreviousDueAmount <= 0 && billAdvanceAmount <= 0);

        const paymentInput = document.getElementById('billPaymentAmountInput');
        if (paymentInput) {
            const paymentAmount = parseFloat(paymentInput.value);
            if (!Number.isFinite(paymentAmount) || Math.abs(paymentAmount - previousTotalPayable) < 0.005) {
                paymentInput.value = totalPayable.toFixed(2);
            }
        }
    }

    const billPreviousDueAmount = <?php echo json_encode(round($totalDue, 2)); ?>;
    const billAdvanceAmount = <?php echo json_encode($patientAdvance); ?>;
    function billTotalPayableFor(finalTotal) {
        return roundBillAmount(Math.max(0, finalTotal + billPreviousDueAmount - billAdvanceAmount));
    }

    function openCreateBillModal(allowPendingOnly = false, pendingAmtOverride = 0) {
        const checkedChks = Array.from(document.querySelectorAll('.bill-item-chk:checked'));
        const allChks = Array.from(document.querySelectorAll('.bill-item-chk'));
        currentBillSelectedItems = [];
        const chksToUse = checkedChks.length > 0 ? checkedChks : (allowPendingOnly ? allChks : []);
        if (chksToUse.length === 0 && (!allowPendingOnly || billPreviousDueAmount <= 0)) {
            showToast('Please select at least one Treatment Done or Package item.', 'error');
            return;
        }
        chksToUse.forEach(chk => {
            try {
                const parsed = JSON.parse(chk.getAttribute('data-bill-item') || '{}');
                if (parsed && parsed.treatment_name) currentBillSelectedItems.push(parsed);
            } catch (err) {
                // ignore malformed item
            }
        });
        if (currentBillSelectedItems.length === 0 && billPreviousDueAmount <= 0) return;

        const discountInput = document.getElementById('billDiscountPercentInput');
        if (discountInput) discountInput.value = billDefaultDiscountPercent.toFixed(2);
        recalculateCreateBillTotal();

        const dateIn = document.getElementById('billInvoiceDateInput');
        if (dateIn && !dateIn.value) dateIn.value = '<?php echo date('Y-m-d'); ?>';
        const notesIn = document.getElementById('billInvoiceNotes');
        if (notesIn) notesIn.value = '';
        updateBillNotesCounter();

        const docSel = document.getElementById('billPaymentDoctorSelect');
        const firstDocId = currentBillSelectedItems[0]?.doctor_id || document.getElementById('visitDoctorSelect')?.value || '';
        const visitDocSelect = document.getElementById('visitDoctorSelect');
        const matchingVisitDoc = visitDocSelect && firstDocId ? visitDocSelect.querySelector(`option[value="${firstDocId}"]`) : null;
        if (docSel) docSel.value = firstDocId ? String(firstDocId) : '';
        const doctorName = currentBillSelectedItems[0]?.doctor_name || matchingVisitDoc?.textContent?.trim() || visitDocSelect?.selectedOptions?.[0]?.textContent?.trim() || '-';
        const doctorNameLabel = document.getElementById('billPaymentDoctorName');
        if (doctorNameLabel) doctorNameLabel.textContent = doctorName;
        const payAmtIn = document.getElementById('billPaymentAmountInput');
        if (payAmtIn) payAmtIn.value = billTotalPayableFor(currentBillFinalTotal).toFixed(2);
        const payNotesIn = document.getElementById('billPaymentNotes');
        if (payNotesIn) payNotesIn.value = '';
        const cashRadio = document.querySelector('input[name="bill_payment_mode"][value="Cash"]');
        if (cashRadio) cashRadio.checked = true;
        const addInfoIn = document.getElementById('billPaymentAdditionalInfo');
        if (addInfoIn) addInfoIn.value = '';
        onBillPaymentModeChange();

        const modal = document.getElementById('createBillInvoiceModal');
        if (modal) modal.classList.remove('d-none');
    }

    function closeCreateBillModal() {
        const modal = document.getElementById('createBillInvoiceModal');
        if (modal) modal.classList.add('d-none');
    }

    function saveCreateBillInvoice(e) {
        e.preventDefault();
        const enteredPayAmt = parseFloat(document.getElementById('billPaymentAmountInput')?.value || 0) || 0;
        if (!currentBillSelectedItems.length && enteredPayAmt <= 0) {
            showToast('Please enter Payment Amount.', 'error');
            return;
        }
        recalculateCreateBillTotal();
        const maxPayable = billTotalPayableFor(currentBillFinalTotal);
        if (enteredPayAmt > maxPayable + 0.005) {
            showToast('Payment amount cannot be more than total pending amount (₹' + maxPayable.toFixed(2) + ').', 'error');
            return;
        }
        const invDateVal = document.getElementById('billInvoiceDateInput')?.value || '';
        if (!invDateVal) {
            showToast('Please select Invoice Date.', 'error');
            return;
        }
        const discountPercent = parseFloat(document.getElementById('billDiscountPercentInput')?.value || '');
        if (!Number.isFinite(discountPercent) || discountPercent < 0 || discountPercent > 100) {
            showToast('Discount must be between 0 and 100%.', 'error');
            return;
        }
        recalculateCreateBillTotal();
        const payAmtVal = parseFloat(document.getElementById('billPaymentAmountInput')?.value || 0) || 0;
        const receiveOn = payAmtVal > 0;
        const payModeEl = document.querySelector('input[name="bill_payment_mode"]:checked');
        const payModeVal = payModeEl ? payModeEl.value : 'Cash';
        const payAccSel = document.getElementById('billPaymentSubAccountSelect');
        const payAccList = Array.isArray(billPaymentAccountsMap[payModeVal]) ? billPaymentAccountsMap[payModeVal] : [];
        if (receiveOn && payAccList.length > 0 && (!payAccSel || !payAccSel.value)) {
            showToast(`Please select ${payModeVal}.`, 'error');
            return;
        }

        const btn = document.getElementById('btnSaveBillInvoice');
        const orig = btn ? btn.innerText : 'SAVE';
        if (btn) {
            btn.innerText = 'SAVING...';
            btn.disabled = true;
        }

        const fd = new FormData();
        fd.append('action', 'create_patient_bill_invoice');
        fd.append('invoice_date', invDateVal);
        fd.append('notes', (document.getElementById('billInvoiceNotes')?.value || '').trim());
        fd.append('discount_percent', discountPercent.toFixed(2));
        fd.append('items_json', JSON.stringify(currentBillSelectedItems));
        fd.append('receive_payment', receiveOn ? '1' : '0');
        fd.append('payment_doctor_id', document.getElementById('billPaymentDoctorSelect')?.value || '');
        fd.append('payment_amount', receiveOn ? payAmtVal.toFixed(2) : '0');
        fd.append('payment_method', payModeVal);
        fd.append('payment_account', receiveOn && payAccSel ? payAccSel.value : '');
        fd.append('payment_additional_info', receiveOn ? ((document.getElementById('billPaymentAdditionalInfo')?.value || '').trim()) : '');
        fd.append('payment_notes', (document.getElementById('billPaymentNotes')?.value || '').trim());

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (btn) {
                    btn.innerText = orig;
                    btn.disabled = false;
                }
                if (data.status === 'success') {
                    closeCreateBillModal();
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 600);
                } else {
                    showToast(data.message || 'Failed to create bill.', 'error');
                }
            })
            .catch(() => {
                if (btn) {
                    btn.innerText = orig;
                    btn.disabled = false;
                }
                showToast('Server error while creating bill.', 'error');
            });
    }

    const billsLedgerMaster = <?php echo json_encode($billsLedgerEntries); ?>;
    const billsInvoiceMaster = billsLedgerMaster.filter(entry => entry.type === 'invoice' || entry.is_advance);
    let currentBillsFilteredList = billsInvoiceMaster.slice();

    function formatInrNum(val) {
        return Number(val || 0).toLocaleString('en-IN', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function openBillsReceiptsModal() {
        resetBillsLedgerFilter();
        const modal = document.getElementById('billsReceiptsModal');
        if (modal) modal.classList.remove('d-none');
    }

    function closeBillsReceiptsModal() {
        const modal = document.getElementById('billsReceiptsModal');
        if (modal) modal.classList.add('d-none');
    }

    function onBillsFilterModeChange() {
        const isRange = !!(document.getElementById('billsFilterRangeRadio')?.checked);
        const box = document.getElementById('billsRangeInputs');
        if (box) box.classList.toggle('d-none', !isRange);
    }

    function resetBillsLedgerFilter() {
        const allRadio = document.getElementById('billsFilterAllRadio');
        if (allRadio) allRadio.checked = true;
        const fromIn = document.getElementById('billsFromDate');
        const toIn = document.getElementById('billsToDate');
        if (fromIn) fromIn.value = '';
        if (toIn) toIn.value = '';
        onBillsFilterModeChange();
        currentBillsFilteredList = billsInvoiceMaster.slice();
        renderBillsLedgerTable();
    }

    function applyBillsLedgerFilter() {
        const isRange = !!(document.getElementById('billsFilterRangeRadio')?.checked);
        if (!isRange) {
            currentBillsFilteredList = billsInvoiceMaster.slice();
            renderBillsLedgerTable();
            return;
        }
        const fromDate = document.getElementById('billsFromDate')?.value || '';
        const toDate = document.getElementById('billsToDate')?.value || '';
        currentBillsFilteredList = billsInvoiceMaster.filter(entry => {
            if (fromDate && entry.raw_date < fromDate) return false;
            if (toDate && entry.raw_date > toDate) return false;
            return true;
        });
        renderBillsLedgerTable();
    }

    function buildBillsEntryDetailsHtml(entry) {
        let html = `<div class="bills-ledger-doc-name">${escapeHtml(entry.doctor_name || '')}</div>`;
        if (entry.type === 'invoice') {
            const items = Array.isArray(entry.items) ? entry.items : [];
            if (items.length > 0) {
                html += '<div class="bills-ledger-items-list">';
                items.forEach(it => {
                    const toothHtml = it.tooth ? `<div class="bills-ledger-item-tooth">[${escapeHtml(it.tooth)}]</div>` : '';
                    const amtHtml = items.length > 1 ? `<div class="bills-ledger-item-amt">${formatInrNum(it.total)}</div>` : '';
                    html += `
                        <div class="bills-ledger-item-row">
                            <div class="bills-ledger-item-name">
                                ${escapeHtml(it.desc || '-')}
                                ${toothHtml}
                            </div>
                            ${amtHtml}
                        </div>
                    `;
                });
                html += '</div>';
            }
            const payments = Array.isArray(entry.payments) ? entry.payments : [];
            payments.forEach(p => {
                html += `<div class="text-muted small">Received ${formatInrNum(p.amount)} on ${escapeHtml(p.date_formatted || '')} - ${escapeHtml(p.mode || '')}${p.doctor_name ? ' - ' + escapeHtml(p.doctor_name) : ''}</div>`;
            });
            const refunds = Array.isArray(entry.refunds) ? entry.refunds : [];
            refunds.forEach(r => {
                html += `<div class="text-danger small">Refunded ${formatInrNum(r.amount)} on ${escapeHtml(r.date_formatted || '')} - ${escapeHtml(r.mode || '')}</div>`;
            });
            if (entry.payment_status) {
                const statusClass = entry.payment_status === 'Paid' ? 'text-success' : (entry.payment_status === 'Partially Paid' ? 'text-warning' : 'text-danger');
                html += `<div class="small fw-semibold ${statusClass}">${escapeHtml(entry.payment_status)}</div>`;
            }
        } else if (entry.is_advance) {
            html += `<div class="text-muted small">Received ${formatInrNum(entry.paid_amount)} on ${escapeHtml(entry.date_formatted || '')} - ${escapeHtml(entry.mode_text || '')}</div>`;
            if (entry.notes) html += `<div class="text-muted small">${escapeHtml(entry.notes)}</div>`;
            html += '<div class="small fw-semibold text-success">Advance</div>';
        } else if (entry.mode_text) {
            html += `<div>${escapeHtml(entry.mode_text)}</div>`;
        }
        return html;
    }

    function renderBillsLedgerTable() {
        const tbody = document.getElementById('billsLedgerTbody');
        const masterChk = document.getElementById('billsLedgerSelectAll');
        if (!tbody) return;
        tbody.innerHTML = '';

        if (currentBillsFilteredList.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">No bills or receipts found.</td></tr>';
            if (masterChk) masterChk.checked = false;
            updateBillsLedgerTotals();
            return;
        }

        currentBillsFilteredList.forEach((entry, idx) => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>
                    <input type="checkbox"
                           class="form-check-input bills-ledger-chk bills-row-chk"
                           data-index="${idx}"
                           data-total="${entry.total_amount || 0}"
                           data-paid="${entry.paid_amount || 0}"
                           data-pending="${entry.due_amount || 0}"
                           checked
                           onchange="onBillsLedgerRowChkChange()">
                </td>
                <td>${escapeHtml(entry.date_formatted || '')}</td>
                <td>${escapeHtml(entry.voucher || '')}</td>
                <td>${buildBillsEntryDetailsHtml(entry)}</td>
                <td class="text-end">${formatInrNum(entry.total_amount)}</td>
                <td class="text-end">${formatInrNum(entry.paid_amount)}</td>
                <td class="text-end">${formatInrNum(entry.due_amount)}</td>
            `;
            tbody.appendChild(tr);
        });

        if (masterChk) masterChk.checked = true;
        updateBillsLedgerTotals();
    }

    function renderPaymentTabTable() {
        const tbody = document.getElementById('paymentTabTbody');
        if (!tbody) return;
        tbody.innerHTML = '';
        let totalSum = 0;
        let paidSum = 0;
        let pendingSum = 0;

        if (billsInvoiceMaster.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">No bills or receipts found.</td></tr>';
        }

        billsInvoiceMaster.forEach((entry, idx) => {
            const due = parseFloat(entry.due_amount || 0) || 0;
            totalSum += parseFloat(entry.total_amount || 0) || 0;
            paidSum += parseFloat(entry.paid_amount || 0) || 0;
            pendingSum += due;
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td>${escapeHtml(entry.date_formatted || '')}</td>
                <td>${escapeHtml(entry.voucher || '')}</td>
                <td>${buildBillsEntryDetailsHtml(entry)}</td>
                <td class="text-end">${formatInrNum(entry.total_amount)}</td>
                <td class="text-end">${formatInrNum(entry.paid_amount)}</td>
                <td class="text-end">${formatInrNum(due)}</td>
            `;
            tbody.appendChild(tr);
        });

        document.getElementById('paymentTabTotal').innerText = 'INR ' + formatInrNum(totalSum);
        document.getElementById('paymentTabPaid').innerText = 'INR ' + formatInrNum(paidSum);
        document.getElementById('paymentTabPending').innerText = 'INR ' + formatInrNum(pendingSum);
    }

    function openCollectPaymentModal(idx) {
        const entry = billsInvoiceMaster[idx];
        const modal = document.getElementById('collectPaymentModal');
        if (!entry || !modal) return;
        const due = parseFloat(entry.due_amount || 0) || 0;
        document.getElementById('collectPayInvoiceId').value = entry.id;
        document.getElementById('collectPayVoucher').innerText = entry.voucher || '';
        document.getElementById('collectPayPendingText').innerText = formatInrNum(due);
        const amtIn = document.getElementById('collectPayAmount');
        amtIn.max = due.toFixed(2);
        amtIn.value = due.toFixed(2);
        document.getElementById('collectPayDate').value = '<?php echo date('Y-m-d'); ?>';
        document.getElementById('collectPayMethod').value = 'Cash';
        document.getElementById('collectPayNotes').value = '';
        modal.classList.remove('d-none');
    }

    function closeCollectPaymentModal() {
        const modal = document.getElementById('collectPaymentModal');
        if (modal) modal.classList.add('d-none');
    }

    function saveCollectPayment(e) {
        e.preventDefault();
        const amt = parseFloat(document.getElementById('collectPayAmount').value || 0) || 0;
        if (amt <= 0) {
            showToast('Please enter a valid amount.', 'error');
            return;
        }
        const btn = document.getElementById('btnSaveCollectPayment');
        const orig = btn ? btn.innerText : 'Pay';
        if (btn) {
            btn.innerText = 'Saving...';
            btn.disabled = true;
        }

        const fd = new FormData();
        fd.append('action', 'collect_patient_invoice_payment');
        fd.append('invoice_id', document.getElementById('collectPayInvoiceId').value);
        fd.append('amount', amt.toFixed(2));
        fd.append('payment_date', document.getElementById('collectPayDate').value);
        fd.append('payment_method', document.getElementById('collectPayMethod').value);
        fd.append('notes', document.getElementById('collectPayNotes').value.trim());

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    if (btn) {
                        btn.innerText = orig;
                        btn.disabled = false;
                    }
                    showToast(data.message || 'Failed to save payment.', 'error');
                }
            })
            .catch(() => {
                if (btn) {
                    btn.innerText = orig;
                    btn.disabled = false;
                }
                showToast('Server error while saving payment.', 'error');
            });
    }

    function openRefundModal(invoiceId, invoiceNo, paidAmount) {
        const modal = document.getElementById('refundPaymentModal');
        if (!modal) return;
        const paid = parseFloat(paidAmount || 0) || 0;
        document.getElementById('refundInvoiceId').value = invoiceId;
        document.getElementById('refundVoucher').innerText = 'Invoice #' + invoiceNo;
        document.getElementById('refundPaidText').innerText = formatInrNum(paid);
        const amtIn = document.getElementById('refundAmount');
        amtIn.max = paid.toFixed(2);
        amtIn.value = paid.toFixed(2);
        document.getElementById('refundDate').value = '<?php echo date('Y-m-d'); ?>';
        document.getElementById('refundMethod').value = 'Cash';
        document.getElementById('refundReason').value = '';
        modal.classList.remove('d-none');
    }

    function closeRefundModal() {
        const modal = document.getElementById('refundPaymentModal');
        if (modal) modal.classList.add('d-none');
    }

    function saveRefundPayment(e) {
        e.preventDefault();
        const amt = parseFloat(document.getElementById('refundAmount').value || 0) || 0;
        const reason = document.getElementById('refundReason').value.trim();
        if (amt <= 0) {
            showToast('Please enter a valid refund amount.', 'error');
            return;
        }
        if (!reason) {
            showToast('Please enter the reason for refund.', 'error');
            return;
        }
        if (!confirm('Refund ' + formatInrNum(amt) + ' to the patient?')) return;
        const btn = document.getElementById('btnSaveRefund');
        const orig = btn ? btn.innerText : 'Refund';
        if (btn) {
            btn.innerText = 'Saving...';
            btn.disabled = true;
        }

        const fd = new FormData();
        fd.append('action', 'refund_patient_invoice_payment');
        fd.append('invoice_id', document.getElementById('refundInvoiceId').value);
        fd.append('amount', amt.toFixed(2));
        fd.append('refund_date', document.getElementById('refundDate').value);
        fd.append('refund_method', document.getElementById('refundMethod').value);
        fd.append('reason', reason);

        fetch(<?php echo json_encode(BASE_URL . '/patients/view?id=' . $id); ?>, {
                method: 'POST',
                body: fd
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    setTimeout(() => window.location.reload(), 500);
                } else {
                    if (btn) {
                        btn.innerText = orig;
                        btn.disabled = false;
                    }
                    showToast(data.message || 'Failed to save refund.', 'error');
                }
            })
            .catch(() => {
                if (btn) {
                    btn.innerText = orig;
                    btn.disabled = false;
                }
                showToast('Server error while saving refund.', 'error');
            });
    }

    document.addEventListener('DOMContentLoaded', renderPaymentTabTable);

    function toggleAllBillsLedgerRows(masterChk) {
        const checked = !!(masterChk && masterChk.checked);
        document.querySelectorAll('#billsLedgerTbody .bills-row-chk').forEach(chk => {
            chk.checked = checked;
        });
        updateBillsLedgerTotals();
    }

    function onBillsLedgerRowChkChange() {
        const all = Array.from(document.querySelectorAll('#billsLedgerTbody .bills-row-chk'));
        const checked = all.filter(c => c.checked);
        const masterChk = document.getElementById('billsLedgerSelectAll');
        if (masterChk) masterChk.checked = all.length > 0 && checked.length === all.length;
        updateBillsLedgerTotals();
    }

    function updateBillsLedgerTotals() {
        let totalSum = 0;
        let paidSum = 0;
        let pendingSum = 0;
        document.querySelectorAll('#billsLedgerTbody .bills-row-chk:checked').forEach(chk => {
            totalSum += parseFloat(chk.getAttribute('data-total') || 0) || 0;
            paidSum += parseFloat(chk.getAttribute('data-paid') || 0) || 0;
            pendingSum += parseFloat(chk.getAttribute('data-pending') || 0) || 0;
        });
        const tEl = document.getElementById('billsTotalAmount');
        const pEl = document.getElementById('billsTotalPaid');
        const dEl = document.getElementById('billsTotalPending');
        if (tEl) tEl.innerText = 'INR ' + formatInrNum(totalSum);
        if (pEl) pEl.innerText = 'INR ' + formatInrNum(paidSum);
        if (dEl) dEl.innerText = 'INR ' + formatInrNum(pendingSum);
    }

    function printReceiptInvoice(invoiceId) {
        const frame = document.createElement('iframe');
        frame.title = 'Receipt print';
        frame.style.position = 'fixed';
        frame.style.left = '-10000px';
        frame.style.width = '900px';
        frame.style.height = '1200px';
        frame.style.border = '0';

        showToast('Preparing print...', 'success');
        frame.onload = async () => {
            try {
                const printWindow = frame.contentWindow;
                if (!printWindow || typeof printWindow.buildDocumentPdf !== 'function') {
                    throw new Error('Receipt print frame is unavailable.');
                }
                const bytes = await printWindow.buildDocumentPdf();
                LetterheadPdf.printBytes(bytes);
            } catch (error) {
                showToast('Unable to open receipt print dialog.', 'error');
                console.error(error);
            } finally {
                frame.remove();
            }
        };
        frame.onerror = () => {
            frame.remove();
            showToast('Unable to load receipt for printing.', 'error');
        };
        frame.src = <?php echo json_encode(BASE_URL . '/billing/print?id='); ?> + encodeURIComponent(invoiceId);
        document.body.appendChild(frame);
    }

    function triggerPrintAreaHtml(titleText, innerHtml, useSummaryLayout) {
        const printArea = document.createElement('div');
        const isPatientSummary = useSummaryLayout || titleText === 'Patient Summary';
        const isClinicalNotes = !isPatientSummary && (titleText === 'Clinical Notes' || titleText === 'Clinical Note');
        const isBillsReceipts = titleText === 'Bills/Receipts';
        printArea.innerHTML = `
            <div class="patient-print-header border-bottom pb-2 mb-3">
                <div class="patient-print-heading">
                    <div class="patient-print-patient">
                        <span>Patient: </span><strong><?php echo htmlspecialchars($invModalPatientHeading); ?></strong>
                    </div>
                </div>
                <div class="patient-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?>
                        <div class="patient-print-phone"><?php echo htmlspecialchars($clinicPhone); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            ${innerHtml}
        `;
        printArea.querySelectorAll('table').forEach(table => {
            const headerRow = table.querySelector('thead tr');
            if (!headerRow) return;
            let filesColumn = -1;
            let headerPos = 0;
            Array.from(headerRow.cells).forEach(headerCell => {
                if (headerCell.textContent.trim().toLowerCase() === 'files') filesColumn = headerPos;
                headerPos += headerCell.colSpan || 1;
            });
            if (filesColumn < 0) return;
            table.querySelectorAll('tr').forEach(row => {
                let pos = 0;
                for (const cell of Array.from(row.cells)) {
                    const span = cell.colSpan || 1;
                    if (filesColumn >= pos && filesColumn < pos + span) {
                        if (span > 1) cell.colSpan = span - 1;
                        else cell.remove();
                        break;
                    }
                    pos += span;
                }
            });
        });
        LetterheadPdf.print(printArea, {
            mode: 'document',
            printCss: 'body.printing-bills-ledger #billsLedgerPrintArea',
            pageClass: isClinicalNotes ? 'print-clinical-notes' : (isBillsReceipts ? 'print-bills-receipts' : (isPatientSummary ? 'print-patient-summary' : ''))
        });
    }

    function buildSummarySectionHtml(sec) {
        const clone = sec.cloneNode(true);
        clone.removeAttribute('id');
        clone.querySelectorAll('[id]').forEach(el => el.removeAttribute('id'));
        clone.querySelectorAll('.d-none').forEach(el => el.classList.remove('d-none'));
        clone.querySelectorAll('.no-print, .cn-saved-print-btn, .cn-saved-collapse-btn, .operatory-row-actions, .pkg-sitting-note-actions, .dropdown').forEach(el => el.remove());
        return `<div class="patient-summary-section mb-4">${clone.outerHTML}</div>`;
    }

    function printPatientSection(sectionId, sectionTitle) {
        const sec = document.getElementById(sectionId);
        if (!sec) return;
        triggerPrintAreaHtml(sectionTitle || 'Patient Record', buildSummarySectionHtml(sec), true);
    }

    function printPatientSummary() {
        const sectionIds = [
            'savedClinicalNotesSection',
            'savedTreatmentPlansSection',
            'savedTreatmentDoneSection',
            'savedTreatmentPackagesSection',
            'savedPrescriptionsSection',
            'savedInstructionsSection'
        ];
        let html = '';
        sectionIds.forEach(id => {
            const sec = document.getElementById(id);
            if (!sec) return;
            html += buildSummarySectionHtml(sec);
        });
        if (html === '') {
            showToast('No records available to print.', 'error');
            return;
        }
        triggerPrintAreaHtml('Patient Summary', html);
    }

    function printClinicalNoteRow(linkEl) {
        const row = linkEl ? linkEl.closest('tr') : null;
        const table = linkEl ? linkEl.closest('table') : null;
        if (!row || !table) {
            printPatientSection('savedClinicalNotesSection', 'Clinical Notes');
            return;
        }
        const cloneTable = table.cloneNode(false);
        const thead = table.querySelector('thead');
        if (thead) cloneTable.appendChild(thead.cloneNode(true));
        const tbody = document.createElement('tbody');
        tbody.appendChild(row.cloneNode(true));
        cloneTable.appendChild(tbody);
        cloneTable.querySelectorAll('.no-print, .operatory-row-actions, .dropdown').forEach(el => el.remove());
        const section = document.getElementById('savedClinicalNotesSection');
        const heading = section ? section.querySelector('.emr-sub-heading') : null;
        let headingHtml = '';
        if (heading) {
            const headingClone = heading.cloneNode(true);
            headingClone.querySelectorAll('.cn-saved-print-btn, .cn-saved-collapse-btn').forEach(el => el.remove());
            headingHtml = headingClone.outerHTML;
        }
        triggerPrintAreaHtml('Clinical Note', `<div class="patient-summary-section mb-4"><div class="cn-saved-visit-wrap">${headingHtml}${cloneTable.outerHTML}</div></div>`, true);
    }

    function printBillsReceiptsLedger() {
        const checkedIndices = Array.from(document.querySelectorAll('#billsLedgerTbody .bills-row-chk:checked'))
            .map(c => parseInt(c.getAttribute('data-index'), 10));
        if (checkedIndices.length === 0) {
            showToast('Please select at least one record to print.', 'error');
            return;
        }

        let totalSum = 0;
        let paidSum = 0;
        let pendingSum = 0;
        let rowsHtml = '';
        checkedIndices.forEach(idx => {
            const entry = currentBillsFilteredList[idx];
            if (!entry) return;
            totalSum += parseFloat(entry.total_amount || 0) || 0;
            paidSum += parseFloat(entry.paid_amount || 0) || 0;
            pendingSum += parseFloat(entry.due_amount || 0) || 0;
            rowsHtml += `
                <tr>
                    <td>${escapeHtml(entry.date_formatted || '')}</td>
                    <td>${escapeHtml(entry.voucher || '')}</td>
                    <td>${buildBillsEntryDetailsHtml(entry)}</td>
                    <td class="text-end">${formatInrNum(entry.total_amount)}</td>
                    <td class="text-end">${formatInrNum(entry.paid_amount)}</td>
                    <td class="text-end">${formatInrNum(entry.due_amount)}</td>
                </tr>
            `;
        });

        const tableHtml = `
            <table class="bills-ledger-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Voucher</th>
                        <th>Particulars</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Paid Amount</th>
                        <th class="text-end">Pending Amount</th>
                    </tr>
                </thead>
                <tbody>${rowsHtml}</tbody>
                <tfoot>
                    <tr>
                        <td colspan="3" class="text-center">Total</td>
                        <td class="text-end">INR ${formatInrNum(totalSum)}</td>
                        <td class="text-end">INR ${formatInrNum(paidSum)}</td>
                        <td class="text-end">INR ${formatInrNum(pendingSum)}</td>
                    </tr>
                </tfoot>
            </table>
        `;
        triggerPrintAreaHtml('Bills/Receipts', tableHtml);
    }

    function printPaymentTab() {
        if (billsInvoiceMaster.length === 0) {
            showToast('No bills or receipts to print.', 'error');
            return;
        }
        const table = document.querySelector('#paymentTabTableWrap table');
        if (!table) return;
        const clone = table.cloneNode(true);
        clone.querySelectorAll('th[style]').forEach(th => th.removeAttribute('style'));
        triggerPrintAreaHtml('Bills/Receipts', clone.outerHTML);
    }

    let currentPatientLedgerRows = [];

    function openPatientLedgerModal() {
        resetPatientLedgerFilters();
        const modal = document.getElementById('patientLedgerModal');
        if (modal) modal.classList.remove('d-none');
    }

    function closePatientLedgerModal() {
        const modal = document.getElementById('patientLedgerModal');
        if (modal) modal.classList.add('d-none');
    }

    function formatIsoLocal(d) {
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
    }

    function onLedgerDatePresetChange() {
        const preset = document.getElementById('ledgerDatePresetSelect')?.value || 'today';
        const fromIn = document.getElementById('ledgerFromDate');
        const toIn = document.getElementById('ledgerToDate');
        if (!fromIn || !toIn) return;
        const now = new Date();
        if (preset === 'today') {
            const s = formatIsoLocal(now);
            fromIn.value = s;
            toIn.value = s;
        } else if (preset === 'yesterday') {
            const y = new Date(now);
            y.setDate(y.getDate() - 1);
            const s = formatIsoLocal(y);
            fromIn.value = s;
            toIn.value = s;
        } else if (preset === 'this_week') {
            const first = new Date(now);
            first.setDate(now.getDate() - now.getDay());
            fromIn.value = formatIsoLocal(first);
            toIn.value = formatIsoLocal(now);
        } else if (preset === 'this_month') {
            const first = new Date(now.getFullYear(), now.getMonth(), 1);
            fromIn.value = formatIsoLocal(first);
            toIn.value = formatIsoLocal(now);
        } else if (preset === 'last_month') {
            const first = new Date(now.getFullYear(), now.getMonth() - 1, 1);
            const last = new Date(now.getFullYear(), now.getMonth(), 0);
            fromIn.value = formatIsoLocal(first);
            toIn.value = formatIsoLocal(last);
        } else {
            fromIn.value = '';
            toIn.value = '';
        }
        renderPatientLedgerTable();
    }

    function resetPatientLedgerFilters() {
        const presetSel = document.getElementById('ledgerDatePresetSelect');
        if (presetSel) presetSel.value = 'all';
        const typeSel = document.getElementById('ledgerTypeSelect');
        if (typeSel) typeSel.value = 'All';
        onLedgerDatePresetChange();
    }

    function renderPatientLedgerTable() {
        const fromDate = document.getElementById('ledgerFromDate')?.value || '';
        const toDate = document.getElementById('ledgerToDate')?.value || '';
        const typeFilter = document.getElementById('ledgerTypeSelect')?.value || 'All';
        const tbody = document.getElementById('patientLedgerTbody');
        if (!tbody) return;

        currentPatientLedgerRows = billsLedgerMaster.filter(entry => {
            if (fromDate && entry.raw_date < fromDate) return false;
            if (toDate && entry.raw_date > toDate) return false;
            if (typeFilter === 'Invoice' && entry.type !== 'invoice') return false;
            if (typeFilter === 'Receipt' && entry.type !== 'receipt') return false;
            if (typeFilter === 'Refund' && entry.type !== 'refund') return false;
            return true;
        });

        tbody.innerHTML = '';
        let debitSum = 0;
        let creditSum = 0;

        if (currentPatientLedgerRows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted py-4">No ledger records found.</td></tr>';
        } else {
            currentPatientLedgerRows.forEach(entry => {
                const debitVal = parseFloat(entry.debit || 0) || 0;
                const creditVal = parseFloat(entry.credit || 0) || 0;
                debitSum += debitVal;
                creditSum += creditVal;

                const vType = entry.type === 'invoice' ? 'Invoice' : (entry.type === 'refund' ? 'Refund' : 'Receipt');
                const vNo = entry.voucher_no || (entry.voucher || '');
                const partText = entry.particular || '';

                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>${escapeHtml(entry.date_formatted || '')}</td>
                    <td>${escapeHtml(vType)}</td>
                    <td>${escapeHtml(vNo)}</td>
                    <td>${escapeHtml(partText)}</td>
                    <td class="text-end">${debitVal > 0 ? formatInrNum(debitVal) : ''}</td>
                    <td class="text-end">${creditVal > 0 ? formatInrNum(creditVal) : ''}</td>
                `;
                tbody.appendChild(tr);
            });
        }

        const closingDiff = Math.abs(debitSum - creditSum);
        const closingSuffix = closingDiff === 0 ? '' : (debitSum > creditSum ? ' Dr' : ' Cr');
        if (document.getElementById('ledgerTotalDebit')) {
            document.getElementById('ledgerTotalDebit').innerText = formatInrNum(debitSum);
        }
        if (document.getElementById('ledgerTotalCredit')) {
            document.getElementById('ledgerTotalCredit').innerText = formatInrNum(creditSum);
        }
        if (document.getElementById('ledgerClosingBalance')) {
            document.getElementById('ledgerClosingBalance').innerText = formatInrNum(closingDiff) + closingSuffix;
        }
    }


    document.addEventListener('DOMContentLoaded', renderDocsFolderFiles);

    document.addEventListener('show.bs.dropdown', function(e) {
        const respWrap = e.target ? e.target.closest('.table-responsive') : null;
        if (respWrap) respWrap.classList.add('dropdown-open');
    });

    document.addEventListener('hide.bs.dropdown', function(e) {
        const respWrap = e.target ? e.target.closest('.table-responsive') : null;
        if (respWrap) respWrap.classList.remove('dropdown-open');
    });

    // Open Bills/Receipts when arriving from calendar "Bill & Collect"
    <?php if (isset($_GET['open']) && $_GET['open'] === 'bills'): ?>
        document.addEventListener('DOMContentLoaded', function() {
            if (typeof openBillsReceiptsModal === 'function') {
                openBillsReceiptsModal();
            }
            if (window.history && window.history.replaceState) {
                const url = new URL(window.location.href);
                url.searchParams.delete('open');
                window.history.replaceState(null, '', url.pathname + url.search);
            }
        });
    <?php endif; ?>

    // Auto-open WhatsApp with Welcome Message if redirected from patient registration
    <?php if (isset($_GET['welcome_wa']) && $_GET['welcome_wa'] == '1' && !empty($patient['phone'])): ?>
        document.addEventListener('DOMContentLoaded', function() {
            <?php
            $rawPhone = preg_replace('/[^0-9]/', '', $patient['phone']);
            if (strlen($rawPhone) === 10) {
                $waPhone = '91' . $rawPhone;
            } else {
                $waPhone = $rawPhone;
            }
            $patName = !empty($patient['name']) ? $patient['name'] : 'Patient';
            $patUid = !empty($patient['patient_uid']) ? $patient['patient_uid'] : '';
            $cName = !empty($clinicTitle) ? $clinicTitle : 'Roots dental clinic';

            $welcomeMsg = "Hello $patName,\n\nWelcome to *$cName*!\nYour Patient ID is *$patUid*.\n\nThank you for choosing us for your dental care. We look forward to serving you with the best treatment and smile!\n\nFor any inquiries or appointments, feel free to contact us here.\n\nWarm regards,\n*$cName*";
            ?>
            const waUrl = "https://api.whatsapp.com/send?phone=<?php echo urlencode($waPhone); ?>&text=<?php echo urlencode($welcomeMsg); ?>";

            // Remove query param from browser address bar cleanly
            if (window.history && window.history.replaceState) {
                const url = new URL(window.location.href);
                url.searchParams.delete('welcome_wa');
                window.history.replaceState(null, '', url.pathname + url.search);
            }

            // Open WhatsApp Web / App directly in a new tab
            window.open(waUrl, '_blank');
        });
    <?php endif; ?>
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>