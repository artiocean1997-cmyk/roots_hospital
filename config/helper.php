<?php

// Rows per page for paginated lists; PDF/print requests (?print_all=1) get every row on one page.
function list_per_page($default = 10)
{
    return !empty($_GET['print_all']) ? 1000000 : $default;
}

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

            ensure_task_permissions_migrated($conn);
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
        $allowed = has_any_admin_module_access();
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

// Admin drawer modules: accounting, inventory, lab, tasks. Supports only 'entry' and 'view'.
// A saved child rule wins over the "Admin (All)" parent rule.
function has_admin_module_access($module, $action = 'view')
{
    $slug = 'admin_' . $module;
    if (isset($_SESSION['user_permissions'][$slug])) {
        return has_permission($slug, $action);
    }
    return has_permission('admin', $action);
}

function has_any_admin_module_access($action = 'view')
{
    foreach (['team', 'accounting', 'inventory', 'lab', 'tasks'] as $module) {
        if (has_admin_module_access($module, $action)) {
            return true;
        }
    }
    return false;
}

function check_admin_module_access($module, $action = 'view')
{
    check_auth();
    if (has_admin_module_access($module, $action)) {
        return;
    }

    $message = $action === 'entry'
        ? "Access denied! You do not have permission to add or change this data."
        : "Access denied! You do not have permission to view this page.";
    $isAjax = $_SERVER['REQUEST_METHOD'] === 'POST' || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    if ($isAjax) {
        if (!headers_sent()) {
            header('Content-Type: application/json');
        }
        echo json_encode(['status' => 'error', 'message' => $message]);
        exit();
    }

    set_flash('danger', $message);
    $redirectUrl = BASE_URL . "/dashboard";
    if (!headers_sent()) {
        header("Location: " . $redirectUrl);
    } else {
        echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
    }
    exit();
}

function has_report_access($section, $action = 'view')
{
    return has_permission('report_' . $section, $action);
}

// Tasks (calendar tasks, recurring tasks, Tasks report) use the "Tasks" row of User Role:
// entry = add, view = see the Tasks report, edit = edit / change status / delete, report = export & print.
function has_task_access($action = 'view')
{
    return has_report_access('tasks', $action);
}

