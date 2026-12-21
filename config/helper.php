<?php

// Authentication check helper
function check_auth()
{
    global $conn;
    if (!isset($_SESSION['user_id'])) {
        header("Location: " . BASE_URL . "/login");
        exit();
    }

    $authenticatedUserId = intval($_SESSION['user_id']);
    $userRes = mysqli_query($conn, "SELECT name, email, role, status FROM users WHERE id = $authenticatedUserId LIMIT 1");
    if (!$userRes) {
        die("Authentication check failed: " . mysqli_error($conn));
    }
    $authenticatedUser = mysqli_fetch_assoc($userRes);
    if (!$authenticatedUser || strtolower($authenticatedUser['status'] ?? '') !== 'active') {
        session_unset();
        session_destroy();
        header("Location: " . BASE_URL . "/login");
        exit();
    }
    $_SESSION['user_name'] = $authenticatedUser['name'];
    $_SESSION['user_email'] = $authenticatedUser['email'];
    $_SESSION['user_role'] = $authenticatedUser['role'];

    // Refresh permissions dynamically for logged in doctor or staff
    if (isset($conn) && !empty($_SESSION['user_email'])) {
        $userEmail = clean_input($conn, $_SESSION['user_email']);
        $docQ = mysqli_query($conn, "SELECT id, role FROM doctors WHERE LOWER(email_personal) = LOWER('$userEmail') LIMIT 1");
        if ($docQ && mysqli_num_rows($docQ) > 0) {
            $docRow = mysqli_fetch_assoc($docQ);
            $docId = intval($docRow['id']);
            $docType = ($docRow['role'] === 'Staff') ? 'staff' : 'doctor';
            $_SESSION['doctor_id'] = $docId;

            $pRes = mysqli_query($conn, "SELECT * FROM user_permissions WHERE entity_id = $docId AND user_type = '$docType'");
            if ($pRes) {
                $_SESSION['user_permissions'] = [];
                while ($p = mysqli_fetch_assoc($pRes)) {
                    $_SESSION['user_permissions'][$p['module_name']] = $p;
                }
            }
        }
    }
}

// Admin only access check helper
function check_admin()
{
    check_auth();
    $role = strtolower($_SESSION['user_role'] ?? '');
    if ($role === 'admin' || $role === 'owner') {
        return;
    }

    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $allowed = false;
    if (strpos($uri, '/modules/settings/index.php') !== false || preg_match('#/admin/?(\?|$)#', $uri) || preg_match('#/modules/settings/?(\?|$)#', $uri)) {
        $allowed = has_permission('admin', 'view') || has_permission('admin_dashboard', 'view');
    } elseif (strpos($uri, '/user-role') !== false || strpos($uri, '/user_role') !== false) {
        $allowed = false;
    } elseif (strpos($uri, '/clinic') !== false || strpos($uri, '/owner-doctor') !== false || strpos($uri, '/staff') !== false || strpos($uri, '/holiday') !== false || strpos($uri, '/operatory') !== false || strpos($uri, '/appointment-series') !== false || strpos($uri, '/project') !== false) {
        $allowed = has_permission('settings', 'view') || has_permission('settings_practice', 'view');
    } elseif (strpos($uri, '/bank-account') !== false || strpos($uri, '/cash') !== false || strpos($uri, '/wallet') !== false) {
        $allowed = has_permission('settings', 'view') || has_permission('settings_payment', 'view');
    } elseif (strpos($uri, '/rate-card') !== false || strpos($uri, '/packages') !== false) {
        $allowed = has_permission('settings', 'view') || has_permission('settings_growth', 'view');
    } elseif (strpos($uri, '/vendors') !== false || strpos($uri, '/inventory-categories') !== false || strpos($uri, '/inventory-items') !== false || strpos($uri, '/accounts') !== false) {
        $allowed = has_permission('settings', 'view') || has_permission('settings_inventory', 'view');
    } elseif (strpos($uri, '/medical-conditions') !== false || strpos($uri, '/dental-conditions') !== false || strpos($uri, '/medications') !== false || strpos($uri, '/patient-groups') !== false || strpos($uri, '/patient-sources') !== false || strpos($uri, '/patient-source-types') !== false || strpos($uri, '/patient-referrals') !== false) {
        $allowed = has_permission('settings', 'view') || has_permission('settings_profile', 'view');
    } elseif (strpos($uri, '/modules/settings/') !== false) {
        $allowed = has_permission('settings', 'view') || has_permission('settings_emr', 'view');
    }

    if (!$allowed) {
        set_flash('danger', "Access denied! Only administrators have access to clinic settings.");
        $redirectUrl = BASE_URL . "/dashboard";
        if (!headers_sent()) {
            header("Location: " . $redirectUrl);
        } else {
            echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
        }
        exit();
    }
}

