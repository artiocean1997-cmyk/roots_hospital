<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\medical_conditions\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

$action = clean_input($conn, $_POST['form_action'] ?? '');

// Action 1: Add new medical condition
if ($action === 'create_condition') {
    $name = clean_input($conn, $_POST['name'] ?? '');

    if (empty($name)) {
        echo json_encode(['status' => 'error', 'message' => 'Medical condition name is required.']);
        exit;
    }

    $chk = mysqli_query($conn, "SELECT id FROM patient_medical_conditions WHERE LOWER(name) = LOWER('$name')");
    if (mysqli_num_rows($chk) > 0) {
        echo json_encode(['status' => 'error', 'message' => 'This medical condition already exists.']);
        exit;
    }

    $maxOrderRes = mysqli_query($conn, "SELECT MAX(sort_order) as m FROM patient_medical_conditions");
    $maxOrder = intval(mysqli_fetch_assoc($maxOrderRes)['m'] ?? 0) + 1;

    $sql = "INSERT INTO patient_medical_conditions (name, sort_order) VALUES ('$name', $maxOrder)";
    if (mysqli_query($conn, $sql)) {
        echo json_encode(['status' => 'success', 'message' => 'Medical condition added successfully.']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit;
}

// Action 2: Batch Save / Remove conditions (Matching user requirement: list ma cross ni sign pr click kre atle save kri tyare te data remove thy)
if ($action === 'save_batch_conditions') {
    $removedIds = isset($_POST['removed_ids']) ? (array)$_POST['removed_ids'] : [];

    if (!empty($removedIds)) {
        $safeIds = array_map('intval', $removedIds);
        $safeIds = array_filter($safeIds, function($v) { return $v > 0; });

        if (!empty($safeIds)) {
            $inClause = implode(',', $safeIds);
            $delSql = "DELETE FROM patient_medical_conditions WHERE id IN ($inClause)";
            mysqli_query($conn, $delSql);
        }
    }

    echo json_encode(['status' => 'success', 'message' => 'Medical conditions updated successfully.']);
    exit;
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action.']);
exit;
