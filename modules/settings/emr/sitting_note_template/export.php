<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\sitting_note_template\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$type = $_GET['type'] ?? 'excel';

$query = "SELECT s.*, tc.name AS category_name 
          FROM sitting_note_templates s 
          LEFT JOIN treatment_categories tc ON s.treatment_category_id = tc.id 
          ORDER BY s.id DESC";

$res = mysqli_query($conn, $query);
$templates = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $templates[] = $row;
    }
}
$count = count($templates);

// 1. EXCEL EXPORT
if ($type === 'excel') {
    $filename = "Sitting_Note_Templates_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");

    // Header Row matching 1st screenshot
    fputcsv($output, ['SR NO', 'TREATMENT CATEGORY', 'SITTING NOTE TEMPLATE', 'NOTES']);

    $sr = 1;
    foreach ($templates as $tmpl) {
        fputcsv($output, [
            $sr++,
            $tmpl['category_name'] ?: 'Not Specified',
            $tmpl['template_name'],
            $tmpl['notes'] ?? ''
        ]);
    }

    fputcsv($output, ['Total Count', $count, '', '']);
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
    <title>Sitting Note Template List - Roots Dental Clinic</title>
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
        <p>Sitting Note Template List | Generated on: <?php echo date('d M Y, h:i A'); ?></p>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 40px;">#</th>
                <th>TREATMENT CATEGORY</th>
                <th>SITTING NOTE TEMPLATE</th>
                <th>NOTES</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($templates)): ?>
                <?php $sr = 1; foreach ($templates as $tmpl): ?>
                    <tr>
                        <td><?php echo $sr++; ?></td>
                        <td><?php echo htmlspecialchars($tmpl['category_name'] ?: 'Not Specified'); ?></td>
                        <td><strong><?php echo htmlspecialchars($tmpl['template_name']); ?></strong></td>
                        <td><?php echo htmlspecialchars($tmpl['notes'] ?? ''); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4" style="text-align:center; color:#94a3b8;">No sitting note templates found.</td>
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