/**
 * Build an app-root URL that works on both local (/roots_hospital) and live (domain root).
 * Pass path without leading slash, e.g. app_url('api/toggle-status').
 */
function app_url($path = '')
{
    $base = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';
    $path = ltrim((string) $path, '/');
    if ($path === '') {
        return $base === '' ? '/' : $base;
    }
    return ($base === '' ? '' : $base) . '/' . $path;
}

/**
 * Next auto-generated patient code: lowest unused number starting at 21000
 * (21000, 21001, 21002, ...). Codes already taken are skipped.
 */
function get_next_patient_code($conn, $start = 21000)
{
    $next = intval($start);
    if (!$conn) {
        return (string) $next;
    }
    $res = mysqli_query(
        $conn,
        "SELECT CAST(patient_code AS UNSIGNED) AS code_num
         FROM patients
         WHERE patient_code REGEXP '^[0-9]+$' AND CAST(patient_code AS UNSIGNED) >= {$next}
         ORDER BY code_num ASC"
    );
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $num = intval($row['code_num']);
            if ($num > $next) {
                break;
            }
            if ($num === $next) {
                $next++;
            }
        }
    }
    return (string) $next;
}

/**
 * Build display name for a doctors-table row.
 */
function format_doctor_display_name($row)
{
    if (!is_array($row)) {
        return '';
    }
    $title = trim((string)($row['title'] ?? ''));
    $name = trim(
        preg_replace(
            '/\s+/',
            ' ',
            trim(($row['first_name'] ?? '') . ' ' . ($row['middle_name'] ?? '') . ' ' . ($row['surname'] ?? ''))
        )
    );
    if ($name === '') {
        $name = trim((string)($row['short_name'] ?? ''));
    }
    if ($name === '') {
        return '';
    }
    if ($title === '') {
        $title = 'Dr.';
    }
    return trim($title . ' ' . $name);
}

/**
 * Active doctors from doctors table (not users). Used by appointment/billing dropdowns.
 * @param bool $includeStaff Include Staff role rows
 * @return array<int, array{id:int,name:string,speciality:string,role:string,title:string,first_name:string,middle_name:string,surname:string}>
 */
function get_active_doctors($conn, $includeStaff = false)
{
    $doctors = [];
    if (!$conn) {
        return $doctors;
    }
    $roleFilter = $includeStaff
        ? ''
        : " AND (role IS NULL OR TRIM(role) = '' OR LOWER(TRIM(role)) <> 'staff')";
    $sql = "SELECT id, title, first_name, middle_name, surname, short_name, speciality, role
            FROM doctors
            WHERE is_active = 1{$roleFilter}
            ORDER BY first_name ASC, surname ASC, id ASC";
    $res = mysqli_query($conn, $sql);
    if (!$res) {
        return $doctors;
    }
    while ($row = mysqli_fetch_assoc($res)) {
        $display = format_doctor_display_name($row);
        if ($display === '') {
            continue;
        }
        $doctors[] = [
            'id' => intval($row['id']),
            'name' => $display,
            'speciality' => trim((string)($row['speciality'] ?? '')),
            'role' => trim((string)($row['role'] ?? '')),
            'title' => trim((string)($row['title'] ?? '')),
            'first_name' => trim((string)($row['first_name'] ?? '')),
            'middle_name' => trim((string)($row['middle_name'] ?? '')),
            'surname' => trim((string)($row['surname'] ?? '')),
        ];
    }
    return $doctors;
}

/**
 * Resolve patient source_name (often stored as related table ID) to a display name.
 * - Ref by External Drs/Other → patient_referrals.referral_name
 * - Ref by Internal Drs/Staff → doctors name
 * - Ref by Patient → patients.name
 */
