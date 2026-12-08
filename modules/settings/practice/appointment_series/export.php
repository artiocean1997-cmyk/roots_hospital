<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\appointment_series\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$type = $_GET['type'] ?? 'excel'; // 'excel' or 'pdf'
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND t.status = 'Active' AND t.is_deleted = 0";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND t.status = 'Inactive'";
} elseif ($statusFilter === 'Deleted') {
    $whereSql .= " AND t.is_deleted = 1";
}

$query = "SELECT t.*, tc.name AS category_name 
          FROM appointment_series_templates t 
          LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id 
          $whereSql 
          ORDER BY t.id DESC";

$res = mysqli_query($conn, $query);
$templates = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $templates[] = $row;
    }
}
$count = count($templates);

// 1. EXCEL EXPORT (CSV with UTF-8 BOM)
if ($type === 'excel') {
    $filename = "Appointment_Series_Templates_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");

    // Header Row
    fputcsv($output, ['SR NO', 'TEMPLATE NAME', 'NO OF APPOINTMENTS', 'TREATMENT CATEGORY', 'REF DATE', 'REMINDER', 'NOTES']);

    $sr = 1;
    foreach ($templates as $tmpl) {
        fputcsv($output, [
            $sr++,
            $tmpl['name'],
            $tmpl['num_appointments'],
            $tmpl['category_name'] ?: 'Not Specified',
            $tmpl['ref_date'] ?: '',
            $tmpl['reminder_when'] . ' at ' . $tmpl['reminder_time'],
            $tmpl['notes'] ?? ''
        ]);
    }

    fputcsv($output, ['Total Count', $count, '', '', '', '', '']);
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
    <title>Appointment Series Template List - Roots Dental Clinic</title>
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
        <p>Appointment Series Template List (Status: <?php echo htmlspecialchars($statusFilter); ?>) | Generated on: <?php echo date('d M Y, h:i A'); ?></p>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 40px;">#</th>
                <th>TEMPLATE NAME</th>
                <th>NO OF APPOINTMENTS</th>
                <th>TREATMENT CATEGORY</th>
                <th>REF DATE</th>
                <th>REMINDER</th>
                <th>NOTES</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($templates)): ?>
                <?php $sr = 1; foreach ($templates as $tmpl): ?>
                    <tr>
                        <td><?php echo $sr++; ?></td>
                        <td><strong><?php echo htmlspecialchars($tmpl['name']); ?></strong></td>
                        <td><?php echo intval($tmpl['num_appointments']); ?></td>
                        <td><?php echo htmlspecialchars($tmpl['category_name'] ?: 'Not Specified'); ?></td>
                        <td><?php echo htmlspecialchars($tmpl['ref_date'] ?: '-'); ?></td>
                        <td><?php echo htmlspecialchars($tmpl['reminder_when'] . ' at ' . $tmpl['reminder_time']); ?></td>
                        <td><?php echo htmlspecialchars($tmpl['notes'] ?? ''); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" style="text-align:center; color:#94a3b8;">No records found.</td>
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
