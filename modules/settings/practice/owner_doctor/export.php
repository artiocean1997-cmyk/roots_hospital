<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\owner_doctor\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$type = isset($_GET['type']) ? clean_input($conn, $_GET['type']) : 'excel';
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';

$whereSql = "WHERE role IN ('Owner', 'Doctor', 'Owner and Doctor', 'Owner & Doctor')";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

$query = "SELECT * FROM doctors $whereSql ORDER BY id DESC";
$res = mysqli_query($conn, $query);
$doctors = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $doctors[] = $row;
    }
}

if ($type === 'excel') {
    $filename = "Owner_and_Doctor_List_" . date('Y-m-d') . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "<table border='1'>";
    echo "<tr style='background-color:#09094e; color:#ffffff;'>";
    echo "<th>#</th>";
    echo "<th>Title</th>";
    echo "<th>Name</th>";
    echo "<th>Contact No.</th>";
    echo "<th>Email ID (Personal)</th>";
    echo "<th>Role</th>";
    echo "<th>Active</th>";
    echo "</tr>";

    $sr = 1;
    foreach ($doctors as $d) {
        $fullName = trim($d['first_name'] . ' ' . $d['middle_name'] . ' ' . $d['surname']);
        $activeStr = $d['is_active'] ? 'Yes' : 'No';
        echo "<tr>";
        echo "<td>" . $sr++ . "</td>";
        echo "<td>" . htmlspecialchars($d['title']) . "</td>";
        echo "<td>" . htmlspecialchars($fullName) . "</td>";
        echo "<td>" . htmlspecialchars($d['mobile']) . "</td>";
        echo "<td>" . htmlspecialchars($d['email_personal'] ?? '') . "</td>";
        echo "<td>" . htmlspecialchars($d['role']) . "</td>";
        echo "<td>" . $activeStr . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Print Owner & Doctor List</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; color: #1e293b; font-size: 13px; }
        .header-title { text-align: center; margin-bottom: 20px; }
        .header-title h2 { margin: 0; color: #09094e; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #cbd5e1; padding: 8px 10px; text-align: left; }
        th { background: #f8fafc; font-weight: bold; }
        .yes { color: #16a34a; font-weight: bold; }
        .no { color: #dc2626; font-weight: bold; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body onload="window.print()">
    <div class="no-print" style="margin-bottom: 15px; text-align: right;">
        <button onclick="window.print()" style="padding: 6px 16px; background:#09094e; color:#fff; border:none; border-radius:4px; cursor:pointer;">Print / Save as PDF</button>
    </div>
    <div class="header-title">
        <h2>Roots Dental Clinic</h2>
        <p>Owner & Doctor List (Status: <?php echo htmlspecialchars($statusFilter); ?>) | Generated on: <?php echo date('d M Y, h:i A'); ?></p>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 30px;">#</th>
                <th>TITLE</th>
                <th>NAME</th>
                <th>CONTACT NO.</th>
                <th>EMAIL ID (PERSONAL)</th>
                <th>ROLE</th>
                <th>ACTIVE</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($doctors)): ?>
                <?php $sr = 1; foreach ($doctors as $d): ?>
                    <?php $fullName = trim($d['first_name'] . ' ' . $d['middle_name'] . ' ' . $d['surname']); ?>
                    <tr>
                        <td><?php echo $sr++; ?></td>
                        <td><?php echo htmlspecialchars($d['title']); ?></td>
                        <td><strong><?php echo htmlspecialchars($fullName); ?></strong></td>
                        <td><?php echo htmlspecialchars($d['mobile']); ?></td>
                        <td><?php echo htmlspecialchars($d['email_personal'] ?? '-'); ?></td>
                        <td><?php echo htmlspecialchars($d['role']); ?></td>
                        <td><span class="<?php echo $d['is_active'] ? 'yes' : 'no'; ?>"><?php echo $d['is_active'] ? 'Yes' : 'No'; ?></span></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" style="text-align:center; color:#94a3b8;">No records found.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>
