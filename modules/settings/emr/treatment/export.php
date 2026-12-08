<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\treatment\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$type = $_GET['type'] ?? 'excel';
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$search = isset($_GET['search']) ? clean_input($conn, $_GET['search']) : '';

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND t.is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND t.is_active = 0";
}

if (!empty($search)) {
    $whereSql .= " AND (t.name LIKE '%$search%' OR tc.name LIKE '%$search%')";
}

$query = "SELECT t.*, tc.name AS category_name 
          FROM treatments t 
          LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id 
          $whereSql 
          ORDER BY t.id DESC";
$res = mysqli_query($conn, $query);
$treatments = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $treatments[] = $row;
    }
}
$count = count($treatments);

// 1. EXCEL EXPORT
if ($type === 'excel') {
    $filename = "Treatment_List_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");

    // Header matching updated list
    fputcsv($output, ['SR NO', 'TREATMENT CATEGORY', 'TREATMENT', 'DEFAULT CHARGES', 'LAB TASK APPLICABLE', 'ACTIVE', 'NOTES']);

    $sr = 1;
    foreach ($treatments as $item) {
        fputcsv($output, [
            $sr++,
            $item['category_name'] ?? '',
            $item['name'],
            number_format($item['default_charges'], 2),
            $item['lab_task_applicable'] ? 'Yes' : 'No',
            $item['is_active'] ? 'Yes' : 'No',
            $item['notes'] ?? ''
        ]);
    }

    fputcsv($output, ['Total Count', $count, '', '', '', '', '']);
    fclose($output);
    exit();
}

// 2. PDF EXPORT
if ($type === 'pdf') {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Treatment List - Roots Dental Clinic</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            color: #333333;
            margin: 20px;
            font-size: 11px;
        }
        .header-title {
            text-align: center;
            border-bottom: 2px solid #09094e;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        .header-title h2 {
            margin: 0;
            color: #09094e;
        }
        .header-title p {
            margin: 4px 0 0 0;
            color: #64748b;
            font-size: 11px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
            text-align: left;
        }
        th {
            background-color: #f1f5f9;
            color: #1e293b;
            font-size: 10px;
            text-transform: uppercase;
        }
        .yes { color: #16a34a; font-weight: bold; }
        .no { color: #dc2626; font-weight: bold; }
        .footer {
            margin-top: 15px;
            font-weight: bold;
            font-size: 11px;
            color: #475569;
        }
        @media print {
            .no-print { display: none !important; }
        }
    </style>
</head>
<body onload="window.print()">
    <div class="no-print" style="margin-bottom: 15px; text-align: right;">
        <button onclick="window.print()" style="padding: 6px 16px; background:#09094e; color:#fff; border:none; border-radius:4px; cursor:pointer;">Print / Save as PDF</button>
    </div>
    <div class="header-title">
        <h2>Roots Dental Clinic</h2>
        <p>Treatment List (Status: <?php echo htmlspecialchars($statusFilter); ?>) | Generated on: <?php echo date('d M Y, h:i A'); ?></p>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 30px;">#</th>
                <th>CATEGORY</th>
                <th>TREATMENT</th>
                <th>DEF. CHARGES</th>
                <th>LAB TASK</th>
                <th>ACTIVE</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($treatments)): ?>
                <?php $sr = 1; foreach ($treatments as $item): ?>
                    <tr>
                        <td><?php echo $sr++; ?></td>
                        <td><?php echo htmlspecialchars($item['category_name'] ?? '-'); ?></td>
                        <td><strong><?php echo htmlspecialchars($item['name']); ?></strong></td>
                        <td><?php echo number_format($item['default_charges'], 2); ?></td>
                        <td><span class="<?php echo $item['lab_task_applicable'] ? 'yes' : 'no'; ?>"><?php echo $item['lab_task_applicable'] ? 'Yes' : 'No'; ?></span></td>
                        <td><span class="<?php echo $item['is_active'] ? 'yes' : 'no'; ?>"><?php echo $item['is_active'] ? 'Yes' : 'No'; ?></span></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" style="text-align:center; color:#94a3b8;">No treatments found.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="footer">
        Total Count: <?php echo $count; ?>
    </div>
</body>
</html>
<?php
    exit();
}
