<?php
require_once __DIR__ . '/../../../../config/db.php';
check_admin();

if (isset($_GET['sample']) && $_GET['sample'] == '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="treatment_sample.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['SR NO', 'TREATMENT CATEGORY', 'TREATMENT', 'DEFAULT CHARGES', 'LAB TASK APPLICABLE', 'ACTIVE', 'NOTES']);
    fputcsv($out, ['1', 'Endodontics', 'Root Canal Treatment', '3500.00', 'Yes', 'Yes', 'Standard RCT']);
    fputcsv($out, ['2', 'Restorative', 'Scaling & Polishing', '1200.00', 'No', 'Yes', '']);
    fclose($out);
    exit();
}

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['import_file']['tmp_name'])) {
    echo json_encode(['status' => 'error', 'message' => 'Please select a CSV or Excel (.xlsx) file.']);
    exit();
}

$tmpPath = $_FILES['import_file']['tmp_name'];
$ext = strtolower(pathinfo($_FILES['import_file']['name'] ?? '', PATHINFO_EXTENSION));
$rows = [];

if ($ext === 'csv') {
    if (($handle = fopen($tmpPath, 'r')) !== false) {
        while (($data = fgetcsv($handle, 0, ',')) !== false) {
            $rows[] = $data;
        }
        fclose($handle);
    }
} elseif ($ext === 'xlsx' && class_exists('ZipArchive')) {
    $zip = new ZipArchive();
    if ($zip->open($tmpPath) === true) {
        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssXml !== false) {
            $ss = @simplexml_load_string($ssXml);
            if ($ss) {
                foreach ($ss->si as $si) {
                    $text = '';
                    if (isset($si->t)) {
                        $text = (string)$si->t;
                    } elseif (isset($si->r)) {
                        foreach ($si->r as $r) $text .= (string)$r->t;
                    }
                    $sharedStrings[] = $text;
                }
            }
        }
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheetXml !== false) {
            $sheet = @simplexml_load_string($sheetXml);
            if ($sheet && isset($sheet->sheetData->row)) {
                foreach ($sheet->sheetData->row as $row) {
                    $rowData = [];
                    foreach ($row->c as $c) {
                        $ref = (string)$c['r'];
                        $colLetters = preg_replace('/[0-9]/', '', $ref);
                        $colIdx = 0;
                        for ($i = 0; $i < strlen($colLetters); $i++) {
                            $colIdx = $colIdx * 26 + (ord(strtoupper($colLetters[$i])) - 64);
                        }
                        $colIdx = max(0, $colIdx - 1);
                        while (count($rowData) < $colIdx) $rowData[] = '';
                        $val = (string)$c->v;
                        if ((string)$c['t'] === 's' && isset($sharedStrings[intval($val)])) {
                            $val = $sharedStrings[intval($val)];
                        }
                        $rowData[$colIdx] = $val;
                    }
                    $rows[] = $rowData;
                }
            }
        }
        $zip->close();
    }
} else {
    echo json_encode(['status' => 'error', 'message' => 'Unsupported file format. Please upload .csv or .xlsx.']);
    exit();
}

if (count($rows) < 2) {
    echo json_encode(['status' => 'error', 'message' => 'No data rows found in the uploaded file.']);
    exit();
}

// Skip header row
array_shift($rows);

$imported = 0;
$skipped = 0;
$userId = intval($_SESSION['user_id'] ?? 0);

foreach ($rows as $r) {
    $srNo = trim((string)($r[0] ?? ''));
    if ($srNo !== '' && stripos($srNo, 'Total') !== false) {
        continue; // Skip Total Count row
    }

    $category = trim((string)($r[1] ?? 'Not Specified'));
    if ($category === '') $category = 'Not Specified';
    $name = trim((string)($r[2] ?? ''));
    if ($name === '') {
        continue;
    }

    $rawPrice = str_replace(',', '', trim((string)($r[3] ?? '0')));
    $price = floatval($rawPrice);
    $labApplicable = (strtolower(trim((string)($r[4] ?? 'No'))) === 'yes') ? 1 : 0;
    $isActive = (strtolower(trim((string)($r[5] ?? 'Yes'))) === 'no') ? 0 : 1;
    $notes = trim((string)($r[6] ?? ''));

    $catEsc = clean_input($conn, $category);
    $catId = 0;
    $catRes = mysqli_query($conn, "SELECT id FROM treatment_categories WHERE LOWER(name) = LOWER('$catEsc') LIMIT 1");
    if ($catRes && ($catRow = mysqli_fetch_assoc($catRes))) {
        $catId = intval($catRow['id']);
    } elseif ($category !== '' && $category !== 'Not Specified') {
        if (mysqli_query($conn, "INSERT INTO treatment_categories (name, is_active) VALUES ('$catEsc', 1)")) {
            $catId = mysqli_insert_id($conn);
        }
    }

    $nameEsc = clean_input($conn, $name);
    // Do not import if same treatment already exists in the same category
    $chk = mysqli_query($conn, "SELECT id FROM treatments WHERE treatment_category_id = $catId AND LOWER(name) = LOWER('$nameEsc') LIMIT 1");
    if ($chk && mysqli_num_rows($chk) > 0) {
        $skipped++;
        continue;
    }

    $notesEsc = clean_input($conn, $notes);
    $ins = mysqli_query($conn, "INSERT INTO treatments (name, treatment_category_id, default_charges, lab_task_applicable, notes, is_active, status, created_by, updated_by) VALUES ('$nameEsc', $catId, $price, $labApplicable, '$notesEsc', $isActive, 'Active', $userId, $userId)");
    if ($ins) {
        $imported++;
    } else {
        $skipped++;
    }
}

echo json_encode([
    'status' => 'success',
    'message' => "Imported $imported treatment(s)" . ($skipped > 0 ? " ($skipped skipped)." : ".")
]);
