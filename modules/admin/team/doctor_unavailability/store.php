<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\team\doctor_unavailability\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('team', 'entry');
ensure_doctor_unavailability_table($conn);

header('Content-Type: application/json');

function du_fail($msg)
{
    echo json_encode(['status' => 'error', 'message' => $msg]);
    exit();
}

function du_parse_datetime($value)
{
    $value = trim((string) $value);
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
        $dt = DateTime::createFromFormat($format, $value);
        if ($dt && $dt->format($format) === $value) {
            return $dt->format('Y-m-d H:i:s');
        }
    }
    return null;
}

function du_doctor_names($conn, array $ids)
{
    if (empty($ids)) {
        return [];
    }
    $names = [];
    $res = mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname FROM doctors WHERE id IN (" . implode(',', $ids) . ")");
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $names[intval($r['id'])] = preg_replace('/\s+/', ' ', trim(($r['title'] ?? '') . ' ' . ($r['first_name'] ?? '') . ' ' . ($r['middle_name'] ?? '') . ' ' . ($r['surname'] ?? '')));
    }
    return $names;
}

function du_find_overlap($conn, $doctorId, $from, $to, $excludeId = 0)
{
    $res = mysqli_query($conn, "SELECT id FROM doctor_unavailability
        WHERE doctor_id = $doctorId AND status = 'Active' AND id != $excludeId
          AND from_datetime < '$to' AND to_datetime > '$from' LIMIT 1");
    return $res && mysqli_num_rows($res) > 0;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    du_fail('Invalid request method!');
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 0);

if ($action === 'create_unavailability' || $action === 'update_unavailability') {
    $isUpdate = $action === 'update_unavailability';
    $id = intval($_POST['unavailability_id'] ?? 0);
    $doctorIds = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['doctor_ids'] ?? [])))));
    $from = du_parse_datetime($_POST['from_datetime'] ?? '');
    $to = du_parse_datetime($_POST['to_datetime'] ?? '');
    $reason = trim((string) ($_POST['reason'] ?? ''));

    if ($isUpdate && $id <= 0) {
        du_fail('Invalid unavailability record!');
    }
    if (empty($doctorIds)) {
        du_fail('Please select at least one doctor!');
    }
    if ($isUpdate && count($doctorIds) > 1) {
        du_fail('Only one doctor can be selected while editing!');
    }
    if (!$from || !$to) {
        du_fail('Valid From and To date/time are required!');
    }
    if (strtotime($to) <= strtotime($from)) {
        du_fail('"To" date/time must be after "From" date/time!');
    }
    if ($reason === '') {
        du_fail('Please enter a reason!');
    }
    if (mb_strlen($reason) > 100) {
        du_fail('Reason must be 100 characters or less!');
    }

    $doctorNames = du_doctor_names($conn, $doctorIds);
    foreach ($doctorIds as $doctorId) {
        if (!isset($doctorNames[$doctorId])) {
            du_fail('Selected doctor not found!');
        }
        if (du_find_overlap($conn, $doctorId, $from, $to, $isUpdate ? $id : 0)) {
            du_fail($doctorNames[$doctorId] . ' is already marked unavailable in this period!');
        }
    }

    $reasonSql = mysqli_real_escape_string($conn, $reason);

    if ($isUpdate) {
        $doctorId = $doctorIds[0];
        $ok = mysqli_query($conn, "UPDATE doctor_unavailability SET
            doctor_id = $doctorId,
            from_datetime = '$from',
            to_datetime = '$to',
            reason = '$reasonSql',
            updated_by = $currentUserId
            WHERE id = $id");
        if (!$ok) {
            du_fail('Database error while updating unavailability!');
        }
        echo json_encode(['status' => 'success', 'message' => 'Unavailability updated successfully!']);
        exit();
    }

    mysqli_begin_transaction($conn);
    foreach ($doctorIds as $doctorId) {
        $ok = mysqli_query($conn, "INSERT INTO doctor_unavailability
            (doctor_id, from_datetime, to_datetime, reason, status, created_by, updated_by)
            VALUES ($doctorId, '$from', '$to', '$reasonSql', 'Active', $currentUserId, $currentUserId)");
        if (!$ok) {
            mysqli_rollback($conn);
            du_fail('Database error while saving unavailability!');
        }
    }
    mysqli_commit($conn);

    $count = count($doctorIds);
    echo json_encode(['status' => 'success', 'message' => $count > 1 ? "Unavailability added for $count doctors!" : 'Unavailability added successfully!']);
    exit();
}

if ($action === 'toggle_status') {
    $id = intval($_POST['unavailability_id'] ?? 0);
    $res = mysqli_query($conn, "SELECT * FROM doctor_unavailability WHERE id = $id LIMIT 1");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row) {
        du_fail('Unavailability record not found!');
    }
    $newStatus = $row['status'] === 'Active' ? 'Inactive' : 'Active';
    if ($newStatus === 'Active' && du_find_overlap($conn, intval($row['doctor_id']), $row['from_datetime'], $row['to_datetime'], $id)) {
        du_fail('Doctor already has another active unavailability in this period!');
    }
    if (!mysqli_query($conn, "UPDATE doctor_unavailability SET status = '$newStatus', updated_by = $currentUserId WHERE id = $id")) {
        du_fail('Database error while changing status!');
    }
    echo json_encode(['status' => 'success', 'message' => "Unavailability marked $newStatus!"]);
    exit();
}

if ($action === 'delete_unavailability') {
    $id = intval($_POST['unavailability_id'] ?? 0);
    if ($id <= 0) {
        du_fail('Invalid unavailability record!');
    }
    if (!mysqli_query($conn, "DELETE FROM doctor_unavailability WHERE id = $id")) {
        du_fail('Database error while deleting unavailability!');
    }
    echo json_encode(['status' => 'success', 'message' => 'Unavailability deleted successfully!']);
    exit();
}

du_fail('Action not recognized!');