function resolve_patient_source_name($conn, $sourceType, $sourceName)
{
    $rawType = trim((string) $sourceType);
    $rawName = trim((string) $sourceName);
    if ($rawName === '') {
        return '-';
    }

    // Already a readable name (legacy / free-text source)
    if (!ctype_digit($rawName)) {
        return $rawName;
    }

    $refId = intval($rawName);
    if ($refId <= 0 || !$conn) {
        return $rawName;
    }

    $typeLower = strtolower($rawType);
    $isPatient = ($rawType === '2' || strpos($typeLower, 'patient') !== false);
    $isInternal = ($rawType === '3' || strpos($typeLower, 'internal') !== false);
    $isExternal = ($rawType === '1' || strpos($typeLower, 'external') !== false);

    if ($isPatient) {
        $rQ = @mysqli_query($conn, "SELECT name, patient_code, phone FROM patients WHERE id = {$refId} LIMIT 1");
        if ($rQ && ($rRow = mysqli_fetch_assoc($rQ)) && !empty($rRow['name'])) {
            $extra = trim(($rRow['patient_code'] ?? '') . (!empty($rRow['phone']) ? ((!empty($rRow['patient_code']) ? ' - ' : '') . $rRow['phone']) : ''));
            return $rRow['name'] . ($extra !== '' ? ' (' . $extra . ')' : '');
        }
    } elseif ($isInternal) {
        $rQ = @mysqli_query($conn, "SELECT first_name, middle_name, surname, role FROM doctors WHERE id = {$refId} LIMIT 1");
        if ($rQ && ($rRow = mysqli_fetch_assoc($rQ))) {
            $docName = trim(($rRow['first_name'] ?? '') . ' ' . ($rRow['middle_name'] ?? '') . ' ' . ($rRow['surname'] ?? ''));
            $docName = preg_replace('/\s+/', ' ', $docName);
            if ($docName !== '') {
                $roleTag = !empty($rRow['role']) ? ' (' . $rRow['role'] . ')' : '';
                return $docName . $roleTag;
            }
        }
    } elseif ($isExternal) {
        $rQ = @mysqli_query($conn, "SELECT referral_name, mobile FROM patient_referrals WHERE id = {$refId} LIMIT 1");
        if ($rQ && ($rRow = mysqli_fetch_assoc($rQ)) && !empty($rRow['referral_name'])) {
            $mobile = trim($rRow['mobile'] ?? '');
            return $rRow['referral_name'] . ($mobile !== '' ? ' (' . $mobile . ')' : '');
        }
    }

    return $rawName;
}

// Sanitize string helper
function clean_input($conn, $data)
{
    $data = trim($data);
    $data = stripslashes($data);
    return mysqli_real_escape_string($conn, $data);
}

// Invoice payment status helpers
function invoice_payment_status($totalAmount, $paidAmount)
{
    $totalAmount = round(floatval($totalAmount), 2);
    $paidAmount = round(floatval($paidAmount), 2);
    if ($totalAmount > 0 && $paidAmount >= $totalAmount) {
        return 'Paid';
    }
    if ($paidAmount > 0) {
        return 'Partially Paid';
    }
    return 'Pending';
}

function get_patient_outstanding_due($conn, $patientId)
{
    $patientId = intval($patientId);
    $res = mysqli_query($conn, "SELECT COALESCE(SUM(due_amount), 0) AS due FROM invoices WHERE patient_id = $patientId AND due_amount > 0");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    return round(floatval($row['due'] ?? 0), 2);
}

/**
 * Apply a received amount to the patient's pending invoices, oldest first.
 * Each invoice touched gets its own row in `payments` and its paid/due/status updated.
 * Returns the amount that could not be allocated (0 when everything was applied).
 */
function allocate_patient_payment($conn, $patientId, $amount, array $opts = [])
{
    $patientId = intval($patientId);
    $remaining = round(floatval($amount), 2);
    if ($patientId <= 0 || $remaining <= 0) {
        return max(0.0, $remaining);
    }

    $doctorSql = !empty($opts['doctor_id']) ? intval($opts['doctor_id']) : 'NULL';
    $methodEsc = mysqli_real_escape_string($conn, ($opts['payment_method'] ?? '') !== '' ? $opts['payment_method'] : 'Cash');
    $accSql = ($opts['payment_account'] ?? '') !== '' ? "'" . mysqli_real_escape_string($conn, $opts['payment_account']) . "'" : 'NULL';
    $addSql = ($opts['payment_additional_info'] ?? '') !== '' ? "'" . mysqli_real_escape_string($conn, $opts['payment_additional_info']) . "'" : 'NULL';
    $payDate = $opts['payment_date'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payDate)) {
        $payDate = date('Y-m-d');
    }
    $notesEsc = mysqli_real_escape_string($conn, $opts['notes'] ?? '');

    $res = mysqli_query($conn, "SELECT id, total_amount, paid_amount, due_amount FROM invoices WHERE patient_id = $patientId AND due_amount > 0 ORDER BY invoice_date ASC, id ASC FOR UPDATE");
    if (!$res) {
        return $remaining;
    }
    while ($remaining > 0 && ($inv = mysqli_fetch_assoc($res))) {
        $invId = intval($inv['id']);
        $due = round(floatval($inv['due_amount']), 2);
        $apply = round(min($remaining, $due), 2);
        if ($apply <= 0) {
            continue;
        }
        $newPaid = round(floatval($inv['paid_amount']) + $apply, 2);
        $newDue = round(max(0.0, $due - $apply), 2);
        $status = invoice_payment_status($inv['total_amount'], $newPaid);

        mysqli_query($conn, "UPDATE invoices SET paid_amount = $newPaid, due_amount = $newDue, payment_status = '$status', payment_method = '$methodEsc', payment_account = $accSql, payment_additional_info = $addSql WHERE id = $invId");
        mysqli_query($conn, "INSERT INTO payments (invoice_id, patient_id, doctor_id, amount, payment_method, payment_account, payment_additional_info, payment_date, notes)
                             VALUES ($invId, $patientId, $doctorSql, $apply, '$methodEsc', $accSql, $addSql, '$payDate', '$notesEsc')");
        $remaining = round($remaining - $apply, 2);
    }
    return max(0.0, $remaining);
}

