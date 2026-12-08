<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\project\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$type = $_GET['type'] ?? 'excel';
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND status = 'Active'";
} elseif ($statusFilter === 'Completed') {
    $whereSql .= " AND status = 'Completed'";
}

$res = mysqli_query($conn, "SELECT * FROM projects $whereSql ORDER BY id DESC");
$projects = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $projects[] = $row;
    }
}
$count = count($projects);

// 1. EXCEL EXPORT
if ($type === 'excel') {
    $filename = "Projects_" . date('Ymd_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");

    // Header Row
    fputcsv($output, ['SR NO', 'PROJECT NAME', 'STATUS', 'NOTES']);

    $sr = 1;
    foreach ($projects as $pj) {
        fputcsv($output, [
            $sr++,
            $pj['name'],
            $pj['status'],
            $pj['notes'] ?? ''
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
    <title>Project List - Roots Dental Clinic</title>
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
        .status-active { color: #16a34a; font-weight: bold; }
        .status-completed { color: #2563eb; font-weight: bold; }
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
        <p>Project List (Status: <?php echo htmlspecialchars($statusFilter); ?>) | Generated on: <?php echo date('d M Y, h:i A'); ?></p>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 40px;">#</th>
                <th>PROJECT NAME</th>
                <th>STATUS</th>
                <th>NOTES</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($projects)): ?>
                <?php $sr = 1; foreach ($projects as $pj): ?>
                    <tr>
                        <td><?php echo $sr++; ?></td>
                        <td><strong><?php echo htmlspecialchars($pj['name']); ?></strong></td>
                        <td><span class="<?php echo $pj['status'] === 'Active' ? 'status-active' : 'status-completed'; ?>"><?php echo htmlspecialchars($pj['status']); ?></span></td>
                        <td><?php echo htmlspecialchars($pj['notes'] ?? ''); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4" style="text-align:center; color:#94a3b8;">No projects found.</td>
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
