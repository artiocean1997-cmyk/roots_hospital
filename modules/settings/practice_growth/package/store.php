<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice_growth\package\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

header('Content-Type: application/json');

$action = $_POST['form_action'] ?? '';
$currentUserId = intval($_SESSION['user_id'] ?? 1);

// HELPER: Fetch package details with treatments for edit
if ($action === 'get_package_details') {
    $id = intval($_POST['package_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid package ID!']);
        exit();
    }

    $pkgQuery = mysqli_query($conn, "SELECT * FROM packages WHERE id = $id LIMIT 1");
    if (!$pkgQuery || mysqli_num_rows($pkgQuery) === 0) {
        echo json_encode(['status' => 'error', 'message' => 'Package not found!']);
        exit();
    }
    $package = mysqli_fetch_assoc($pkgQuery);

    $trQuery = mysqli_query($conn, "SELECT pt.treatment_id, pt.charges, t.name AS treatment_name, tc.name AS category_name 
                                    FROM package_treatments pt 
                                    LEFT JOIN treatments t ON pt.treatment_id = t.id 
                                    LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id 
                                    WHERE pt.package_id = $id 
                                    ORDER BY pt.id ASC");
    $treatments = [];
    if ($trQuery) {
        while ($tRow = mysqli_fetch_assoc($trQuery)) {
            $treatments[] = $tRow;
        }
    }

    echo json_encode(['status' => 'success', 'package' => $package, 'treatments' => $treatments]);
    exit();
}

// 1. CREATE PACKAGE
if ($action === 'create_package') {
    $package_name = clean_input($conn, $_POST['package_name'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $status = $is_active ? 'Active' : 'Inactive';

    $treatment_ids = $_POST['treatment_ids'] ?? [];
    $treatment_charges = $_POST['treatment_charges'] ?? [];

    if (empty($package_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Package Name is required!']);
        exit();
    }

    // Filter valid treatment rows
    $validTreatments = [];
    $totalPackageCharges = 0;
    $firstTreatmentId = 'NULL';

    if (is_array($treatment_ids)) {
        foreach ($treatment_ids as $idx => $tId) {
            $tIdInt = intval($tId);
            if ($tIdInt > 0) {
                $ch = isset($treatment_charges[$idx]) ? floatval($treatment_charges[$idx]) : 0.00;
                $validTreatments[] = [
                    'treatment_id' => $tIdInt,
                    'charges' => $ch
                ];
                $totalPackageCharges += $ch;
                if ($firstTreatmentId === 'NULL') {
                    $firstTreatmentId = $tIdInt;
                }
            }
        }
    }

    if (empty($validTreatments)) {
        echo json_encode(['status' => 'error', 'message' => 'Please select at least one treatment for this package!']);
        exit();
    }

    // Check unique package name
    $checkSql = mysqli_query($conn, "SELECT id FROM packages WHERE LOWER(package_name) = LOWER('$package_name') LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Package '$package_name' already exists!"]);
        exit();
    }

    $insertQuery = "INSERT INTO packages (package_name, treatment_id, charges, notes, status, is_active, created_by, updated_by) 
                    VALUES ('$package_name', $firstTreatmentId, $totalPackageCharges, '$notes', '$status', $is_active, $currentUserId, $currentUserId)";

    if (mysqli_query($conn, $insertQuery)) {
        $packageId = mysqli_insert_id($conn);

        // Insert into package_treatments
        foreach ($validTreatments as $vTr) {
            $vtId = $vTr['treatment_id'];
            $vtCh = $vTr['charges'];
            mysqli_query($conn, "INSERT INTO package_treatments (package_id, treatment_id, charges) VALUES ($packageId, $vtId, $vtCh)");
        }

        echo json_encode(['status' => 'success', 'message' => "Package '$package_name' added successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// 2. UPDATE PACKAGE
if ($action === 'update_package') {
    $id = intval($_POST['package_id'] ?? 0);
    $package_name = clean_input($conn, $_POST['package_name'] ?? '');
    $notes = clean_input($conn, $_POST['notes'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    $status = $is_active ? 'Active' : 'Inactive';

    $treatment_ids = $_POST['treatment_ids'] ?? [];
    $treatment_charges = $_POST['treatment_charges'] ?? [];

    if ($id <= 0 || empty($package_name)) {
        echo json_encode(['status' => 'error', 'message' => 'Valid ID and Package Name are required!']);
        exit();
    }

    // Filter valid treatment rows
    $validTreatments = [];
    $totalPackageCharges = 0;
    $firstTreatmentId = 'NULL';

    if (is_array($treatment_ids)) {
        foreach ($treatment_ids as $idx => $tId) {
            $tIdInt = intval($tId);
            if ($tIdInt > 0) {
                $ch = isset($treatment_charges[$idx]) ? floatval($treatment_charges[$idx]) : 0.00;
                $validTreatments[] = [
                    'treatment_id' => $tIdInt,
                    'charges' => $ch
                ];
                $totalPackageCharges += $ch;
                if ($firstTreatmentId === 'NULL') {
                    $firstTreatmentId = $tIdInt;
                }
            }
        }
    }

    if (empty($validTreatments)) {
        echo json_encode(['status' => 'error', 'message' => 'Please select at least one treatment for this package!']);
        exit();
    }

    // Check unique package name excluding current ID
    $checkSql = mysqli_query($conn, "SELECT id FROM packages WHERE LOWER(package_name) = LOWER('$package_name') AND id != $id LIMIT 1");
    if (mysqli_num_rows($checkSql) > 0) {
        echo json_encode(['status' => 'error', 'message' => "Package '$package_name' already exists!"]);
        exit();
    }

    $updateQuery = "UPDATE packages SET 
                    package_name = '$package_name', 
                    treatment_id = $firstTreatmentId, 
                    charges = $totalPackageCharges, 
                    notes = '$notes', 
                    status = '$status', 
                    is_active = $is_active, 
                    updated_by = $currentUserId, 
                    updated_at = NOW() 
                    WHERE id = $id";

    if (mysqli_query($conn, $updateQuery)) {
        // Delete previous package treatments and insert newly selected ones
        mysqli_query($conn, "DELETE FROM package_treatments WHERE package_id = $id");

        foreach ($validTreatments as $vTr) {
            $vtId = $vTr['treatment_id'];
            $vtCh = $vTr['charges'];
            mysqli_query($conn, "INSERT INTO package_treatments (package_id, treatment_id, charges) VALUES ($id, $vtId, $vtCh)");
        }

        echo json_encode(['status' => 'success', 'message' => "Package '$package_name' updated successfully!"]);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

// 3. DELETE PACKAGE
if ($action === 'delete_package') {
    $id = intval($_POST['package_id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid Package ID!']);
        exit();
    }

    mysqli_query($conn, "DELETE FROM package_treatments WHERE package_id = $id");
    $delQuery = "DELETE FROM packages WHERE id = $id";
    if (mysqli_query($conn, $delQuery)) {
        echo json_encode(['status' => 'success', 'message' => 'Package deleted successfully!']);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Database error: ' . mysqli_error($conn)]);
    }
    exit();
}

echo json_encode(['status' => 'error', 'message' => 'Invalid action!']);
exit();
