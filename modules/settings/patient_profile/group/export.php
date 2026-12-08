<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\group\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$type = $_GET['type'] ?? 'excel';
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

$query = "SELECT * FROM patient_groups $whereSql ORDER BY id DESC";
$res = mysqli_query($conn, $query);

$filename = "Patient_Group_List_" . date('Ymd_His');

if ($type === 'excel') {
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$filename.xls\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "<table border='1'>";
    echo "<thead>";
    echo "<tr style='background-color:#1a237e; color:#ffffff;'>";
    echo "<th>ID</th>";
    echo "<th>PATIENT GROUP</th>";
    echo "<th>ACTIVE</th>";
    echo "<th>DISCOUNT</th>";
    echo "<th>COLOR</th>";
    echo "<th>NOTES</th>";
    echo "</tr>";
    echo "</thead>";
    echo "<tbody>";

    if ($res && mysqli_num_rows($res) > 0) {
        while ($row = mysqli_fetch_assoc($res)) {
            $activeText = ($row['is_active'] == 1) ? 'Yes' : 'No';
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . htmlspecialchars($row['group_name'] ?? '') . "</td>";
            echo "<td>" . $activeText . "</td>";
            echo "<td>" . number_format($row['discount'] ?? 0, 2) . "</td>";
            echo "<td>" . htmlspecialchars($row['color'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($row['notes'] ?? '') . "</td>";
            echo "</tr>";
        }
    } else {
        echo "<tr><td colspan='6' style='text-align:center;'>No groups found.</td></tr>";
    }

    echo "</tbody>";
    echo "</table>";
    exit;
}
