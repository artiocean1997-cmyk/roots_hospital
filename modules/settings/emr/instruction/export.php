<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\instruction\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$type = $_GET['type'] ?? 'excel';
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$search = isset($_GET['search']) ? clean_input($conn, $_GET['search']) : '';

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

if (!empty($search)) {
    $whereSql .= " AND (name LIKE '%$search%' OR instruction_text LIKE '%$search%' OR notes LIKE '%$search%')";
}

$res = mysqli_query($conn, "SELECT * FROM instructions $whereSql ORDER BY id DESC");
$instructions = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $instructions[] = $row;
    }
}
$count = count($instructions);

// 1. EXCEL EXPORT
if ($type === 'excel') {
    $filename = "Instructions_Master_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");

    // Header matching 1st screenshot
    fputcsv($output, ['SR NO', 'NAME', 'INSTRUCTION', 'ACTIVE', 'NOTES']);

    $sr = 1;
    foreach ($instructions as $item) {
        $cleanInstruction = strip_tags($item['instruction_text'] ?? '');
        fputcsv($output, [
            $sr++,
            $item['name'],
            $cleanInstruction,
            $item['is_active'] ? 'Yes' : 'No',
            $item['notes'] ?? ''
        ]);
    }

    fputcsv($output, ['Total Count', $count, '', '', '']);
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
    <title>Instructions Master - Roots Dental Clinic</title>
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
        <p>Instructions Master (Status: <?php echo htmlspecialchars($statusFilter); ?>) | Generated on: <?php echo date('d M Y, h:i A'); ?></p>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 40px;">#</th>
                <th>NAME</th>
                <th>INSTRUCTION</th>
                <th>ACTIVE</th>
                <th>NOTES</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($instructions)): ?>
                <?php $sr = 1; foreach ($instructions as $item): ?>
                    <tr>
                        <td><?php echo $sr++; ?></td>
                        <td><strong><?php echo htmlspecialchars($item['name']); ?></strong></td>
                        <td><?php echo nl2br(htmlspecialchars(strip_tags($item['instruction_text'] ?? '-'))); ?></td>
                        <td><span class="<?php echo $item['is_active'] ? 'yes' : 'no'; ?>"><?php echo $item['is_active'] ? 'Yes' : 'No'; ?></span></td>
                        <td><?php echo htmlspecialchars($item['notes'] ?? '-'); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="5" style="text-align:center; color:#94a3b8;">No instructions found.</td>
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