// Task Entry/Edit used to follow the Appointment permission and were hidden on the Tasks row,
// so saved Tasks rows hold placeholder values. Copy them once from each user's Appointment rule.
function ensure_task_permissions_migrated($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `app_migrations` (
        `name` varchar(100) NOT NULL,
        `applied_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`name`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $res = mysqli_query($conn, "SELECT 1 FROM app_migrations WHERE name = 'task_permissions_from_appointment' LIMIT 1");
    if (!$res || mysqli_num_rows($res) > 0) {
        return;
    }
    $ok = mysqli_query($conn, "UPDATE user_permissions t
        LEFT JOIN user_permissions a ON a.user_type = t.user_type AND a.entity_id = t.entity_id AND a.module_name = 'appointment'
        SET t.allow_entry = IF(a.module_name IS NULL, IF(t.user_type = 'doctor', 'Access', 'No Access'), IF(a.allow_entry = 'Access', 'Access', 'No Access')),
            t.allow_edit = IF(a.module_name IS NULL, IF(t.user_type = 'doctor', 'Access', 'No Access'), IF(a.allow_edit = 'No Access', 'No Access', 'Access'))
        WHERE t.module_name = 'report_tasks'");
    if ($ok) {
        mysqli_query($conn, "INSERT IGNORE INTO app_migrations (name) VALUES ('task_permissions_from_appointment')");
    }
}

function has_any_report_access()
{
    foreach (['summary', 'patients', 'appointments', 'treatments', 'accounting', 'inventory', 'lab', 'tasks'] as $section) {
        if (has_report_access($section, 'view')) {
            return true;
        }
    }
    return false;
}

function can_export_report($section = null)
{
    $section = $section ?? ($GLOBALS['current_report_section'] ?? '');
    return $section !== '' && has_report_access($section, 'report');
}

function check_report_access($section)
{
    check_auth();
    $GLOBALS['current_report_section'] = $section;
    $canView = has_report_access($section, 'view');
    if ($canView && (empty($_GET['export']) || can_export_report($section))) {
        return;
    }

    set_flash('danger', $canView
        ? "Access denied! You do not have permission to export or print this report."
        : "Access denied! You do not have permission to view this report.");
    $redirectUrl = BASE_URL . "/dashboard";
    if (!headers_sent()) {
        header("Location: " . $redirectUrl);
    } else {
        echo '<script>window.location.href = ' . json_encode($redirectUrl) . ';</script>';
    }
    exit();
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

function ensure_refunds_table($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `refunds` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `invoice_id` int(11) NOT NULL,
        `patient_id` int(11) NOT NULL,
        `amount` decimal(10,2) NOT NULL,
        `refund_method` varchar(50) DEFAULT 'Cash',
        `refund_date` date NOT NULL,
        `reason` text DEFAULT NULL,
        `created_by` int(11) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `invoice_id` (`invoice_id`),
        KEY `patient_id` (`patient_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function ensure_payment_settlements_table($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `payment_settlements` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `payment_id` int(11) NOT NULL,
        `settled_by` int(11) DEFAULT NULL,
        `settled_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        UNIQUE KEY `payment_id` (`payment_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function ensure_rate_card_payments_table($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `rate_card_payments` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `rate_card_id` int(11) NOT NULL,
        `doctor_id` int(11) DEFAULT NULL,
        `amount` decimal(10,2) NOT NULL,
        `payment_method` varchar(50) DEFAULT 'Cash',
        `payment_account` varchar(150) DEFAULT NULL,
        `payment_additional_info` varchar(255) DEFAULT NULL,
        `payment_date` date NOT NULL,
        `notes` text DEFAULT NULL,
        `created_by` int(11) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `rate_card_id` (`rate_card_id`),
        KEY `payment_date` (`payment_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function ensure_payments_made_table($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `payments_made` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `payment_date` date NOT NULL,
        `center_name` varchar(150) DEFAULT NULL,
        `made_to` enum('vendor','staff','expense') NOT NULL,
        `vendor_id` int(11) DEFAULT NULL,
        `doctor_id` int(11) DEFAULT NULL,
        `expense_account_id` int(11) DEFAULT NULL,
        `payment_mode` varchar(30) NOT NULL DEFAULT 'Cash',
        `payment_account_id` int(11) DEFAULT NULL,
        `payment_account` varchar(255) DEFAULT NULL,
        `reference_no` varchar(255) DEFAULT NULL,
        `amount` decimal(10,2) NOT NULL,
        `notes` text DEFAULT NULL,
        `attachments` text DEFAULT NULL,
        `created_by` int(11) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `payment_date` (`payment_date`),
        KEY `made_to` (`made_to`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function ensure_inventory_purchase_tables($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `inventory_purchases` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `center_name` varchar(150) DEFAULT NULL,
        `vendor_id` int(11) NOT NULL,
        `bill_no` varchar(100) NOT NULL,
        `bill_date` date NOT NULL,
        `delivery_date` date DEFAULT NULL,
        `sub_total` decimal(12,2) NOT NULL DEFAULT 0.00,
        `discount_total` decimal(12,2) NOT NULL DEFAULT 0.00,
        `tax_total` decimal(12,2) NOT NULL DEFAULT 0.00,
        `others_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
        `others_particulars` varchar(255) DEFAULT NULL,
        `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
        `notes` text DEFAULT NULL,
        `attachments` text DEFAULT NULL,
        `created_by` int(11) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `vendor_id` (`vendor_id`),
        KEY `bill_date` (`bill_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `inventory_purchase_items` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `purchase_id` int(11) NOT NULL,
        `item_id` int(11) NOT NULL,
        `price` decimal(12,2) NOT NULL DEFAULT 0.00,
        `qty` decimal(12,2) NOT NULL DEFAULT 0.00,
        `discount` decimal(12,2) NOT NULL DEFAULT 0.00,
        `net_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
        `tax_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
        `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
        `notes` varchar(255) DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `purchase_id` (`purchase_id`),
        KEY `item_id` (`item_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function ensure_inventory_consume_tables($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `inventory_consumptions` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `clinic_id` int(11) DEFAULT NULL,
        `center_name` varchar(150) DEFAULT NULL,
        `consume_date` date NOT NULL,
        `doctor_id` int(11) DEFAULT NULL,
        `notes` text DEFAULT NULL,
        `created_by` int(11) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `consume_date` (`consume_date`),
        KEY `doctor_id` (`doctor_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `inventory_consumption_items` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `consumption_id` int(11) NOT NULL,
        `item_id` int(11) NOT NULL,
        `qty` int(11) NOT NULL DEFAULT 0,
        `notes` varchar(255) DEFAULT NULL,
        PRIMARY KEY (`id`),
        KEY `consumption_id` (`consumption_id`),
        KEY `item_id` (`item_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function ensure_inventory_item_reorder_columns($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    $tbl = mysqli_query($conn, "SHOW TABLES LIKE 'inventory_items'");
    if ($tbl && mysqli_num_rows($tbl) > 0) {
        $res = mysqli_query($conn, "SHOW COLUMNS FROM inventory_items LIKE 'reorder_level'");
        if ($res && mysqli_num_rows($res) === 0) {
            mysqli_query($conn, "ALTER TABLE inventory_items ADD COLUMN reorder_level INT NULL DEFAULT NULL AFTER stock_count");
        }
        $res = mysqli_query($conn, "SHOW COLUMNS FROM inventory_items LIKE 'reorder_qty'");
        if ($res && mysqli_num_rows($res) === 0) {
            mysqli_query($conn, "ALTER TABLE inventory_items ADD COLUMN reorder_qty INT NULL DEFAULT NULL AFTER reorder_level");
        }
    }
    $done = true;
}

function next_inventory_purchase_bill_no($conn)
{
    $res = mysqli_query($conn, "SELECT MAX(CAST(SUBSTRING(bill_no, 3) AS UNSIGNED)) AS max_no FROM inventory_purchases WHERE bill_no REGEXP '^RD[0-9]+$'");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    return 'RD' . str_pad(intval($row['max_no'] ?? 0) + 1, 4, '0', STR_PAD_LEFT);
}

// Advance receipts are stored in `payments` without an invoice, so invoice_id must accept NULL.
function ensure_doctor_unavailability_table($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `doctor_unavailability` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `doctor_id` int(11) NOT NULL,
        `from_datetime` datetime NOT NULL,
        `to_datetime` datetime NOT NULL,
        `reason` varchar(100) NOT NULL,
        `description` text DEFAULT NULL,
        `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
        `created_by` int(11) DEFAULT NULL,
        `updated_by` int(11) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `doctor_id` (`doctor_id`),
        KEY `from_to` (`from_datetime`, `to_datetime`),
        KEY `status` (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function find_doctor_unavailability($conn, $doctorId, $date, $startTime, $endTime)
{
    $doctorId = intval($doctorId);
    $startTs = strtotime("$date $startTime");
    $endTs = strtotime("$date $endTime");
    if ($doctorId <= 0 || !$startTs || !$endTs) {
        return null;
    }
    if ($endTs <= $startTs) {
        $endTs = $startTs + 60;
    }
    ensure_doctor_unavailability_table($conn);
    $from = date('Y-m-d H:i:s', $startTs);
    $to = date('Y-m-d H:i:s', $endTs);
    $res = mysqli_query($conn, "SELECT from_datetime, to_datetime, reason FROM doctor_unavailability
        WHERE doctor_id = $doctorId AND status = 'Active'
          AND from_datetime < '$to' AND to_datetime > '$from'
        ORDER BY from_datetime ASC LIMIT 1");
    return ($res && ($row = mysqli_fetch_assoc($res))) ? $row : null;
}

function get_doctor_unavailability_map($conn)
{
    ensure_doctor_unavailability_table($conn);
    $map = [];
    $res = mysqli_query($conn, "SELECT doctor_id, from_datetime, to_datetime, reason FROM doctor_unavailability
        WHERE status = 'Active' AND to_datetime >= CURDATE() ORDER BY from_datetime ASC");
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $map[intval($row['doctor_id'])][] = [
            'from' => date('Y-m-d\TH:i', strtotime($row['from_datetime'])),
            'to' => date('Y-m-d\TH:i', strtotime($row['to_datetime'])),
            'reason' => $row['reason'],
        ];
    }
    return $map;
}

function doctor_unavailability_message($conn, $doctorId, array $row)
{
    $name = 'Selected doctor';
    $res = mysqli_query($conn, "SELECT title, first_name, middle_name, surname FROM doctors WHERE id = " . intval($doctorId) . " LIMIT 1");
    if ($res && ($d = mysqli_fetch_assoc($res))) {
        $name = preg_replace('/\s+/', ' ', trim(($d['title'] ?? '') . ' ' . ($d['first_name'] ?? '') . ' ' . ($d['middle_name'] ?? '') . ' ' . ($d['surname'] ?? '')));
    }
    $fmt = 'd M Y, h:i A';
    return htmlspecialchars("$name is unavailable from " . date($fmt, strtotime($row['from_datetime'])) . ' to ' . date($fmt, strtotime($row['to_datetime']))
        . ' (Reason: ' . $row['reason'] . '). Please choose another time or doctor.');
}

function doctor_unavailability_reasons()
{
    return ['Leave', 'Sick Leave', 'Conference', 'Training', 'Personal', 'Emergency', 'Other'];
}

function ensure_payments_invoice_nullable($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    $res = mysqli_query($conn, "SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payments' AND COLUMN_NAME = 'invoice_id'");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if ($row && $row['IS_NULLABLE'] === 'NO') {
        mysqli_query($conn, "ALTER TABLE payments MODIFY invoice_id int(11) NULL DEFAULT NULL");
    }
    $done = true;
}

function get_patient_outstanding_due($conn, $patientId)
{
    $patientId = intval($patientId);
    $res = mysqli_query($conn, "SELECT COALESCE(SUM(due_amount), 0) AS due FROM invoices WHERE patient_id = $patientId AND due_amount > 0");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    return round(floatval($row['due'] ?? 0), 2);
}

function get_patient_advance_balance($conn, $patientId)
{
    $patientId = intval($patientId);
    $res = mysqli_query($conn, "SELECT COALESCE(SUM(amount), 0) AS adv FROM payments WHERE patient_id = $patientId AND invoice_id IS NULL");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    return round(floatval($row['adv'] ?? 0), 2);
}

/**
 * Move the patient's unallocated advance receipts (payments with no invoice) onto pending invoices, oldest first.
 * A receipt that only partly fits is split: the used part is linked to the invoice, the rest stays as advance.
 */
function apply_patient_advance($conn, $patientId)
{
    $patientId = intval($patientId);
    if ($patientId <= 0) {
        return;
    }
    $advRes = mysqli_query($conn, "SELECT * FROM payments WHERE patient_id = $patientId AND invoice_id IS NULL AND amount > 0 ORDER BY payment_date ASC, id ASC FOR UPDATE");
    $advances = [];
    while ($advRes && ($a = mysqli_fetch_assoc($advRes))) {
        $advances[] = $a;
    }
    if (empty($advances)) {
        return;
    }
    $invRes = mysqli_query($conn, "SELECT id, total_amount, paid_amount, due_amount FROM invoices WHERE patient_id = $patientId AND due_amount > 0 ORDER BY invoice_date ASC, id ASC FOR UPDATE");
    while (!empty($advances) && $invRes && ($inv = mysqli_fetch_assoc($invRes))) {
        $invId = intval($inv['id']);
        $paid = round(floatval($inv['paid_amount']), 2);
        $due = round(floatval($inv['due_amount']), 2);
        while ($due > 0 && !empty($advances)) {
            $adv = &$advances[0];
            $advId = intval($adv['id']);
            $advAmt = round(floatval($adv['amount']), 2);
            $apply = round(min($due, $advAmt), 2);
            if ($apply >= $advAmt) {
                mysqli_query($conn, "UPDATE payments SET invoice_id = $invId WHERE id = $advId");
                array_shift($advances);
            } else {
                $left = round($advAmt - $apply, 2);
                mysqli_query($conn, "UPDATE payments SET amount = $left WHERE id = $advId");
                $esc = fn($v) => $v === null || $v === '' ? 'NULL' : "'" . mysqli_real_escape_string($conn, $v) . "'";
                $docSql = !empty($adv['doctor_id']) ? intval($adv['doctor_id']) : 'NULL';
                mysqli_query($conn, "INSERT INTO payments (invoice_id, patient_id, doctor_id, amount, payment_method, payment_account, payment_additional_info, transaction_ref, payment_date, notes)
                                     VALUES ($invId, $patientId, $docSql, $apply, " . $esc($adv['payment_method']) . ", " . $esc($adv['payment_account']) . ", " . $esc($adv['payment_additional_info']) . ", " . $esc($adv['transaction_ref']) . ", " . $esc($adv['payment_date']) . ", " . $esc($adv['notes']) . ")");
                $adv['amount'] = $left;
            }
            unset($adv);
            $paid = round($paid + $apply, 2);
            $due = round(max(0.0, $due - $apply), 2);
        }
        $status = invoice_payment_status($inv['total_amount'], $paid);
        mysqli_query($conn, "UPDATE invoices SET paid_amount = $paid, due_amount = $due, payment_status = '$status' WHERE id = $invId");
    }
}

/**
 * Create one invoice for all of the patient's unbilled Treatment Done / Treatment Package items
 * (same totals as the patient page "Pay" bill) and mark those items as billed.
 * Returns the new invoice id, or 0 when there was nothing to bill.
 */
function bill_patient_unbilled_items($conn, $patientId, $invoiceDate, $fallbackDoctorId = 0)
{
    $patientId = intval($patientId);
    $patRes = mysqli_query($conn, "SELECT patient_group, price_list FROM patients WHERE id = $patientId LIMIT 1");
    $patient = $patRes ? mysqli_fetch_assoc($patRes) : null;
    if (!$patient) {
        return 0;
    }
    $discountPercent = 0.0;
    if (trim($patient['patient_group'] ?? '') !== '') {
        $gEsc = mysqli_real_escape_string($conn, trim($patient['patient_group']));
        $gRes = mysqli_query($conn, "SELECT discount FROM patient_groups WHERE LOWER(group_name) = LOWER('$gEsc') LIMIT 1");
        if ($gRes && ($g = mysqli_fetch_assoc($gRes))) $discountPercent += min(100, max(0, floatval($g['discount'])));
    }
    if (trim($patient['price_list'] ?? '') !== '') {
        $rEsc = mysqli_real_escape_string($conn, trim($patient['price_list']));
        $rRes = mysqli_query($conn, "SELECT value FROM rate_cards WHERE LOWER(name) = LOWER('$rEsc') LIMIT 1");
        if ($rRes && ($r = mysqli_fetch_assoc($rRes))) $discountPercent += min(100, max(0, floatval($r['value'])));
    }
    $discountPercent = min(100, $discountPercent);

    $items = [];
    $visits = [];
    $vRes = mysqli_query($conn, "SELECT id, doctor_id, treatment_done, package_details FROM patient_visits WHERE patient_id = $patientId ORDER BY visit_date ASC, id ASC FOR UPDATE");
    while ($vRes && ($v = mysqli_fetch_assoc($vRes))) {
        $vId = intval($v['id']);
        $dones = json_decode($v['treatment_done'] ?? '[]', true);
        $pkgs = json_decode($v['package_details'] ?? '[]', true);
        $visits[$vId] = ['dones' => is_array($dones) ? $dones : [], 'pkgs' => is_array($pkgs) ? $pkgs : [], 'changed' => false];
        foreach ($visits[$vId]['dones'] as $idx => $it) {
            if (!is_array($it) || empty($it['treatment_name']) || !empty($it['is_billed'])) continue;
            $net = floatval($it['net_amount'] ?? 0);
            $total = floatval($it['total'] ?? 0);
            $items[] = ['visit' => $vId, 'pkg' => -1, 'idx' => $idx, 'name' => $it['treatment_name'], 'tooth' => $it['tooth'] ?? '',
                        'price' => floatval($it['price'] ?? 0), 'units' => max(1, intval($it['units'] ?? 1)), 'disc' => floatval($it['disc'] ?? 0),
                        'tax' => max(0.0, round($total - $net, 2)), 'doctor_id' => intval(!empty($it['doctor_id']) ? $it['doctor_id'] : $v['doctor_id'])];
        }
        foreach ($visits[$vId]['pkgs'] as $pIdx => $pkg) {
            if (!is_array($pkg) || !is_array($pkg['items'] ?? null)) continue;
            foreach ($pkg['items'] as $idx => $it) {
                if (!is_array($it) || empty($it['treatment_name']) || !empty($it['is_billed'])) continue;
                $items[] = ['visit' => $vId, 'pkg' => $pIdx, 'idx' => $idx, 'name' => $it['treatment_name'], 'tooth' => $it['tooth'] ?? '',
                            'price' => floatval($it['price'] ?? 0), 'units' => max(1, intval($it['units'] ?? 1)), 'disc' => floatval($it['disc'] ?? 0),
                            'tax' => max(0.0, floatval($it['tax'] ?? 0)), 'doctor_id' => intval($v['doctor_id'])];
            }
        }
    }
    if (empty($items)) {
        return 0;
    }

    $subtotal = $totalDiscount = $totalTax = $finalAmount = 0.0;
    foreach ($items as &$it) {
        $gross = round($it['price'] * $it['units'], 2);
        $disc = min($gross, round(max(0.0, $it['disc']), 2));
        $discountable = round(max(0.0, $gross - $disc), 2);
        $patientDisc = round($discountable * $discountPercent / 100, 2);
        $net = round(max(0.0, $discountable - $patientDisc), 2);
        $it['row_total'] = round($net + $it['tax'], 2);
        $subtotal += $gross;
        $totalDiscount += $disc + $patientDisc;
        $totalTax += $it['tax'];
        $finalAmount += $it['row_total'];
    }
    unset($it);
    $finalAmount = round($finalAmount, 2);
    $docId = intval($fallbackDoctorId) > 0 ? intval($fallbackDoctorId) : ($items[0]['doctor_id'] ?: intval($_SESSION['user_id'] ?? 1));

    $invoiceNo = 'INV-' . date('Y') . '-' . mt_rand(1001, 9999);
    $chk = mysqli_query($conn, "SELECT id FROM invoices WHERE invoice_no = '" . mysqli_real_escape_string($conn, $invoiceNo) . "' LIMIT 1");
    if ($chk && mysqli_num_rows($chk) > 0) {
        $invoiceNo = 'INV-' . date('Ymd-His') . '-' . mt_rand(10, 99);
    }
    $cRes = mysqli_query($conn, "SELECT clinic_name, center_name FROM clinic_settings LIMIT 1");
    $clinic = $cRes ? mysqli_fetch_assoc($cRes) : [];
    $center = mysqli_real_escape_string($conn, ($clinic['center_name'] ?? '') ?: (($clinic['clinic_name'] ?? '') ?: 'Roots dental clinic'));
    $dateEsc = mysqli_real_escape_string($conn, $invoiceDate);
    $invNoEsc = mysqli_real_escape_string($conn, $invoiceNo);
    $status = invoice_payment_status($finalAmount, 0);

    $ok = mysqli_query($conn, "INSERT INTO invoices (invoice_no, patient_id, center_name, doctor_id, subtotal, tax_amount, discount, total_amount, paid_amount, due_amount, payment_status, payment_method, invoice_date, notes)
                               VALUES ('$invNoEsc', $patientId, '$center', $docId, " . round($subtotal, 2) . ", " . round($totalTax, 2) . ", " . round($totalDiscount, 2) . ", $finalAmount, 0, $finalAmount, '$status', 'Cash', '$dateEsc', 'Generated from Payment Receive')");
    if (!$ok) {
        throw new Exception('Database error creating invoice: ' . mysqli_error($conn));
    }
    $invoiceId = intval(mysqli_insert_id($conn));

    foreach ($items as $it) {
        $nameEsc = mysqli_real_escape_string($conn, $it['name']);
        $toothEsc = mysqli_real_escape_string($conn, $it['tooth']);
        mysqli_query($conn, "INSERT INTO invoice_items (invoice_id, item_description, tooth_no, quantity, unit_price, total_price)
                             VALUES ($invoiceId, '$nameEsc', '$toothEsc', {$it['units']}, {$it['price']}, {$it['row_total']})");
        $mark = ['is_billed' => 1, 'invoice_id' => $invoiceId, 'invoice_no' => $invoiceNo];
        if ($it['pkg'] < 0) {
            $visits[$it['visit']]['dones'][$it['idx']] = array_merge($visits[$it['visit']]['dones'][$it['idx']], $mark);
        } else {
            $visits[$it['visit']]['pkgs'][$it['pkg']]['items'][$it['idx']] = array_merge($visits[$it['visit']]['pkgs'][$it['pkg']]['items'][$it['idx']], $mark);
        }
        $visits[$it['visit']]['changed'] = true;
    }
    foreach ($visits as $vId => $v) {
        if (!$v['changed']) continue;
        $donesEsc = mysqli_real_escape_string($conn, json_encode(array_values($v['dones'])));
        $pkgsEsc = mysqli_real_escape_string($conn, json_encode(array_values($v['pkgs'])));
        mysqli_query($conn, "UPDATE patient_visits SET treatment_done = '$donesEsc', package_details = '$pkgsEsc' WHERE id = $vId AND patient_id = $patientId");
    }
    return $invoiceId;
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

// ---------------------------------------------------------------------------
// Activity Log: who did what, in which module (admin + every other user).
// Every request is logged automatically on shutdown (see activity_log_auto);
// call log_activity() directly for richer entries — it suppresses the auto entry.
// ---------------------------------------------------------------------------

function ensure_activity_logs_table($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `activity_logs` (
        `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        `user_id` int(11) DEFAULT NULL,
        `user_name` varchar(150) DEFAULT NULL,
        `user_role` varchar(50) DEFAULT NULL,
        `module` varchar(100) DEFAULT NULL,
        `module_group` varchar(50) DEFAULT NULL,
        `action` varchar(30) NOT NULL,
        `action_key` varchar(100) DEFAULT NULL,
        `status` varchar(10) NOT NULL DEFAULT 'success',
        `record_id` int(11) DEFAULT NULL,
        `patient_id` int(11) DEFAULT NULL,
        `description` varchar(500) DEFAULT NULL,
        `old_data` mediumtext DEFAULT NULL,
        `new_data` mediumtext DEFAULT NULL,
        `page` varchar(255) DEFAULT NULL,
        `url` varchar(500) DEFAULT NULL,
        `method` varchar(10) DEFAULT NULL,
        `ip_address` varchar(45) DEFAULT NULL,
        `user_agent` varchar(255) DEFAULT NULL,
        `created_at` datetime NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `idx_al_created` (`created_at`),
        KEY `idx_al_user` (`user_id`, `created_at`),
        KEY `idx_al_module` (`module`, `created_at`),
        KEY `idx_al_action` (`action`),
        KEY `idx_al_patient` (`patient_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function ensure_calendar_notes_table($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `calendar_notes` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `note_date` date NOT NULL,
        `title` varchar(255) NOT NULL,
        `notes` text DEFAULT NULL,
        `created_by` int(11) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`),
        KEY `note_date` (`note_date`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function ensure_recurring_tasks_table($conn)
{
    static $done = false;
    if ($done) {
        return;
    }
    mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `recurring_tasks` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `task_name` varchar(255) NOT NULL,
        `project_id` int(11) DEFAULT NULL,
        `assigned_to_user_id` int(11) DEFAULT NULL,
        `patient_id` int(11) DEFAULT NULL,
        `frequency` enum('Daily','Weekly','Monthly') NOT NULL DEFAULT 'Weekly',
        `day_of_week` tinyint(1) DEFAULT NULL COMMENT '0=Sunday ... 6=Saturday',
        `start_date` date NOT NULL,
        `end_date` date NOT NULL,
        `start_time` time NOT NULL,
        `end_time` time NOT NULL,
        `due_same_day` tinyint(1) NOT NULL DEFAULT 0,
        `due_after_days` int(11) DEFAULT NULL,
        `disallow_appointments` tinyint(1) NOT NULL DEFAULT 0,
        `notes` text DEFAULT NULL,
        `created_by` int(11) DEFAULT NULL,
        `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $col = mysqli_query($conn, "SHOW COLUMNS FROM clinic_tasks LIKE 'recurring_task_id'");
    if ($col && mysqli_num_rows($col) === 0) {
        mysqli_query($conn, "ALTER TABLE clinic_tasks ADD COLUMN recurring_task_id INT NULL DEFAULT NULL, ADD KEY recurring_task_id (recurring_task_id)");
    }
    $col = mysqli_query($conn, "SHOW COLUMNS FROM recurring_tasks LIKE 'is_deleted'");
    if ($col && mysqli_num_rows($col) === 0) {
        mysqli_query($conn, "ALTER TABLE recurring_tasks
            ADD COLUMN is_deleted tinyint(1) NOT NULL DEFAULT 0,
            ADD COLUMN updated_by int(11) DEFAULT NULL,
            ADD COLUMN updated_at timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()");
    }
    $done = true;
}

/**
 * Rebuilds the upcoming (today onwards, still 'New') calendar tasks of a recurring task from
 * its current settings. Past tasks and tasks already moved past 'New' are left untouched.
 * A deleted recurring task only has its upcoming tasks removed. Returns the number created, or false.
 */
function recurring_task_regenerate_upcoming($conn, $recurringId)
{
    $recurringId = intval($recurringId);
    $res = mysqli_query($conn, "SELECT * FROM recurring_tasks WHERE id = $recurringId LIMIT 1");
    $rt = $res ? mysqli_fetch_assoc($res) : null;
    if (!$rt) {
        return false;
    }
    $today = date('Y-m-d');
    if (!mysqli_query($conn, "DELETE FROM clinic_tasks WHERE recurring_task_id = $recurringId AND task_date >= '$today' AND status = 'New'")) {
        return false;
    }
    if (!empty($rt['is_deleted'])) {
        return 0;
    }

    $kept = [];
    $kRes = mysqli_query($conn, "SELECT task_date FROM clinic_tasks WHERE recurring_task_id = $recurringId AND task_date >= '$today'");
    while ($kRes && ($k = mysqli_fetch_assoc($kRes))) {
        $kept[$k['task_date']] = true;
    }

    $dates = array_filter(
        recurring_task_dates($rt['frequency'], $rt['start_date'], $rt['end_date'], $rt['frequency'] === 'Weekly' ? $rt['day_of_week'] : null),
        fn($d) => $d >= $today
    );

    $esc = fn($v) => mysqli_real_escape_string($conn, (string) $v);
    $sqlInt = fn($v) => intval($v) > 0 ? intval($v) : 'NULL';
    $name = $esc($rt['task_name']);
    $notes = $esc($rt['notes']);
    $projectId = $sqlInt($rt['project_id']);
    $assignedTo = $sqlInt($rt['assigned_to_user_id']);
    $patientId = $sqlInt($rt['patient_id']);
    $dnd = intval($rt['disallow_appointments']);
    $startTime = $esc($rt['start_time']);
    $endTime = $esc($rt['end_time']);

    $rows = [];
    foreach ($dates as $d) {
        if (isset($kept[$d])) {
            continue;
        }
        if (!empty($rt['due_same_day'])) {
            $dueSql = "'$d'";
        } elseif ($rt['due_after_days'] !== null && $rt['due_after_days'] !== '') {
            $dueSql = "'" . date('Y-m-d', strtotime("$d +" . intval($rt['due_after_days']) . " days")) . "'";
        } else {
            $dueSql = 'NULL';
        }
        $rows[] = "('$name', $projectId, $assignedTo, $patientId, '$d', '$startTime', '$endTime', 0, $dnd, $dueSql, NULL, 'New', '$notes', $recurringId)";
    }
    foreach (array_chunk($rows, 200) as $chunk) {
        if (!mysqli_query($conn, "INSERT INTO clinic_tasks (task_name, project_id, assigned_to_user_id, patient_id, task_date, start_time, end_time, is_all_day, disallow_appointments, due_date, due_time, status, notes, recurring_task_id) VALUES " . implode(', ', $chunk))) {
            return false;
        }
    }
    return count($rows);
}

/**
 * Dates between $start and $end (Y-m-d, inclusive) on which a recurring task occurs.
 * Weekly uses $dayOfWeek (0=Sunday); Monthly repeats on the start date's day of month
 * (clamped to the last day of shorter months).
 */
function recurring_task_dates($frequency, $start, $end, $dayOfWeek = null, $limit = 1000)
{
    $dates = [];
    $cur = new DateTime($start);
    $last = new DateTime($end);
    if ($cur > $last) {
        return $dates;
    }
    if ($frequency === 'Daily') {
        while ($cur <= $last && count($dates) < $limit) {
            $dates[] = $cur->format('Y-m-d');
            $cur->modify('+1 day');
        }
    } elseif ($frequency === 'Monthly') {
        $dom = (int) $cur->format('j');
        $y = (int) $cur->format('Y');
        $m = (int) $cur->format('n');
        while (count($dates) < $limit) {
            $d = new DateTime(sprintf('%04d-%02d-01', $y, $m));
            $d->setDate($y, $m, min($dom, (int) $d->format('t')));
            if ($d > $last) {
                break;
            }
            $dates[] = $d->format('Y-m-d');
            if (++$m > 12) {
                $m = 1;
                $y++;
            }
        }
    } else {
        $dow = ($dayOfWeek === null) ? (int) $cur->format('w') : (int) $dayOfWeek;
        $cur->modify('+' . ((7 + $dow - (int) $cur->format('w')) % 7) . ' days');
        while ($cur <= $last && count($dates) < $limit) {
            $dates[] = $cur->format('Y-m-d');
            $cur->modify('+7 days');
        }
    }
    return $dates;
}

function activity_log_context()
{
    $root = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
    $scriptRaw = $_SERVER['SCRIPT_FILENAME'] ?? '';
    $script = str_replace('\\', '/', (string) (realpath($scriptRaw) ?: $scriptRaw));
    $page = ltrim(($root !== '' && strpos($script, $root) === 0) ? substr($script, strlen($root)) : $script, '/');
    $parts = explode('/', $page);
    $file = pathinfo($page, PATHINFO_FILENAME);
    $group = null;
    $module = 'Dashboard';

    if ($parts[0] === 'modules' && isset($parts[1])) {
        $top = $parts[1];
        $dirs = array_slice($parts, 1, -1);
        if ($top === 'appointments') {
            $module = 'Calendar';
        } elseif ($top === 'settings' || $top === 'admin') {
            $group = ucfirst($top);
            $module = end($dirs);
        } elseif ($top === 'reports') {
            $group = 'Reports';
            $module = $file === 'index' ? 'Reports' : preg_replace('/_(data|view)$/', '', $file);
        } elseif ($top === 'common') {
            $module = $file;
        } else {
            $module = $top;
        }
    } elseif ($file === 'login' || $file === 'logout') {
        $module = 'Auth';
    } elseif ($file !== 'index') {
        $module = $file;
    }

    return [
        'module' => ucwords(str_replace(['_', '-'], ' ', (string) $module)),
        'group' => $group,
        'page' => $page,
        'file' => $file,
    ];
}

function activity_log_normalize_ip($ip)
{
    $ip = trim((string) $ip);
    if ($ip === '::1') return '127.0.0.1';
    if (stripos($ip, '::ffff:') === 0 && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) return substr($ip, 7);
    return $ip;
}

function activity_log_client_ip()
{
    $remote = activity_log_normalize_ip($_SERVER['REMOTE_ADDR'] ?? '');
    $isPublic = fn($ip) => (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);

    // Forwarded headers can be faked by the client, so they are only trusted when the
    // request itself came from a proxy / load balancer on a private or loopback address.
    if ($remote === '' || !$isPublic($remote)) {
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP'] as $header) {
            foreach (explode(',', (string) ($_SERVER[$header] ?? '')) as $candidate) {
                $candidate = activity_log_normalize_ip($candidate);
                if ($candidate !== '' && $isPublic($candidate)) return $candidate;
            }
        }
    }
    return $remote;
}

function activity_log_clean_data($data, $depth = 0)
{
    if (!is_array($data)) {
        return $data;
    }
    $out = [];
    $count = 0;
    foreach ($data as $key => $value) {
        if (++$count > 200) {
            $out['_truncated'] = true;
            break;
        }
        if (preg_match('/pass|pwd|token|secret|otp/i', (string) $key)) {
            $out[$key] = '***';
        } elseif (is_array($value)) {
            $out[$key] = $depth < 3 ? activity_log_clean_data($value, $depth + 1) : '[array]';
        } elseif (is_string($value) && strlen($value) > 1000) {
            $out[$key] = mb_substr($value, 0, 1000) . '...';
        } else {
            $out[$key] = $value;
        }
    }
    return $out;
}

/**
 * Write one activity log row.
 * $opts: record_id, patient_id, old_data, new_data, status ('success'|'failed'),
 *        action_key, module_group, user_id, user_name, user_role
 */
function log_activity($action, $module = null, $description = '', array $opts = [])
{
    global $conn;
    $GLOBALS['activity_log_written'] = true;
    if (empty($conn)) {
        return false;
    }

    $ctx = activity_log_context();
    $toInt = fn($v) => (is_scalar($v) && intval($v) > 0) ? (string) intval($v) : null;
    $toJson = fn($v) => ($v === null || $v === []) ? null : json_encode(activity_log_clean_data($v), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    $userId = $opts['user_id'] ?? ($_SESSION['user_id'] ?? null);

    $values = [
        $toInt($userId),
        mb_substr((string) ($opts['user_name'] ?? ($_SESSION['user_name'] ?? '')), 0, 150),
        mb_substr((string) ($opts['user_role'] ?? ($_SESSION['user_role'] ?? '')), 0, 50),
        mb_substr((string) ($module ?? $ctx['module']), 0, 100),
        $opts['module_group'] ?? $ctx['group'],
        mb_substr((string) $action, 0, 30),
        isset($opts['action_key']) ? mb_substr((string) $opts['action_key'], 0, 100) : null,
        ($opts['status'] ?? 'success') === 'failed' ? 'failed' : 'success',
        $toInt($opts['record_id'] ?? null),
        $toInt($opts['patient_id'] ?? null),
        mb_substr(trim(strip_tags((string) $description)), 0, 500),
        $toJson($opts['old_data'] ?? null),
        $toJson($opts['new_data'] ?? null),
        mb_substr($ctx['page'], 0, 255),
        mb_substr((string) ($_SERVER['REQUEST_URI'] ?? ''), 0, 500),
        $_SERVER['REQUEST_METHOD'] ?? 'CLI',
        mb_substr(activity_log_client_ip(), 0, 45),
        mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
    ];
    $sql = "INSERT INTO activity_logs (user_id, user_name, user_role, module, module_group, action, action_key, status,
                record_id, patient_id, description, old_data, new_data, page, url, method, ip_address, user_agent)
            VALUES (" . implode(',', array_fill(0, count($values), '?')) . ")";

    // Logging must never break the page, so every failure is swallowed.
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $errno = 0;
        try {
            $stmt = @mysqli_prepare($conn, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, str_repeat('s', count($values)), ...$values);
                $ok = @mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                return $ok;
            }
            $errno = mysqli_errno($conn);
        } catch (Throwable $e) {
            $errno = (int) $e->getCode();
        }
        if ($errno !== 1146 || $attempt > 0) {
            break;
        }
        try {
            ensure_activity_logs_table($conn);
        } catch (Throwable $e) {
            break;
        }
    }
    return false;
}

function activity_log_boot()
{
    if (PHP_SAPI === 'cli' || !empty($GLOBALS['activity_log_booted'])) {
        return;
    }
    $GLOBALS['activity_log_booted'] = true;
    $GLOBALS['activity_log_flash_before'] = $_SESSION['flash'] ?? null;
    register_shutdown_function('activity_log_auto');
}

// Only add / update / delete are logged; anything else returns null and is skipped.
function activity_log_verb($key, $hasId)
{
    $k = strtolower((string) $key);
    if (preg_match('/delete|remove|trash|destroy/', $k)) return 'delete';
    if (preg_match('/import|upload|collect|refund|receive|payment/', $k)) return 'create';
    if (preg_match('/status|toggle|activate|cancel|settle/', $k)) return 'update';
    if (preg_match('/update|edit|change|assign|modify/', $k)) return 'update';
    if (preg_match('/create|add|insert|new|book|quick/', $k)) return 'create';
    if (preg_match('/save|set_|store/', $k) || $k === '' || $k === 'index') return $hasId ? 'update' : 'create';
    return null;
}

// Number of INSERT/UPDATE/DELETE statements run on this request's connection (null if unknown).
function activity_log_write_count()
{
    global $conn;
    try {
        $res = @mysqli_query($conn, "SHOW SESSION STATUS WHERE Variable_name IN ('Com_insert', 'Com_insert_select', 'Com_update', 'Com_update_multi', 'Com_delete', 'Com_delete_multi', 'Com_replace', 'Com_replace_select')");
        if (!$res) return null;
        $total = 0;
        while ($row = mysqli_fetch_row($res)) $total += intval($row[1]);
        return $total;
    } catch (Throwable $e) {
        return null;
    }
}

// Runs after every request; skipped when the page already called log_activity().
function activity_log_auto()
{
    if (!empty($GLOBALS['activity_log_written']) || empty($_SESSION['user_id'])) {
        return;
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $ctx = activity_log_context();
    $file = $ctx['file'];
    if ($method !== 'GET' && $method !== 'POST') return;
    if (in_array($file, ['ajax_search', 'check_unique', 'log_action', 'login', 'logout'], true)) return;

    $contentType = '';
    $redirect = false;
    foreach (headers_list() as $h) {
        if (stripos($h, 'Content-Type:') === 0) $contentType = strtolower($h);
        if (stripos($h, 'Location:') === 0) $redirect = true;
    }
    $isJson = strpos($contentType, 'json') !== false;
    $isAjax = $isJson || strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    $code = http_response_code();

    $src = $_POST + $_GET;
    $recordId = null;
    foreach (['id', 'record_id', 'edit_id', 'appointment_id', 'edit_appointment_id', 'invoice_id', 'bill_id', 'payment_id', 'prescription_id', 'treatment_id'] as $k) {
        if (!empty($src[$k]) && is_scalar($src[$k]) && intval($src[$k]) > 0) {
            $recordId = intval($src[$k]);
            break;
        }
    }
    if ($recordId === null) {
        $moduleKey = strtolower(str_replace(' ', '_', $ctx['module']));
        foreach ([$moduleKey . '_id', 'edit_' . $moduleKey . '_id', rtrim($moduleKey, 's') . '_id'] as $k) {
            if (!empty($src[$k]) && is_scalar($src[$k]) && intval($src[$k]) > 0) {
                $recordId = intval($src[$k]);
                break;
            }
        }
    }
    $patientId = (!empty($src['patient_id']) && is_scalar($src['patient_id'])) ? intval($src['patient_id']) : null;
    if (!$patientId && $ctx['module'] === 'Patients' && $recordId) {
        $patientId = $recordId;
    }

    // GET is logged only for server-side Excel export, PDF and print pages — never for page views.
    // ?print_all=1 is the data fetch behind a browser PDF/print, which the browser logs itself.
    if ($method === 'GET') {
        if ($isJson || $redirect || $code >= 400 || !empty($_GET['print_all'])) return;
        $exportType = strtolower((string) ($_GET['export'] ?? ($file === 'export' ? ($_GET['type'] ?? 'excel') : '')));
        if ($exportType === 'excel' || $exportType === 'csv') {
            $action = 'excel';
        } elseif ($exportType === 'pdf') {
            $action = 'pdf';
        } elseif ($exportType !== '' || $file === 'print' || isset($_GET['print'])) {
            $action = 'print';
        } else {
            return;
        }
        $label = ['excel' => 'Exported Excel', 'pdf' => 'Downloaded PDF', 'print' => 'Printed'][$action];
        log_activity($action, $ctx['module'], "$label: {$ctx['module']}" . ($recordId ? " #$recordId" : ''), [
            'record_id' => $recordId,
            'patient_id' => $patientId,
            'new_data' => $_GET ?: null,
        ]);
        return;
    }

    $key = '';
    foreach (['action', 'form_action'] as $f) {
        if (!empty($_POST[$f]) && is_string($_POST[$f])) {
            $key = $_POST[$f];
            break;
        }
    }
    if ($key === '') {
        foreach (array_keys($_POST) as $k) {
            if (strpos((string) $k, 'ajax_') === 0) {
                $key = $k;
                break;
            }
        }
    }
    // Read-only lookups (slot checks, searches, data loaders) are not user activity.
    if (preg_match('/^(check|get|fetch|load|search|lookup|find|validate|preview|calc|count|list)|search/i', $key)) return;
    if ($key === '' && preg_match('/search|check|fetch|lookup|autocomplete|_data$|^get_/i', $file)) return;

    $status = 'success';
    $message = '';
    $flash = $_SESSION['flash'] ?? null;
    if (is_array($flash) && $flash !== ($GLOBALS['activity_log_flash_before'] ?? null)) {
        $message = (string) ($flash['message'] ?? '');
        if (in_array(strtolower($flash['type'] ?? ''), ['danger', 'error'], true)) $status = 'failed';
    }
    if ($isJson && ob_get_level() > 0) {
        $json = json_decode((string) ob_get_contents(), true);
        if (is_array($json)) {
            $st = strtolower((string) ($json['status'] ?? ''));
            if (in_array($st, ['error', 'fail', 'failed'], true) || (array_key_exists('success', $json) && $json['success'] === false)) $status = 'failed';
            if (!empty($json['message']) && is_string($json['message'])) $message = $json['message'];
        }
    }
    if ($code >= 400) $status = 'failed';

    // Endpoints without an action field are named after what they do (toggle_status, quick_add_master...).
    $verb = activity_log_verb($key !== '' ? $key : (in_array($file, ['index', 'store', 'create', 'edit'], true) ? '' : $file), (bool) $recordId);
    if ($verb === null) return;
    // A successful request that wrote nothing to the database (filters, lookups) is not an add/update/delete.
    if ($status === 'success' && activity_log_write_count() === 0) return;
    if ($status === 'failed' && $message === '') return;
    if (!$recordId && $verb === 'create' && $status === 'success') {
        global $conn;
        try {
            $idRes = mysqli_query($conn, "SELECT LAST_INSERT_ID()");
            $recordId = ($idRes && ($idRow = mysqli_fetch_row($idRes))) ? (intval($idRow[0]) ?: null) : null;
        } catch (Throwable $e) {
        }
    }

    $data = $_POST;
    foreach ($_FILES as $field => $f) {
        $data['_files'][$field] = $f['name'] ?? '';
    }
    $description = $message !== '' ? $message : ucfirst(str_replace('_', ' ', $key !== '' ? $key : $verb)) . ' in ' . $ctx['module'];

    log_activity($verb, $ctx['module'], $description, [
        'action_key' => $key ?: null,
        'status' => $status,
        'record_id' => $recordId,
        'patient_id' => $patientId,
        'new_data' => $data,
    ]);
}