// Flash message helpers
function set_flash($type, $msg)
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $msg];
}

function get_flash()
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Access Control Helper: Check if currently logged in user has permission
 * @param string $module Module key (e.g., 'appointment', 'patient', 'clinical_notes', etc.)
 * @param string $action 'entry', 'view', 'edit', 'delete', 'report'
 * @param string|null $recordDate Date of record (for 'Same Day' validation, e.g. '2026-11-26')
 * @param int|null $createdByUserId ID of user who created record (for 'edit_others' validation)
 * @return bool
 */
function has_permission($module, $action = 'entry', $recordDate = null, $recordDoctorOrUserId = null)
{
    $role = strtolower($_SESSION['user_role'] ?? '');

    // Admin / Clinic Owner has unrestricted full access
    if ($role === 'admin' || $role === 'owner') {
        return true;
    }

    $perms = $_SESSION['user_permissions'] ?? [];
    $modSlug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', trim($module)));

    if (!isset($perms[$modSlug])) {
        // Fallback default: if no explicit rule set, doctors have access, staff limited
        return ($role === 'doctor');
    }

    $rule = $perms[$modSlug];
    $level = 'No Access';
    $days = 1;

    if ($action === 'entry') {
        $level = $rule['allow_entry'] ?? 'No Access';
        $days = intval($rule['entry_days'] ?? 1);
    } elseif ($action === 'view') {
        $level = $rule['allow_view'] ?? ($rule['allow_entry'] ?? 'No Access');
    } elseif ($action === 'edit') {
        $level = $rule['allow_edit'] ?? 'No Access';
        $days = intval($rule['edit_days'] ?? 1);
    } elseif ($action === 'delete') {
        $level = $rule['allow_delete'] ?? 'No Access';
        $days = intval($rule['delete_days'] ?? 1);
    } elseif ($action === 'report') {
        $level = $rule['view_report'] ?? 'No Access';
        $days = intval($rule['report_days'] ?? 1);
    }

    if ($level === 'No Access' || empty($level)) {
        return false;
    }

    if ($level === 'Access') {
        return true;
    }

    // Check "edit_others" / "delete_others" if the record belongs to another doctor / user
    if ($recordDoctorOrUserId !== null) {
        $myDoctorId = $_SESSION['doctor_id'] ?? 0;
        $myUserId = $_SESSION['user_id'] ?? 0;
        $isOwnRecord = ($recordDoctorOrUserId == $myDoctorId || $recordDoctorOrUserId == $myUserId);

        if (!$isOwnRecord) {
            if ($action === 'edit' && empty($rule['edit_others'])) {
                return false;
            }
            if ($action === 'delete' && empty($rule['delete_others'])) {
                return false;
            }
        }
    }

    if ($level === 'Any Day') {
        return true;
    }

    if ($level === 'Same Day') {
        if ($recordDate) {
            $recDateOnly = substr(trim($recordDate), 0, 10);
            $today = date('Y-m-d');
            if ($recDateOnly !== $today) {
                return false;
            }
        }
        return true;
    }

    if ($level === 'Same Day +') {
        if ($recordDate) {
            $recDateOnly = substr(trim($recordDate), 0, 10);
            $today = date('Y-m-d');

            // Calculate difference in days between record date and today
            $recTime = strtotime($recDateOnly);
            $todayTime = strtotime($today);
            $diffDays = ($todayTime - $recTime) / 86400; // Positive if record is in the past

            // If the record date is today or in future, allowed
            // If in past, allowed up to $days days
            if ($diffDays > $days) {
                return false;
            }
        }
        return true;
    }

    return true;
}
