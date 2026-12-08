<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\operatory\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$type = $_GET['type'] ?? 'excel'; // 'excel' or 'pdf'
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

$res = mysqli_query($conn, "SELECT * FROM operatories $whereSql ORDER BY id DESC");
$operatories = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $operatories[] = $row;
    }
}
$count = count($operatories);

// 1. EXCEL EXPORT (CSV with UTF-8 BOM for full MS Excel compatibility)
if ($type === 'excel') {
    $filename = "Operatories_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    // UTF-8 BOM for Excel
    fputs($output, "\xEF\xBB\xBF");

    // Header Row
    fputcsv($output, ['SR NO', 'OPERATORY NAME', 'DEFAULT', 'ACTIVE', 'NOTES']);

    $sr = 1;
    foreach ($operatories as $op) {
        fputcsv($output, [
            $sr++,
            $op['name'],
            $op['is_default'] ? 'Yes' : 'No',
            $op['is_active'] ? 'Yes' : 'No',
            $op['notes'] ?? ''
        ]);
    }

    fputcsv($output, ['Total Count', $count, '', '', '']);
    fclose($output);
    exit();
}

// 2. PDF EXPORT (High-Quality Auto-Printable HTML Template for PDF generation)
if ($type === 'pdf') {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Operatory List - Roots Dental Clinic</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            color: #333333;
            margin: 20px;
            font-size: 13px;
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
            font-size: 12px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            border: 1px solid #cbd5e1;
            padding: 8px 12px;
            text-align: left;
        }
        th {
            background-color: #f1f5f9;
            color: #1e293b;
            font-size: 11px;
            text-transform: uppercase;
        }
        .yes { color: #16a34a; font-weight: bold; }
        .no { color: #dc2626; font-weight: bold; }
        .footer {
            margin-top: 15px;
            font-weight: bold;
            font-size: 12px;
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
        <p>Operatory List (Status: <?php echo htmlspecialchars($statusFilter); ?>) | Generated on: <?php echo date('d M Y, h:i A'); ?></p>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 40px;">#</th>
                <th>OPERATORY NAME</th>
                <th>DEFAULT</th>
                <th>ACTIVE</th>
                <th>NOTES</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($operatories)): ?>
                <?php $sr = 1; foreach ($operatories as $op): ?>
                    <tr>
                        <td><?php echo $sr++; ?></td>
                        <td><strong><?php echo htmlspecialchars($op['name']); ?></strong></td>
                        <td><span class="<?php echo $op['is_default'] ? 'yes' : 'no'; ?>"><?php echo $op['is_default'] ? 'Yes' : 'No'; ?></span></td>
                        <td><span class="<?php echo $op['is_active'] ? 'yes' : 'no'; ?>"><?php echo $op['is_active'] ? 'Yes' : 'No'; ?></span></td>
                        <td><?php echo htmlspecialchars($op['notes'] ?? ''); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5" style="text-align:center; color:#94a3b8;">No records found.</td>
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
