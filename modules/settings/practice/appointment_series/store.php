<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\appointment_series\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method!']);
    exit();
}

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// 1. CREATE APPOINTMENT SERIES TEMPLATE
if ($action === 'create_template') {
    $name = clean_input($conn, $_POST['name'] ?? '');
    $treatment_category_id = !empty($_POST['treatment_category_id']) ? intval($_POST['treatment_category_id']) : NULL;
    $ref_date = clean_input($conn, $_POST['ref_date'] ?? '');
    $num_appointments = intval($_POST['num_appointments'] ?? 1);
    $reminder_when = clean_input($conn, $_POST['reminder_when'] ?? 'on Prev day');
    $reminder_time = clean_input($conn, $_POST['reminder_time'] ?? '09:00 AM');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $visits_json = $_POST['visits_json'] ?? '[]';

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Template name is required!']);
        exit();
    }

    // Check unique template name
    $checkSql = mysqli_query($conn, "SELECT id FROM appointment_series_templates WHERE LOWER(name) = LOWER('$name') AND is_deleted = 0 LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Template name '$name' already exists! Please choose a unique name."]);
        exit();
    }

    $escaped_visits = mysqli_real_escape_string($conn, $visits_json);
    $catIdVal = $treatment_category_id ? $treatment_category_id : "NULL";
    $insertQuery = "INSERT INTO appointment_series_templates 
        (name, treatment_category_id, ref_date, num_appointments, visits_json, reminder_when, reminder_time, notes, status, is_deleted, created_by, updated_by) 
        VALUES 
        ('$name', $catIdVal, '$ref_date', $num_appointments, '$escaped_visits', '$reminder_when', '$reminder_time', '$notes', 'Active', 0, $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Appointment Series Template '$name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while creating template!']);
    }
    exit();
}

// 2. UPDATE APPOINTMENT SERIES TEMPLATE
if ($action === 'update_template') {
    $id = intval($_POST['template_id'] ?? 0);
    $name = clean_input($conn, $_POST['name'] ?? '');
    $treatment_category_id = !empty($_POST['treatment_category_id']) ? intval($_POST['treatment_category_id']) : NULL;
    $ref_date = clean_input($conn, $_POST['ref_date'] ?? '');
    $num_appointments = intval($_POST['num_appointments'] ?? 1);
    $reminder_when = clean_input($conn, $_POST['reminder_when'] ?? 'on Prev day');
    $reminder_time = clean_input($conn, $_POST['reminder_time'] ?? '09:00 AM');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $visits_json = $_POST['visits_json'] ?? '[]';

    if ($id <= 0 || empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid template ID and Name are required!']);
        exit();
    }

    // Check unique template name excluding current id
    $checkSql = mysqli_query($conn, "SELECT id FROM appointment_series_templates WHERE LOWER(name) = LOWER('$name') AND id != $id AND is_deleted = 0 LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Template name '$name' already exists! Please choose another name."]);
        exit();
    }

    $escaped_visits = mysqli_real_escape_string($conn, $visits_json);
    $catIdVal = $treatment_category_id ? $treatment_category_id : "NULL";
    $updateQuery = "UPDATE appointment_series_templates SET 
        name = '$name', 
        treatment_category_id = $catIdVal, 
        ref_date = '$ref_date', 
        num_appointments = $num_appointments, 
        visits_json = '$escaped_visits', 
        reminder_when = '$reminder_when', 
        reminder_time = '$reminder_time', 
        notes = '$notes', 
        updated_by = $currentUserId, 
        updated_at = NOW() 
        WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        echo json_encode(['status' => 'success', 'message' => "Appointment Series Template '$name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while updating template!']);
    }
    exit();
}

// 3. DELETE APPOINTMENT SERIES TEMPLATE (Soft or Hard Delete)
if ($action === 'delete_template') {
    $id = intval($_POST['template_id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid template ID!']);
        exit();
    }

    $deleteQuery = "DELETE FROM appointment_series_templates WHERE id = $id";
    if (mysqli_query($conn, $deleteQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Appointment Series Template deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error while deleting template!']);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Unknown action requested!']);
exit();
